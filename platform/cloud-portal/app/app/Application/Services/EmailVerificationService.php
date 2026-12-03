<?php
declare(strict_types=1);
namespace DCP\Application\Services;

use DCP\Core\Database;
use DCP\Infrastructure\Mail\SmtpClient;
use DCP\Infrastructure\Mail\SmtpSettingsStore;
use DCP\Infrastructure\Persistence\UserRepository;
use DCP\Infrastructure\Security\FileRateLimiter;

final class EmailVerificationService
{
    private SmtpSettingsStore $settings;
    private string $dataRoot;

    public function __construct(private Database $db, private UserRepository $users, string $dataRoot)
    {
        $this->dataRoot = $dataRoot;
        $this->settings = new SmtpSettingsStore($dataRoot);
    }

    public function ready(): bool
    {
        $settings=$this->settings->connectionSettings();
        return (string)($settings['password']??'') !== '';
    }

    public function issue(int $userId, string $email, string $displayName): void
    {
        $settings=$this->settings->connectionSettings();
        if((string)($settings['password']??'')==='') throw new \RuntimeException('Registration email delivery is not configured.');
        $token=bin2hex(random_bytes(32));
        $hash=hash_hmac('sha256',$token,(string)getenv('APP_KEY'));
        $changed=$this->db->execute('UPDATE users SET email_verification_token_hash=?,email_verification_expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR) WHERE id=? AND email_verified_at IS NULL',[$hash,$userId]);
        if($changed!==1) throw new \RuntimeException('The verification request could not be prepared.');
        $url='https://dcp.digipl.com/verify-email?token='.rawurlencode($token);
        $name=trim(preg_replace('/[\r\n]+/',' ',$displayName)??'there');
        $body="Hello {$name},\n\nVerify your DCP account using the link below. This link expires in 24 hours and can be used once.\n\n{$url}\n\nIf you did not create this account, you can ignore this email.\n\nDCP Official Platform\nhttps://dcp.digipl.com\n";
        (new SmtpClient())->send($settings,$email,'Verify your DCP account',$body);
    }

    public function resend(string $email): void
    {
        $email=strtolower(trim($email));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)) return;
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        $identity=hash_hmac('sha256',$ip.'|'.$email,(string)getenv('APP_KEY'));
        if((new FileRateLimiter($this->dataRoot))->hit('email-verification-resend',$identity,3,3600)>0) return;
        $user=$this->users->byEmail($email);
        if(!$user||!empty($user['email_verified_at'])) return;
        $this->issue((int)$user['id'],(string)$user['email'],(string)$user['display_name']);
    }

    public function verify(string $token): bool
    {
        if(!preg_match('/^[a-f0-9]{64}$/',$token)) return false;
        $hash=hash_hmac('sha256',$token,(string)getenv('APP_KEY'));
        $user=$this->db->one('SELECT id FROM users WHERE email_verification_token_hash=? AND email_verification_expires_at>NOW() AND email_verified_at IS NULL LIMIT 1',[$hash]);
        if(!$user) return false;
        return $this->db->execute('UPDATE users SET email_verified_at=NOW(),email_verification_token_hash=NULL,email_verification_expires_at=NULL WHERE id=? AND email_verification_token_hash=? AND email_verification_expires_at>NOW() AND email_verified_at IS NULL',[(int)$user['id'],$hash])===1;
    }
}
