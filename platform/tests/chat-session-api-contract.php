<?php
declare(strict_types=1);
require_once __DIR__.'/../bootstrap/autoload.php';
use Dcp\Infrastructure\Persistence\SQLite\SqliteChatSessionRepository;
use Dcp\Infrastructure\Persistence\Filesystem\JsonlConversationMemoryRepository;
use Dcp\Application\UseCases\ListChatSessions;
use Dcp\Application\UseCases\DeleteChatSession;
use Dcp\Application\UseCases\DeleteAllChatSessions;
$chatDb=new PDO('sqlite::memory:');$chatDb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$chatDb->exec('PRAGMA foreign_keys=ON');
$chatDb->exec('CREATE TABLE chat_sessions(id TEXT PRIMARY KEY,title TEXT NOT NULL,provider_id TEXT NOT NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL)');
$chatDb->exec("CREATE TABLE chat_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,session_id TEXT NOT NULL,role TEXT NOT NULL,content TEXT NOT NULL,created_at TEXT NOT NULL,FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE)");
$chatDb->exec("CREATE TABLE chat_jobs(id TEXT PRIMARY KEY,session_id TEXT NOT NULL,status TEXT NOT NULL,FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE)");
$chatDb->exec("CREATE TABLE chat_memory_conversations(session_id TEXT PRIMARY KEY,message_count INTEGER NOT NULL,last_sequence INTEGER NOT NULL,byte_offset INTEGER NOT NULL,transcript_hash TEXT NOT NULL,updated_at TEXT NOT NULL,FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE)");
$chatDb->exec("CREATE TABLE chat_memory_events(session_id TEXT NOT NULL,message_id TEXT NOT NULL,sequence_no INTEGER NOT NULL,byte_offset INTEGER NOT NULL,byte_length INTEGER NOT NULL,content_hash TEXT NOT NULL,created_at TEXT NOT NULL,PRIMARY KEY(session_id,message_id),FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE)");
$chatDb->exec("CREATE TABLE task_inbox(id TEXT PRIMARY KEY,session_id TEXT,message TEXT NOT NULL,target_agent TEXT NOT NULL,target_device_id TEXT,status TEXT NOT NULL,priority INTEGER NOT NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE)");
$chatDb->exec("INSERT INTO chat_sessions VALUES('chat_0123456789abcdef','One','ollama','2026-01-01','2026-01-01'),('chat_fedcba9876543210','Two','ollama','2026-01-02','2026-01-02')");
$chatDb->exec("INSERT INTO chat_messages(session_id,role,content,created_at) VALUES('chat_0123456789abcdef','user','old message','2026-01-01'),('chat_fedcba9876543210','user','keep until clear all','2026-01-02')");
$chatDb->exec("INSERT INTO chat_memory_conversations VALUES('chat_0123456789abcdef',1,1,20,'hash','2026-01-01')");
$chatDb->exec("INSERT INTO chat_memory_events VALUES('chat_0123456789abcdef','msg_1',1,0,20,'hash','2026-01-01')");
$chatDb->exec("INSERT INTO task_inbox VALUES('inbox_1','chat_0123456789abcdef','queued task','dsh','device_123','queued',100,'2026-01-01','2026-01-01')");
$memoryRoot=sys_get_temp_dir().'/dcp-chat-contract-'.bin2hex(random_bytes(4));$memoryDir=$memoryRoot.'/chat-memory/users/local/conversations/chat_0123456789abcdef';mkdir($memoryDir,0700,true);file_put_contents($memoryDir.'/conversation.jsonl',"test memory\n");
$memory=new JsonlConversationMemoryRepository($chatDb,$memoryRoot);$repo=new SqliteChatSessionRepository($chatDb,$memory);$list=new ListChatSessions($repo);$delete=new DeleteChatSession($repo);$clear=new DeleteAllChatSessions($repo);
if(count($list->execute())!==2)throw new RuntimeException('FAIL: chat session list returns stored sessions');
if(!$delete->execute('chat_0123456789abcdef')||count($list->execute())!==1)throw new RuntimeException('FAIL: delete removes one session');
foreach(['chat_messages','chat_memory_conversations','chat_memory_events','task_inbox'] as $table){if((int)$chatDb->query("SELECT COUNT(*) FROM $table WHERE session_id='chat_0123456789abcdef'")->fetchColumn()!==0)throw new RuntimeException('FAIL: delete cascades to '.$table);}
if(is_dir($memoryDir))throw new RuntimeException('FAIL: delete removes the conversation memory directory');
$chatDb->exec("INSERT INTO chat_jobs VALUES('job_active','chat_fedcba9876543210','running')");
$blocked=false;try{$clear->execute();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'active response');}
if(!$blocked)throw new RuntimeException('FAIL: clear history refuses to delete active conversations');
$chatDb->exec("UPDATE chat_jobs SET status='completed'");
if($clear->execute()!==1||count($list->execute())!==0)throw new RuntimeException('FAIL: clear history deletes all completed conversations');
foreach(['chat_messages','chat_jobs','task_inbox'] as $table){if((int)$chatDb->query("SELECT COUNT(*) FROM $table")->fetchColumn()!==0)throw new RuntimeException('FAIL: clear all cascades to '.$table);}
@rmdir($memoryRoot.'/chat-memory/users/local/conversations');@rmdir($memoryRoot.'/chat-memory/users/local');@rmdir($memoryRoot.'/chat-memory/users');@rmdir($memoryRoot.'/chat-memory');@rmdir($memoryRoot);
echo "PASS: chat-session list/delete/clear-all cascade to messages, memory, task inbox and protect active jobs".PHP_EOL;
