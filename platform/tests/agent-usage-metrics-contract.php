<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$oldHome=getenv('HOME')?:'';$tmp=sys_get_temp_dir().'/dcp-dsh-usage-'.bin2hex(random_bytes(5));
$dir=$tmp.'/.dsh/storages/session_projcache/sessions';
mkdir($dir,0700,true);putenv('HOME='.$tmp);
require_once $root.'/app/Services/DeepSeekHarnessUsageService.php';
$month=date('Y-m');
$fixture=static function(int $calls,int $input,int $output,int $cache,string $day):array{return ['record'=>['rows'=>['harnessDesktopInsights'=>['val'=>['totals'=>['calls'=>$calls,'inputTokens'=>$input,'outputTokens'=>$output,'cacheReadTokens'=>$cache,'cacheWriteTokens'=>0],'byDay'=>[$day=>['calls'=>$calls,'inputTokens'=>$input,'outputTokens'=>$output,'cacheReadTokens'=>$cache,'cacheWriteTokens'=>0]]]]]]];};
file_put_contents($dir.'/one.json',json_encode($fixture(3,100,50,200,$month.'-01')));
file_put_contents($dir.'/two.json',json_encode($fixture(2,70,30,100,$month.'-02')));
$d=(new DeepSeekHarnessUsageService())->usage();
$checks=[
 'DSH usage reads only its local session projection cache'=>($d['source']??'')==='DSH local session projection cache',
 'DSH monthly model calls are aggregated across sessions'=>(int)($d['month_calls']??-1)===5,
 'DSH monthly tokens include input, output and cache usage'=>(int)($d['month_tokens']??-1)===550,
 'DSH all-time totals and session count are aggregated'=>(int)($d['total_calls']??-1)===5&&(int)($d['total_tokens']??-1)===550&&(int)($d['sessions']??-1)===2,
 'DSH statistics do not expose prompts, replies, tool arguments or credentials'=>!array_key_exists('messages',$d)&&!array_key_exists('content',$d)&&!array_key_exists('api_key',$d),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
putenv('HOME='.$oldHome);$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $item){$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());}rmdir($tmp);
echo $failed===0?"ALL AGENT USAGE METRICS TESTS PASSED\n":"$failed AGENT USAGE METRICS TEST(S) FAILED\n";exit($failed===0?0:1);
