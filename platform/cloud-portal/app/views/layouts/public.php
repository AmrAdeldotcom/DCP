<?php
use DCP\Core\Session;
$locale=$locale??'en';$dir=$locale==='ar'?'rtl':'ltr';
$description=$description??'DCP securely connects your devices while execution and final authorization stay on the target device.';
$title=$title??'DCP — Device Connectivity Platform';
$canonical='https://dcp.digipl.com'.(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/');
$schema=['@context'=>'https://schema.org','@graph'=>[
 ['@type'=>'Organization','@id'=>'https://dcp.digipl.com/#organization','name'=>'DiGiPL','url'=>'https://digipl.com/','logo'=>'https://dcp.digipl.com/favicon.svg','email'=>'info@dcp.digipl.com','telephone'=>'+201202000375','address'=>['@type'=>'PostalAddress','streetAddress'=>'184H Pyramids Gardens','addressLocality'=>'Giza','addressCountry'=>'EG']],
 ['@type'=>'SoftwareApplication','@id'=>'https://dcp.digipl.com/#software','name'=>'DCP — Device Connectivity Platform','applicationCategory'=>'DeveloperApplication','operatingSystem'=>'macOS, Windows, Linux','url'=>'https://dcp.digipl.com/','description'=>'A local-first device connectivity platform. Cloud coordinates identity and signaling; execution and final authorization remain on the target device.','sameAs'=>['https://github.com/AmrAdeldotcom/DCP'],'publisher'=>['@id'=>'https://dcp.digipl.com/#organization']],
 ['@type'=>'WebSite','@id'=>'https://dcp.digipl.com/#website','url'=>'https://dcp.digipl.com/','name'=>'DCP Official Platform','publisher'=>['@id'=>'https://dcp.digipl.com/#organization'],'inLanguage'=>['en','ar','de','es','fr','ja','nl','pt','zh']],
 ['@type'=>'WebPage','@id'=>$canonical.'#webpage','url'=>$canonical,'name'=>$title,'description'=>$description,'isPartOf'=>['@id'=>'https://dcp.digipl.com/#website'],'about'=>['@id'=>'https://dcp.digipl.com/#software'],'inLanguage'=>$locale]
]];
?>
<!doctype html><html lang="<?= $locale ?>" dir="<?= $dir ?>" data-theme="light"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="description" content="<?= htmlspecialchars($description,ENT_QUOTES,'UTF-8') ?>"><meta name="robots" content="index,follow"><meta name="theme-color" content="#02334E"><link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="canonical" href="<?= htmlspecialchars($canonical,ENT_QUOTES,'UTF-8') ?>"><meta property="og:type" content="website"><meta property="og:title" content="<?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?>"><meta property="og:description" content="<?= htmlspecialchars($description,ENT_QUOTES,'UTF-8') ?>"><meta property="og:url" content="<?= htmlspecialchars($canonical,ENT_QUOTES,'UTF-8') ?>"><meta property="og:image" content="https://dcp.digipl.com/assets/images/dcp-architecture.svg"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="https://dcp.digipl.com/assets/images/dcp-architecture.svg">
<title><?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?></title><script type="application/ld+json"><?= json_encode($schema,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script>
<script>(function(){try{var t=localStorage.getItem('digipl-theme');if(!t)t='light';document.documentElement.setAttribute('data-theme',t)}catch(e){}})();</script>
<link rel="stylesheet" href="/assets/css/digipl-theme.css?v=20261203-dc17"><link rel="stylesheet" href="/assets/css/digipl-components.css?v=20261203-dc17"><link rel="stylesheet" href="/assets/css/digipl-rules.css?v=20261203-dc17-ds"><link rel="stylesheet" href="/assets/css/digipl-logo.css?v=20261203-dc17"><link rel="stylesheet" href="/assets/css/cloud.css?v=20261203-dc17-public3"><link rel="stylesheet" href="/assets/css/digipl-quality.css?v=20261203-dc17-ds"><link rel="stylesheet" href="/assets/css/quickbar.css?v=20261203-dc17-ds">
</head><body>
<?= $content ?>
<script src="/assets/js/digipl-core.js?v=20261203-dc17" defer></script><script src="/assets/js/network-fx.js?v=20261203-dc17-ds" defer></script><script src="/assets/js/quickbar.js?v=20261203-dc17-ds" defer></script><script src="/assets/js/webmcp-tools.js?v=20261203-ai1" defer></script>
</body></html>
