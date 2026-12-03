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
      <?php foreach(($nav??[]) as $item): if(in_array($item['item_key'],['login','register'],true))continue; ?><a href="<?= $safe($item['url']) ?>"><?= $safe($item['label']) ?></a><?php endforeach; ?><a href="/about"><?= $ar?'عن DCP':'About' ?></a><a href="/overview"><?= $ar?'عرض المنصة':'Overview' ?></a><a href="/contact"><?= $ar?'تواصل':'Contact' ?></a>
    </nav>
    <details class="dcp-mobile-menu">
      <summary aria-label="<?= $ar?'فتح قائمة التنقل':'Open navigation menu' ?>"><span aria-hidden="true">☰</span></summary>
      <nav aria-label="<?= $ar?'قائمة التنقل':'Mobile navigation' ?>">
        <a href="#features"><?= $ar?'المميزات':'Features' ?></a><a href="/security"><?= $ar?'الأمان':'Security' ?></a><a href="/developers"><?= $ar?'المطورون':'Developers' ?></a><a href="/docs"><?= $ar?'التوثيق':'Docs' ?></a><a href="/about"><?= $ar?'عن DCP':'About' ?></a><a href="/overview"><?= $ar?'عرض المنصة':'Overview' ?></a><a href="/contact"><?= $ar?'تواصل':'Contact' ?></a>
      </nav>
    </details>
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
  <footer class="dcp-hero-footer"><p><span>© <?= date('Y') ?> DiGiPL</span><span>·</span><a href="/privacy"><?= $safe($t('home.privacy')) ?></a><a href="/terms"><?= $safe($t('home.terms')) ?></a><a href="/security"><?= $safe($t('home.security_link')) ?></a><a href="/about"><?= $ar?'عن المنصة':'About DCP' ?></a><a href="/overview"><?= $ar?'عرض المنصة':'Overview' ?></a><a href="/contact"><?= $ar?'اتصل بنا':'Contact' ?></a><span>DCP · Local-first platform</span></p></footer>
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
<section class="dcp-section dcp-home-architecture" id="architecture">
  <div class="dcp-section-head"><span class="dcp-section-eyebrow"><?= $ar?'المعمارية':'Architecture' ?></span><h2><?= $ar?'السحابة تنسّق، والجهاز ينفّذ':'Cloud coordinates. Your device executes.' ?></h2><p><?= $ar?'تصميم واضح يفصل بين تنسيق الاتصال وبين التنفيذ المحلي، مع إبقاء الموافقة النهائية على الجهاز المستهدف.':'A clear separation between connection coordination and local execution, with final authorization staying on the target device.' ?></p></div>
  <figure class="dcp-architecture-figure"><img src="/assets/images/dcp-architecture.svg" alt="<?= $ar?'معمارية DCP: السحابة تنسق الهوية والحضور والاقتران بينما تنفذ الأجهزة محلياً':'DCP architecture: Cloud coordinates identity, presence and pairing while devices execute locally' ?>" loading="lazy"><figcaption><?= $ar?'هوية الجهاز · الحضور · الاقتران · الصلاحيات المحلية':'Device identity · presence · pairing · local permissions' ?></figcaption></figure>
</section>
<section class="dcp-section dcp-home-capabilities">
  <div class="dcp-section-head"><span class="dcp-section-eyebrow"><?= $ar?'إمكانات المنصة':'Platform capabilities' ?></span><h2><?= $ar?'طبقات متكاملة لإدارة اتصال أجهزتك':'A connected set of device-management capabilities' ?></h2></div>
  <div class="dcp-feature-grid dcp-feature-grid--six">
    <article class="dcp-feature-card"><div class="dcp-feature-icon">⌁</div><h3><?= $ar?'هوية ثابتة':'Stable identity' ?></h3><p><?= $ar?'ينشئ التطبيق UUID ثابتاً للجهاز ويحفظ سرّه محلياً بشكل مشفر؛ السحابة تحتفظ ببصمة السر فقط.':'The app creates a stable device UUID and stores its secret locally in encrypted form; Cloud retains only a keyed hash.' ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">⌗</div><h3><?= $ar?'دعوات مؤقتة':'Short-lived invitations' ?></h3><p><?= $ar?'التطبيق ينشئ PIN محلياً يتغير كل 30 ثانية؛ والسحابة تصدر رمز دعوة منفصلاً صالحاً لمدة 24 ساعة، وكلاهما مرتبط بهوية الجهاز الثابتة.':'The app generates a local PIN that rotates every 30 seconds; Cloud issues a separate 24-hour invitation code. Both are bound to the stable device identity.' ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">◉</div><h3><?= $ar?'حضور الأجهزة':'Device presence' ?></h3><p><?= $ar?'إشارات حضور موثقة مع نافذة صلاحية واضحة، دون ادعاء وجود نفق حي.':'Authenticated presence signals with explicit expiry, without claiming a live tunnel.' ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">⌘</div><h3><?= $ar?'تنفيذ محلي':'Local execution' ?></h3><p><?= $ar?'الملفات والعمليات والطرفية تعمل على الجهاز المحلي وفق صلاحياته.':'Files, processes and terminal actions run on the local device under its permissions.' ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">◈</div><h3><?= $ar?'صلاحيات دقيقة':'Granular scopes' ?></h3><p><?= $ar?'اطلب أقل صلاحيات لازمة، وراجعها أو ألغها في أي وقت.':'Request only the scopes required, and review or revoke them at any time.' ?></p></article>
    <article class="dcp-feature-card"><div class="dcp-feature-icon">▤</div><h3><?= $ar?'سجل العمليات':'Operations history' ?></h3><p><?= $ar?'تجميع أحداث الاستخدام والأجهزة مع فصل العدادات المحلية عن السحابية.':'Aggregate device and usage events while keeping local and Cloud counters distinct.' ?></p></article>
  </div>
