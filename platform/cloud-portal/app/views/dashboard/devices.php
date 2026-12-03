<?php
use DCP\Core\Helpers;
$t=static fn($key)=>Helpers::t($key);
$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<div class="dcp-page-heading"><div><h1><?= htmlspecialchars($t('devices.title'),ENT_QUOTES,'UTF-8') ?></h1><p><?= htmlspecialchars($t('devices.description'),ENT_QUOTES,'UTF-8') ?></p></div><span class="dcp-chip"><?= count($devices) ?> <?= htmlspecialchars($t('devices.registered'),ENT_QUOTES,'UTF-8') ?></span></div>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= htmlspecialchars($t('devices.registered'),ENT_QUOTES,'UTF-8') ?></h2><span class="dcp-muted">Recently active = meaningful device event within 90 seconds; not a live tunnel</span></div>
<div class="dcp-table-wrap"><table class="dcp-table dcp-device-table"><thead><tr><th><?= $safe($t('devices.device')) ?></th><th><?= $safe($t('devices.platform')) ?></th><th><?= $safe($t('devices.status')) ?></th><th><?= $safe($t('devices.connections')) ?></th><th><?= $safe($t('devices.map')) ?></th><th><?= $safe($t('devices.actions')) ?></th></tr></thead><tbody>
<?php if(!$devices): ?><tr><td colspan="6" class="dcp-empty"><?= $safe($t('devices.empty')) ?></td></tr><?php else: foreach($devices as $d): ?>
<tr>
<td data-label="<?= $safe($t('devices.device')) ?>"><strong><?= $safe($d['label']) ?></strong><div class="dcp-muted dcp-device-id"><?= $safe($d['id']) ?></div></td>
<td data-label="<?= $safe($t('devices.platform')) ?>"><?= $safe($d['platform']) ?></td>
<td data-label="<?= $safe($t('devices.status')) ?>"><span class="dcp-status <?= (int)$d['online']===1?'is-online':'' ?>"><?= (int)$d['online']===1?'Online':'Offline' ?></span></td>
<td data-label="<?= $safe($t('devices.connections')) ?>"><?= (int)$d['connections'] ?></td>
<td data-label="<?= $safe($t('devices.map')) ?>"><form class="dcp-inline-form" method="post" action="/dashboard/devices/<?= $safe($d['id']) ?>/map"><input type="hidden" name="csrf" value="<?= $safe($csrf) ?>"><input type="hidden" name="map_public" value="<?= (int)$d['map_public']===1?'0':'1' ?>"><button class="digipl-btn digipl-btn--<?= (int)$d['map_public']===1?'soft-accent':'secondary' ?> digipl-btn--sm" type="submit"><?= (int)$d['map_public']===1?$safe($t('devices.disable')):$safe($t('devices.enable')) ?></button></form><?php if(!empty($d['map_public'])&&!empty($d['city_label'])): ?><div class="dcp-muted"><?= $safe($d['city_label']) ?> <?= $safe($d['country_code']) ?></div><?php endif; ?></td>
<td data-label="<?= $safe($t('devices.actions')) ?>"><form method="post" action="/dashboard/devices/<?= $safe($d['id']) ?>/revoke" onsubmit="return confirm('Revoke this device?');"><input type="hidden" name="csrf" value="<?= $safe($csrf) ?>"><button class="digipl-btn digipl-btn--outline-accent digipl-btn--sm" type="submit"><?= $safe($t('devices.revoke')) ?></button></form></td>
</tr>
<?php endforeach; endif; ?></tbody></table></div></section>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $safe($t('devices.pairings')) ?></h2></div><div class="dcp-table-wrap"><table class="dcp-table"><thead><tr><th>Device A</th><th>Device B</th><th>Scopes</th><th>Created</th><th><?= $safe($t('devices.actions')) ?></th></tr></thead><tbody>
<?php if(!$connections): ?><tr><td colspan="5" class="dcp-empty"><?= $safe($t('devices.no_pairings')) ?></td></tr><?php else: foreach($connections as $c): ?><tr><td><?= $safe($c['owner_label']) ?></td><td><?= $safe($c['peer_label']) ?></td><td><?= $safe($c['scopes']) ?></td><td><?= $safe($c['created_at']) ?></td><td><form method="post" action="/dashboard/connections/<?= (int)$c['id'] ?>/revoke" onsubmit="return confirm('Revoke this pairing?');"><input type="hidden" name="csrf" value="<?= $safe($csrf) ?>"><button class="digipl-btn digipl-btn--outline-accent digipl-btn--sm" type="submit"><?= $safe($t('devices.revoke')) ?></button></form></td></tr><?php endforeach; endif; ?>
</tbody></table></div></section>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $safe($t('devices.pending')) ?></h2><span class="dcp-muted">Final approval remains on the owner device</span></div><div class="dcp-table-wrap"><table class="dcp-table"><thead><tr><th>Type</th><th>From</th><th>To</th><th>Status</th><th>Expires</th></tr></thead><tbody>
<?php if(empty($requests)): ?><tr><td colspan="5" class="dcp-empty"><?= $safe($t('devices.no_requests')) ?></td></tr><?php else: foreach($requests as $r): ?><tr><td><?= $safe($r['request_type']) ?></td><td><?= $safe($r['source_label']) ?></td><td><?= $safe($r['target_label']) ?></td><td><span class="dcp-chip">Pending on device</span></td><td><?= $safe($r['expires_at']) ?></td></tr><?php endforeach; endif; ?>
</tbody></table></div></section>
<p class="dcp-muted"><?= $safe($t('devices.privacy')) ?></p>
