<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Http\Responses\JsonResponse;
use Dcp\Services\AuditService;
use Dcp\Services\MailAssistantService;
final class MailController
{
    public function __construct(private \MailService $mail,private MailAssistantService $assistant,private AuditService $audit){}
    private function data():array{$d=json_decode((string)file_get_contents('php://input'),true);return is_array($d)?$d:[];}
    private function csrf():void{$expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('Invalid security token. Refresh DCP and retry.');}
    private function error(\Throwable $e):never{(new JsonResponse(['error'=>$e->getMessage()],$e instanceof \InvalidArgumentException?400:409))->send();}
    public function save():never{try{$this->csrf();$this->mail->save($this->data());$this->audit->record('mail.settings.saved');(new JsonResponse(['ok'=>true,'mail'=>$this->mail->settings()]))->send();}catch(\Throwable $e){$this->error($e);}}
    public function test():never{try{$this->csrf();$d=$this->data();$type=(string)($d['type']??'smtp');$result=match($type){'imap'=>$this->mail->inbox((string)($d['folder']??'INBOX')),'imap-auth'=>$this->mail->testImap(),default=>$this->mail->testSmtp()};if(isset($result['messages']))$this->mail->cacheInbox($result['messages']);(new JsonResponse($result))->send();}catch(\Throwable $e){$this->error($e);}}
    public function inbox():never{try{$result=$this->mail->inbox((string)($_GET['folder']??'INBOX'));$this->mail->cacheInbox($result['messages']);(new JsonResponse($result))->send();}catch(\Throwable $e){$this->error($e);}}
    public function message():never{try{$result=$this->mail->message((string)($_GET['uid']??''),(string)($_GET['folder']??'INBOX'),($_GET['remote_images']??'0')==='1');(new JsonResponse($result))->send();}catch(\Throwable $e){$this->error($e);}}
    public function delete():never{try{$this->csrf();$d=$this->data();if(($d['confirmed']??false)!==true)throw new \RuntimeException('Explicit confirmation is required before deleting an email.');$uid=(string)($d['uid']??'');$folder=(string)($d['folder']??'INBOX');$result=$this->mail->delete($uid,$folder);$this->audit->record('mail.message.deleted',['uid'=>$uid,'folder'=>$folder,'action'=>$result['action']??'unknown']);(new JsonResponse($result))->send();}catch(\Throwable $e){$this->error($e);}}
    public function summarize():never{try{$this->csrf();(new JsonResponse($this->assistant->summarize($this->data())))->send();}catch(\Throwable $e){$this->error($e);}}
    public function draft():never{try{$this->csrf();(new JsonResponse($this->assistant->draft($this->data())))->send();}catch(\Throwable $e){$this->error($e);}}
    public function send():never{try{$this->csrf();$d=$this->data();if(($d['confirmed']??false)!==true)throw new \RuntimeException('Explicit user confirmation is required before sending email.');$to=trim((string)($d['to']??''));$subject=trim((string)($d['subject']??''));$body=(string)($d['body']??'');if(strlen($body)>100000)throw new \InvalidArgumentException('Email body exceeds the 100 KB limit.');$thread=['in_reply_to'=>trim((string)($d['in_reply_to']??'')),'references'=>trim((string)($d['references']??''))];$this->mail->send($to,$subject,$body,null,$thread);$this->audit->record('mail.sent',['to'=>$to,'subject'=>mb_substr($subject,0,160)]);$this->mail->notify('Email sent','DCP sent an email to '.$to.'.','success');(new JsonResponse(['ok'=>true]))->send();}catch(\Throwable $e){$this->error($e);}}
}
