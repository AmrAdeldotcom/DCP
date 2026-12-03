<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Mail;

final class SmtpSettingsStore
{
    private string $path;
    private string $key;
    private const DEFAULTS = [
        'host' => 'smtp.titan.email',
        'port' => 465,
        'security' => 'ssl',
        'username' => 'info@dcp.digipl.com',
        'from_email' => 'info@dcp.digipl.com',
        'from_name' => 'DCP Official Platform',
        'admin_email' => 'dcp@AmrAdel.com',
    ];

    public function __construct(string $dataRoot)
    {
        $this->path = rtrim($dataRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'smtp-settings.json';
        $appKey = (string)getenv('APP_KEY');
        if (strlen($appKey) < 32) throw new \RuntimeException('DCP Cloud application key is unavailable.');
        $this->key = hash_hmac('sha256', 'dcp-cloud-smtp-settings-v1', $appKey, true);
    }

    private function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 29) return '';
        $nonce = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, 'DCP SMTP v1');
        return is_string($plain) ? $plain : '';
    }

    private function encrypt(string $plain): string
    {
        if ($plain === '') return '';
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, 'DCP SMTP v1');
        if (!is_string($cipher) || strlen($tag) !== 16) throw new \RuntimeException('Could not protect the SMTP credential.');
        return base64_encode($nonce . $tag . $cipher);
    }

    private function readRaw(): array
    {
        $raw = @file_get_contents($this->path);
        if (!is_string($raw) || $raw === '') return self::DEFAULTS + ['password_enc' => ''];
        $data = json_decode($raw, true);
        if (!is_array($data)) throw new \RuntimeException('Protected SMTP settings are unreadable.');
        return array_replace(self::DEFAULTS, $data);
    }

    public function publicSettings(): array
    {
        $data = $this->readRaw();
        return [
            'host' => (string)$data['host'],
            'port' => (int)$data['port'],
            'security' => (string)$data['security'],
            'username' => (string)$data['username'],
            'from_email' => (string)$data['from_email'],
            'from_name' => (string)$data['from_name'],
            'admin_email' => (string)$data['admin_email'],
            'has_password' => (string)($data['password_enc'] ?? '') !== '',
        ];
    }

    public function connectionSettings(): array
    {
        $data = $this->readRaw();
        $data['password'] = $this->decrypt((string)($data['password_enc'] ?? ''));
        unset($data['password_enc']);
        return $data;
    }

    public function save(array $input): array
    {
        $current = $this->readRaw();
        $host = strtolower(trim((string)($input['host'] ?? self::DEFAULTS['host'])));
        $port = (int)($input['port'] ?? self::DEFAULTS['port']);
        $username = strtolower(trim((string)($input['username'] ?? self::DEFAULTS['username'])));
        $from = strtolower(trim((string)($input['from_email'] ?? self::DEFAULTS['from_email'])));
        $fromName = trim((string)($input['from_name'] ?? self::DEFAULTS['from_name']));
        $password = (string)($input['password'] ?? '');
        if ($host !== 'smtp.titan.email' || $port !== 465 || $username !== 'info@dcp.digipl.com' || $from !== 'info@dcp.digipl.com') {
            throw new \InvalidArgumentException('Only the approved Titan SMTP host, port and sender are permitted.');
        }
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || strlen($fromName) < 2 || strlen($fromName) > 100 || preg_match('/[\r\n]/', $fromName)) {
            throw new \InvalidArgumentException('Enter valid sender details.');
        }
        if ($password !== '' && (strlen($password) < 12 || strlen($password) > 500)) throw new \InvalidArgumentException('The SMTP password length is invalid.');
        $passwordEnc = $password !== '' ? $this->encrypt($password) : (string)($current['password_enc'] ?? '');
        $data = self::DEFAULTS;
        $data['from_name'] = $fromName;
        $data['password_enc'] = $passwordEnc;
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Protected storage is unavailable.');
        @chmod($dir, 0700);
        $lock = @fopen($this->path . '.lock', 'c');
        if (!$lock) throw new \RuntimeException('Could not lock protected SMTP settings.');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Could not lock protected SMTP settings.');
            $tmp = @tempnam($dir, '.smtp-');
            if ($tmp === false) throw new \RuntimeException('Could not create protected SMTP settings.');
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (@file_put_contents($tmp, $json, LOCK_EX) === false) { @unlink($tmp); throw new \RuntimeException('Could not save protected SMTP settings.'); }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $this->path)) { @unlink($tmp); throw new \RuntimeException('Could not finalize protected SMTP settings.'); }
            @chmod($this->path, 0600);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $this->publicSettings();
    }
}
