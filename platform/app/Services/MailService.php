<?php
declare(strict_types=1);
use Dcp\Infrastructure\Persistence\SQLite\SqliteMailRepository;
final class MailService {
 private SqliteMailRepository $repository;
 public function __construct(PDO $db,private Crypto $crypto){$this->repository=new SqliteMailRepository($db);}
 public function save(array $d):void{
  $keys=['smtp_host','smtp_port','smtp_secure','smtp_user','smtp_pass','imap_host','imap_port','imap_secure','imap_user','imap_pass','from_email','from_name','auto_poll'];
  $values=[];foreach($keys as $k){if(!array_key_exists($k,$d))continue;$v=(string)$d[$k];if(in_array($k,['smtp_pass','imap_pass'],true)&&$v==='')continue;$values[$k]=in_array($k,['smtp_pass','imap_pass'],true)?$this->crypto->encrypt($v):$v;}$this->repository->saveSettings($values);
 }
 public function settings(bool $secrets=false):array{$out=[];foreach($this->repository->settings() as $k=>$value){$out[$k]=str_ends_with($k,'_pass')?($secrets?$this->crypto->decrypt($value):$this->crypto->mask($this->crypto->decrypt($value))):$value;}return $out;}
 public function cacheInbox(array $messages):void{$this->repository->cacheMessages($messages);}
 public function notify(string $title,string $body,string $kind='info',string $entity=''):void{$this->repository->notify($title,$body,$kind,$entity);}
 private function readReply($fp):string{$all='';do{$line=fgets($fp,515)?:'';$all.=$line;}while(strlen($line)>=4&&$line[3]==='-');return $all;}
 private function smtp(array $s,string $to,string $subject,string $body,?string $attachmentPath=null,array $threadHeaders=[]):void{
  $host=$s['smtp_host']??'';$port=(int)($s['smtp_port']??587);if(!$host)throw new RuntimeException('SMTP host is missing.');
  $scheme=($s['smtp_secure']??'starttls')==='ssl'?'ssl://':'tcp://';$fp=stream_socket_client($scheme.$host.':'.$port,$errno,$errstr,6,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));if(!$fp)throw new RuntimeException('SMTP connect: '.$errstr);
  stream_set_timeout($fp,8);$this->readReply($fp);$send=function(string $cmd)use($fp){fwrite($fp,$cmd."\r\n");$r=$this->readReply($fp);if(!preg_match('/^[23]/',$r))throw new RuntimeException('SMTP: '.trim($r));return $r;};
  $send('EHLO localhost');if(($s['smtp_secure']??'starttls')==='starttls'){$send('STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('SMTP TLS negotiation failed.');$send('EHLO localhost');}
  if(($s['smtp_user']??'')!==''){$send('AUTH LOGIN');$send(base64_encode($s['smtp_user']));$send(base64_encode($s['smtp_pass']??''));}
  $from=$s['from_email']??$s['smtp_user'];$send('MAIL FROM:<'.$from.'>');$send('RCPT TO:<'.$to.'>');$send('DATA');
  $safeSubject='=?UTF-8?B?'.base64_encode($subject).'?=';$headers="From: ".str_replace([chr(13),chr(10)],' ',(string)($s['from_name']??'DCP'))." <".$from.">\r\nTo: ".$to."\r\nSubject: ".$safeSubject."\r\nMIME-Version: 1.0\r\n";if(!empty($threadHeaders['in_reply_to']))$headers.="In-Reply-To: ".$threadHeaders['in_reply_to']."\r\n";if(!empty($threadHeaders['references']))$headers.="References: ".$threadHeaders['references']."\r\n";
  if($attachmentPath!==null){$boundary='=_DCP_'.bin2hex(random_bytes(12));$name=basename($attachmentPath);$data=file_get_contents($attachmentPath);if($data===false)throw new RuntimeException('Unable to read report attachment.');$headers.="Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n";$msg=$headers."\r\n--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".str_replace("\n.","\n..",$body)."\r\n--$boundary\r\nContent-Type: application/json; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n".chunk_split(base64_encode($data))."--$boundary--\r\n.";}else{$headers.="Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";$msg=$headers."\r\n".str_replace("\n.","\n..",$body)."\r\n.";}fwrite($fp,$msg."\r\n");$r=$this->readReply($fp);if(!str_starts_with($r,'2'))throw new RuntimeException('SMTP DATA: '.trim($r));$send('QUIT');fclose($fp);
 }
 public function send(string $to,string $subject,string $body,?string $attachmentPath=null,array $threadHeaders=[]):void{if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Recipient email is invalid.');$s=$this->settings(true);if(!filter_var((string)($s['from_email']??''),FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Sender email is invalid.');if($attachmentPath!==null&&(!is_file($attachmentPath)||filesize($attachmentPath)>5242880))throw new InvalidArgumentException('Attachment is missing or exceeds 5 MB.');$safeThread=[];$messageId=trim((string)($threadHeaders['in_reply_to']??''));if($messageId!==''){if(!preg_match('/^<[^<>\r\n]{1,998}>$/',$messageId))throw new InvalidArgumentException('Reply Message-ID is invalid.');$safeThread['in_reply_to']=$messageId;}$references=trim((string)($threadHeaders['references']??''));if($references!==''){$ids=preg_split('/\s+/',$references)?:[];if(count($ids)>20)throw new InvalidArgumentException('Reply reference chain is too long.');foreach($ids as $id)if(!preg_match('/^<[^<>\r\n]{1,998}>$/',$id))throw new InvalidArgumentException('Reply References header is invalid.');$safeThread['references']=implode(' ',$ids);}$subject=str_replace([chr(13),chr(10)],' ',$subject);$this->smtp($s,$to,$subject,$body,$attachmentPath,$safeThread);}
 public function testImap():array{
  $s=$this->settings(true);if(empty($s['imap_host']))throw new RuntimeException('Save IMAP settings first.');if(empty($s['imap_user'])||empty($s['imap_pass']))throw new RuntimeException('IMAP credentials are missing.');
  $host=(string)$s['imap_host'];$port=(int)($s['imap_port']??993);$scheme=($s['imap_secure']??'ssl')==='ssl'?'ssl://':'tcp://';
  $fp=stream_socket_client($scheme.$host.':'.$port,$e,$m,5,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));
  if(!$fp)throw new RuntimeException('IMAP connection failed: '.$m);stream_set_timeout($fp,8);$greeting=fgets($fp,1024)?:'';
  $cmd=function(string $tag,string $line)use($fp){fwrite($fp,$tag.' '.$line."\r\n");$out='';while(($r=fgets($fp,4096))!==false){$out.=$r;if(str_starts_with($r,$tag.' '))break;}if(str_contains($out,$tag.' NO')||str_contains($out,$tag.' BAD'))throw new RuntimeException('IMAP: '.substr($out,0,300));return $out;};
  try{
   if(($s['imap_secure']??'ssl')==='starttls'){$cmd('A0','STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('IMAP TLS negotiation failed.');}
   $cmd('A1','LOGIN "'.addcslashes($s['imap_user'],'"\\').'" "'.addcslashes($s['imap_pass'],'"\\').'"');
   $cmd('A2','SELECT INBOX');$search=$cmd('A3','UID SEARCH ALL');preg_match('/\* SEARCH(.*)/',$search,$match);$uids=array_values(array_filter(preg_split('/\s+/',trim($match[1]??''))?:[],static fn($uid)=>ctype_digit($uid)));
   $cmd('A4','LOGOUT');fclose($fp);
   return ['ok'=>true,'authenticated'=>true,'host'=>$host,'port'=>$port,'folder'=>'INBOX','message_count'=>count($uids),'messages_fetched'=>0,'message'=>'IMAP login and INBOX metadata check succeeded; no message bodies or headers were fetched.','greeting_prefix'=>substr(trim($greeting),0,24)];
  }catch(\Throwable $e){fclose($fp);throw $e;}
 }
 public function testSmtp():array{$s=$this->settings(true);if(empty($s['smtp_host']))throw new RuntimeException('Save SMTP settings first.');$host=$s['smtp_host'];$port=(int)($s['smtp_port']??587);$scheme=($s['smtp_secure']??'starttls')==='ssl'?'ssl://':'tcp://';$fp=stream_socket_client($scheme.$host.':'.$port,$e,$m,10,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));if(!$fp)throw new RuntimeException('SMTP connection failed: '.$m);stream_set_timeout($fp,10);$greeting=$this->readReply($fp);$send=function($cmd)use($fp){fwrite($fp,$cmd."\r\n");$r=$this->readReply($fp);if(!preg_match('/^[23]/',$r))throw new RuntimeException('SMTP: '.trim($r));return $r;};$send('EHLO localhost');if(($s['smtp_secure']??'starttls')==='starttls'){$send('STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('SMTP TLS negotiation failed.');$send('EHLO localhost');}if(!empty($s['smtp_user'])){$send('AUTH LOGIN');$send(base64_encode($s['smtp_user']));$send(base64_encode($s['smtp_pass']??''));}$send('QUIT');fclose($fp);return ['ok'=>true,'reply'=>trim($greeting),'authenticated'=>!empty($s['smtp_user'])];}
 private function sanitizeHtml(string $html,bool $allowRemoteImages=false):string{
  if(!class_exists(DOMDocument::class))return '<!doctype html><html><head><meta charset="utf-8"></head><body>'.nl2br(htmlspecialchars(strip_tags($html),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</body></html>';
  $doc=new DOMDocument('1.0','UTF-8');$previous=libxml_use_internal_errors(true);
  $doc->loadHTML('<?xml encoding="UTF-8"><div id="dcp-mail-root">'.$html.'</div>',LIBXML_NONET|LIBXML_HTML_NODEFDTD);
  libxml_clear_errors();libxml_use_internal_errors($previous);
  $xpath=new DOMXPath($doc);
  foreach($xpath->query('//script|//iframe|//frame|//object|//embed|//form|//input|//button|//textarea|//select|//svg|//math|//video|//audio|//link|//meta|//base') as $node)if($node->parentNode)$node->parentNode->removeChild($node);
  foreach($xpath->query('//*[@*]') as $node){if(!$node instanceof DOMElement)continue;foreach(iterator_to_array($node->attributes) as $attribute){$name=strtolower($attribute->name);$value=trim($attribute->value);if(str_starts_with($name,'on')||in_array($name,['srcset','action','formaction','xlink:href'],true)){$node->removeAttributeNode($attribute);continue;}if(in_array($name,['src','poster'],true)){$isData=preg_match('/^data:image\/(?:png|jpeg|gif|webp);base64,/i',$value)===1;$parts=parse_url($value);$isRemote=$name==='src'&&$allowRemoteImages&&is_array($parts)&&strtolower((string)($parts['scheme']??''))==='https'&&!empty($parts['host']);if(!$isData&&!$isRemote){$node->removeAttributeNode($attribute);continue;}}if($name==='href'){if(!preg_match('/^(?:https?:\/\/|mailto:)/i',$value)||preg_match('/^(?:javascript|data|vbscript|file|about):/i',$value)){$node->removeAttributeNode($attribute);continue;}$node->setAttribute('target','_blank');$node->setAttribute('rel','noopener noreferrer nofollow');}if($name==='target'){$node->setAttribute('target','_blank');}if($name==='style'){$safe=preg_replace('/(?:url\s*\([^)]*\)|@import[^;]*;|expression\s*\([^)]*\))/i','',$value)??'';$node->setAttribute('style',$safe);}}}
  $container=$xpath->query('//*[@id="dcp-mail-root"]')->item(0);$body='';if($container){foreach($container->childNodes as $child)$body.=$doc->saveHTML($child);}
  $imagePolicy=$allowRemoteImages?'data: https:':'data:';
  return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src '.$imagePolicy.'; style-src \'unsafe-inline\'; font-src data:; base-uri \'none\'; form-action \'none\'"><style>body{font:14px/1.65 -apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;color:#172b3a;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%;border-collapse:collapse}td,th{padding:5px;border:1px solid #d7e0e8}a{color:#075985}</style></head><body>'.$body.'</body></html>';
 }
 private function htmlToPlainText(string $html):string{
  if(!class_exists(DOMDocument::class))return trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'));
  $doc=new DOMDocument('1.0','UTF-8');$previous=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_HTML_NODEFDTD);libxml_clear_errors();libxml_use_internal_errors($previous);
  foreach((new DOMXPath($doc))->query('//style|//script|//head|//title') as $node)if($node->parentNode)$node->parentNode->removeChild($node);
  return trim(preg_replace('/[ \t]+/u',' ',preg_replace('/\n{3,}/u',"\n\n",$doc->textContent??'' )??''));
 }
 public function message(string $uid,string $folder='INBOX',bool $allowRemoteImages=false):array{
  if(!ctype_digit($uid))throw new InvalidArgumentException('Message UID is invalid.');
  $s=$this->settings(true);if(empty($s['imap_host'])||empty($s['imap_user'])||empty($s['imap_pass']))throw new RuntimeException('IMAP settings or credentials are missing.');
  $host=(string)$s['imap_host'];$port=(int)($s['imap_port']??993);$scheme=($s['imap_secure']??'ssl')==='ssl'?'ssl://':'tcp://';
  $fp=stream_socket_client($scheme.$host.':'.$port,$e,$m,5,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));if(!$fp)throw new RuntimeException('IMAP connection failed: '.$m);stream_set_timeout($fp,8);$greeting=fgets($fp,1024)?:'';
  $cmd=function(string $tag,string $line)use($fp){fwrite($fp,$tag.' '.$line."\r\n");$out='';while(($r=fgets($fp,8192))!==false){$out.=$r;if(str_starts_with($r,$tag.' '))break;}if(str_contains($out,$tag.' NO')||str_contains($out,$tag.' BAD'))throw new RuntimeException('IMAP: '.substr($out,0,400));return $out;};
  $parseHeaders=static function(string $raw):array{$headers=[];$last='';foreach(preg_split('/\r?\n/',$raw)?:[] as $line){if(preg_match('/^[ \t]+/',$line)&&$last!==''){$headers[$last].=' '.trim($line);continue;}if(preg_match('/^([A-Za-z0-9-]+):\s*(.*)$/',$line,$m)){$last=strtolower($m[1]);$headers[$last]=trim($m[2]);}}foreach($headers as $k=>$v){if(function_exists('iconv_mime_decode')){$decoded=@iconv_mime_decode($v,ICONV_MIME_DECODE_CONTINUE_ON_ERROR,'UTF-8');if(is_string($decoded))$headers[$k]=$decoded;}}return $headers;};
  $decodePart=function(array $headers,string $body)use(&$decodePart,$parseHeaders):array{$type=(string)($headers['content-type']??'text/plain; charset=UTF-8');if(preg_match('/multipart\/[^;]+;\s*boundary="?([^";]+)"?/i',$type,$bm)){$boundary=$bm[1];$parts=preg_split('/--'.preg_quote($boundary,'/').'(?:--)?\s*/',$body)?:[];$plain='';$html='';$images=[];foreach($parts as $part){$part=trim($part);if($part===''||$part==='--')continue;$sep=strpos($part,"\r\n\r\n");$sepLen=4;if($sep===false){$sep=strpos($part,"\n\n");$sepLen=2;}if($sep===false)continue;$ph=$parseHeaders(substr($part,0,$sep));$decoded=$decodePart($ph,substr($part,$sep+$sepLen));if(($decoded['content_type']??'')==='text/html')$html=$decoded['text'];elseif(($decoded['content_type']??'')==='text/plain')$plain=$decoded['text'];$images=array_merge($images,$decoded['inline_images']??[]);}if($html!=='')return ['text'=>$html,'plain_text'=>$plain,'content_type'=>'text/html','inline_images'=>$images];if($plain!=='')return ['text'=>$plain,'plain_text'=>$plain,'content_type'=>'text/plain','inline_images'=>$images];return ['text'=>'[This message contains no supported text part.]','plain_text'=>'','content_type'=>'multipart','inline_images'=>$images];}
   $encoding=strtolower(trim((string)($headers['content-transfer-encoding']??'')));if($encoding==='base64'){$decoded=base64_decode(preg_replace('/\s+/','',$body)??'',true);if($decoded!==false)$body=$decoded;}elseif($encoding==='quoted-printable')$body=quoted_printable_decode($body);
   if(preg_match('/charset="?([^";\s]+)"?/i',$type,$cm)&&strtoupper($cm[1])!=='UTF-8'&&function_exists('iconv')){$converted=@iconv($cm[1],'UTF-8//IGNORE',$body);if(is_string($converted))$body=$converted;}
   $contentType=strtolower(strtok($type,';')?:'text/plain');$cid=trim((string)($headers['content-id']??''),' <>');if(str_starts_with($contentType,'image/')&&$cid!==''&&strlen($body)<=3145728)return ['text'=>'','content_type'=>$contentType,'inline_images'=>[$cid=>'data:'.$contentType.';base64,'.base64_encode($body)]];return ['text'=>$body,'content_type'=>$contentType,'inline_images'=>[]];};
  try{
   if(($s['imap_secure']??'ssl')==='starttls'){$cmd('A0','STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('IMAP TLS negotiation failed.');}
   $cmd('A1','LOGIN "'.addcslashes($s['imap_user'],'"\\').'" "'.addcslashes($s['imap_pass'],'"\\').'"');
   $folder=trim($folder);if($folder===''||strlen($folder)>200||preg_match('/[\r\n\x00]/',$folder))throw new InvalidArgumentException('IMAP folder name is invalid.');$select=preg_match('/^[A-Za-z0-9._-]+$/',$folder)?$folder:'"'.addcslashes($folder,'"\\').'"';$cmd('A2','SELECT '.$select);
   $tag='B'.strtoupper(bin2hex(random_bytes(3)));$raw=$cmd($tag,'UID FETCH '.$uid.' (BODY.PEEK[])');$cmd('A9','LOGOUT');fclose($fp);$fp=null;
   if(!preg_match('/\{(\d+)\}\r?\n/',$raw,$literal,PREG_OFFSET_CAPTURE))throw new RuntimeException('IMAP server did not return the full message literal.');
   $length=(int)$literal[1][0];$start=$literal[0][1]+strlen($literal[0][0]);$mime=substr($raw,$start,$length);if(strlen($mime)!==$length)throw new RuntimeException('IMAP message literal was incomplete.');
   $sep=strpos($mime,"\r\n\r\n");$sepLen=4;if($sep===false){$sep=strpos($mime,"\n\n");$sepLen=2;}if($sep===false)throw new RuntimeException('Email message headers are incomplete.');
   $headers=$parseHeaders(substr($mime,0,$sep));$decoded=$decodePart($headers,substr($mime,$sep+$sepLen));$rawContent=trim(str_replace(["\r\n","\r"],"\n",$decoded['text']));$plainText=trim((string)($decoded['plain_text']??''));$truncated=mb_strlen($rawContent)>200000;if($truncated){$rawContent=mb_substr($rawContent,0,200000)."\n\n[Message truncated at 200,000 characters.]";if($plainText!=='')$plainText=mb_substr($plainText,0,200000);}$remoteImagesAvailable=($decoded['content_type']??'')==='text/html'&&stripos($rawContent,'<img')!==false&&stripos($rawContent,'https://')!==false;if(($decoded['content_type']??'')==='text/html'){foreach(array_slice($decoded['inline_images']??[],0,10,true) as $cid=>$dataUri)$rawContent=str_ireplace('cid:'.$cid,$dataUri,$rawContent);if($plainText==='')$plainText=$this->htmlToPlainText($rawContent);$content=$this->sanitizeHtml($rawContent,$allowRemoteImages);}else{$content=$rawContent;if($plainText==='')$plainText=$rawContent;}
   return ['uid'=>$uid,'folder'=>$folder,'subject'=>$headers['subject']??'(no subject)','from'=>$headers['from']??'','to'=>$headers['to']??'','date'=>$headers['date']??'','message_id'=>$headers['message-id']??'','references'=>$headers['references']??'','content_type'=>$decoded['content_type'],'content'=>$content,'plain_text'=>$plainText,'remote_images_available'=>$remoteImagesAvailable,'remote_images_loaded'=>$allowRemoteImages,'size_bytes'=>$length,'truncated'=>$truncated,'read_only'=>true,'message'=>'Fetched on demand using BODY.PEEK; the message was not marked as read.'];
  }catch(\Throwable $e){if(is_resource($fp))fclose($fp);throw $e;}
 }
 public function delete(string $uid,string $folder='INBOX'):array{
  if(!ctype_digit($uid))throw new InvalidArgumentException('Message UID is invalid.');
  $s=$this->settings(true);if(empty($s['imap_host'])||empty($s['imap_user'])||empty($s['imap_pass']))throw new RuntimeException('IMAP settings or credentials are missing.');
  $host=(string)$s['imap_host'];$port=(int)($s['imap_port']??993);$scheme=($s['imap_secure']??'ssl')==='ssl'?'ssl://':'tcp://';
  $fp=stream_socket_client($scheme.$host.':'.$port,$e,$m,5,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));if(!$fp)throw new RuntimeException('IMAP connection failed: '.$m);stream_set_timeout($fp,8);fgets($fp,1024);
  $cmd=function(string $tag,string $line)use($fp){fwrite($fp,$tag.' '.$line."\r\n");$out='';while(($r=fgets($fp,8192))!==false){$out.=$r;if(str_starts_with($r,$tag.' '))break;}if(str_contains($out,$tag.' NO')||str_contains($out,$tag.' BAD'))throw new RuntimeException('IMAP: '.substr($out,0,350));return $out;};
  $quote=static fn(string $value):string=>'"'.addcslashes($value,'"\\').'"';
  try{
   if(($s['imap_secure']??'ssl')==='starttls'){$cmd('D0','STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('IMAP TLS negotiation failed.');}
   $cmd('D1','LOGIN '.$quote((string)$s['imap_user']).' '.$quote((string)$s['imap_pass']));
   $folder=trim($folder);if($folder===''||strlen($folder)>200||preg_match('/[\r\n\x00]/',$folder))throw new InvalidArgumentException('IMAP folder name is invalid.');
   $cmd('D2','SELECT '.$quote($folder));$folders=$cmd('D3','LIST "" "*"');$trash='';
   foreach(preg_split('/\r?\n/',$folders)?:[] as $line){if(!preg_match('/^\* LIST \([^)]*\) [^ ]+ "([^"]+)"$/i',trim($line),$match))continue;$name=stripcslashes($match[1]);if(preg_match('/(?:^|\/)(?:trash|deleted items|deleted)$/i',$name)&&strcasecmp($name,$folder)!==0){$trash=$name;break;}}
   if($trash!==''){
    try{$cmd('D4','UID MOVE '.$uid.' '.$quote($trash));$cmd('D9','LOGOUT');fclose($fp);return ['ok'=>true,'uid'=>$uid,'folder'=>$folder,'action'=>'moved_to_trash','trash_folder'=>$trash];}
    catch(\Throwable $moveError){
     try{$cmd('D5','UID COPY '.$uid.' '.$quote($trash));$cmd('D6','UID STORE '.$uid.' +FLAGS.SILENT (\\Deleted)');try{$cmd('D7','UID EXPUNGE '.$uid);}catch(\Throwable $ignored){}$cmd('D9','LOGOUT');fclose($fp);return ['ok'=>true,'uid'=>$uid,'folder'=>$folder,'action'=>'copied_to_trash_and_marked_deleted','trash_folder'=>$trash];}
     catch(\Throwable $copyError){throw new RuntimeException('Could not move this message to Trash: '.$copyError->getMessage());}
    }
   }
   $cmd('D4','UID STORE '.$uid.' +FLAGS.SILENT (\\Deleted)');$expunged=false;try{$cmd('D5','UID EXPUNGE '.$uid);$expunged=true;}catch(\Throwable $ignored){}
   $cmd('D9','LOGOUT');fclose($fp);return ['ok'=>true,'uid'=>$uid,'folder'=>$folder,'action'=>$expunged?'deleted':'marked_deleted','message'=>$expunged?'Message deleted.':'Message marked as deleted; this server does not expose UID EXPUNGE, so it may remain visible until the mailbox is compacted.'];
  }catch(\Throwable $e){if(is_resource($fp))fclose($fp);throw $e;}
 }
 public function inbox(string $folder='INBOX'):array{
  $s=$this->settings(true);if(empty($s['imap_host']))throw new RuntimeException('Save IMAP settings first.');
  $host=$s['imap_host'];$port=(int)($s['imap_port']??993);$scheme=($s['imap_secure']??'ssl')==='ssl'?'ssl://':'tcp://';
  $fp=stream_socket_client($scheme.$host.':'.$port,$e,$m,5,STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));
  if(!$fp)throw new RuntimeException('IMAP connection failed: '.$m);stream_set_timeout($fp,8);$greeting=fgets($fp,1024);
  $cmd=function(string $tag,string $line)use($fp){fwrite($fp,$tag.' '.$line."\r\n");$out='';while(($r=fgets($fp,4096))!==false){$out.=$r;if(str_starts_with($r,$tag.' '))break;}if(str_contains($out,$tag.' NO')||str_contains($out,$tag.' BAD'))throw new RuntimeException('IMAP: '.substr($out,0,400));return $out;};
  if(($s['imap_secure']??'ssl')==='starttls'){$cmd('A0','STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('IMAP TLS negotiation failed.');}
  $cmd('A1','LOGIN "'.addcslashes($s['imap_user'],'"\\').'" "'.addcslashes($s['imap_pass'],'"\\').'"');
  $foldersRaw=$cmd('A2','LIST "" "*"');
  $folder=trim($folder);if($folder===''||strlen($folder)>200||preg_match('/[\r\n\x00]/',$folder))throw new InvalidArgumentException('IMAP folder name is invalid.');
  $folderNames=[];foreach(preg_split('/\r?\n/',$foldersRaw)?:[] as $line){if(preg_match('/^\* LIST \([^)]*\) (?:NIL|"[^"]*") "([^"]+)"$/i',trim($line),$match)){$name=stripcslashes($match[1]);if($name!=='')$folderNames[]=['name'=>$name];}}
  if(!in_array('INBOX',array_column($folderNames,'name'),true))array_unshift($folderNames,['name'=>'INBOX']);
  $selectName=preg_match('/^[A-Za-z0-9._-]+$/',$folder)?$folder:'"'.addcslashes($folder,'"\\').'"';
  $cmd('A3','SELECT '.$selectName);
  $allSearch=$cmd('A4','UID SEARCH ALL');preg_match('/\* SEARCH(.*)/',$allSearch,$allMatch);
  $unseenSearch=$cmd('A5','UID SEARCH UNSEEN');preg_match('/\* SEARCH(.*)/',$unseenSearch,$unseenMatch);
  $allUids=array_values(array_filter(preg_split('/\s+/',trim($allMatch[1]??''))?:[],static fn($uid)=>ctype_digit($uid)));
  $unseenUids=array_values(array_filter(preg_split('/\s+/',trim($unseenMatch[1]??''))?:[],static fn($uid)=>ctype_digit($uid)));
  $uids=array_slice(array_reverse($allUids),0,30);$messages=[];
  foreach($uids as $i=>$uid){if(!ctype_digit($uid))continue;$raw=$cmd('B'.($i+1),'UID FETCH '.$uid.' (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)] BODY.PEEK[TEXT]<0.800>)');
   preg_match('/^Subject:\s*(.+)$/im',$raw,$sub);preg_match('/^From:\s*(.+)$/im',$raw,$from);preg_match('/^Date:\s*(.+)$/im',$raw,$date);
   $preview='';if(preg_match('/BODY\[TEXT\].*?\r\n(.*?)\r\n\)/s',$raw,$body))$preview=trim(strip_tags($body[1]));
   $subject=trim($sub[1]??'(no subject)');$category=preg_match('/invitation|invite|pair|device|دعوة|جهاز/i',$subject.' '.$preview)?'invitation':'general';
   $messages[]=['id'=>$uid,'subject'=>$subject,'from'=>trim($from[1]??''),'date'=>trim($date[1]??''),'preview'=>substr($preview,0,800),'category'=>$category,'unread'=>in_array($uid,$unseenUids,true)];
  }
  $cmd('A5','LOGOUT');fclose($fp);return ['messages'=>$messages,'folders'=>$folderNames,'folder'=>$folder,'unread_count'=>count($unseenUids),'message_count'=>count($allUids)];
 }
}
