<?php
$safe=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$ar=($locale??'en')==='ar';
?>
<div class="dcp-auth-card">
<a class="dcp-brand" href="/"><img src="/assets/brand/digipl-icon.svg" alt="DiGiPL"><span class="dcp-brand-word">DCP<span>.</span></span></a>
<?php if(!empty($success)): ?>
<h1><?= $ar?'تم تأكيد بريدك الإلكتروني':'Email verified' ?></h1>
<p class="dcp-subtitle"><?= $ar?'تم تفعيل حسابك. يمكنك تسجيل الدخول الآن.':'Your email address is verified and your account is active. You can sign in now.' ?></p>
<a class="digipl-btn digipl-btn--solid-primary" href="/login"><?= $ar?'تسجيل الدخول':'Sign in' ?></a>
<?php else: ?>
<h1><?= $ar?'تحقق من بريدك الإلكتروني':'Check your email' ?></h1>
<p class="dcp-subtitle"><?= $ar?'أرسلنا رابط تحقق صالحاً لمدة 24 ساعة. إذا لم يصلك، يمكنك طلب رابط جديد.':'A one-time verification link is valid for 24 hours. If you did not receive it, request a new link below.' ?></p>
<?php if(!empty($notice)): ?><div class="dcp-error" role="status"><?= $safe($notice) ?></div><?php endif; ?>
<?php if(!empty($resent)): ?><div class="dcp-flash" role="status"><?= $ar?'إذا كان الحساب غير مفعل، فسيتم إرسال رابط جديد إلى البريد المسجل.':'If the account exists and is not verified, a fresh link has been sent.' ?></div><?php endif; ?>
<form class="dcp-form" method="post" action="/resend-verification"><input type="hidden" name="csrf" value="<?= $safe($csrf) ?>"><div class="dcp-field"><label for="verify-email"><?= $ar?'البريد الإلكتروني':'Email address' ?></label><input id="verify-email" name="email" type="email" maxlength="190" required autocomplete="email"></div><button class="digipl-btn digipl-btn--solid-primary" type="submit"><?= $ar?'إعادة إرسال رابط التحقق':'Resend verification email' ?></button></form>
<div class="dcp-auth-links"><a href="/login"><?= $ar?'العودة لتسجيل الدخول':'Back to sign in' ?></a><a href="/contact"><?= $ar?'تواصل مع الدعم':'Contact support' ?></a></div>
<?php endif; ?>
</div>