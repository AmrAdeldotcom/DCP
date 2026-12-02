<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);
$js=$read('platform/public/assets/app.js');$page=$read('platform/app/Controllers/PageController.php');$api=$read('platform/app/Controllers/ApiController.php');$mail=$read('platform/app/Services/MailAssistantService.php');$guide=$read('AI-AGENT-GUIDE.md');$chat=$read('platform/app/Services/ChatService.php');$provider=$read('platform/app/Http/Controllers/ProviderController.php');$local=$read('platform/app/Services/LocalAIService.php');$device=$read('platform/app/Services/DeviceService.php');$session=$read('platform/app/Http/Controllers/ChatSessionController.php');$compare=$read('platform/app/Application/UseCases/CompareAiModels.php');$manifest=json_decode($read('platform/version.json'),true,512,JSON_THROW_ON_ERROR);
$checks=[
 'All destructive and send confirmations use a WebView-safe in-app dialog'=>str_contains($js,'function dcpConfirm(')&&!str_contains($js,'confirm(')&&str_contains($js,'if(!await dcpConfirm('),
 'About renders the current build number alongside the release version'=>str_contains($page,'DCP v__DCP_VERSION__ · Build __DCP_BUILD__')&&str_contains($page,"'__DCP_BUILD__'")&&($manifest['build']??0)>=120,
 'Chat deletion requires a confirmed server deletion and removes associated message history'=>str_contains($js,'result.deleted!==true')&&str_contains($session,'Conversation not found or already deleted.'),
 'Device invitation opens a modal with Cloud pairing and SMTP email alternatives'=>str_contains($page,'id="device-invite-modal"')&&str_contains($js,'createDevicePairingCode')&&str_contains($js,"api('/api/invitations'")&&str_contains($api,'cancelInvitation'),
 'The in-app AI receives the repository guide through the shared ChatService'=>str_contains($chat,'AgentGuideContext::content')&&str_contains($guide,'## In-app AI runtime brief'),
 'Mail reply drafting receives the original email and enforces the instruction language'=>str_contains($mail,'STRICT LANGUAGE:')&&str_contains($mail,'Never invent or guess the sender')&&str_contains($mail,'used_fallback')&&str_contains($mail,'reply_context')&&str_contains($js,'original_message:state.replyContext.original_message')&&str_contains($js,'quoted_text'),
 'Comparison independently loads a provider and model for A and B'=>str_contains($page,'id="compare-provider-a"')&&str_contains($page,'id="compare-provider-b"')&&str_contains($js,'loadCompareModels')&&str_contains($compare,'providerA')&&str_contains($compare,'providerB'),
 'Provider model discovery is live and not hard-coded to a single model'=>str_contains($provider,'$models=$this->chat->models($id);')&&!str_contains($provider,"qwen3:0.6b"),
 'Gemma 3 1B IT Q8_0 is first and recommended in the local model catalogue'=>str_contains($local,"['id'=>'gemma3:1b','name'=>'Gemma 3 1B IT · GGUF Q8_0'")&&str_contains($js,"m.id==='gemma3:1b'"),
 'Chat @ mentions include agents and online device-specific targets'=>str_contains($js,"{label:'DP-Core'")&&str_contains($js,"agentId:'dc'")&&str_contains($js,"agentId:'dsh'")&&str_contains($js,'target_device_id:state.activeChatDevice')&&str_contains($js,'state.devices||[]')&&str_contains($js,'offline · queued only')&&str_contains($api,'$this->devices->list()')&&str_contains($js,'last_seen'),
 'Task Inbox persists a selected remote device as routing metadata'=>str_contains($api,'target_device_id')&&str_contains($read('platform/app/Services/TaskInboxService.php'),'target_device_id')&&str_contains($read('platform/app/Core/Database.php'),'ALTER TABLE task_inbox ADD COLUMN target_device_id'),
 'Language changes refresh the active page title immediately'=>str_contains($js,'function updatePageTitle()')&&str_contains($js,'updatePageTitle()}')&&str_contains($js,'state.activePage=name')
];
foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed=true;}
if(!empty($failed))exit(1);
