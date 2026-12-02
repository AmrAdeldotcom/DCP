<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use PDO;
final class RunDiagnostics
{
    public function __construct(private PDO $db,private array $config,private \MailService $mail){}
    private function check(string $id,string $label,string $status,string $detail,string $remediation=''):array{return ['id'=>$id,'label'=>$label,'status'=>$status,'detail'=>$detail,'remediation'=>$remediation];}
    private function mailEndpoint(array $settings,string $prefix):array
    {
        $host=trim((string)($settings[$prefix.'_host']??''));$port=(int)($settings[$prefix.'_port']??($prefix==='imap'?993:465));$secure=(string)($settings[$prefix.'_secure']??'ssl');
        if($host==='')return ['status'=>'not_configured','host'=>'','port'=>$port,'secure'=>$secure,'detail'=>'No saved host is configured.'];
        if(preg_match('/[\r\n\/\s]/',$host)||$port<1||$port>65535)return ['status'=>'error','host'=>$host,'port'=>$port,'secure'=>$secure,'detail'=>'The saved mail host or port is invalid.','remediation'=>'Enter a hostname or IP address and a valid TCP port.'];
        if(!in_array($secure,['ssl','starttls','none'],true))return ['status'=>'error','host'=>$host,'port'=>$port,'secure'=>$secure,'detail'=>'The saved mail security mode is unsupported.','remediation'=>'Choose SSL/TLS, STARTTLS or None only when the mail provider explicitly supports it.'];
        $ip=filter_var($host,FILTER_VALIDATE_IP)?$host:gethostbyname($host);$resolved=filter_var($ip,FILTER_VALIDATE_IP)!==false;
        if(!$resolved)return ['status'=>'error','host'=>$host,'port'=>$port,'secure'=>$secure,'detail'=>'DNS lookup failed for the saved host.','remediation'=>'Check the provider hostname. Titan commonly uses the .email domain; verify the hostname in the provider control panel.'];
        $scheme=$secure==='ssl'?'ssl://':'tcp://';$errno=0;$error='';$ctx=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host]]);
        $fp=@stream_socket_client($scheme.$host.':'.$port,$errno,$error,3,STREAM_CLIENT_CONNECT,$ctx);
        $warning=static function(string $detail,string $remediation='Check firewall, port, TLS mode and provider availability.')use(&$fp,$host,$ip,$port,$secure):array{if(is_resource($fp))fclose($fp);return ['status'=>'warning','host'=>$host,'resolved_ip'=>$ip,'port'=>$port,'secure'=>$secure,'detail'=>$detail,'remediation'=>$remediation];};
        if(!$fp)return $warning('DNS resolves, but the service port did not accept a connection: '.substr((string)$error,0,180));
        stream_set_timeout($fp,3);
        $readSmtpReply=static function($socket):string{$out='';do{$line=fgets($socket,512);if($line===false)break;$out.=$line;}while(strlen($line)>=4&&$line[3]==='-');return $out;};
        $greeting=$prefix==='smtp'?$readSmtpReply($fp):(fgets($fp,512)?:'');
        $validGreeting=$prefix==='imap'?str_starts_with($greeting,'* OK'):str_starts_with($greeting,'220');
        if(!$validGreeting)return $warning('The port accepted a connection but did not return the expected '.strtoupper($prefix).' greeting.');
        $tlsVerified=$secure==='ssl';
        if($secure==='starttls'){
            if($prefix==='smtp'){
                fwrite($fp,"EHLO localhost\r\n");$ehlo=$readSmtpReply($fp);
                if(!str_starts_with($ehlo,'250'))return $warning('SMTP EHLO failed before STARTTLS.');
                fwrite($fp,"STARTTLS\r\n");$reply=$readSmtpReply($fp);
                if(!str_starts_with($reply,'220'))return $warning('SMTP server did not accept STARTTLS.');
            }else{
                fwrite($fp,"A0 STARTTLS\r\n");$reply='';
                while(($line=fgets($fp,512))!==false){$reply.=$line;if(str_starts_with($line,'A0 '))break;}
                if(!preg_match('/^A0 OK\b/m',$reply))return $warning('IMAP server did not accept STARTTLS.');
            }
            $crypto=@stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if($crypto!==true)return $warning(strtoupper($prefix).' STARTTLS was accepted, but TLS negotiation or certificate verification failed.','Check the certificate chain, hostname, server TLS configuration and system trust store.');
            $tlsVerified=true;
        }
        fclose($fp);$detail='DNS and '.($tlsVerified?'verified TLS handshake':'TCP connection').' succeeded. No credentials were sent and no mailbox content was fetched.';
        if($secure==='none')$detail.=' Encryption is disabled in the saved mail configuration.';
        return ['status'=>$secure==='none'?'warning':'ok','host'=>$host,'resolved_ip'=>$ip,'port'=>$port,'secure'=>$secure,'tls_verified'=>$tlsVerified,'detail'=>$detail,'greeting_prefix'=>substr(trim($greeting),0,24)];
    }
    public function execute():array
    {
        $checks=[];$dbPath=(string)$this->config['database'];$quick=(string)$this->db->query('PRAGMA quick_check')->fetchColumn();$fk=$this->db->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
        $checks[]=$this->check('database','SQLite integrity',$quick==='ok'&&count($fk)===0?'ok':'error','quick_check='.$quick.'; foreign-key violations='.count($fk),$quick==='ok'?'':'Restore from a verified backup before further writes.');
        $userData=(string)$this->config['user_data'];$storage=(string)$this->config['storage'];$free=@disk_free_space($userData);$checks[]=$this->check('storage','User data and storage',is_dir($userData)&&is_writable($userData)&&is_dir($storage)&&is_writable($storage)?'ok':'error','User data writable='.(is_writable($userData)?'yes':'no').'; storage writable='.(is_writable($storage)?'yes':'no').'; free bytes='.($free===false?'unknown':(string)(int)$free),'Check volume mount, permissions and free space.');
        $extensions=['pdo_sqlite','openssl','curl','mbstring','json'];$missing=array_values(array_filter($extensions,static fn($e)=>!extension_loaded($e)));$checks[]=$this->check('runtime','PHP runtime',count($missing)?'warning':'ok','PHP '.PHP_VERSION.'; missing extensions='.($missing?implode(', ',$missing):'none'),$missing?'Install missing PHP extensions in the bundled runtime.':'All required PHP extensions are loaded.');
        $settings=$this->mail->settings(false);$imap=$this->mailEndpoint($settings,'imap');$smtp=$this->mailEndpoint($settings,'smtp');
        $checks[]=$this->check('mail_imap','IMAP connection',$imap['status'],$imap['detail'].(isset($imap['host'])&&$imap['host']!==''?' Host='.$imap['host'].':'.$imap['port'].' ('.$imap['secure'].')':''),$imap['remediation']??'');
        $checks[]=$this->check('mail_smtp','SMTP connection',$smtp['status'],$smtp['detail'].(isset($smtp['host'])&&$smtp['host']!==''?' Host='.$smtp['host'].':'.$smtp['port'].' ('.$smtp['secure'].')':''),$smtp['remediation']??'');
        $memoryTables=(bool)$this->db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='chat_memory_events'")->fetchColumn();$fts=(bool)$this->db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='chat_messages_fts'")->fetchColumn();$conversations=$memoryTables?(int)$this->db->query('SELECT COUNT(*) FROM chat_memory_conversations')->fetchColumn():0;$events=$memoryTables?(int)$this->db->query('SELECT COUNT(*) FROM chat_memory_events')->fetchColumn():0;$memoryRoot=$userData.'/chat-memory/users/local/conversations';$checks[]=$this->check('chat_memory','Hierarchical chat memory',$memoryTables&&$fts&&is_dir($memoryRoot)&&is_writable($memoryRoot)?'ok':'warning','Conversation indexes='.$conversations.'; indexed messages='.$events.'; FTS5='.( $fts?'available':'unavailable').'; JSONL storage='.(is_dir($memoryRoot)?'ready':'not initialized'),'Open a conversation to lazily import legacy messages; rebuild FTS if search is unavailable.');
        $providerCount=(int)$this->db->query('SELECT COUNT(*) FROM providers WHERE enabled=1')->fetchColumn();$checks[]=$this->check('providers','AI providers',$providerCount>0?'ok':'warning','Enabled providers='.$providerCount,'Start the bundled llama.cpp engine or configure an external API provider.');
        $mcpFile=dirname(__DIR__,3).'/plugins/tools/mcp-host/server.php';$mcpPresent=is_file($mcpFile);$checks[]=$this->check('mcp','MCP host',$mcpPresent?'ok':'error',$mcpPresent?'MCP host entry point is present.':'MCP host entry point is missing.',$mcpPresent?'MCP host entry point verified.':'Restore the MCP host plugin files.');
        $signScript=dirname(__DIR__,3).'/scripts/sign-update-manifest.sh';$scriptText=is_file($signScript)?(string)file_get_contents($signScript):'';$privateKeyFound=preg_match('/-----BEGIN (?:RSA )?PRIVATE KEY-----\s*[A-Za-z0-9+\/=\r\n]{100,}-----END (?:RSA )?PRIVATE KEY-----/s',$scriptText)===1;$checks[]=$this->check('signing_key','Release signing key',$privateKeyFound?'error':'ok',$privateKeyFound?'An embedded PEM private-key block was found inside the release script. The key value is intentionally not displayed.':'No embedded PEM private-key block detected; the script reads its signing secret from the process environment.',$privateKeyFound?'Move signing material outside the repository, rotate the key pair, update public verification and revoke the exposed key.':'Signing material is supplied at runtime; no repository action is required.');
        $cloud=(bool)$this->db->query("SELECT 1 FROM settings WHERE key='cloud.device_token_enc' AND value<>''")->fetchColumn();$checks[]=$this->check('cloud','Cloud pairing',$cloud?'ok':'warning',$cloud?'Cloud device credentials are stored (values hidden).':'Cloud device is not paired.','Pair this device if cloud features are required.');
        $errors=count(array_filter($checks,static fn($c)=>$c['status']==='error'));$warnings=count(array_filter($checks,static fn($c)=>in_array($c['status'],['warning','not_configured'],true)));
        return ['ok'=>$errors===0,'generated_at'=>date(DATE_ATOM),'application'=>['version'=>$this->config['version']??'unknown','os'=>PHP_OS_FAMILY,'database_path'=>$dbPath,'user_data_path'=>$userData],'summary'=>['checks'=>count($checks),'errors'=>$errors,'warnings'=>$warnings,'healthy'=>count($checks)-$errors-$warnings],'checks'=>$checks];
    }
}
