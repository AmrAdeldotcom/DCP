<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);
$index=$read('index.php');
$contact=$read('app/app/Http/Controllers/ContactController.php');
$verification=$read('app/app/Application/Services/EmailVerificationService.php');
$auth=$read('app/app/Http/Controllers/AuthController.php');
$authService=$read('app/app/Application/Services/AuthService.php');
$admin=$read('app/app/Http/Controllers/AdminController.php');
$smtp=$read('app/app/Infrastructure/Mail/SmtpSettingsStore.php');$smtpClient=$read('app/app/Infrastructure/Mail/SmtpClient.php');
$migration=$read('app/database/migrations/004_email_verification.sql');
$view=$read('app/views/dashboard/admin.php');
$registerStart=strpos($auth,'public function register():');$verifyStart=strpos($auth,'public function verifyEmail():');$registerBlock=substr($auth,(int)$registerStart,(int)$verifyStart-(int)$registerStart);
$checks=[
'Public contact GET and POST routes are local' => str_contains($index,'$contact->form()') && str_contains($index,'$contact->submit()') && !str_contains($index,'Location: https://digipl.com/en/contact/'),
'Contact form enforces CSRF and a bounded file-backed rate limit' => str_contains($contact,'Session::verifyCsrf') && str_contains($contact,"hit('public-contact-form'") && str_contains($contact,'5,3600'),
'Contact messages are sent only to the fixed admin recipient' => str_contains($contact,'$settings[') && str_contains($contact,'admin_email') && str_contains($contact,'SmtpClient'),
'Registration verification uses 256-bit one-time tokens stored as HMAC hashes' => str_contains($verification,'random_bytes(32)') && str_contains($verification,'hash_hmac') && str_contains($verification,'email_verification_token_hash'),
'Verification tokens expire after 24 hours and are consumed once' => str_contains($verification,'INTERVAL 24 HOUR') && str_contains($verification,'email_verification_token_hash=NULL') && str_contains($verification,'email_verified_at IS NULL'),
'New registrations require mail readiness and do not auto-login before verification' => str_contains($registerBlock,'$this->verification->ready()') && str_contains($registerBlock,'web.register.pending') && !str_contains($registerBlock,'Session::login($id);'),
'Unverified accounts are denied login' => str_contains($authService,'email_verified_at') && str_contains($authService,'Please verify your email'),
'Only account ID 1 with owner_admin can access SMTP settings' => str_contains($admin,'$id!==1') && str_contains($admin,'owner_admin') && str_contains($admin,'requireOwnerAdmin'),
'SMTP secrets are AES-GCM encrypted and stored under protected data root' => str_contains($smtp,'aes-256-gcm') && str_contains($smtp,'smtp-settings.json') && str_contains($smtp,'0600'),
'SMTP transport requires certificate-verified implicit TLS and supports Reply-To' => str_contains($smtpClient,'ssl://') && str_contains($smtpClient,'verify_peer') && str_contains($smtpClient,'Reply-To'),
'Existing users are preserved as verified by migration 004' => str_contains($migration,'email_verified_at = COALESCE(email_verified_at, created_at)'),
'Admin mail page never renders a saved password value' => str_contains($view,'name="password" type="password"') && str_contains($view,'Leave blank to keep the saved password') && !str_contains($view,'connectionSettings()'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo 'MAIL_CONTACT_CONTRACT checks='.count($checks).' failed='.$failed.PHP_EOL;exit($failed?1:0);
