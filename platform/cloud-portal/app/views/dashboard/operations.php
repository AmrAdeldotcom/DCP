<?php
use DCP\Core\Helpers;
$t=static fn($key)=>Helpers::t($key);$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<div class="dcp-page-heading"><div><h1><?= $safe($t('ops.title')) ?></h1><p><?= $safe($t('ops.description')) ?></p></div></div>
<div class="dcp-stats">
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('ops.month')) ?></div><div class="dcp-stat-value"><?= (int)($usage['total']??0) ?></div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('ops.reporting')) ?></div><div class="dcp-stat-value"><?= (int)($usage['devices']??0) ?></div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('ops.portal')) ?></div><div class="dcp-stat-value"><?= (int)($usage['portal_actions_today']??0) ?></div></article>
<article class="dcp-stat"><div class="dcp-stat-label"><?= $safe($t('ops.sync')) ?></div><div class="dcp-stat-value" style="font-size:16px"><?= $safe($usage['last_sync']??'Not yet') ?></div></article>
</div>
<section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $safe($t('ops.recent')) ?></h2><span class="dcp-muted">Latest 50 recorded events</span></div><div class="dcp-table-wrap"><table class="dcp-table"><thead><tr><th>Operation</th><th>Source</th><th>Status</th><th>Duration</th><th>Time</th></tr></thead><tbody>
<?php if(!$items): ?><tr><td colspan="5" class="dcp-empty"><?= $safe($t('ops.no_events')) ?></td></tr><?php else: foreach($items as $item): ?><tr><td><?= $safe($item['operation_code']) ?></td><td><?= $safe($item['source']) ?></td><td><?= (int)$item['status'] ?></td><td><?= (int)$item['duration_ms'] ?> ms</td><td><?= $safe($item['created_at']) ?></td></tr><?php endforeach;endif; ?>
</tbody></table></div></section>
<p class="dcp-muted"><?= $safe($t('ops.note')) ?></p>
