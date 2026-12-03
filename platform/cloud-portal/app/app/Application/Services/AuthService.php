<?php
declare(strict_types=1);
namespace DCP\Application\Services;

use DCP\Core\Database;
use DCP\Infrastructure\Persistence\UserRepository;
use PDOException;

final class AuthService
{
    public function __construct(private Database $db, private UserRepository $users) {}
    public function register(string $email, string $password, string $name): int
    {
        $email = strtolower(trim($email)); $name = trim($name);
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) throw new \InvalidArgumentException('Enter a valid email address.');
        if (strlen($password)<12 || strlen($password)>200) throw new \InvalidArgumentException('Password must be at least 12 characters.');
        if (mb_strlen($name)<2 || mb_strlen($name)>120) throw new \InvalidArgumentException('Enter your display name.');
        $this->limit('register',10,900);
        try { return $this->users->create($email,$password,$name); }
        catch (PDOException $e) { if ($e->getCode()==='23000') throw new \DomainException('An account with this email already exists.'); throw $e; }
    }
    public function login(string $email, string $password): ?int
    {
        $email = strtolower(trim($email)); $this->limit('login',10,900);
        $user = $this->users->byEmail($email);
        if (!$user || !password_verify($password,(string)$user['password_hash'])) return null;
        if (empty($user['email_verified_at'])) throw new \DomainException('Please verify your email address before signing in.');
        if (password_needs_rehash((string)$user['password_hash'],PASSWORD_DEFAULT)) $this->users->updatePasswordHash((int)$user['id'],password_hash($password,PASSWORD_DEFAULT));
        return (int)$user['id'];
    }
    private function limit(string $bucket, int $max, int $window): void
    {
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');$slot=intdiv(time(),$window);
        $key=hash_hmac('sha256','web-'.$bucket.'|'.$ip.'|'.$slot,(string)getenv('APP_KEY'));
        $this->db->execute('INSERT INTO api_rate_limits(bucket_key,hits,expires_at) VALUES(?,1,FROM_UNIXTIME(?)) ON DUPLICATE KEY UPDATE hits=hits+1',[$key,($slot+1)*$window]);
        $row=$this->db->one('SELECT hits FROM api_rate_limits WHERE bucket_key=?',[$key]);
        if ((int)($row['hits']??0)>$max) throw new \DomainException('Too many attempts. Please try again later.');
    }
}
