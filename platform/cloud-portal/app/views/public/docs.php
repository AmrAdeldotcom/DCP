<?php
use DCP\Core\Helpers;
$t=static fn($key)=>Helpers::t($key);
$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$sections=[
['01',$t('docs.section.start'),$t('docs.start')],
['02',$t('docs.section.invite'),$t('docs.invite')],
['03',$t('docs.section.devices'),$t('docs.devices')],
['04',$t('docs.section.privacy'),$t('docs.privacy')],
['05',$t('docs.section.operations'),$t('docs.operations')],
['06',$t('docs.section.api'),$t('docs.api')],
['07',$t('docs.section.mobile'),$t('docs.mobile')],
['08',$t('docs.section.troubleshoot'),$t('docs.troubleshoot')]
];
?>
<div class="dcp-docs-page">
  <div class="dcp-page-heading"><div><span class="dcp-chip">DCP Help Center</span><h1><?= $safe($t('docs.title')) ?></h1><p><?= $safe($t('docs.subtitle')) ?></p></div><a class="digipl-btn digipl-btn--solid-primary" href="/assets/openapi.yaml" target="_blank" rel="noopener"><?= $safe($t('docs.openapi')) ?> ↗</a></div>
  <div class="dcp-docs-grid"><?php foreach($sections as [$number,$heading,$body]): ?><article class="dcp-panel dcp-doc-card"><span class="dcp-doc-number"><?= $number ?></span><h2><?= $safe($heading) ?></h2><p><?= $safe($body) ?></p></article><?php endforeach; ?></div>
  <div class="dcp-panel dcp-doc-help"><h2><?= $safe($t('docs.help')) ?></h2><p><?= $safe($t('docs.subtitle')) ?></p><div class="dcp-hero-ctas"><a class="digipl-btn digipl-btn--secondary" href="/developers"><?= $safe($t('docs.developer_resources')) ?></a><a class="digipl-btn digipl-btn--secondary" href="/security"><?= $safe($t('docs.security_resources')) ?></a></div></div>
</div>
