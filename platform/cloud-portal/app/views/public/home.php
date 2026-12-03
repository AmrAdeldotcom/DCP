<?php
use DCP\Core\Session;
use DCP\Core\Helpers;
$ar=$locale==='ar';
$t=static fn($key)=>Helpers::t($key);
$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$languages=['en'=>'English','ar'=>'العربية','de'=>'Deutsch','es'=>'Español','fr'=>'Français','ja'=>'日本語','nl'=>'Nederlands','pt'=>'Português','zh'=>'中文'];
$markersJson=json_encode($markers??[],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_UNESCAPED_SLASHES);
?>
<a class="digipl-skip-link" href="#main-content"><?= $ar?'تخطَّ إلى المحتوى':'Skip to content' ?></a>
<main class="dcp-world-hero" id="main-content">
  <canvas id="map" aria-hidden="true"></canvas>
  <header class="dcp-topbar">
    <a class="dcp-brand" href="/" aria-label="DCP home"><img src="/assets/brand/digipl-icon.svg" alt="DiGiPL"><span class="dcp-brand-word">DCP<span>.</span></span></a>
    <nav class="dcp-topnav" aria-label="<?= $safe($t('nav.platform')) ?>">
      <?php foreach(($nav??[]) as $item): if(in_array($item['item_key'],['login','register'],true))continue; ?><a href="<?= $safe($item['url']) ?>"><?= $safe($item['label']) ?></a><?php endforeach; ?>
    </nav>
    <div class="dcp-top-actions">
      <form method="get" action="/" class="dcp-language-form"><label class="sr-only" for="public-language"><?= $safe($t('nav.language')) ?></label><select id="public-language" name="lang" class="dcp-language-select" onchange="this.form.submit()"><?php foreach($languages as $code=>$label): ?><option value="<?= $code ?>" <?= $locale===$code?'selected':'' ?>><?= $safe($label) ?></option><?php endforeach; ?></select></form>
      <button class="digipl-btn digipl-btn--secondary digipl-btn--sm" type="button" data-digipl-theme-toggle aria-label="Toggle light and dark theme">◐</button>
      <?php if(Session::userId()): ?><a class="digipl-btn digipl-btn--solid-primary digipl-btn--sm" href="/dashboard"><?= $safe($t('nav.overview')) ?></a><?php else: ?><a class="digipl-btn digipl-btn--ghost digipl-btn--sm" href="/login"><?= $safe($t('auth.sign_in')) ?></a><a class="digipl-btn digipl-btn--solid-primary digipl-btn--sm" href="/register"><?= $safe($t('home.create')) ?></a><?php endif; ?>
    </div>
  </header>
  <div class="dcp-hero-stack">
    <canvas id="logo" role="img" aria-label="DiGiPL brand mark"></canvas>
    <div class="dcp-hero-titles titles">
      <span class="dcp-hero-kicker"><?= $safe($t('home.kicker')) ?></span>
      <h1 class="dcp-hero-title" id="status">DCP Official Platform</h1>
      <p class="dcp-hero-domain" id="domain"><?= $safe($t('home.domain')) ?></p>
      <p class="dcp-hero-copy"><?= $safe($t('home.copy')) ?></p>
      <div class="dcp-hero-ctas"><a class="digipl-btn digipl-btn--solid-primary digipl-btn--lg" href="/register"><?= $safe($t('home.create')) ?> <span aria-hidden="true">↗</span></a><a class="digipl-btn digipl-btn--secondary digipl-btn--lg" href="/developers"><?= $safe($t('home.developers')) ?></a></div>
      <div class="dcp-hero-trust"><span><i class="dcp-live-dot"></i><?= $safe($t('home.cloud')) ?></span><span>◈ <?= $safe($t('home.local')) ?></span><span>⌁ <?= $safe($t('home.permissions')) ?></span></div>
    </div>
  </div>
  <div class="dcp-map-legend"><span class="dcp-map-legend__item"><i class="dcp-map-legend__dot"></i><?= $safe($t('home.legend.world')) ?></span><span class="dcp-map-legend__item"><i class="dcp-map-legend__dot dcp-map-legend__dot--device"></i><?= $safe($t('home.legend.devices')) ?></span></div>
  <footer class="dcp-hero-footer"><p><span>© <?= date('Y') ?> DiGiPL</span><span>·</span><a href="/privacy"><?= $safe($t('home.privacy')) ?></a><a href="/terms"><?= $safe($t('home.terms')) ?></a><a href="/security"><?= $safe($t('home.security_link')) ?></a><a href="https://digipl.com/en/" rel="noopener">About DiGiPL</a><a href="https://digipl.com/en/contact/" rel="noopener">Contact</a><span>DCP · Local-first platform</span></p></footer>
</main>
<section class="dcp-section" id="features">
  <div class="dcp-section-head"><span class="dcp-section-eyebrow"><?= $safe($t('home.features')) ?></span><h2><?= $safe($t('home.features')) ?></h2><p><?= $safe($t('home.features_copy')) ?></p></div>
  <div class="dcp-feature-grid">
    <article class="dcp-feature-card"><div class="dcp-feature-icon">⌘</div><h3><?= $safe($t('home.identity')) ?></h3><p><?= $safe($t('home.identity_copy')) ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">◈</div><h3><?= $safe($t('home.security')) ?></h3><p><?= $safe($t('home.security_copy')) ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">≋</div><h3><?= $safe($t('home.operations')) ?></h3><p><?= $safe($t('home.operations_copy')) ?></p></article>
  </div>
</section>
<section class="dcp-cloud-boundary"><div class="dcp-cloud-boundary__inner"><div><span class="dcp-section-eyebrow"><?= $safe($t('home.kicker')) ?></span><h2><?= $safe($t('home.boundary')) ?></h2><p><?= $safe($t('home.boundary_copy')) ?></p></div><div class="dcp-cloud-boundary__steps"><div><b>01</b><span><?= $safe($t('home.identity')) ?></span></div><div><b>02</b><span><?= $safe($t('home.approval')) ?></span></div><div><b>03</b><span><?= $safe($t('home.execution')) ?></span></div></div></div></section>
<footer class="dcp-public-footer"><span>© <?= date('Y') ?> DiGiPL · DCP</span><span><a href="/privacy"><?= $safe($t('home.privacy')) ?></a> · <a href="/terms"><?= $safe($t('home.terms')) ?></a> · <a href="/docs"><?= $safe($t('docs.title')) ?></a></span></footer>
<script>window.DCP_DEVICE_MARKERS=<?= $markersJson?:'[]' ?>;</script><script src="/assets/js/world-map.js?v=20261203-dc17" defer></script>
