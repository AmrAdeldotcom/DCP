<?php
declare(strict_types=1);

require_once __DIR__ . '/../Core/Crypto.php';

final class DcpBrowserBridgeService
{
    private const PORT = 60778;
    private ?string $token = null;
    private ?array $state = null;

    public function __construct(private array $config) {}

    public function status(): array
    {
        $node = $this->nodeBinary();
        $browser = $this->browserExecutable();
        $userData = rtrim((string)($this->config['user_data'] ?? ''), '/\\');
        $managedBrowser = $userData !== '' && $this->managedChromiumInstalled($userData);
        $running = false;
        $health = [];
        try {
            $this->loadState();
            if ($this->token !== null) {
                $health = $this->request('GET', '/health');
                $running = ($health['ok'] ?? false) === true;
            }
        } catch (Throwable) {
            $running = false;
        }
        return [
            'installed' => is_file($this->serverScript()) && $node !== null,
            'node_available' => $node !== null,
            'browser_available' => $browser !== null || $managedBrowser,
            'browser' => $browser !== null ? basename($browser) : ($managedBrowser ? 'Playwright Chromium (managed)' : null),
            'running' => $running,
            'browser_started' => $running ? (bool)($health['browser_started'] ?? false) : false,
            'tabs' => $running ? (int)($health['tabs'] ?? 0) : 0,
            'bind' => '127.0.0.1:' . self::PORT,
        ];
    }

    public function call(string $method, array $params = []): array
    {
        $this->ensureStarted();
        $response = $this->request('POST', '/v1/execute', ['method' => $method, 'params' => $params]);
        if (isset($response['error'])) throw new RuntimeException((string)($response['error']['message'] ?? 'DCP Browser operation failed.'));
        $result = $response['result'] ?? null;
        if (!is_array($result)) throw new RuntimeException('DCP Browser returned an invalid response.');
        return $result;
    }

    public function stop(): array
    {
        try {
            $this->loadState();
            if ($this->token !== null) $this->request('POST', '/shutdown', []);
        } catch (Throwable) {
            // A stopped or stale process is already in the desired state.
        }
        $file = $this->stateFile();
        if (is_file($file)) @unlink($file);
        $this->token = null;
        $this->state = null;
        return ['stopped' => true];
    }

