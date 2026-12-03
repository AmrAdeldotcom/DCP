<?php
use DCP\Core\Session;
$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$ar=($locale??'en')==='ar';
?>
<header class="dcp-overview-bar"><a class="dcp-brand" href="/"><img src="/assets/brand/digipl-icon.svg" alt="DiGiPL"><span class="dcp-brand-word">DCP<span>.</span></span></a><nav><a href="/about"><?= $ar?'عن DCP':'About' ?></a><a href="/overview"><?= $ar?'عرض المنصة':'Overview' ?></a><a href="/developers"><?= $ar?'المطورون':'Developers' ?></a></nav></header>
<main class="dcp-contact-page">
<section class="dcp-contact-intro"><span class="dcp-section-eyebrow"><?= $ar?'تواصل مع فريق DCP':'Talk to the DCP team' ?></span><h1><?= $ar?'كيف نقدر نساعدك؟':'How can we help?' ?></h1><p><?= $ar?'أرسل سؤالك أو طلب الدعم أو اقتراحك. تصل الرسالة مباشرة إلى مسؤول المنصة.':'Send a question, support request or suggestion. Your message is routed directly to the platform administrator.' ?></p></section>
<?php if(!empty($sent)): ?><div class="dcp-flash dcp-contact-success" role="status"><?= $ar?'تم إرسال رسالتك بنجاح. سنراجعها ونتواصل معك.':'Your message has been sent. The platform administrator will review it.' ?></div><?php endif; ?>
<?php if(!empty($error)): ?><div class="dcp-error" role="alert"><?= $safe($error) ?></div><?php endif; ?>
<div class="dcp-contact-grid"><section class="dcp-panel"><div class="dcp-panel-head"><h2><?= $ar?'أرسل رسالة':'Send a message' ?></h2><span class="dcp-chip"><?= $ar?'تواصل رسمي':'Official contact' ?></span></div><div class="dcp-panel-body">
<form class="dcp-form" method="post" action="/contact" autocomplete="on"><input type="hidden" name="csrf" value="<?= $safe($csrf??Session::csrf()) ?>"><div class="dcp-honeypot" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
<div class="dcp-field"><label for="contact-name"><?= $ar?'الاسم':'Your name' ?></label><input id="contact-name" name="name" maxlength="120" required autocomplete="name"></div>
<div class="dcp-field"><label for="contact-email"><?= $ar?'البريد الإلكتروني':'Email address' ?></label><input id="contact-email" name="email" type="email" maxlength="190" required autocomplete="email"></div>
<div class="dcp-field"><label for="contact-subject"><?= $ar?'الموضوع':'Subject' ?></label><input id="contact-subject" name="subject" maxlength="160" required></div>
<div class="dcp-field"><label for="contact-message"><?= $ar?'الرسالة':'Message' ?></label><textarea id="contact-message" name="message" rows="7" maxlength="5000" required></textarea></div>
<button class="digipl-btn digipl-btn--solid-primary" type="submit"><?= $ar?'إرسال الرسالة':'Send message' ?> ↗</button>
<p class="dcp-muted"><?= $ar?'نستخدم بياناتك للرد على رسالتك فقط. لا تضع كلمات مرور أو مفاتيح API في النموذج.':'Your details are used only to respond to this request. Never include passwords, API keys or access tokens.' ?></p></form>
</div></section><aside class="dcp-contact-details">
<article class="dcp-feature-card"><div class="dcp-feature-icon">✉</div><h2><?= $ar?'البريد الرسمي':'Official email' ?></h2><a href="mailto:info@dcp.digipl.com">info@dcp.digipl.com</a></article>
<article class="dcp-feature-card"><div class="dcp-feature-icon">☎</div><h2><?= $ar?'الهاتف':'Phone' ?></h2><a href="tel:+201202000375">+20 120 200 0375</a></article>
<article class="dcp-feature-card"><div class="dcp-feature-icon">⌖</div><h2><?= $ar?'المكتب المسجل':'Registered office' ?></h2><p>184H Pyramids Gardens, Giza, Egypt</p></article>
<p class="dcp-muted"><?= $ar?'يتم إرسال الرسائل إلى مسؤول المنصة عبر قناة البريد الرسمية.':'Messages are delivered to the platform administrator through the official mail channel.' ?></p>
</aside></div></main>
<footer class="dcp-public-footer">© 2026 DiGiPL · <a href="/about">About</a> · <a href="/contact">Contact</a> · <a href="/privacy">Privacy</a> · <a href="/terms">Terms</a></footer>