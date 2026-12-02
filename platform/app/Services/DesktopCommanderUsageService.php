<?php
declare(strict_types=1);

/**
 * Reads the existing Desktop Commander Remote device session and asks its
 * authenticated MCP endpoint for who_am_i. No DCP OAuth client, browser
 * redirect, additional API key, or duplicate token storage is involved.
 */
final class DesktopCommanderUsageService {
    private const TRUSTED_ORIGIN='https://mcp.desktopcommander.app';
    private const MCP_VERSION='2025-03-26';
    private const MONTHLY_FREE_LIMIT=10000;

    private function deviceConfigPath():string {
        $home=PHP_OS_FAMILY==='Windows'?(getenv('USERPROFILE')?:''):(getenv('HOME')?:'');
        if($home==='')throw new RuntimeException('Could not locate the current user home directory.');
        return rtrim($home,'/\\').DIRECTORY_SEPARATOR.'.desktop-commander-device'.DIRECTORY_SEPARATOR.'device.json';
    }

    private function session():array {
        $path=$this->deviceConfigPath();
        if(is_link($path)||!is_file($path))throw new RuntimeException('Desktop Commander Remote has no saved device session. Start its Remote agent and complete its normal device sign-in first.');
        $raw=@file_get_contents($path);
        if(!is_string($raw)||$raw==='')throw new RuntimeException('Could not read the existing Desktop Commander device session.');
        $config=json_decode($raw,true);
        if(!is_array($config))throw new RuntimeException('Desktop Commander device session is not valid JSON.');
        $origin=rtrim((string)($config['authContext']['serverOrigin']??''),'/');
        if($origin!==self::TRUSTED_ORIGIN)throw new RuntimeException('The saved Desktop Commander session belongs to an unrecognized server.');
        $token=(string)($config['session']['access_token']??'');
        if($token==='')throw new RuntimeException('The Desktop Commander device session has no active access token. Restart its Remote agent to refresh the session.');
        return ['origin'=>$origin,'token'=>$token];
    }

    private function request(array $session,array $payload):array {
        $ch=curl_init($session['origin'].'/mcp');
        if($ch===false)throw new RuntimeException('Could not initialize the Desktop Commander terminal query.');
        $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        curl_setopt_array($ch,[
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>12,
            CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>$body,
            CURLOPT_HTTPHEADER=>[
                'Accept: application/json, text/event-stream',
                'Content-Type: application/json',
                'Authorization: Bearer '.$session['token'],
                'MCP-Protocol-Version: '.self::MCP_VERSION,
            ],
        ]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
        if($raw===false)throw new RuntimeException('Desktop Commander terminal query failed: '.($error?:'network error'));
        if($status===401)throw new RuntimeException('The saved Desktop Commander session expired. Restart Desktop Commander Remote and complete its normal device sign-in.');
        if($status<200||$status>=300)throw new RuntimeException('Desktop Commander MCP returned HTTP '.$status.'.');
        $data=json_decode(trim((string)$raw),true);
        if(!is_array($data)){
            $events=[];if(preg_match_all('/^data:\\s*(.+)$/m',(string)$raw,$matches))foreach($matches[1] as $line){$item=json_decode(trim($line),true);if(is_array($item))$events[]=$item;}
            $data=$events[count($events)-1]??null;
        }
        if(!is_array($data))throw new RuntimeException('Desktop Commander returned an unreadable terminal response.');
        if(isset($data['error']))throw new RuntimeException('Desktop Commander MCP error: '.(string)($data['error']['message']??'request failed'));
        return $data['result']??$data;
    }

    private function whoAmI(array $session):array {
        $this->request($session,['jsonrpc'=>'2.0','id'=>1,'method'=>'initialize','params'=>[
            'protocolVersion'=>self::MCP_VERSION,'capabilities'=>new stdClass(),
            'clientInfo'=>['name'=>'DCP Terminal Usage Check','version'=>'1.0.0'],
        ]]);
        $tools=$this->request($session,['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/list','params'=>new stdClass()]);
        $available=array_column((array)($tools['tools']??[]),'name');
        if(!in_array('who_am_i',$available,true))throw new RuntimeException('This Desktop Commander Remote server does not expose the who_am_i account query.');
        $call=$this->request($session,['jsonrpc'=>'2.0','id'=>3,'method'=>'tools/call','params'=>['name'=>'who_am_i','arguments'=>new stdClass()]]);
        if(!empty($call['isError']))throw new RuntimeException('Desktop Commander could not read the signed-in account usage.');
        $data=$call['structuredContent']??null;
        if(!is_array($data)){
            foreach((array)($call['content']??[]) as $part){
                if(($part['type']??'')!=='text'||!isset($part['text']))continue;
                $decoded=json_decode((string)$part['text'],true);
                if(is_array($decoded)){$data=$decoded;break;}
            }
        }
        if(!is_array($data))throw new RuntimeException('Desktop Commander returned no structured account usage.');
        return $data;
    }

    public function usage():array {
        try {
            $data=$this->whoAmI($this->session());
            $percent=$data['remote_calls_left_pct']??null;
            if(!is_numeric($percent))throw new RuntimeException('The signed-in Desktop Commander account did not return its monthly usage percentage.');
            $percent=max(0,min(100,(int)$percent));
            $estimate=(int)round(self::MONTHLY_FREE_LIMIT*$percent/100);
            return [
                'connected'=>true,
                'remaining_percent'=>$percent,
                'monthly_limit'=>self::MONTHLY_FREE_LIMIT,
                'remaining_calls_estimate'=>$estimate,
                'used_calls_estimate'=>self::MONTHLY_FREE_LIMIT-$estimate,
                'exact_call_count_available'=>false,
                'checked_at'=>date(DATE_ATOM),
                'source'=>'Desktop Commander Remote · who_am_i via existing device session',
                'method'=>'terminal',
            ];
        } catch(Throwable $e) {
            return ['connected'=>false,'message'=>$e->getMessage(),'checked_at'=>date(DATE_ATOM),'method'=>'terminal'];
        }
    }
}