</section>
<section class="dcp-home-integrations">
  <div><span class="dcp-section-eyebrow"><?= $ar?'تكاملات المطورين':'Developer ecosystem' ?></span><h2><?= $ar?'مصمم لبيئات الذكاء الاصطناعي':'Designed for AI-native workflows' ?></h2><p><?= $ar?'يحتوي DCP Core على خادم MCP محلي. تم تنفيذ OAuth 2.1 وRemote MCP للقراءة في فرع DC17 الخاص؛ ويظل التفعيل الإنتاجي مشروطاً بالنشر واختبار اتصال الأجهزة الفعلي.':'DCP Core includes a local MCP server. OAuth 2.1 and the read-only Remote MCP implementation are complete in the private DC17 development worktree; production activation remains gated on deployment and live device-connection acceptance.' ?></p><div class="dcp-about-hero__actions"><a class="digipl-btn digipl-btn--solid-primary" href="/developers"><?= $ar?'موارد المطورين':'Developer resources' ?></a><a class="digipl-btn digipl-btn--secondary" href="/docs"><?= $ar?'دليل المنصة':'Platform documentation' ?></a></div></div>
  <div class="dcp-integration-list"><article><b>01</b><div><strong>DCP Core · Local MCP</strong><span><?= $ar?'خادم الأدوات المحلي والصلاحيات على الجهاز':'Local tool server and device-side permissions' ?></span></div></article><article><b>02</b><div><strong>Remote MCP · OAuth 2.1</strong><span><?= $ar?'تم تنفيذ التكامل في فرع DC17؛ تفعيل الإنتاج ينتظر النشر والاختبار الفعلي':'Implemented in private DC17; production activation awaits deployment and live acceptance' ?></span></div></article><article><b>03</b><div><strong>AI platforms</strong><span><?= $ar?'تجهيز تكاملات موثقة بعد اجتياز الاختبارات':'Documented integrations after acceptance tests' ?></span></div></article></div>
</section>
<section class="dcp-section dcp-home-faq">
  <div class="dcp-section-head"><span class="dcp-section-eyebrow"><?= $ar?'أسئلة شائعة':'Common questions' ?></span><h2><?= $ar?'ما الذي يفعله DCP وما الذي لا يفعله؟':'What DCP does — and what it does not' ?></h2></div>
  <div class="dcp-faq-list">
    <details><summary><?= $ar?'هل تنفذ السحابة الأوامر على جهازي؟':'Does Cloud execute commands on my device?' ?></summary><p><?= $ar?'لا. السحابة تنسق الهوية والحضور والاقتران؛ التنفيذ والتحقق من الصلاحيات يظلان محليين.':'No. Cloud coordinates identity, presence and pairing; execution and permission checks remain local.' ?></p></details>
    <details><summary><?= $ar?'هل ظهور الجهاز Online يعني وجود نفق حي؟':'Does Online status mean a live tunnel exists?' ?></summary><p><?= $ar?'لا. Online يعني وصول نبضة حضور موثقة ضمن نافذة 90 ثانية، ولا يثبت اتصالاً مباشراً بين جهازين.':'No. Online means an authenticated presence heartbeat was received within the 90-second window; it does not prove a peer-to-peer tunnel.' ?></p></details>
    <details><summary><?= $ar?'هل Remote MCP متاح الآن؟':'Is hosted Remote MCP available now?' ?></summary><p><?= $ar?'ليس بعد. التنفيذ البرمجي جاهز في فرع DC17 الخاص، لكن المسار الإنتاجي ينتظر النشر واختبار اتصال الأجهزة الفعلي.':'Not live yet. The OAuth 2.1 and read-only MCP implementation is complete in the private DC17 worktree; production activation still requires deployment and live device acceptance.' ?></p></details>
  </div>
</section>
<footer class="dcp-public-footer"><span>© <?= date('Y') ?> DiGiPL · DCP</span><span><a href="/privacy"><?= $safe($t('home.privacy')) ?></a> · <a href="/terms"><?= $safe($t('home.terms')) ?></a> · <a href="/docs"><?= $safe($t('docs.title')) ?></a></span></footer>
<script>window.DCP_DEVICE_MARKERS=<?= $markersJson?:'[]' ?>;</script><script src="/assets/js/world-map.js?v=20261203-dc17" defer></script>