    private function ensureStarted(): void
    {
        try {
            $this->loadState();
            if ($this->token !== null) {
                $health = $this->request('GET', '/health');
                if (($health['ok'] ?? false) === true) return;
            }
        } catch (Throwable) {
            // If the saved credential is stale and the port is free, start a clean process.
        }

        if ($this->portListening()) {
            throw new RuntimeException('DCP Browser Bridge port 60778 is occupied by a process that is not authenticated as this DCP instance.');
        }
        $stateFile = $this->stateFile();
        if (is_file($stateFile)) @unlink($stateFile);
        $this->token = null;
        $this->state = null;

        $node = $this->nodeBinary();
        $browser = $this->browserExecutable();
        $script = $this->serverScript();
        $userData = rtrim((string)($this->config['user_data'] ?? ''), '/\\');
        $storage = rtrim((string)($this->config['storage'] ?? ''), '/\\');
        if ($node === null) throw new RuntimeException('Node.js 20+ is required for the optional DCP Browser Bridge.');
        if ($browser === null && !$this->managedChromiumInstalled($userData)) throw new RuntimeException('No supported Chromium browser is installed. Run the DCP Browser prerequisite installer to download the managed Playwright Chromium runtime.');
        if (!is_file($script)) throw new RuntimeException('DCP Browser Bridge package is not installed.');
        if ($userData === '' || $storage === '') throw new RuntimeException('DCP UserData paths are not configured.');

        $profile = $userData . DIRECTORY_SEPARATOR . 'browser' . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . 'agent-default';
        $runtimeDir = $storage . DIRECTORY_SEPARATOR . 'runtime';
        $logDir = $storage . DIRECTORY_SEPARATOR . 'logs';
        foreach ([$profile, $runtimeDir, $logDir] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Unable to create a protected DCP Browser directory.');
        }

        $token = bin2hex(random_bytes(32));
        $env = getenv();
        if (!is_array($env)) $env = [];
        foreach ($_ENV as $key => $value) $env[(string)$key] = (string)$value;
        $env['DCP_BROWSER_BRIDGE_MODE'] = 'http';
        $env['DCP_BROWSER_BRIDGE_PORT'] = (string)self::PORT;
        $env['DCP_BROWSER_BRIDGE_TOKEN'] = $token;
        $env['DCP_BROWSER_PARENT_PID'] = (string)getmypid();
        $env['DCP_BROWSER_PROFILE_DIR'] = $profile;
        $env['PLAYWRIGHT_BROWSERS_PATH'] = $userData . DIRECTORY_SEPARATOR . 'browser' . DIRECTORY_SEPARATOR . 'browsers';
        $env['DCP_BROWSER_EXECUTABLE_PATH'] = $browser ?? '';
        $env['DCP_BROWSER_ALLOW_PRIVATE_NETWORKS'] = 'false';

        $stdout = $logDir . DIRECTORY_SEPARATOR . 'dcp-browser-bridge.out.log';
        $stderr = $logDir . DIRECTORY_SEPARATOR . 'dcp-browser-bridge.err.log';
        $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $stdout, 'a'], 2 => ['file', $stderr, 'a']];
        $pipes = [];
        $process = proc_open([$node, $script], $descriptors, $pipes, dirname($script), $env, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Unable to start DCP Browser Bridge.');
        if (isset($pipes[0]) && is_resource($pipes[0])) fclose($pipes[0]);
        $processState = proc_get_status($process);
        $pid = (int)($processState['pid'] ?? 0);

        $crypto = new Crypto((string)$this->config['key_file']);
        $state = [
            'pid' => $pid,
            'token_enc' => $crypto->encrypt($token),
            'port' => self::PORT,
            'parent_pid' => getmypid(),
            'profile' => $profile,
            'browser' => $browser !== null ? basename($browser) : 'Playwright Chromium (managed)',
            'started_at' => date(DATE_ATOM),
        ];
        $json = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($stateFile, $json, LOCK_EX) === false) {
            @proc_terminate($process, 15);
            throw new RuntimeException('Unable to persist the protected DCP Browser runtime state.');
        }
        @chmod($stateFile, 0600);
        $this->state = $state;
        $this->token = $token;

        $deadline = microtime(true) + 4.0;
        $lastError = null;
        do {
            try {
                $health = $this->request('GET', '/health');
                if (($health['ok'] ?? false) === true) return;
            } catch (Throwable $error) {
                $lastError = $error;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        try { $this->request('POST', '/shutdown', []); } catch (Throwable) {}
        @unlink($stateFile);
        $this->token = null;
        $this->state = null;
        throw new RuntimeException('DCP Browser Bridge failed to become healthy.' . ($lastError ? ' ' . $lastError->getMessage() : ''));
    }

    private function loadState(): void
    {
        if ($this->token !== null && is_array($this->state)) return;
        $file = $this->stateFile();
        if (!is_file($file)) return;
        $state = json_decode((string)file_get_contents($file), true);
        if (!is_array($state) || empty($state['token_enc'])) throw new RuntimeException('DCP Browser runtime state is invalid.');
        $crypto = new Crypto((string)$this->config['key_file']);
        $token = $crypto->decrypt((string)$state['token_enc']);
        if (strlen($token) < 32) throw new RuntimeException('DCP Browser runtime credential is invalid.');
        $this->state = $state;
        $this->token = $token;
    }

    private function request(string $method, string $path, ?array $payload = null): array
    {
        if ($this->token === null) throw new RuntimeException('DCP Browser Bridge is not authenticated.');
        $ch = curl_init('http://127.0.0.1:' . self::PORT . $path);
        $headers = ['Authorization: Bearer ' . $this->token, 'Accept: application/json'];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 700,
            CURLOPT_TIMEOUT => 35,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_HTTPHEADER] = $headers;
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) throw new RuntimeException('DCP Browser Bridge transport failed: ' . $error);
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) throw new RuntimeException('DCP Browser Bridge returned invalid JSON.');
        if ($status < 200 || $status >= 300) throw new RuntimeException((string)($decoded['error']['message'] ?? ('DCP Browser Bridge HTTP ' . $status)));
        return $decoded;
    }

    private function portListening(): bool
    {
        $socket = @fsockopen('127.0.0.1', self::PORT, $errno, $errstr, 0.15);
        if (!is_resource($socket)) return false;
        fclose($socket);
        return true;
    }

    private function stateFile(): string
    {
        $storage = rtrim((string)($this->config['storage'] ?? ''), '/\\');
        if ($storage === '') throw new RuntimeException('DCP storage path is not configured.');
        return $storage . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'dcp-browser-bridge.json';
    }

    private function nodeBinary(): ?string
    {
        $candidates = [];
        $configured = getenv('DCP_BROWSER_NODE');
        if (is_string($configured) && $configured !== '') $candidates[] = $configured;
        $candidates = array_merge($candidates, [
            '/opt/DiGiPL/Node/current/bin/node',
            '/usr/local/bin/node',
            '/opt/homebrew/bin/node',
            rtrim((string)getenv('HOME'), '/\\') . '/.local/bin/node',
            'C:\\Program Files\\DiGiPL\\Node\\node.exe',
            'C:\\Program Files\\nodejs\\node.exe',
            '/usr/bin/node',
        ]);
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && (DIRECTORY_SEPARATOR === '\\' || is_executable($candidate))) return $candidate;
        }
        return null;
    }

    private function managedChromiumInstalled(string $userData): bool
    {
        $directory = rtrim($userData, '/\\\\') . DIRECTORY_SEPARATOR . 'browser' . DIRECTORY_SEPARATOR . 'browsers';
        if (!is_dir($directory)) return false;
        foreach (glob($directory . DIRECTORY_SEPARATOR . 'chromium-*', GLOB_ONLYDIR) ?: [] as $candidate) {
            if (is_dir($candidate)) return true;
        }
        return false;
    }

    private function browserExecutable(): ?string
    {
        $candidates = [];
        if (PHP_OS_FAMILY === 'Darwin') {
            $candidates = [
                '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
                '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
                '/Applications/Chromium.app/Contents/MacOS/Chromium',
                '/Applications/Brave Browser.app/Contents/MacOS/Brave Browser',
            ];
        } elseif (PHP_OS_FAMILY === 'Windows') {
            $candidates = [
                'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
                'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
                'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
                'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
            ];
        } else {
            $candidates = ['/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/microsoft-edge', '/usr/bin/brave-browser'];
        }
        foreach ($candidates as $candidate) if (is_file($candidate) && (PHP_OS_FAMILY === 'Windows' || is_executable($candidate))) return $candidate;
        return null;
    }

    private function serverScript(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'browser-bridge' . DIRECTORY_SEPARATOR . 'server.js';
    }
}
