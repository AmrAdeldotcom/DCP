<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Application\UseCases\GetConversationOutline;
use Dcp\Application\UseCases\GetConversationMessages;
use Dcp\Application\UseCases\GetConversationChapter;
use Dcp\Application\UseCases\SearchConversationMemory;
use Dcp\Application\UseCases\VerifyConversationMemoryReadBack;
use Dcp\Http\Responses\JsonResponse;
final class ChatMemoryController
{
    public function __construct(private GetConversationOutline $outline,private GetConversationMessages $messages,private GetConversationChapter $chapter,private SearchConversationMemory $search,private VerifyConversationMemoryReadBack $verify){}
    public function outline(string $id):never
    {
        try{(new JsonResponse(['ok'=>true,'outline'=>$this->outline->execute($id)]))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],404))->send();}
    }
    public function messages(string $id):never
    {
        try{$after=max(0,(int)($_GET['after']??0));$limit=max(1,min(100,(int)($_GET['limit']??50)));(new JsonResponse(['ok'=>true]+$this->messages->execute($id,$after,$limit)))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],404))->send();}
    }
    public function chapter(string $id,string $chapterId):never
    {
        try{(new JsonResponse(['ok'=>true]+$this->chapter->execute($id,$chapterId)))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],404))->send();}
    }
    public function verify(string $id):never
    {
        try{$result=$this->verify->execute($id);(new JsonResponse(['ok'=>$result['ok'],'verification'=>$result],$result['ok']?200:409))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],404))->send();}
    }
    public function search():never
    {
        try{$q=(string)($_GET['q']??'');$limit=max(1,min(50,(int)($_GET['limit']??20)));(new JsonResponse(['ok'=>true]+$this->search->execute($q,$limit)))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],409))->send();}
    }
}
