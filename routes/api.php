<?php
declare(strict_types=1);

use App\Controllers\AdministrationController;
use App\Controllers\AIController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\AutomationController;
use App\Controllers\CreativeStudioController;
use App\Controllers\InformationCenterController;
use App\Controllers\KnowledgeBaseController;
use App\Controllers\MediaLibraryController;
use App\Controllers\MediaMonitoringController;
use App\Controllers\MeetingsController;
use App\Controllers\NewsroomController;
use App\Controllers\PresensiPoskoController;
use App\Controllers\ReportsController;
use App\Controllers\SettingsController;
use App\Controllers\SocialMediaController;
use App\Controllers\TasksController;
use App\Controllers\UddController;
use App\Controllers\VirtualOfficeController;
use App\Controllers\WhatsAppBotController;

/** @var \App\Core\Router $router */

// Profile preferences & Virtual Office Live State
$router->post('/api/profile/theme', [AuthController::class, 'updateTheme'], ['auth', 'csrf']);
$router->get('/api/virtual-office/state', [VirtualOfficeController::class, 'state'], ['auth']);
$router->post('/api/virtual-office/status', [VirtualOfficeController::class, 'updateStatus'], ['auth', 'csrf']);

// AI Workspace & Orchestrator APIs
$router->post('/api/ai/chat/send', [AIController::class, 'sendMessage'], ['auth', 'csrf', 'can:ai.use', 'rate:40']);
$router->post('/api/ai/messages/{id}/archive', [AIController::class, 'saveToArchive'], ['auth', 'csrf', 'can:ai.use']);
$router->post('/api/ai/messages/{id}/create-task', [AIController::class, 'createTaskFromAi'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/api/ai/orchestrator/run', [AIController::class, 'runOrchestrator'], ['auth', 'csrf', 'can:ai.orchestrator', 'rate:20']);
$router->post('/api/system/ai-config/provider/{id}/test', [AIController::class, 'testProvider'], ['auth', 'csrf', 'can:ai.configure']);

// Communication AI APIs
$router->post('/api/newsroom/generate-ai', [NewsroomController::class, 'generateAi'], ['auth', 'csrf', 'can:newsroom.manage', 'rate:30']);
$router->post('/api/social-media/generate-caption', [SocialMediaController::class, 'generateCaption'], ['auth', 'csrf', 'can:social.manage', 'rate:30']);
$router->post('/api/creative-studio/generate-concept', [CreativeStudioController::class, 'generateConcept'], ['auth', 'csrf', 'can:creative.manage', 'rate:30']);
$router->post('/api/media-library/{id}/analyze', [MediaLibraryController::class, 'analyzeImage'], ['auth', 'csrf', 'can:ai.use', 'rate:20']);
$router->post('/api/media-monitoring/{id}/analyze', [MediaMonitoringController::class, 'analyzeAi'], ['auth', 'csrf', 'can:monitoring.manage', 'rate:30']);
$router->post('/api/information-center/{id}/ai-sitrep', [InformationCenterController::class, 'formatSitrepAi'], ['auth', 'csrf', 'can:ai.use', 'rate:30']);
$router->get('/api/udd-jateng', [UddController::class, 'apiIndex'], ['auth', 'can:info.view']);

// Work Management APIs
$router->post('/api/tasks/checklist/{chkId}/toggle', [TasksController::class, 'toggleChecklist'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/api/administration/ai-draft', [AdministrationController::class, 'draftWithAi'], ['auth', 'csrf', 'can:admin_office.manage', 'rate:30']);
$router->post('/api/meetings/{id}/summarize-ai', [MeetingsController::class, 'summarizeAi'], ['auth', 'csrf', 'can:meetings.manage', 'rate:20']);
$router->post('/api/knowledge-base/ask', [KnowledgeBaseController::class, 'askRag'], ['auth', 'csrf', 'can:kb.view', 'rate:30']);

// Reporting & System APIs
$router->post('/api/wa-chatbot/sync-groups', [WhatsAppBotController::class, 'syncGroups'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/api/reports/ai-summary', [ReportsController::class, 'aiExecutiveSummary'], ['auth', 'csrf', 'can:reports.view', 'rate:20']);
$router->post('/api/system/test-telegram', [SettingsController::class, 'testTelegram'], ['auth', 'csrf', 'can:system.settings']);
$router->post('/api/system/automation/{id}/test', [AutomationController::class, 'test'], ['auth', 'csrf', 'can:system.automation']);
$router->get('/api/system/audit/datatable', [AuditController::class, 'datatable'], ['auth', 'can:system.audit']);

// Inbound Webhook from n8n (Authenticated by X-PMI-Webhook-Secret header)
$router->post('/api/webhooks/n8n', [AutomationController::class, 'receiveN8n'], ['rate:60']);

// WhatsApp AI Chatbot APIs (Hybrid n8n + Direct WAGW HMAC Webhook)
$router->post('/api/wa-bot/reply', [WhatsAppBotController::class, 'apiReplyFromN8n'], ['rate:120']);
$router->post('/api/webhooks/wagw', [WhatsAppBotController::class, 'webhookDirectWagw'], ['rate:120']);

// Presensi Petugas Piket Posko Verification Webhook (WAGW HMAC / n8n Secret)
$router->post('/api/presensi/verify-webhook', [PresensiPoskoController::class, 'webhookVerify'], ['rate:120']);
