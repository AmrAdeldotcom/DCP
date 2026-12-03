<?php
declare(strict_types=1);

function dcpDesktopPlatformRoot(string $candidate): ?string
{
    $candidate = rtrim(trim($candidate), "/\\\\");
    if ($candidate === '') return null;
    $paths = [
        $candidate,
        $candidate . DIRECTORY_SEPARATOR . 'platform',
        $candidate . DIRECTORY_SEPARATOR . 'Contents' . DIRECTORY_SEPARATOR . 'Resources' . DIRECTORY_SEPARATOR . 'platform',
    ];
    foreach ($paths as $path) {
        if (is_file($path . '/config/app.php') && is_file($path . '/bin/mcp-token.php') && is_file($path . '/public/router.php')) {
            $real = realpath($path);
            return $real !== false ? $real : $path;
        }
    }
    return null;
}

function dcpDesktopFindPlatformRoot(): string
{
    $candidates = [];
    $explicit = (string)(getenv('DCP_PLATFORM_ROOT') ?: getenv('DCP_ROOT') ?: '');
    if ($explicit !== '') $candidates[] = $explicit;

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
                    $candidates[] = dirname((string)($match[1] ?: ($match[2] ?: $match[3])));
                }
            }
        }
    }

    $home = (string)(getenv('HOME') ?: getenv('USERPROFILE') ?: '');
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
    $candidates[] = dirname(__DIR__, 2);

    foreach (array_unique($candidates) as $candidate) {
        $root = dcpDesktopPlatformRoot((string)$candidate);
        if ($root !== null) return $root;
    }
    throw new RuntimeException('DCP platform not found. Open DCP Local or set DCP_PLATFORM_ROOT to the platform directory.');
}

function dcpDesktopConfig(string $platformRoot): array
{
    $config = require $platformRoot . '/config/app.php';
    if (!is_array($config) || empty($config['user_data']) || empty($config['port'])) {
        throw new RuntimeException('DCP local configuration is incomplete.');
    }
    return $config;
}
