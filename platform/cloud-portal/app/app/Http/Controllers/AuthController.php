<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Application\Services\AuthService;
use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Persistence\OperationRepository;
use DCP\Infrastructure\Persistence\UserRepository;

final class AuthController
{
    public function __construct(private AuthService $auth, private UserRepository $users, private OperationRepository $operations) {}
    public function loginForm(): never
    {
        if(Session::userId())Response::redirect('/dashboard');
        View::render('auth/login',['locale'=>Helpers::locale(),'title'=>'Sign in — DCP','error'=>null,'csrf'=>Session::csrf()],'layouts/auth');
    }
    public function login(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))$this->fail('Your session expired. Refresh and try again.');
        try{$id=$this->auth->login((string)($_POST['email']??''),(string)($_POST['password']??''));}
        catch(\InvalidArgumentException|\DomainException $e){$this->fail($e->getMessage());}catch(\Throwable $e){error_log('[DCP auth] Unexpected authentication failure: ' . $e::class . ' request=' . Helpers::requestId());$this->fail('We could not complete the request. Please try again shortly.');}
        if(!$id)$this->fail('Email or password is incorrect.');
        Session::login($id);
        $this->operations->record($id,null,'web.login','web',200,0,Helpers::requestId());
        Response::redirect('/dashboard');
    }
    public function registerForm(): never
    {
        if(Session::userId())Response::redirect('/dashboard');
        View::render('auth/register',['locale'=>Helpers::locale(),'title'=>'Create account — DCP','error'=>null,'csrf'=>Session::csrf()],'layouts/auth');
    }
    public function register(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))$this->fail('Your session expired. Refresh and try again.');
        try{$id=$this->auth->register((string)($_POST['email']??''),(string)($_POST['password']??''),(string)($_POST['display_name']??''));}
        catch(\InvalidArgumentException|\DomainException $e){$this->fail($e->getMessage());}catch(\Throwable $e){error_log('[DCP auth] Unexpected authentication failure: ' . $e::class . ' request=' . Helpers::requestId());$this->fail('We could not complete the request. Please try again shortly.');}
        Session::login($id);
        $this->operations->record($id,null,'web.register','web',201,0,Helpers::requestId());
        Response::redirect('/dashboard');
    }
    public function logout(): never
    {
        if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/dashboard');
        $id=Session::userId();if($id)$this->operations->record($id,null,'web.logout','web',200,0,Helpers::requestId());
        Session::logout();Response::redirect('/');
    }
    private function fail(string $message): never
    {
        $path=($_SERVER['REQUEST_URI']??'/login');$isRegister=str_starts_with($path,'/register');
        View::render($isRegister?'auth/register':'auth/login',['locale'=>Helpers::locale(),'title'=>$isRegister?'Create account — DCP':'Sign in — DCP','error'=>$message,'csrf'=>Session::csrf()],'layouts/auth');
    }
}
