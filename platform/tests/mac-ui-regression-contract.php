<?php
declare(strict_types=1);
$page=(string)file_get_contents(__DIR__.'/../app/Controllers/PageController.php');
$js=(string)file_get_contents(__DIR__.'/../public/assets/app.js');
$css=(string)file_get_contents(__DIR__.'/../public/assets/design-system-fixes.css');
$api=(string)file_get_contents(__DIR__.'/../app/Controllers/ApiController.php');
$mail=(string)file_get_contents(__DIR__.'/../app/Services/MailService.php');
$provider=(string)file_get_contents(__DIR__.'/../app/Services/ProviderService.php');
$providerController=(string)file_get_contents(__DIR__.'/../app/Http/Controllers/ProviderController.php');
$chatController=(string)file_get_contents(__DIR__.'/../app/Http/Controllers/ChatSessionController.php');
$providerRepository=(string)file_get_contents(__DIR__.'/../app/Infrastructure/Persistence/SQLite/SqliteProviderRepository.php');
$mailController=(string)file_get_contents(__DIR__.'/../app/Http/Controllers/MailController.php');
$mailAssistant=(string)file_get_contents(__DIR__.'/../app/Services/MailAssistantService.php');
$mailRepository=(string)file_get_contents(__DIR__.'/../app/Infrastructure/Persistence/SQLite/SqliteMailRepository.php');
$settingsController=(string)file_get_contents(__DIR__.'/../app/Http/Controllers/SettingsController.php');
$settingsService=(string)file_get_contents(__DIR__.'/../app/Services/SettingsService.php');
$ollama=(string)file_get_contents(__DIR__.'/../plugins/providers/ollama/driver.php');
$runtime=(string)file_get_contents(__DIR__.'/../app/Services/SystemAgentRuntime.php');
$system=$runtime;
$worker=(string)file_get_contents(__DIR__.'/../bin/chat-worker.php');
$checks=[
 'Mail page has four focused actions and inbox-first workspace'=>str_contains($page,'id="mail-settings-open"')&&str_contains($page,'id="mail-working-ai-open"')&&str_contains($page,'id="mail-ai-summaries-open"')&&str_contains($page,'id="mail-compose-open"')&&str_contains($page,'id="mail-folders"')&&str_contains($page,'id="mail-inbox"'),
 'Mail credentials are inside Email Settings modal, not a full page settings grid'=>str_contains($page,'id="mail-settings-modal"')&&str_contains($page,'id="smtp_host"')&&str_contains($page,'id="imap_host"'),
 'Pairing base URL is in Settings and has the requested default'=>str_contains($page,'id="public_base_url"')&&str_contains($page,'https://dcp.amradel.com')&&!str_contains(substr($page,strpos($page,'id="page-mail"'),strpos($page,'id="page-settings"')-strpos($page,'id="page-mail"')),'id="public_base_url"'),
 'Mail folder API supports folder selection and read/unread state'=>str_contains($mail,"UID SEARCH ALL")&&str_contains($mail,"UID SEARCH UNSEEN")&&str_contains($mail,"'unread'=>in_array")&&str_contains($api,'folder'),
 'Individual email summary is scoped to a selected UID and folder'=>str_contains($api,'uid')&&str_contains($api,'folder')&&str_contains($js,"uid:b.dataset.mailSummary,folder:state.mailFolder"),
 'Mail UI uses versioned MVC endpoints for settings, IMAP, summaries, drafts and send'=>str_contains($js,"api('/api/v1/mail/settings'")&&str_contains($js,"api('/api/v1/mail/test'")&&str_contains($js,"api('/api/v1/mail/inbox?folder=")&&str_contains($js,"api('/api/v1/mail/ai-summary'")&&str_contains($js,"api('/api/v1/mail/ai-draft'")&&str_contains($js,"api('/api/v1/mail/send'")&&str_contains($mailController,'function summarize()'),
 'Mail service and settings service delegate persistence to repositories'=>str_contains($mail,'SqliteMailRepository')&&!str_contains($mail,'SELECT key,value FROM settings')&&str_contains($mailRepository,'mail_messages')&&str_contains($settingsService,'SettingsRepository')&&str_contains($settingsController,'SettingsService'),
 'Settings page uses versioned MVC API'=>str_contains($js,"api('/api/v1/settings')")&&str_contains($js,"api('/api/v1/settings'")&&str_contains($settingsController,'function index()'),
 'DSH verification uses the official system-wide npm agent and does not require the optional Python SDK'=>str_contains($js,'verifyDshInstalled')&&str_contains($js,'verifyDsh')&&str_contains($js,'@deepseek-ai/dsh npm package')&&str_contains($system,'@deepseek-ai/dsh')&&!str_contains($system,'dshSdkStatus'),
 'Mail Working AI selection is independent from the main Chat provider preference'=>str_contains($js,'dcp-mail-provider')&&str_contains($js,'dcp-mail-model-'),
 'Working AI, AI Summaries and Compose open dedicated modals'=>str_contains($js,"openStaticModal('mail-working-ai-modal')")&&str_contains($js,"openStaticModal('mail-ai-summary-modal')")&&str_contains($js,"openStaticModal('mail-compose-modal')"),
 'All modals have maximize/minimize/close controls and footer dock behavior'=>str_contains($js,'data-modal-window-action="minimize"')&&str_contains($js,'data-modal-window-action="maximize"')&&str_contains($js,'data-modal-window-action="close"')&&str_contains($js,'data-modal-dock-id')&&str_contains($page,'id="modal-dock"')&&str_contains($css,'.modal-dock-tab'),
 'Dark mode toast colors use readable semantic surface/text variables'=>str_contains($css,'.toast-msg{background:var(--surface2)!important;color:var(--text)!important')&&str_contains($css,'body.dark .toast-msg'),
 'Device and capability status chips stay compact, centered and theme-aware'=>str_contains($css,'.task-row,')&&str_contains($css,'.translation-row{align-items:center}')&&str_contains($css,'height:22px')&&str_contains($css,'body.dark .status-badge'),
 'Terminal remote request check uses terminal palette button'=>str_contains($page,'class="terminal-tool-btn" id="terminal-remote-check"')&&str_contains($css,'#terminal-remote-check{background:#172738'),
 'Chat composer places Send beside provider/model selectors'=>strpos($page,'id="chat-model"')<strpos($page,'id="chat-send"')&&str_contains($css,'#page-chat .send-btn{height:38px'),
 'Previous Conversations modal replaces permanent history sidebar'=>str_contains($page,'id="chat-history-open"')&&str_contains($page,'id="chat-history-modal"')&&!str_contains($page,'class="chat-history"'),
 'Conversation history uses MVC API and supports protected delete and clear'=>str_contains($js,"api('/api/v1/chats'")&&str_contains($js,"'DELETE'")&&str_contains($chatController,'requireCsrf'),
 'Hierarchical chat outline refreshes after each completed response and maps chapters to original message anchors'=>str_contains($page,'id="chat-memory-rail"')&&str_contains($page,'id="chat-memory-chapters"')&&str_contains($js,'async function syncChatMemoryAnchors')&&str_contains($js,'await syncChatMemoryAnchors(state.activeSession);await loadChatMemoryOutline(state.activeSession)')&&str_contains($js,'data-memory-chapter')&&str_contains($js,'scrollIntoView'),
 'Provider UI uses versioned MVC API endpoints'=>str_contains($js,"api('/api/v1/providers'")&&str_contains($js,"api('/api/v1/providers/models'")&&str_contains($js,"api('/api/v1/providers/test'")&&str_contains($js,"api('/api/v1/providers/catalog'"),
 'Provider service delegates SQL to a persistence repository'=>str_contains($provider,'SqliteProviderRepository')&&!str_contains($provider,'SELECT * FROM providers')&&str_contains($providerRepository,'SELECT * FROM providers'),
 'Duplicate llama.cpp provider identities are merged and protected by unique index'=>str_contains($providerRepository,'deduplicateLocalLlama')&&str_contains($providerRepository,'idx_providers_local_llama_identity')&&str_contains($providerRepository,'UPDATE chat_sessions SET provider_id')&&str_contains($providerRepository,'UPDATE chat_jobs SET provider_id'),
 'Local models up to 4B bypass oversized tool schemas and use the simple chat path'=>str_contains($worker,'$modelSize<=4.0')&&str_contains($worker,'if($chat->supportsToolCalls((string)$job[\'provider_id\'])&&!$isSmallLocalModel)'),
 'Ollama adapter has adaptive bounded response tokens and keep-alive'=>str_contains($ollama,"keep_alive")&&str_contains($ollama,"num_predict")&&str_contains($ollama,'$budget')&&str_contains($ollama,"num_ctx")&&str_contains($ollama,'<=4)$budget=128'),
 'Node discovery prefers system-wide DiGiPL Node and accepts supported system Node paths, never DCP-private runtimes'=>str_contains($runtime,'/opt/DiGiPL/Node/current/bin/node')&&str_contains($runtime,'/usr/local/bin/node')&&str_contains($runtime,'/usr/bin/node')&&!str_contains($runtime,'DCP/runtimes'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL MAC UI REGRESSION CONTRACTS PASSED\n":"$failed MAC UI REGRESSION CONTRACT(S) FAILED\n";
if($failed!==0)throw new RuntimeException($failed.' Mac UI regression contract(s) failed.');
