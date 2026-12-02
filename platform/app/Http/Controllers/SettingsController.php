<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Http\Responses\JsonResponse;
use Dcp\Services\SettingsService;
final class SettingsController
{
    public function __construct(private SettingsService $settings,private \MailService $mail,private string $terminalRoot){}
    public function index():never{$data=$this->settings->preferences();$data['mail']=$this->mail->settings();$data['terminal_root']=$this->terminalRoot;(new JsonResponse($data))->send();}
    private function csrf():void{$expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('Invalid security token. Refresh DCP and retry.');}
    public function save():never
    {
        try{$this->csrf();$raw=file_get_contents('php://input');$data=json_decode((string)$raw,true);if(!is_array($data))throw new \InvalidArgumentException('Settings request must be a JSON object.');$this->settings->savePreferences($data);(new JsonResponse(['ok'=>true]))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],$e instanceof \InvalidArgumentException?400:409))->send();}
    }
}
