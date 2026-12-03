<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Core\Database;
use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Persistence\CmsRepository;
use DCP\Infrastructure\Persistence\UserRepository;

final class AdminController
{
    public function __construct(private Database $db, private UserRepository $users, private CmsRepository $cms) {}
    public function index(): never
    {
        $id=$this->requireAdmin();
        $stats=['users'=>(int)($this->db->one('SELECT COUNT(*) n FROM users')['n']??0),'devices'=>(int)($this->db->one('SELECT COUNT(*) n FROM devices WHERE revoked_at IS NULL')['n']??0),'operations'=>(int)($this->db->one('SELECT COUNT(*) n FROM cloud_operations')['n']??0)];
        $tab=(string)($_GET['tab']??'pages');if(!in_array($tab,['pages','navigation','settings'],true))$tab='pages';
        View::render('dashboard/admin',['locale'=>Helpers::locale(),'title'=>'Cloud CMS — DCP','stats'=>$stats,'pages'=>$this->cms->pages(),'navigation'=>$this->cms->adminNavigation(),'settings'=>$this->cms->adminSettings(),'tab'=>$tab,'csrf'=>Session::csrf(),'isAdmin'=>true]);
    }
    public function savePage(int $pageId): never
    {
        $actor=$this->requireAdmin();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin');
        $status=($_POST['status']??'draft')==='published'?'published':'draft';
        $data=[];foreach(['title_ar','title_en','content_ar','content_en','meta_description_ar','meta_description_en'] as $key)$data[$key]=trim((string)($_POST[$key]??''));$data['status']=$status;
        $saved=$this->cms->updatePage($pageId,$data,$actor);
        if($saved){$rid=Helpers::requestId();$this->db->execute('INSERT INTO cloud_admin_audit(actor_user_id,action_code,object_type,object_id,details_json,request_id) VALUES(?,?,?,?,?,?)',[$actor,'cms.page.update','page',(string)$pageId,json_encode(['status'=>$status],JSON_UNESCAPED_SLASHES),$rid]);}
        $_SESSION['flash']=$saved?'Page updated.':'No page changes were saved.';Response::redirect('/admin');
    }
    public function saveNavigation(int $itemId): never
    {
        $actor=$this->requireAdmin();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin?tab=navigation');
        $url=trim((string)($_POST['url']??''));if(strlen($url)>500||!preg_match('~^(?:/(?!/)[^\\s]*|https://[A-Za-z0-9.-]+(?::[0-9]{1,5})?(?:/[^\\s]*)?)$~',$url)){$_SESSION['flash']='Invalid navigation URL.';Response::redirect('/admin?tab=navigation');}
        $ok=$this->cms->saveNavigation($itemId,trim((string)($_POST['label_ar']??'')),trim((string)($_POST['label_en']??'')),$url,(int)($_POST['sort_order']??0),($_POST['is_active']??'0')==='1');
        $_SESSION['flash']=$ok?'Navigation item updated.':'Navigation item was not changed.';Response::redirect('/admin?tab=navigation');
    }
    public function saveSetting(string $key): never
    {
        $actor=$this->requireAdmin();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin?tab=settings');
        $value=trim((string)($_POST['setting_value']??''));if(strlen($value)>1000){$_SESSION['flash']='Setting value is too long.';Response::redirect('/admin?tab=settings');}if($key==='default_locale'&&!in_array($value,['ar','en'],true))$value='en';if($key==='map_public_enabled'&&!in_array($value,['0','1'],true))$value='0';
        $ok=$this->cms->saveSetting($key,$value,$actor);$_SESSION['flash']=$ok?'Setting updated.':'Setting was not changed.';Response::redirect('/admin?tab=settings');
    }
    private function requireAdmin(): int
    {
        $id=Session::userId();if(!$id)Response::redirect('/login');
        if(!in_array($this->users->role($id),['owner_admin','admin'],true)){http_response_code(403);View::render('public/not-found',['locale'=>Helpers::locale(),'title'=>'Access denied']);}
        return $id;
    }
}
