<?php
declare(strict_types=1);
$root=dirname(__DIR__);$files=glob($root.'/locales/*.json');$locales=[];
foreach($files as $file){$data=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$locales[basename($file,'.json')]=$data;}
if(!isset($locales['en'])||count($locales)<9)throw new RuntimeException('FAIL: expected all nine DCP locales including English.');
$base=array_fill_keys(array_keys($locales['en']),true);foreach($locales as $locale=>$data){$keys=array_fill_keys(array_keys($data),true);$missing=array_diff_key($base,$keys);$extra=array_diff_key($keys,$base);if($missing||$extra)throw new RuntimeException('FAIL: locale key mismatch for '.$locale.'; missing='.implode(',',array_keys($missing)).'; extra='.implode(',',array_keys($extra)));}
$js=(string)file_get_contents($root.'/public/assets/app.js');$page=(string)file_get_contents($root.'/app/Controllers/PageController.php');$used=[];
foreach([$js,$page] as $source){preg_match_all('/(?:tr\\(\\s*[\'\"]|data-i18n(?:-placeholder)?=[\'\"])([A-Za-z0-9_.-]+)/',$source,$matches);foreach($matches[1] as $key)$used[$key]=true;}
$missing=array_diff_key($used,$base);if($missing)throw new RuntimeException('FAIL: UI references untranslated keys: '.implode(', ',array_keys($missing)));
if(!str_contains($js,'function updatePageTitle()')||!str_contains($js,'updatePageTitle()}')||!str_contains($js,'state.activePage=name'))throw new RuntimeException('FAIL: changing locale must immediately retranslate the active page title without navigation.');
echo 'PASS: all '.count($base).' translation keys exist in '.count($locales).' locales; UI references are covered and page title updates on locale change.'.PHP_EOL;
