<?php
use DCP\Core\Helpers;
$t=static fn($key)=>Helpers::t($key);$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$online=count(array_filter($devices,fn($d)=>(int)$d['online']===1));$syncNote=!empty($usage['last_sync'])?$t('dash.last_sync').': '.gmdate('Y-m-d H:i',strtotime((string)$usage['last_sync'])).' UTC':$t('dash.sync_pending');
?>
<div class="dcp-page-heading"><div><h1><?= $safe($t('dash.title')) ?></h1><p><?= $safe($user['display_name']??'') ?></p></div><a class="digipl-btn digipl-btn--solid-primary" href="/dashboard/devices"><?= $safe($t('nav.devices')) ?></a></div>
<div class="dcp-stats">
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('dash.registered')) ?></div><div class="dcp-stat-value"><?= count($devices) ?></div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('dash.online')) ?></div><div class="dcp-stat-value"><?= $online ?></div><div class="dcp-stat-note">Presence window: 90 seconds</div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('dash.connections')) ?></div><div class="dcp-stat-value"><?= count($connections) ?></div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('dash.operations')) ?></div><div class="dcp-stat-value"><?= (int)($usage['total']??0) ?></div><div class="dcp-stat-note"><?= (int)($usage['devices']??0) ?> <?= $safe($t('dash.reporting')) ?> · <?= $safe($syncNote) ?></div></article>
</div>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $safe($t('dash.your')) ?></h2><a href="/dashboard/devices" class="digipl-btn digipl-btn--ghost digipl-btn--sm"><?= $safe($t('nav.view')) ?></a></div><div class="dcp-table-wrap"><table class="dcp-table"><thead><tr><th><?= $safe($t('devices.device')) ?></th><th><?= $safe($t('devices.platform')) ?></th><th><?= $safe($t('devices.status')) ?></th><th><?= $safe($t('devices.connections')) ?></th><th>Last seen</th></tr></thead><tbody>
<?php if(!$devices): ?><tr><td colspan="5" class="dcp-empty"><?= $safe($t('dash.no_devices')) ?></td></tr><?php else: foreach(array_slice($devices,0,8) as $d): ?><tr><td><strong><?= $safe($d['label']) ?></strong><div class="dcp-muted"><?= $safe(substr($d['id'],0,8)) ?>…</div></td><td><?= $safe($d['platform']) ?></td><td><span class="dcp-status <?= (int)$d['online']===1?'is-online':'' ?>"><?= (int)$d['online']===1?'Online':'Offline' ?></span></td><td><?= (int)$d['connections'] ?></td><td><?= $safe($d['last_seen_at']??'—') ?></td></tr><?php endforeach;endif; ?>
</tbody></table></div></section>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $safe($t('dash.security')) ?></h2><span class="dcp-chip">Local-first</span></div><div class="dcp-panel-body"><p style="margin:0;color:var(--digipl-text-soft)"><?= $safe($t('dash.security_desc')) ?></p></div></section>
