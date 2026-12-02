<?php
declare(strict_types=1);

/**
 * Read-only usage summary from DSH's own session projection cache.
 * No prompts, replies, credentials or raw session events are opened.
 */
final class DeepSeekHarnessUsageService {
    private function home():string {
        $home=PHP_OS_FAMILY==='Windows'?(getenv('USERPROFILE')?:''):((getenv('HOME')?:''));
        return rtrim($home,'/\\').DIRECTORY_SEPARATOR.'.dsh';
    }
    private function tokenTotal(array $row):int {
        return max(0,(int)($row['inputTokens']??0))+max(0,(int)($row['outputTokens']??0))+max(0,(int)($row['cacheReadTokens']??0))+max(0,(int)($row['cacheWriteTokens']??0));
    }
    public function usage():array {
        $home=$this->home();$root=$home.DIRECTORY_SEPARATOR.'storages'.DIRECTORY_SEPARATOR.'session_projcache'.DIRECTORY_SEPARATOR.'sessions';
        $month=date('Y-m');$result=['available'=>false,'source'=>'DSH local session projection cache','month'=>$month,'month_calls'=>0,'month_tokens'=>0,'total_calls'=>0,'total_tokens'=>0,'input_tokens'=>0,'output_tokens'=>0,'cache_read_tokens'=>0,'cache_write_tokens'=>0,'sessions'=>0,'updated_at'=>null];
        if(!is_dir($root)||is_link($root))return $result;
        $files=glob($root.DIRECTORY_SEPARATOR.'*.json')?:[];$found=false;$maxFiles=20000;$files=array_slice($files,0,$maxFiles);$latest=0;
        foreach($files as $file){
            if(is_link($file)||!is_file($file))continue;$real=realpath($file);if($real===false||!str_starts_with($real,realpath($root).DIRECTORY_SEPARATOR))continue;
            $size=@filesize($real);if($size===false||$size<2||$size>10*1024*1024)continue;
            $doc=json_decode((string)@file_get_contents($real),true);if(!is_array($doc))continue;
            $row=$doc['record']['rows']['harnessDesktopInsights']['val']??null;if(!is_array($row))continue;
            $totals=$row['totals']??null;if(!is_array($totals))continue;$found=true;
            $calls=max(0,(int)($totals['calls']??0));$input=max(0,(int)($totals['inputTokens']??0));$output=max(0,(int)($totals['outputTokens']??0));$cacheRead=max(0,(int)($totals['cacheReadTokens']??0));$cacheWrite=max(0,(int)($totals['cacheWriteTokens']??0));
            $result['total_calls']+=$calls;$result['input_tokens']+=$input;$result['output_tokens']+=$output;$result['cache_read_tokens']+=$cacheRead;$result['cache_write_tokens']+=$cacheWrite;
            if($calls>0)$result['sessions']++;
            foreach((array)($row['byDay']??[]) as $day=>$daily){if(!is_array($daily)||!str_starts_with((string)$day,$month))continue;$result['month_calls']+=max(0,(int)($daily['calls']??0));$result['month_tokens']+=$this->tokenTotal($daily);}
            $mtime=(int)@filemtime($real);if($mtime>$latest)$latest=$mtime;
        }
        $result['total_tokens']=$result['input_tokens']+$result['output_tokens']+$result['cache_read_tokens']+$result['cache_write_tokens'];
        $result['available']=$found;$result['updated_at']=$latest>0?date(DATE_ATOM,$latest):null;return $result;
    }
}
