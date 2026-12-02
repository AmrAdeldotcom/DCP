<?php
declare(strict_types=1);

final class DshAcpClient
{
    private string $binary;
    private string $nodePath;
    private string $phpBinary;
    private string $mcpServerPath;
    private string $dshHome;
    private string $cwd;
    private array $updates = [];
    private string $text = '';
    private string $stderr = '';
    private int $nextId = 0;
    private mixed $process = null;
    private array $pipes = [];

    public function __construct(private array $config, ?string $binary = null, ?string $nodePath = null, ?string $phpBinary = null, ?string $mcpServerPath = null, ?string $dshHome = null)
    {
        $status = SystemAgentRuntime::status('deepseek-harness');
        if (!$status['installed']) throw new RuntimeException('Install the official system-wide DeepSeek Harness package before invoking its ACP provider.');
        $this->binary = $binary ?: (string)$status['executable'];
        $this->nodePath = $nodePath ?: (string)($status['node']['path'] ?? '');
        $this->phpBinary = $phpBinary ?: PHP_BINARY;
        $root = dirname(__DIR__, 2);
        $this->mcpServerPath = $mcpServerPath ?: $root . '/plugins/tools/mcp-host/server.php';
        $home = self::homeDirectory();
        $this->dshHome = $dshHome ?: $home . DIRECTORY_SEPARATOR . '.dsh-dcp';
        $base = realpath((string)($config['terminal_root'] ?? $root));
        if ($base === false || !is_dir($base)) throw new RuntimeException('DCP workspace root is not available for the DSH ACP session.');
        $this->cwd = $base;
    }

    private static function homeDirectory(): string
    {
        $home = PHP_OS_FAMILY === 'Windows' ? (getenv('USERPROFILE') ?: getenv('HOMEDRIVE') . getenv('HOMEPATH')) : (getenv('HOME') ?: '');
        if ($home === '') throw new RuntimeException('Cannot resolve the current user home directory for isolated DSH_HOME.');
        return rtrim($home, DIRECTORY_SEPARATOR);
    }

    private function ensureHome(): void
    {
        if (!is_dir($this->dshHome) && !mkdir($this->dshHome, 0700, true) && !is_dir($this->dshHome)) throw new RuntimeException('Could not create the isolated DSH_HOME directory.');
        if (is_link($this->dshHome)) throw new RuntimeException('DSH_HOME must not be a symbolic link.');
        if (PHP_OS_FAMILY !== 'Windows') @chmod($this->dshHome, 0700);
    }

    private function environment(): array
    {
        $env = getenv();
        if (!is_array($env)) $env = $_ENV;
        $path = [];
        if ($this->nodePath !== '') $path[] = dirname($this->nodePath);
        $path[] = dirname($this->binary);
        $path[] = PHP_OS_FAMILY === 'Windows' ? (getenv('ProgramFiles') ?: 'C:\\Program Files') . '\\DiGiPL\\Agents\\bin' : '/opt/DiGiPL/Agents/bin';
        $path[] = (string)($env['PATH'] ?? '');
        $env['PATH'] = implode(PATH_SEPARATOR, array_filter($path, static fn(string $v): bool => $v !== ''));
        $env['DSH_HOME'] = $this->dshHome;
        $env['DCP_MCP_READ_ONLY'] = '1';
        $env['DCP_MCP_MEMORY_TOOLS'] = '1';
        return $env;
    }

