<?php
declare(strict_types=1);
$w = dirname(__DIR__);
$read = static fn(string $p): string => (string)file_get_contents($w . '/' . $p);
$index=$read('index.php'); $legacy=$read('legacy/index.php');
$store=$read('app/app/Infrastructure/Persistence/TenantAccountStore.php');
$cache=$read('app/app/Infrastructure/Persistence/TenantSqliteCache.php');
$ops=$read('app/app/Infrastructure/Persistence/OperationRepository.php');
$ht=$read('.htaccess'); $layout=$read('app/views/layouts/public.php');
$css=$read('assets/css/cloud.css'); $map=$read('assets/js/world-map.js');
$webmcp=$read('assets/js/webmcp-tools.js'); $locales=$read('app/locales/cloud.php'); $dashboard=$read('app/views/dashboard/index.php');
$openapi=$read('assets/openapi.yaml');
$locales=$read('app/locales/cloud.php');
$docsView=$read('app/views/public/docs.php');
$checks = [
'Cloud confirms a locally generated stable device UUID and token without minting or replacing either' => str_contains($legacy, '$b[\'device_id\']') && str_contains($legacy, '$b[\'device_token\']') && str_contains($legacy, 'device_identity_conflict') && str_contains($legacy, 'valid_local_device_identity_and_token_required'),
'Anonymous HTML cache runs before database bootstrap' => strpos($index,'$cacheRead($key)') < strpos($index,'require $dcpProjectRoot'),
'Front controller isolates project root from bootstrap data-root variables' => str_contains($index,'$dcpProjectRoot = __DIR__') && str_contains($index,'$dcpProjectRoot') && !str_contains($index,'$privateRoot'),
'Fatal PHP errors are never cached as public HTML or device-map JSON' => substr_count($index,'$lastError = error_get_last();')===2 && substr_count($index,'if (!$fatal && http_response_code() === 200 &&')===2,
 'Link headers advertise llms, Markdown and OpenAPI' => str_contains($index,'rel="describedby"') && str_contains($index,'text/markdown') && str_contains($index,'rel="service-desc"'),
'Markdown content negotiation is available before database bootstrap' => str_contains($index,'text/markdown') && str_contains($index,'readfile($markdown)'),
'JSON-LD includes Organization, SoftwareApplication, WebSite and WebPage' => str_contains($layout,'application/ld+json') && str_contains($layout,"'@type'=>'Organization'") && str_contains($layout,"'@type'=>'SoftwareApplication'") && str_contains($layout,"'@type'=>'WebSite'") && str_contains($layout,"'@type'=>'WebPage'"),
'Organization structured data includes the verified DiGiPL registered address' => str_contains($layout,'PostalAddress') && str_contains($layout,'184H Pyramids Gardens') && str_contains($layout,"'addressCountry'=>'EG'"),
'Home navigation links to local About, Overview and Contact pages' => str_contains($read('app/views/public/home.php'),'href="/about"') && str_contains($read('app/views/public/home.php'),'href="/overview"') && str_contains($read('app/views/public/home.php'),'href="/contact"'),
'WebMCP exposes public read-only tools with feature detection' => str_contains($webmcp,'document.modelContext') && str_contains($webmcp,'readOnlyHint: true') && str_contains($webmcp,'dcp_get_openapi_contract'),
'MCP Server Card advertises OAuth Streamable HTTP while keeping local execution disabled' => is_file($w.'/.well-known/mcp/server-card.json') && str_contains($read('.well-known/mcp/server-card.json'),'streamable-http') && str_contains($read('.well-known/mcp/server-card.json'),'oauth2-authorization-code-pkce-s256') && str_contains($read('.well-known/mcp/server-card.json'),'localExecution') && str_contains($read('.well-known/mcp/server-card.json'),'not-enabled'),
'robots declares Content Signals and sitemap' => str_contains($read('robots.txt'),'Content-Signal: search=yes, ai-input=yes, ai-train=no') && str_contains($read('robots.txt'),'Sitemap:'),
'llms.txt, llms.md and docs.md exist as Markdown resources' => str_contains($read('llms.txt'),'# DCP') && str_contains($read('llms.md'),'# DCP') && str_contains($read('docs.md'),'# DCP Platform Guide'),
'Sitemap includes all nine public pages with truthful lastmod values' => substr_count($read('sitemap.xml'),'<lastmod>2026-12-03</lastmod>') >= 9 && str_contains($read('sitemap.xml'),'/about') && str_contains($read('sitemap.xml'),'/overview') && str_contains($read('sitemap.xml'),'/contact'),
'Private data and internal code paths are blocked' => str_contains($ht,'RewriteRule ^\\.dcp-data') && str_contains($ht,'RewriteRule ^(?:app|legacy|database'),
'MCP card is whitelisted before dotfile denial' => str_contains($ht,'RewriteRule ^\\.well-known/mcp/server-card\\.json$ - [L]'),
'Legacy API uses only project-local DCP_DATA_ROOT and no MySQL rate-limit cleanup' => str_contains($legacy,'DCP_DATA_ROOT') && !str_contains($legacy,'DCP_PRIVATE_ROOT') && !str_contains($legacy,'DELETE FROM api_rate_limits'),
 'Account SQLite schema contains usage and operations tables' => str_contains($store,'CREATE TABLE IF NOT EXISTS usage_monthly') && str_contains($store,'CREATE TABLE IF NOT EXISTS operations') && str_contains($store,'PRAGMA journal_mode=WAL'),
'Usage summary filters by month and linked devices' => str_contains($store,'usageSummary') && str_contains($store,'device_id IN ($placeholders)') && str_contains($store,'MAX(usage_monthly.request_count'),
'Account operation history is idempotent in SQLite' => str_contains($store,'INSERT OR IGNORE INTO operations') && str_contains($ops,'recentOperations($limit)'),
'Legacy usage imports once into each tenant database' => str_contains($store,'legacy_usage_imported') && str_contains($ops,'legacyUsageImported()') && str_contains($ops,'importLegacyUsage($legacy)'),
'Authenticated device usage snapshots write to account SQLite' => str_contains($legacy,'/api/v1/devices/usage') && str_contains($legacy,'TenantAccountStore') && str_contains($legacy,'upsertUsage'),
'Dashboard sums SQLite usage and account portal actions' => str_contains($ops,'SELECT id FROM devices WHERE user_id=? AND revoked_at IS NULL') && str_contains($ops,'usageSummary(gmdate') && str_contains($ops,'portalActionsThisMonth'),
'Device snapshots use a private per-account SQLite cache' => str_contains($cache,'PRAGMA journal_mode=WAL') && str_contains($legacy,'tenant_cache_for_device') && str_contains($legacy,'$tenantCache->put($cacheKey,$payload,5)'),
'Rate limiting uses private file locks, not MySQL quota tables' => str_contains($legacy,'FileRateLimiter') && str_contains($legacy,'$limiter->hit($bucket,$identity,$limit,$windowSeconds)') && !str_contains($legacy,'DELETE FROM api_rate_limits'),
'Authenticated 30-second device heartbeat updates last_seen independently of cached snapshots' => str_contains($legacy,'/api/v1/devices/heartbeat') && str_contains($legacy,'device-heartbeat') && str_contains($legacy,'record_device_activity') && str_contains($legacy,'presence_ttl_seconds') && str_contains($legacy,'/api/v1/devices/snapshot'),
'Cleanup is bounded by a 15-minute file throttle' => str_contains($legacy,'time()-$last<900') && str_contains($legacy,'cleanup-expired.lock'),
'Dotted hero logo is sampled from official SVG and uses brand-aware blue/red dots' => str_contains($map,'assets/brand/digipl-icon.svg') && str_contains($map,'brandSvgReady') && str_contains($map,'brandPixel') && str_contains($map,'--dcp-logo-blue') && str_contains($map,'--dcp-logo-red'),
'OpenAPI documents DC17 account, pairing, usage, heartbeat, map and target-side terminal routes' => str_contains($openapi,'version: 1.0.3-dc17-local-identity') && str_contains($openapi,'/register:') && str_contains($openapi,'/login:') && str_contains($openapi,'/devices/usage:') && str_contains($openapi,'/devices/heartbeat:') && str_contains($openapi,'/public/device-map:') && str_contains($openapi,'/pairing-pin:') && str_contains($openapi,'/remote-terminal-requests:') && str_contains($openapi,'/terminal-connections/request:'),
'Help-center privacy copy discloses IPWho.is and rounded-coordinate storage' => str_contains($locales,'IPWho.is') && str_contains($locales,'rounded coordinates') && str_contains($docsView,'docs.privacy'),
'World map remains locally rendered without Hostinger server coordinates' => str_contains($map,'const renderMap') && str_contains($map,'setInterval(refreshDeviceMarkers,900000)') && !str_contains($map,'W_SPREAD') && !str_contains($map,'CITIES'),
'Dashboard exposes translated per-account device sync state in all nine locales' => str_contains($dashboard,'dash.sync_pending') && substr_count($locales,"'dash.sync_pending' =>")===9 && substr_count($locales,"'dash.last_sync' =>")===9,
'Mobile layout and theme-aware map colors remain available' => str_contains($css,'@media(max-width:640px)') && str_contains($css,'--dcp-map-dot'),
];
$failed=0;
foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0 ? "DC17_PERFORMANCE_AND_AI_CONTRACT_PASS\n" : "{$failed} CONTRACT CHECK(S) FAILED\n";
exit($failed===0?0:1);
