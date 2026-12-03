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
use DCP\Infrastructure\Mail\SmtpClient;
use DCP\Infrastructure\Mail\SmtpSettingsStore;

final class AdminController
{
    public function __construct(private Database $db, private UserRepository $users, private CmsRepository $cms, private string $dataRoot) {}
    public function index(): never
    {
        $id=$this->requireAdmin();
        $canManageMail=$id===1&&$this->users->role($id)==='owner_admin';
        $canManageIntegrations=$canManageMail;
        $stats=['users'=>(int)($this->db->one('SELECT COUNT(*) n FROM users')['n']??0),'devices'=>(int)($this->db->one('SELECT COUNT(*) n FROM devices WHERE revoked_at IS NULL')['n']??0),'operations'=>(int)($this->db->one('SELECT COUNT(*) n FROM cloud_operations')['n']??0)];
        $tab=(string)($_GET['tab']??'pages');if(!in_array($tab,['pages','navigation','settings','mail','integrations'],true))$tab='pages';
        if($tab==='mail'||$tab==='integrations')$this->requireOwnerAdmin();
        $mailSettings=$tab==='mail'?(new SmtpSettingsStore($this->dataRoot))->publicSettings():[];
        $integrations=[];
        if($tab==='integrations'){$q=$this->db->pdo()->prepare('SELECT g.id,g.client_id,c.client_name,g.scopes_json,g.consented_at,g.revoked_at,g.expires_at FROM oauth_consent_grants g JOIN oauth_clients c ON c.client_id=g.client_id WHERE g.user_id=? ORDER BY g.consented_at DESC LIMIT 50');$q->execute([$id]);$integrations=$q->fetchAll(\PDO::FETCH_ASSOC);}
        View::render('dashboard/admin',['locale'=>Helpers::locale(),'title'=>'Cloud CMS — DCP','stats'=>$stats,'pages'=>$this->cms->pages(),'navigation'=>$this->cms->adminNavigation(),'settings'=>$this->cms->adminSettings(),'mailSettings'=>$mailSettings,'integrations'=>$integrations,'canManageMail'=>$canManageMail,'canManageIntegrations'=>$canManageIntegrations,'tab'=>$tab,'csrf'=>Session::csrf(),'isAdmin'=>true]);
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
    public function revokeIntegration(): never
    {
        $actor=$this->requireOwnerAdmin();
        if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin?tab=integrations');
        $id=trim((string)($_POST['consent_id']??''));
        if(!preg_match('/^[a-f0-9-]{36}$/i',$id)){$_SESSION['flash']='Invalid integration consent ID.';Response::redirect('/admin?tab=integrations');}
        $this->db->pdo()->beginTransaction();
        try{
            $q=$this->db->pdo()->prepare('UPDATE oauth_consent_grants SET revoked_at=CURRENT_TIMESTAMP WHERE id=? AND user_id=? AND revoked_at IS NULL');$q->execute([$id,$actor]);
            if($q->rowCount()>0){
                $q=$this->db->pdo()->prepare('UPDATE oauth_access_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE consent_id=? AND revoked_at IS NULL');$q->execute([$id]);
                $q=$this->db->pdo()->prepare('UPDATE oauth_refresh_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE consent_id=? AND revoked_at IS NULL');$q->execute([$id]);
                $this->db->execute('INSERT INTO cloud_admin_audit(actor_user_id,action_code,object_type,object_id,details_json,request_id) VALUES(?,?,?,?,?,?)',[$actor,'oauth.consent.revoke','oauth_consent',$id,json_encode(['revoked'=>true],JSON_UNESCAPED_SLASHES),Helpers::requestId()]);
                $_SESSION['flash']='AI integration access and its tokens have been revoked.';
            }else{$_SESSION['flash']='No active integration consent was found.';}
            $this->db->pdo()->commit();
        }catch(\Throwable $e){if($this->db->pdo()->inTransaction())$this->db->pdo()->rollBack();error_log('[DCP OAuth] Consent revocation failed: '.$e::class.' request='.Helpers::requestId());$_SESSION['flash']='The integration could not be revoked. Please retry.';}
        Response::redirect('/admin?tab=integrations');
    }
    public function saveMailSettings(): never
    {
        $actor=$this->requireOwnerAdmin();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin?tab=mail');
        try {
            $saved=(new SmtpSettingsStore($this->dataRoot))->save($_POST);
            $rid=Helpers::requestId();
            $this->db->execute('INSERT INTO cloud_admin_audit(actor_user_id,action_code,object_type,object_id,details_json,request_id) VALUES(?,?,?,?,?,?)',[$actor,'mail.smtp.settings.update','mail_transport','titan',json_encode(['host'=>$saved['host'],'port'=>$saved['port'],'username'=>$saved['username'],'password_configured'=>$saved['has_password']],JSON_UNESCAPED_SLASHES),$rid]);
            $_SESSION['flash']=$saved['has_password']?'Titan SMTP settings saved securely.':'SMTP settings saved. Enter a newly rotated mailbox password to enable sending.';
        } catch(\Throwable $e) { error_log('[DCP mail settings] Save failed: '.$e::class.' request='.Helpers::requestId()); $_SESSION['flash']='SMTP settings could not be saved. Check the values and protected storage.'; }
        Response::redirect('/admin?tab=mail');
    }
    public function testMailConnection(): never
    {
        $actor=$this->requireOwnerAdmin();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/admin?tab=mail');
        try {
            $settings=(new SmtpSettingsStore($this->dataRoot))->connectionSettings();
            (new SmtpClient())->testConnection($settings);
            $this->db->execute('INSERT INTO cloud_admin_audit(actor_user_id,action_code,object_type,object_id,details_json,request_id) VALUES(?,?,?,?,?,?)',[$actor,'mail.smtp.connection.test','mail_transport','titan',json_encode(['ok'=>true],JSON_UNESCAPED_SLASHES),Helpers::requestId()]);
            $_SESSION['flash']='Titan SMTP authentication succeeded. No email was sent.';
        } catch(\Throwable $e) { error_log('[DCP mail test] Failed: '.$e::class.' request='.Helpers::requestId()); $_SESSION['flash']='SMTP connection test failed. Verify that the mailbox password has been rotated and saved.'; }
        Response::redirect('/admin?tab=mail');
    }
    private function requireOwnerAdmin(): int
    {
        $id=Session::userId();
        if($id!==1||$this->users->role($id)!=='owner_admin'){http_response_code(403);View::render('public/not-found',['locale'=>Helpers::locale(),'title'=>'Access denied']);}
        return $id;
    }
    private function requireAdmin(): int
    {
        $id=Session::userId();if(!$id)Response::redirect('/login');
        if(!in_array($this->users->role($id),['owner_admin','admin'],true)){http_response_code(403);View::render('public/not-found',['locale'=>Helpers::locale(),'title'=>'Access denied']);}
        return $id;
    }
}
