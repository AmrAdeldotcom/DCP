<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$home=file_get_contents($root.'/app/views/public/home.php');
$css=file_get_contents($root.'/assets/css/cloud.css');
$layout=file_get_contents($root.'/app/views/layouts/public.php');
$about=file_get_contents($root.'/app/views/public/about.php');
$docs=file_get_contents($root.'/app/views/public/docs.php');
$pairingSvg=$root.'/assets/images/dcp-pairing-flow.svg';
$checks=[
 'public layout declares a real mobile viewport'=>str_contains($layout,'width=device-width,initial-scale=1,viewport-fit=cover'),
 'mobile navigation is present with accessible native details semantics'=>str_contains($home,'<details class="dcp-mobile-menu">')&&str_contains($home,'<summary aria-label=')&&str_contains($home,'<nav aria-label="<?= $ar?'),
 'mobile menu exposes all essential public routes'=>str_contains($home,'href="/security"')&&str_contains($home,'href="/developers"')&&str_contains($home,'href="/docs"')&&str_contains($home,'href="/about"')&&str_contains($home,'href="/overview"')&&str_contains($home,'href="/contact"'),
 'mobile navigation has readable touch targets and dropdown panel'=>str_contains($css,'min-height:46px')&&str_contains($css,'width:min(88vw,320px)')&&str_contains($css,'@media(max-width:760px)'),
 'mobile hero copy and controls retain readable minimum sizing'=>str_contains($css,'.dcp-hero-copy{font-size:14px;line-height:1.7}')&&str_contains($css,'.dcp-top-actions .digipl-btn{min-height:40px;font-size:12px'),
 'pairing flow illustration is integrated into About and technical documentation'=>is_file($pairingSvg)&&str_contains($about,'/assets/images/dcp-pairing-flow.svg')&&str_contains($docs,'/assets/images/dcp-pairing-flow.svg'),
 'technical docs link to the overview presentation and OpenAPI contract'=>str_contains($docs,'href="/overview"')&&str_contains($docs,'href="/assets/openapi.yaml"'),
];
$failed=[];
foreach($checks as $name=>$ok){echo ($ok?'PASS ':'FAIL ').$name.PHP_EOL;if(!$ok)$failed[]=$name;}
echo 'RESULT '.(count($failed)?'FAIL':'PASS').' '.count($checks).' checks'.PHP_EOL;
exit(count($failed)?1:0);