    private function startProcess(): void
    {
        if (!is_file($this->binary)) throw new RuntimeException('The system-wide DSH executable is missing.');
        if (!is_file($this->phpBinary) && PHP_OS_FAMILY !== 'Windows') throw new RuntimeException('PHP CLI executable for the DCP read-only MCP server is unavailable.');
        if (!is_file($this->mcpServerPath)) throw new RuntimeException('DCP local MCP stdio server is missing.');
        $command = PHP_OS_FAMILY === 'Windows'
            ? 'cmd.exe /d /s /c ""' . str_replace('"', '""', $this->binary) . '" --profile acp"'
            : [$this->binary, '--profile', 'acp'];
        $descriptors = [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
        $options = PHP_OS_FAMILY === 'Windows' ? [] : ['bypass_shell'=>true];
        $this->process = proc_open($command, $descriptors, $this->pipes, $this->cwd, $this->environment(), $options);
        if (!is_resource($this->process)) throw new RuntimeException('Could not start the DeepSeek Harness ACP stdio process.');
        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
    }

    private function send(array $message): void
    {
        if (!isset($this->pipes[0]) || !is_resource($this->pipes[0])) throw new RuntimeException('DSH ACP stdin is closed.');
        $line = json_encode($message, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR) . "\n";
        $written = fwrite($this->pipes[0], $line);
        if ($written === false || $written !== strlen($line)) throw new RuntimeException('Could not write a complete JSON-RPC message to DSH ACP.');
        fflush($this->pipes[0]);
    }

    private function permissionResponse(array $message): void
    {
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $toolCall = is_array($params['toolCall'] ?? null) ? $params['toolCall'] : [];
        $kind = (string)($toolCall['kind'] ?? '');
        $options = is_array($params['options'] ?? null) ? $params['options'] : [];
        $selected = null;
        if ($kind === 'read') {
            foreach ($options as $option) {
                if (is_array($option) && ($option['kind'] ?? '') === 'allow_once' && is_string($option['optionId'] ?? null)) { $selected = $option['optionId']; break; }
            }
        }
        $outcome = $selected !== null
            ? ['outcome'=>['outcome'=>'selected','optionId'=>$selected]]
            : ['outcome'=>['outcome'=>'cancelled']];
        $this->send(['jsonrpc'=>'2.0','id'=>$message['id']??null,'result'=>$outcome]);
    }

    private function handleMessage(array $message, int|string $wantedId, float $deadline): ?array
    {
        if (($message['method'] ?? '') === 'session/update') {
            $params = is_array($message['params'] ?? null) ? $message['params'] : [];
            $update = is_array($params['update'] ?? null) ? $params['update'] : [];
            $kind = (string)($update['sessionUpdate'] ?? '');
            if ($kind === 'agent_message_chunk') {
                $content = $update['content'] ?? [];
                if (is_array($content) && ($content['type'] ?? '') === 'text') $this->text .= (string)($content['text'] ?? '');
                elseif (is_string($content)) $this->text .= $content;
                if (strlen($this->text) > 200000) throw new RuntimeException('DSH ACP response exceeded the 200 KB limit.');
            } elseif ($kind !== '') {
                $this->updates[] = ['type'=>$kind,'title'=>(string)($update['title']??''),'status'=>(string)($update['status']??'')];
                if (count($this->updates) > 200) $this->updates = array_slice($this->updates, -200);
            }
            return null;
        }
        if (($message['method'] ?? '') === 'session/request_permission') {
            $this->permissionResponse($message);
            return null;
        }
        if (isset($message['method']) && isset($message['id'])) {
            $this->send(['jsonrpc'=>'2.0','id'=>$message['id'],'error'=>['code'=>-32601,'message'=>'DCP ACP client does not expose filesystem or terminal operations.']]);
            return null;
        }
        if (($message['id'] ?? null) === $wantedId) {
            if (isset($message['error'])) {
                $error = is_array($message['error']) ? $message['error'] : [];
                throw new RuntimeException('DSH ACP error: ' . (string)($error['message'] ?? 'Unknown protocol error'));
            }
            return is_array($message['result'] ?? null) ? $message['result'] : [];
        }
        return null;
    }

    private function request(string $method, array $params, int $timeoutSeconds = 240): array
    {
        $id = ++$this->nextId;
        $this->send(['jsonrpc'=>'2.0','id'=>$id,'method'=>$method,'params'=>$params]);
        $deadline = microtime(true) + $timeoutSeconds;
        while (microtime(true) < $deadline) {
            $read = [$this->pipes[1], $this->pipes[2]];
            $write = null; $except = null;
            $selected = @stream_select($read, $write, $except, 1, 0);
            if ($selected === false) throw new RuntimeException('DSH ACP stream selection failed.');
            foreach ($read as $stream) {
                $line = fgets($stream);
                if ($line === false) continue;
                if ($stream === $this->pipes[2]) {
                    $this->stderr .= $line;
                    if (strlen($this->stderr) > 12000) $this->stderr = substr($this->stderr, -12000);
                    continue;
                }
                $message = json_decode(trim($line), true);
                if (!is_array($message)) throw new RuntimeException('DSH ACP emitted non-JSON data on stdout.');
                $result = $this->handleMessage($message, $id, $deadline);
                if ($result !== null) return $result;
            }
            $status = proc_get_status($this->process);
            if (empty($status['running'])) throw new RuntimeException('DSH ACP exited before replying. ' . trim($this->stderr));
        }
        throw new RuntimeException('DSH ACP timed out waiting for ' . $method . '. ' . trim($this->stderr));
    }

    public function invoke(string $prompt, string $sessionId = ''): array
    {
        $prompt = trim($prompt);
        if ($prompt === '' || mb_strlen($prompt) > 20000) throw new InvalidArgumentException('DSH prompt must contain 1–20,000 characters.');
        if ($sessionId !== '' && !preg_match('/^[A-Za-z0-9_-]{1,120}$/', $sessionId)) throw new InvalidArgumentException('Invalid DSH ACP session ID.');
        $this->ensureHome();
        $this->startProcess();
        try {
            $init = $this->request('initialize', [
                'protocolVersion'=>1,
                'clientInfo'=>['name'=>'DCP','version'=>(string)($this->config['version']??'1.0.1')],
                'clientCapabilities'=>[],
            ], 20);
            $authMethods = is_array($init['authMethods'] ?? null) ? $init['authMethods'] : [];
            if ($authMethods !== []) throw new RuntimeException('DSH ACP requires authentication setup in the isolated DSH_HOME before it can be used.');
            $mcpServers = [[
                'name'=>'dcp-local-read-only',
                'command'=>$this->phpBinary,
                'args'=>[$this->mcpServerPath],
                'env'=>[
                    ['name'=>'DCP_MCP_READ_ONLY','value'=>'1'],
                    ['name'=>'DCP_MCP_MEMORY_TOOLS','value'=>'1'],
                ],
            ]];
            $sessionParams = ['cwd'=>$this->cwd,'mcpServers'=>$mcpServers];
            if ($sessionId !== '') {
                $sessionParams['sessionId'] = $sessionId;
                $created = $this->request('session/resume',$sessionParams,30);
                $sessionId = (string)($created['sessionId']??$sessionId);
            } else {
                $created = $this->request('session/new',$sessionParams,30);
                $sessionId = (string)($created['sessionId']??'');
            }
            if ($sessionId === '') throw new RuntimeException('DSH ACP did not return a session ID.');
            $this->text = ''; $this->updates = [];
            $promptResult = $this->request('session/prompt',['sessionId'=>$sessionId,'prompt'=>[['type'=>'text','text'=>$prompt]]],240);
            try { $this->request('session/close',['sessionId'=>$sessionId],20); } catch (Throwable) {}
            return ['ok'=>true,'provider'=>'deepseek-harness','protocol'=>'acp-stdio-v1','session_id'=>$sessionId,'text'=>$this->text,'stop_reason'=>(string)($promptResult['stopReason']??''),'updates'=>$this->updates,'dsh_home'=>$this->dshHome,'mcp_profile'=>'dcp-local-read-only'];
        } finally {
            if (isset($this->pipes[0]) && is_resource($this->pipes[0])) fclose($this->pipes[0]);
            if (isset($this->pipes[1]) && is_resource($this->pipes[1])) fclose($this->pipes[1]);
            if (isset($this->pipes[2]) && is_resource($this->pipes[2])) fclose($this->pipes[2]);
            if (is_resource($this->process)) {
                $status = proc_get_status($this->process);
                if (!empty($status['running'])) @proc_terminate($this->process);
                @proc_close($this->process);
            }
        }
    }
}
