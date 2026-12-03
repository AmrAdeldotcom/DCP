<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Mail\SmtpClient;
use DCP\Infrastructure\Mail\SmtpSettingsStore;
use DCP\Infrastructure\Persistence\CmsRepository;
use DCP\Infrastructure\Security\FileRateLimiter;

final class ContactController
{
    public function __construct(private CmsRepository $cms, private string $dataRoot) {}

    public function form(): never
    {
        $locale=Helpers::locale();
        $error=(string)($_SESSION['dcp_contact_error']??'');
        unset($_SESSION['dcp_contact_error']);
        View::render('public/contact',[
            'locale'=>$locale,'nav'=>$this->cms->navigation($locale),'settings'=>$this->cms->settings(),
            'csrf'=>Session::csrf(),'sent'=>(($_GET['sent']??'')==='1'),'error'=>$error,
            'title'=>$locale==='ar'?'تواصل مع DCP':'Contact DCP',
            'description'=>$locale==='ar'?'تواصل مع فريق منصة DCP.':'Contact the DCP platform team.',
        ],'layouts/public');
    }

    public function submit(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null)) $this->fail('Your session expired. Refresh and try again.');
        if(trim((string)($_POST['website']??''))!=='') Response::redirect('/contact');
        $name=trim((string)($_POST['name']??''));
        $email=strtolower(trim((string)($_POST['email']??'')));
        $subject=trim((string)($_POST['subject']??''));
        $message=trim((string)($_POST['message']??''));
        if(mb_strlen($name)<2||mb_strlen($name)>120||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||mb_strlen($subject)<3||mb_strlen($subject)>160||mb_strlen($message)<10||mb_strlen($message)>5000) {
            $this->fail('Please check your name, email, subject and message, then try again.');
        }
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        $identity=hash_hmac('sha256',$ip,(string)getenv('APP_KEY'));
        $limiter=new FileRateLimiter($this->dataRoot);
        $retry=$limiter->hit('public-contact-form',$identity,5,3600);
        if($retry>0) $this->fail('Too many messages were sent from this network. Please try again later.');
        try {
            $store=new SmtpSettingsStore($this->dataRoot);
            $settings=$store->connectionSettings();
            if((string)($settings['password']??'')==='') $this->fail('The contact mail service is being configured. Please email info@dcp.digipl.com directly for now.');
            $body="New DCP website contact request\n\nName: {$name}\nEmail: {$email}\nSubject: {$subject}\nReceived: ".gmdate('c')."\nRequest ID: ".Helpers::requestId()."\n\nMessage:\n{$message}\n";
            (new SmtpClient())->send($settings,(string)$settings['admin_email'],'[DCP Contact] '.$subject,$body,$email);
        } catch(\Throwable $e) {
            error_log('[DCP contact] Delivery failed: '.$e::class.' request='.Helpers::requestId());
            $this->fail('We could not deliver your message right now. Please email info@dcp.digipl.com directly.');
        }
        Response::redirect('/contact?sent=1');
    }

    private function fail(string $message): never
    {
        $_SESSION['dcp_contact_error']=$message;
        Response::redirect('/contact');
    }
}
