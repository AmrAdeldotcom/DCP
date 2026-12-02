<?php
declare(strict_types=1);

use Dcp\Http\Routing\Router;
use Dcp\Http\Controllers\ChatSessionController;
use Dcp\Http\Controllers\ChatMemoryController;
use Dcp\Http\Controllers\DiagnosticsController;
use Dcp\Http\Controllers\TerminalExecutionController;
use Dcp\Application\UseCases\AskFloorplanQuestion;
use Dcp\Application\UseCases\RunDiagnostics;
use Dcp\Application\UseCases\CompareAiModels;
use Dcp\Application\UseCases\GetConversationOutline;
use Dcp\Application\UseCases\GetConversationMessages;
use Dcp\Application\UseCases\GetConversationChapter;
use Dcp\Application\UseCases\SearchConversationMemory;
use Dcp\Application\UseCases\VerifyConversationMemoryReadBack;
use Dcp\Services\ConversationMemoryService;
use Dcp\Http\Controllers\ProviderController;
use Dcp\Http\Controllers\SettingsController;
use Dcp\Http\Controllers\SystemController;
use Dcp\Http\Controllers\MailController;
use Dcp\Services\MailAssistantService;
use Dcp\Application\UseCases\ListChatSessions;
use Dcp\Application\UseCases\DeleteChatSession;
use Dcp\Application\UseCases\DeleteAllChatSessions;
use Dcp\Infrastructure\Persistence\SQLite\SqliteChatSessionRepository;
use Dcp\Infrastructure\Persistence\Filesystem\JsonlConversationMemoryRepository;
use Dcp\Infrastructure\Persistence\SQLite\SqliteAuditRepository;
use Dcp\Infrastructure\Persistence\SQLite\SqliteSettingsRepository;
use Dcp\Services\AuditService;
use Dcp\Services\SettingsService;

return static function (
    Router $router,
    PDO $db,
    ProviderService $providers,
    ChatService $chat,
    PluginManager $plugins,
    MailService $mail,
    array $config
): void {
    $chatMemoryRepository = new JsonlConversationMemoryRepository($db,(string)$config['user_data']);
    $chatRepository = new SqliteChatSessionRepository($db,$chatMemoryRepository);
    $chatSessions = new ChatSessionController(
        new ListChatSessions($chatRepository),
        new DeleteChatSession($chatRepository),
        new DeleteAllChatSessions($chatRepository)
    );
    $router->get('/api/v1/chats', [$chatSessions, 'index']);
    $router->delete('/api/v1/chats', [$chatSessions, 'clear']);
    $router->delete('/api/v1/chats/{id}', [$chatSessions, 'delete']);

    $conversationMemory = new ConversationMemoryService($db, $config);
    $chatMemory = new ChatMemoryController(
        new GetConversationOutline($conversationMemory),
        new GetConversationMessages($conversationMemory),
        new GetConversationChapter($conversationMemory),
        new SearchConversationMemory($conversationMemory),
        new VerifyConversationMemoryReadBack($conversationMemory)
    );
    $router->get('/api/v1/chats/{id}/outline', [$chatMemory, 'outline']);
    $router->get('/api/v1/chats/{id}/messages', [$chatMemory, 'messages']);
    $router->get('/api/v1/chats/{id}/chapters/{chapterId}', [$chatMemory, 'chapter']);
    $router->get('/api/v1/chats/{id}/memory/verify', [$chatMemory, 'verify']);
    $router->get('/api/v1/chat-memory/search', [$chatMemory, 'search']);

    $diagnostics = new DiagnosticsController(new AskFloorplanQuestion($chat,new ConversationMemoryService($db,$config)),new RunDiagnostics($db,$config,$mail),new CompareAiModels($chat));
    $router->get('/api/v1/diagnostics/summary', [$diagnostics, 'summary']);
    $router->get('/api/v1/diagnostics/floorplan/map', [$diagnostics, 'floorplanMap']);
    $router->add('POST', '/api/v1/diagnostics/floorplan/ask', [$diagnostics, 'askFloorplan']);
    $router->add('POST', '/api/v1/diagnostics/compare-models', [$diagnostics, 'compareModels']);
    $terminalExecution = new TerminalExecutionController(new TerminalService($config));
    $router->add('POST', '/api/v1/terminal/execute', [$terminalExecution, 'execute']);

    $systemController = new SystemController();
    $router->get('/api/v1/system/node', [$systemController, 'node']);

    $settingsController = new SettingsController(
        new SettingsService(new SqliteSettingsRepository($db), $config['supported_locales']),
        $mail,
        (string)$config['terminal_root']
    );
    $router->get('/api/v1/settings', [$settingsController, 'index']);
    $router->add('POST', '/api/v1/settings', [$settingsController, 'save']);

    $mailController = new MailController($mail, new MailAssistantService($mail, $providers, $chat, new AuditService(new SqliteAuditRepository($db))), new AuditService(new SqliteAuditRepository($db)));
    $router->add('POST', '/api/v1/mail/settings', [$mailController, 'save']);
    $router->add('POST', '/api/v1/mail/test', [$mailController, 'test']);
    $router->get('/api/v1/mail/inbox', [$mailController, 'inbox']);
    $router->get('/api/v1/mail/message', [$mailController, 'message']);
    $router->add('DELETE', '/api/v1/mail/message', [$mailController, 'delete']);
    $router->add('POST', '/api/v1/mail/ai-summary', [$mailController, 'summarize']);
    $router->add('POST', '/api/v1/mail/ai-draft', [$mailController, 'draft']);
    $router->add('POST', '/api/v1/mail/send', [$mailController, 'send']);

    $providerController = new ProviderController(
        $providers,
        $chat,
        $plugins,
        new AuditService(new SqliteAuditRepository($db))
    );
    $router->get('/api/v1/providers', [$providerController, 'index']);
    $router->get('/api/v1/providers/catalog', [$providerController, 'catalog']);
    $router->add('POST', '/api/v1/providers', [$providerController, 'save']);
    $router->add('POST', '/api/v1/providers/models', [$providerController, 'models']);
    $router->add('POST', '/api/v1/providers/test', [$providerController, 'test']);
    $router->delete('/api/v1/providers/{id}', [$providerController, 'delete']);
};
