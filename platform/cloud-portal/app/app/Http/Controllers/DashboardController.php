<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Persistence\DeviceRepository;
use DCP\Infrastructure\Persistence\OperationRepository;
use DCP\Infrastructure\Persistence\UserRepository;

final class DashboardController
{
    public function __construct(private UserRepository $users, private DeviceRepository $devices, private OperationRepository $operations) {}
    public function index(): never
    {
        $id=$this->requireUser();$user=$this->users->byId($id);
        View::render('dashboard/index',['locale'=>Helpers::locale(),'title'=>'Overview — DCP','user'=>$user,'devices'=>$this->devices->listForUser($id),'connections'=>$this->devices->connectionSummary($id),'usage'=>$this->operations->summary($id),'csrf'=>Session::csrf(),'isAdmin'=>in_array($this->users->role($id),['owner_admin','admin'],true)]);
    }
    public function devices(): never
    {
        $id=$this->requireUser();
        View::render('dashboard/devices',['locale'=>Helpers::locale(),'title'=>'Devices & Connections — DCP','devices'=>$this->devices->listForUser($id),'connections'=>$this->devices->connectionSummary($id),'requests'=>$this->devices->pendingRequests($id),'csrf'=>Session::csrf(),'isAdmin'=>in_array($this->users->role($id),['owner_admin','admin'],true)]);
    }
    public function operations(): never
    {
        $id=$this->requireUser();
        View::render('dashboard/operations',['locale'=>Helpers::locale(),'title'=>'Operations — DCP','usage'=>$this->operations->summary($id),'items'=>$this->operations->recent($id),'csrf'=>Session::csrf(),'isAdmin'=>in_array($this->users->role($id),['owner_admin','admin'],true)]);
    }
    public function revokeDevice(string $deviceId): never
    {
        $id=$this->requireUser();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/dashboard/devices');
        $ok=$this->devices->revoke($id,$deviceId);
        $this->operations->record($id,$deviceId,'device.revoke','web',$ok?200:404,0,Helpers::requestId());
        $_SESSION['flash']=$ok?'Device revoked.':'Device not found.';Response::redirect('/dashboard/devices');
    }
    public function revokeConnection(int $pairingId): never
    {
        $id=$this->requireUser();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/dashboard/devices');
        $ok=$this->devices->revokePairing($id,$pairingId);$this->operations->record($id,null,'connection.revoke','web',$ok?200:404,0,Helpers::requestId());
        $_SESSION['flash']=$ok?'Connection revoked.':'Connection not found.';Response::redirect('/dashboard/devices');
    }
    public function mapVisibility(string $deviceId): never
    {
        $id=$this->requireUser();if(!Session::verifyCsrf($_POST['csrf']??null))Response::redirect('/dashboard/devices');
        $enabled=($_POST['map_public']??'0')==='1';$ok=$this->devices->setMapVisibility($id,$deviceId,$enabled);
        $this->operations->record($id,$deviceId,'device.map_visibility','web',$ok?200:404,0,Helpers::requestId());
        $_SESSION['flash']=$ok?($enabled?'Public map visibility enabled. A marker appears after the next device heartbeat.':'Public map visibility disabled.'):'Device not found.';
        Response::redirect('/dashboard/devices');
    }
    private function requireUser(): int
    {
        $id=Session::userId();if(!$id)Response::redirect('/login');return $id;
    }
}
