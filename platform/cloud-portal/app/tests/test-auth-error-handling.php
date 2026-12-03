<?php
declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/Http/Controllers/AuthController.php');
$service = file_get_contents(__DIR__ . '/../app/Application/Services/AuthService.php');

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$assert(is_string($controller) && substr_count($controller, 'catch(\\InvalidArgumentException|\\DomainException') === 2,
    'safe validation and domain errors remain user-visible for login and registration');
$assert(is_string($controller) && substr_count($controller, 'We could not complete the request. Please try again shortly.') === 2,
    'unexpected login and registration failures use generic user-facing errors');
$assert(is_string($controller) && substr_count($controller, 'Unexpected authentication failure:') === 2,
    'unexpected failures are logged without rendering exception messages');
$assert(is_string($controller) && !str_contains($controller, 'catch(\\Throwable $e){$this->fail($e->getMessage());}'),
    'raw unexpected exception messages are not exposed to users');
$assert(is_string($service) && str_contains($service, "throw new \\DomainException('Too many attempts. Please try again later.');"),
    'rate-limit message remains a safe domain error');

echo "All authentication error-handling assertions passed.\n";
