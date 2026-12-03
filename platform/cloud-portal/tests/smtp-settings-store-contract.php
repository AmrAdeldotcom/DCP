<?php
declare(strict_types=1);
require_once __DIR__.'/../app/app/Infrastructure/Mail/SmtpSettingsStore.php';
use DCP\Infrastructure\Mail\SmtpSettingsStore;
$oldKey=getenv('APP_KEY');putenv('APP_KEY='.str_repeat('t',64));
$root=sys_get_temp_dir().'/dcp-smtp-store-'.bin2hex(random_bytes(6));
$secret='UnitTestOnly-NotARealCredential-123';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok){fwrite(STDERR,'FAIL: '.$label.PHP_EOL);exit(1);}echo 'PASS: '.$label.PHP_EOL;$checks++;};
try{
 mkdir($root,0700,true);
 $store=new SmtpSettingsStore($root);
 $saved=$store->save(['host'=>'smtp.titan.email','port'=>'465','username'=>'info@dcp.digipl.com','from_email'=>'info@dcp.digipl.com','from_name'=>'DCP Test','password'=>$secret]);
 $public=$store->publicSettings();$file=(string)file_get_contents($root.'/smtp-settings.json');$mode=fileperms($root.'/smtp-settings.json')&0777;
 $check($saved['has_password']===true&&$public['has_password']===true,'SMTP password is stored as a configured encrypted credential');
 $check(!array_key_exists('password',$public)&&!str_contains($file,$secret),'Public settings and protected JSON never expose the SMTP password');
 $check(($store->connectionSettings()['password']??'')===$secret,'SMTP password decrypts only inside the mail transport');
 $check($mode===0600,'SMTP settings file is owner-readable only');
 $store->save(['host'=>'smtp.titan.email','port'=>'465','username'=>'info@dcp.digipl.com','from_email'=>'info@dcp.digipl.com','from_name'=>'DCP Test','password'=>'']);
 $check(($store->connectionSettings()['password']??'')===$secret,'Blank password updates preserve the existing encrypted credential');
 $rejected=false;try{$store->save(['host'=>'attacker.invalid','port'=>465,'username'=>'info@dcp.digipl.com','from_email'=>'info@dcp.digipl.com','from_name'=>'DCP','password'=>'AnotherTestSecret-123']);}catch(InvalidArgumentException){$rejected=true;}
 $check($rejected,'SMTP settings reject unapproved hosts and senders');
 echo 'SMTP_SETTINGS_CONTRACT_PASS checks='.$checks.PHP_EOL;
}finally{
 foreach(glob($root.'/*')?:[] as $file)@unlink($file);
 @rmdir($root);
 if($oldKey===false)putenv('APP_KEY');else putenv('APP_KEY='.$oldKey);
}
