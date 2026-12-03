<?php
declare(strict_types=1);

$project = dirname(__DIR__, 3);
$workspace = $project . '/workspace';
$theme = file_get_contents($project . '/public/assets/css/digipl-theme.css');
$cloudCss = file_get_contents($project . '/public/assets/css/cloud.css');
$mapJs = file_get_contents($project . '/public/assets/js/world-map.js');
$home = file_get_contents($workspace . '/app/views/public/home.php');
$repo = file_get_contents($workspace . '/app/app/Infrastructure/Persistence/DeviceRepository.php');

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$assert(is_string($theme) && str_contains($theme, '../fonts/cairo/Cairo-VariableFont_slnt,wght.ttf'),
    'DiGiPL Cairo font path resolves from the public CSS directory');
$assert(is_file($project . '/public/assets/fonts/cairo/Cairo-VariableFont_slnt,wght.ttf'),
    'Cairo variable font is present in the public asset package');
$assert(is_string($cloudCss) && str_contains($cloudCss, '--dcp-map-dot:#02334E') && str_contains($cloudCss, '--dcp-red:#C22528'),
    'light map dots use DiGiPL navy and device markers use DiGiPL red');
$assert(is_string($cloudCss) && str_contains($cloudCss, '[data-theme="dark"]{--dot:#fff;--dcp-map-dot:#fff'),
    'dark map dots switch to white');
$assert(is_string($mapJs) && str_contains($mapJs, "fetch('/api/v1/public/device-map'") && str_contains($mapJs, "m2.fillStyle = '#C22528'"),
    'world map fetches the public device-map endpoint and draws red device markers');
$assert(is_string($home) && str_contains($home, 'DCP_DEVICE_MARKERS') && str_contains($home, 'world-map.js?v=20261203-dc16'),
    'landing page initializes consented markers and cache-busts the current map script');
$assert(is_string($repo) && str_contains($repo, 'map_public=1') && str_contains($repo, 'ROUND(l.latitude,1)') && str_contains($repo, 'COUNT(*) AS count'),
    'public map repository emits only rounded, aggregated, opted-in device locations');

echo "All public asset and map privacy assertions passed.\n";
