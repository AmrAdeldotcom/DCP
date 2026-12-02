<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

function health_contract_ok(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . PHP_EOL;
}

$healthDb = new PDO('sqlite::memory:');
$repository = new \Dcp\Infrastructure\Persistence\SQLite\SqliteHealthRepository($healthDb);
$useCase = new \Dcp\Application\UseCases\CheckApplicationHealth($repository);
$result = $useCase->execute();
health_contract_ok(($result['ok'] ?? false) === true && ($result['readiness']['database'] ?? '') === 'ok', 'readiness use case checks the persistence adapter without external service probes');

$router = new \Dcp\Http\Routing\Router();
$called = false;
$router->get('/api/v1/health/ready', static function () use (&$called): void { $called = true; });
health_contract_ok($router->dispatch('GET', '/api/v1/health/ready') && $called, 'new route registry dispatches an exact versioned GET route');
health_contract_ok(!$router->dispatch('POST', '/api/v1/health/ready'), 'route registry rejects an unsupported HTTP method');
health_contract_ok($router->count() === 1, 'route registry reports its explicit route inventory');

$deletedId='';
$router->delete('/api/v1/chats/{id}', static function (string $id) use (&$deletedId): void { $deletedId=$id; });
health_contract_ok($router->dispatch('DELETE', '/api/v1/chats/chat_0123456789abcdef') && $deletedId==='chat_0123456789abcdef', 'route registry dispatches named path parameters for versioned DELETE routes');
