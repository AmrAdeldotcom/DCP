<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Application\UseCases\ListChatSessions;
use Dcp\Application\UseCases\DeleteChatSession;
use Dcp\Application\UseCases\DeleteAllChatSessions;
use Dcp\Http\Responses\JsonResponse;
final class ChatSessionController
{
    public function __construct(private ListChatSessions $listSessions,private DeleteChatSession $deleteSession,private DeleteAllChatSessions $deleteAllSessions) {}
    public function index(): never { (new JsonResponse(['sessions'=>$this->listSessions->execute(100)]))->send(); }
    private function requireCsrf(): void
    {
        $expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');
        if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('CSRF validation failed. Refresh DCP and try again.');
    }
    public function delete(string $id): never
    {
        try{$this->requireCsrf();$deleted=$this->deleteSession->execute($id);if(!$deleted){(new JsonResponse(['error'=>'Conversation not found or already deleted.'],404))->send();}(new JsonResponse(['ok'=>true,'deleted'=>true]))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],$e instanceof \InvalidArgumentException?400:409))->send();}
    }
    public function clear(): never
    {
        try{$this->requireCsrf();$count=$this->deleteAllSessions->execute();(new JsonResponse(['ok'=>true,'deleted_count'=>$count]))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],409))->send();}
    }
}
