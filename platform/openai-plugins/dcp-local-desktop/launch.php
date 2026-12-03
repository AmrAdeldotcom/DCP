<?php
declare(strict_types=1);

/** Locate DCP and start its existing MCP host in a forced read-only profile. */
function dcpPlatformRoot(string $candidate): ?string
{
    $candidate = rtrim(trim($candidate), "/\\\\");
    if ($candidate === '') return null;
    $paths = [
        $candidate,
        $candidate . DIRECTORY_SEPARATOR . 'platform',
        $candidate . DIRECTORY_SEPARATOR . 'Contents' . DIRECTORY_SEPARATOR . 'Resources' . DIRECTORY_SEPARATOR . 'platform',
    ];
    foreach ($paths as $path) {
        $server = $path . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'mcp-host' . DIRECTORY_SEPARATOR . 'server.php';
        $config = $path . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        if (is_file($server) && is_file($config)) {
            $real = realpath($path);
            return $real !== false ? $real : $path;
        }
    }
    return null;
}

$home = (string)(getenv('HOME') ?: getenv('USERPROFILE') ?: '');
$candidates = [];
$explicit = (string)(getenv('DCP_PLATFORM_ROOT') ?: getenv('DCP_ROOT') ?: '');
if ($explicit !== '') $candidates[] = $explicit;

// Derive the platform root from the running local PHP service when possible.
if (PHP_OS_FAMILY !== 'Windows' && function_exists('proc_open')) {
    $pipes = [];
    $process = @proc_open(['ps', '-axo', 'command'], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (is_resource($process)) {
        fclose($pipes[0]);
        $listing = stream_get_contents($pipes[1]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        foreach (preg_split('/\r?\n/', $listing) ?: [] as $line) {
            if (!str_contains($line, '/platform/public/router.php')) continue;
            if (preg_match('/\s-t\s+(?:"([^"]+)"|\'([^\']+)\'|(\S+))/', $line, $match) === 1) {
                $publicRoot = (string)($match[1] ?: ($match[2] ?: $match[3]));
                $candidates[] = dirname($publicRoot);
            }
        }
    }
}

if (PHP_OS_FAMILY === 'Darwin') {
    $candidates = array_merge($candidates, [
        '/Applications/DCP.app/Contents/Resources/platform',
        $home . '/Applications/DCP.app/Contents/Resources/platform',
        $home . '/Library/Application Support/DCP/platform',
    ]);
} elseif (PHP_OS_FAMILY === 'Windows') {
    $candidates = array_merge($candidates, [
        (string)(getenv('PROGRAMFILES') ?: 'C:\\Program Files') . '\\DCP\\platform',
        (string)(getenv('LOCALAPPDATA') ?: '') . '\\Programs\\DCP\\platform',
        $home . '\\Applications\\DCP\\platform',
    ]);
} else {
    $candidates = array_merge($candidates, [
        '/opt/dcp/platform',
        $home . '/.local/share/DCP/platform',
        $home . '/Applications/DCP/platform',
    ]);
}

// Also support running this package from inside the DCP source tree.
$candidates[] = dirname(__DIR__, 2);

$platformRoot = null;
foreach (array_unique($candidates) as $candidate) {
    $platformRoot = dcpPlatformRoot((string)$candidate);
    if ($platformRoot !== null) break;
}

if ($platformRoot === null) {
    fwrite(STDERR, "DCP Local MCP could not locate the installed platform. Set DCP_PLATFORM_ROOT to the platform directory and retry.\n");
    exit(78);
}

$server = $platformRoot . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'mcp-host' . DIRECTORY_SEPARATOR . 'server.php';
if (!is_file($server)) {
    fwrite(STDERR, "DCP Local MCP host is missing from the selected installation.\n");
    exit(78);
}

// This package is intentionally read-only. Never allow env settings to promote it.
putenv('DCP_MCP_READ_ONLY=1');
$_SERVER['DCP_MCP_READ_ONLY'] = '1';
chdir($platformRoot);
require $server;
