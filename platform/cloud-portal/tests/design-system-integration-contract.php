<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$publicLayout = file_get_contents($root . '/app/views/layouts/public.php');
$mainLayout = file_get_contents($root . '/app/views/layouts/main.php');
$quickbar = file_get_contents($root . '/assets/js/quickbar.js');
$localeSource = file_get_contents($root . '/app/locales/cloud.php');
$publicController = file_get_contents($root . '/app/app/Http/Controllers/PublicController.php');
$publicViews = implode("\n", array_map('file_get_contents', glob($root . '/app/views/public/*.php') ?: []));
$checks = [
    'Public layout loads DiGiPL rules, quality layer and Quickbar CSS' =>
        str_contains($publicLayout, 'digipl-rules.css') && str_contains($publicLayout, 'digipl-quality.css') && str_contains($publicLayout, 'quickbar.css'),
    'Authenticated layout loads DiGiPL rules, quality layer and Quickbar CSS' =>
        str_contains($mainLayout, 'digipl-rules.css') && str_contains($mainLayout, 'digipl-quality.css') && str_contains($mainLayout, 'quickbar.css'),
    'Public layout loads Network FX before DCP Quickbar' =>
        strpos($publicLayout, 'network-fx.js') !== false && strpos($publicLayout, 'quickbar.js') > strpos($publicLayout, 'network-fx.js'),
    'Authenticated layout loads Network FX before DCP Quickbar' =>
        strpos($mainLayout, 'network-fx.js') !== false && strpos($mainLayout, 'quickbar.js') > strpos($mainLayout, 'network-fx.js'),
    'DCP Quickbar uses platform routes, not Design System demo routes' =>
        str_contains($quickbar, 'DCP Home') && str_contains($quickbar, '"/dashboard/devices"') && str_contains($quickbar, '"/dashboard/operations"') && !str_contains($quickbar, 'pages/demos/index.html'),
    'DCP Quickbar supports all nine portal languages and server-side lang query' =>
        str_contains($quickbar, '["en","ar","de","es","fr","ja","nl","pt","zh"]') && str_contains($quickbar, 'searchParams.set("lang",code)'),
    'Public site identifies DCP as Device Connectivity Platform' =>
        str_contains($publicLayout, 'DCP — Device Connectivity Platform') &&
        str_contains($publicController, 'DCP — Device Connectivity Platform') &&
        str_contains($localeSource, 'DCP · DEVICE CONNECTIVITY PLATFORM') &&
        !str_contains($localeSource, 'DCP · DESKTOP CONNECTOR PLATFORM') &&
        !str_contains($publicController, 'Desktop Connector Platform') &&
        !str_contains($publicViews, 'Desktop Connector Platform'),
];
$failed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ' ' . $label . PHP_EOL;
    if (!$ok) $failed++;
}
if ($failed > 0) exit(1);
echo 'DCP_DESIGN_SYSTEM_INTEGRATION_PASS' . PHP_EOL;
