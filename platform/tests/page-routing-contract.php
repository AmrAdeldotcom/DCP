<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$page=(string)file_get_contents($root.'/app/Controllers/PageController.php');
$js=(string)file_get_contents($root.'/public/assets/app.js');
$bootstrap=(string)file_get_contents($root.'/bootstrap/app.php');
$publicRouter=(string)file_get_contents($root.'/public/router.php');
$htaccess=(string)file_get_contents($root.'/.htaccess');
$version=json_decode((string)file_get_contents($root.'/version.json'),true);
$checks=[
 'PageController owns explicit server-side routes for every main page'=>str_contains($page,'private const PAGE_ROUTES')&&str_contains($page,"'/connections/' => 'connections'")&&str_contains($page,"'/ai-chat/' => 'chat'")&&str_contains($page,"'/local-ai/' => 'local-ai'")&&str_contains($page,"'/terminal/' => 'terminal'")&&str_contains($page,"'/settings/' => 'settings'"),
 'PageController passes the resolved route into the shared MVC page shell'=>str_contains($page,'data-initial-page="__DCP_INITIAL_PAGE__"')&&str_contains($page,"'__DCP_INITIAL_PAGE__'")&&str_contains($page,'$this->resolvePageRoute()'),
 'PageController canonicalizes trailing slashes while preserving the configured base path'=>str_contains($page,"\$target=rtrim((string)(\$this->config['base_path']??''),'/').\$path.'/';")&&str_contains($page,'true,308'),
 'Unknown page URLs return a real HTTP 404 instead of silently showing Overview'=>str_contains($page,'http_response_code(404)')&&str_contains($page,'PAGE_ROUTES[$path]??null'),
 'Client navigation updates the browser URL with pushState'=>str_contains($js,'history.pushState({page:name}'),
 'Browser Back and Forward restore the selected page without adding duplicate history entries'=>str_contains($js,"window.addEventListener('popstate'")&&str_contains($js,'{updateHistory:false}'),
 'Direct navigation and browser refresh initialize the requested page'=>str_contains($js,"dataset.initialPage||pageFromPath(location.pathname")&&str_contains($js,'showPage(initialPage,{updateHistory:false})'),
 'Every internal page maps to a canonical trailing-slash URL'=>str_contains($js,"connections:'/connections/'")&&str_contains($js,"'local-ai':'/local-ai/'")&&str_contains($js,"terminal:'/terminal/'"),
 'Desktop public router sends non-asset routes through the MVC application bootstrap'=>str_contains($publicRouter,"require dirname(__DIR__) . '/bootstrap/app.php';"),
 'Web hosting rewrites application page routes through the single PHP front controller'=>str_contains($htaccess,'RewriteRule ^ index.php [QSA,L]'),
 'Page routing regression contract is registered in the platform test suite'=>str_contains((string)file_get_contents($root.'/tests/run.php'),"require __DIR__ . '/page-routing-contract.php';"),
 'DCP package build metadata is incremented for page routing'=>($version['build']??0)===129,
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL PAGE ROUTING CONTRACT CHECKS PASSED\n":"$failed PAGE ROUTING CHECK(S) FAILED\n";exit($failed===0?0:1);
