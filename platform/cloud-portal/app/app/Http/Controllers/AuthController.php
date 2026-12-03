<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Application\Services\AuthService;
use DCP\Application\Services\EmailVerificationService;
use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Persistence\OperationRepository;
use DCP\Infrastructure\Persistence\UserRepository;

final class AuthController
{
    public function __construct(private AuthService $auth, private UserRepository $users, private OperationRepository $operations, private EmailVerificationService $verification) {}

    public function loginForm(): never
    {
        if(Session::userId()){if(!empty($_SESSION['dcp_oauth_request']))Response::redirect('/oauth/authorize?resume=1');Response::redirect('/dashboard');}
        View::render('auth/login',['locale'=>Helpers::locale(),'title'=>'Sign in — DCP','error'=>null,'csrf'=>Session::csrf()],'layouts/auth');
    }

    public function login(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))$this->fail('Your session expired. Refresh and try again.');
        try{$id=$this->auth->login((string)($_POST['email']??''),(string)($_POST['password']??''));}
        catch(\InvalidArgumentException|\DomainException $e){$this->fail($e->getMessage());}
        catch(\Throwable $e){error_log('[DCP auth] Unexpected authentication failure: '.$e::class.' request='.Helpers::requestId());$this->fail('We could not complete the request. Please try again shortly.');}
        if(!$id)$this->fail('Email or password is incorrect.');
        Session::login($id);
        $this->operations->record($id,null,'web.login','web',200,0,Helpers::requestId());
        if(!empty($_SESSION['dcp_oauth_request']))Response::redirect('/oauth/authorize?resume=1');
        Response::redirect('/dashboard');
    }

    public function registerForm(): never
    {
        if(Session::userId()){if(!empty($_SESSION['dcp_oauth_request']))Response::redirect('/oauth/authorize?resume=1');Response::redirect('/dashboard');}
        View::render('auth/register',['locale'=>Helpers::locale(),'title'=>'Create account — DCP','error'=>null,'csrf'=>Session::csrf()],'layouts/auth');
    }

    public function register(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))$this->fail('Your session expired. Refresh and try again.');
        try{$mailReady=$this->verification->ready();}
        catch(\Throwable $e){$mailReady=false;error_log('[DCP verification] Mail readiness check failed: '.$e::class.' request='.Helpers::requestId());}
        if(!$mailReady)$this->fail('Account registration is temporarily unavailable while the verification email service is being configured. Please try again later.');
        $email=strtolower(trim((string)($_POST['email']??'')));
        $name=trim((string)($_POST['display_name']??''));
        try{$id=$this->auth->register($email,(string)($_POST['password']??''),$name);}
        catch(\InvalidArgumentException|\DomainException $e){$this->fail($e->getMessage());}
        catch(\Throwable $e){error_log('[DCP auth] Unexpected registration failure: '.$e::class.' request='.Helpers::requestId());$this->fail('We could not complete the request. Please try again shortly.');}
        try{$this->verification->issue($id,$email,$name);}
        catch(\Throwable $e){error_log('[DCP verification] Initial delivery failed: '.$e::class.' request='.Helpers::requestId());$_SESSION['verification_notice']='Your account was created but the verification message could not be delivered. Use the resend form below.';}
        $this->operations->record($id,null,'web.register.pending','web',202,0,Helpers::requestId());
        Response::redirect('/verify-email?pending=1');
    }

    public function verifyEmail(): never
    {
        $token=(string)($_GET['token']??'');
        $success=$token!==''&&$this->verification->verify($token);
        $notice=(string)($_SESSION['verification_notice']??'');
        unset($_SESSION['verification_notice']);
        View::render('auth/verify',['locale'=>Helpers::locale(),'title'=>'Verify your email — DCP','success'=>$success,'pending'=>!$success,'resent'=>(($_GET['resent']??'')==='1'),'notice'=>$notice,'csrf'=>Session::csrf()],'layouts/auth');
    }

    public function resendVerification(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/verify-email?pending=1');
        try{$this->verification->resend((string)($_POST['email']??''));}
        catch(\Throwable $e){error_log('[DCP verification] Resend failed: '.$e::class.' request='.Helpers::requestId());}
        Response::redirect('/verify-email?pending=1&resent=1');
    }

    public function logout(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/dashboard');
        $id=Session::userId();if($id)$this->operations->record($id,null,'web.logout','web',200,0,Helpers::requestId());
        unset($_SESSION['dcp_oauth_request']);Session::logout();Response::redirect('/');
    }

    private function fail(string $message): never
    {
        $path=($_SERVER['REQUEST_URI']??'/login');$isRegister=str_starts_with($path,'/register');
        View::render($isRegister?'auth/register':'auth/login',['locale'=>Helpers::locale(),'title'=>$isRegister?'Create account — DCP':'Sign in — DCP','error'=>$message,'csrf'=>Session::csrf()],'layouts/auth');
    }
}
