<?php
use DCP\Core\Helpers;
$t=static fn($key)=>Helpers::t($key);$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$locale=Helpers::locale();$languages=['en'=>'English','ar'=>'العربية','de'=>'Deutsch','es'=>'Español','fr'=>'Français','ja'=>'日本語','nl'=>'Nederlands','pt'=>'Português','zh'=>'中文'];
?>
<main class="dcp-auth-shell"><section class="dcp-auth-card">
<div class="dcp-auth-tools"><form method="get" action="/register"><label class="sr-only" for="auth-language">Language</label><select id="auth-language" name="lang" class="dcp-language-select" onchange="this.form.submit()"><?php foreach($languages as $code=>$label): ?><option value="<?= $code ?>" <?= $locale===$code?'selected':'' ?>><?= $safe($label) ?></option><?php endforeach; ?></select></form><button class="digipl-btn digipl-btn--secondary digipl-btn--sm" type="button" data-digipl-theme-toggle aria-label="Toggle theme">◐</button></div>
<a class="dcp-brand" href="/"><img src="/assets/brand/digipl-icon.svg" alt="DiGiPL"><span class="dcp-brand-word">DCP<span>.</span></span></a>
<h1><?= $safe($t('auth.register_title')) ?></h1><p class="dcp-subtitle"><?= $safe($t('auth.register_subtitle')) ?></p>
<?php if(!empty($error)): ?><div class="dcp-error" role="alert"><?= $safe($error) ?></div><?php endif; ?>
<form class="dcp-form" method="post" action="/register"><input type="hidden" name="csrf" value="<?= $safe($csrf) ?>">
<div class="dcp-field"><label for="display_name"><?= $safe($t('auth.name')) ?></label><input id="display_name" name="display_name" autocomplete="name" required minlength="2" maxlength="120"></div>
<div class="dcp-field"><label for="email"><?= $safe($t('auth.email')) ?></label><input id="email" name="email" type="email" autocomplete="email" required maxlength="190"></div>
<div class="dcp-field"><label for="password"><?= $safe($t('auth.password')) ?></label><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12"><small class="dcp-muted"><?= $safe($t('auth.password_hint')) ?></small></div>
<button class="digipl-btn digipl-btn--solid-primary digipl-btn--block" type="submit"><?= $safe($t('auth.create_account')) ?></button></form>
<div class="dcp-auth-links"><a href="/login"><?= $safe($t('auth.have_account')) ?></a><a href="/"><?= $safe($t('auth.back_site')) ?></a></div>
</section></main>
