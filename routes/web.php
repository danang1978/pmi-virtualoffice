<?php
declare(strict_types=1);

use App\Controllers\AdministrationController;
use App\Controllers\AIController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\AutomationController;
use App\Controllers\BmkgController;
use App\Controllers\CreativeStudioController;
use App\Controllers\DashboardController;
use App\Controllers\EmployeesController;
use App\Controllers\EofficeOpsController;
use App\Controllers\InformationCenterController;
use App\Controllers\KnowledgeBaseController;
use App\Controllers\MediaLibraryController;
use App\Controllers\MediaMonitoringController;
use App\Controllers\MeetingsController;
use App\Controllers\MjController;
use App\Controllers\NataruPoskoController;
use App\Controllers\NewsroomController;
use App\Controllers\NotificationsController;
use App\Controllers\PresensiPoskoController;
use App\Controllers\ReportsController;
use App\Controllers\SettingsController;
use App\Controllers\SocialMediaController;
use App\Controllers\TasksController;
use App\Controllers\UddController;
use App\Controllers\UsersController;
use App\Controllers\VirtualOfficeController;
use App\Controllers\WaGroupRecapController;
use App\Controllers\WhatsAppBotController;

/** @var \App\Core\Router $router */

// Auth
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], ['csrf', 'rate:15']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);

// Dashboard & Global Search
$router->get('/', [DashboardController::class, 'index'], ['auth', 'can:dashboard.view']);
$router->post('/dashboard/auto-greetings', [DashboardController::class, 'saveAutoGreetings'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/dashboard/daily-agenda/send', [DashboardController::class, 'sendDailyAgendaNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->get('/virtual-office', [VirtualOfficeController::class, 'index'], ['auth', 'can:dashboard.view']);
$router->get('/workspace', [DashboardController::class, 'workspace'], ['auth']);
$router->get('/search', [DashboardController::class, 'search'], ['auth']);
$router->get('/guide', [DashboardController::class, 'guide'], ['auth']);

// Notifications
$router->get('/notifications', [NotificationsController::class, 'index'], ['auth']);
$router->post('/notifications/read-all', [NotificationsController::class, 'markAllRead'], ['auth', 'csrf']);
$router->post('/notifications/preferences', [NotificationsController::class, 'savePreferences'], ['auth', 'csrf']);

// AI Staff Office & Chat Workspace
$router->get('/ai/office', [AIController::class, 'office'], ['auth', 'can:ai.use']);
$router->get('/ai/agent/{slug}', [AIController::class, 'agentProfile'], ['auth', 'can:ai.use']);
$router->get('/ai/chat', [AIController::class, 'chat'], ['auth', 'can:ai.use']);
$router->get('/ai/messages/{id}/export', [AIController::class, 'exportMessage'], ['auth', 'can:ai.use']);
$router->get('/ai/orchestrator', [AIController::class, 'orchestrator'], ['auth', 'can:ai.orchestrator']);

// Newsroom
$router->get('/newsroom', [NewsroomController::class, 'index'], ['auth', 'can:newsroom.view']);
$router->post('/newsroom', [NewsroomController::class, 'store'], ['auth', 'csrf', 'can:newsroom.manage']);
$router->post('/newsroom/press-release', [NewsroomController::class, 'storePressRelease'], ['auth', 'csrf', 'can:newsroom.manage']);
$router->post('/newsroom/press-release/{id}/update', [NewsroomController::class, 'updatePressRelease'], ['auth', 'csrf', 'can:newsroom.manage']);
$router->get('/newsroom/press-release/{id}/export-doc', [NewsroomController::class, 'exportPressReleaseDoc'], ['auth', 'can:newsroom.view']);
$router->get('/newsroom/press-release/{id}/export-pdf', [NewsroomController::class, 'exportPressReleasePdf'], ['auth', 'can:newsroom.view']);
$router->get('/newsroom/{id}', [NewsroomController::class, 'show'], ['auth', 'can:newsroom.view']);
$router->post('/newsroom/{id}/update', [NewsroomController::class, 'update'], ['auth', 'csrf', 'can:newsroom.manage']);
$router->post('/newsroom/{id}/workflow', [NewsroomController::class, 'workflow'], ['auth', 'csrf', 'can:newsroom.manage']);
$router->get('/newsroom/{id}/export', [NewsroomController::class, 'exportArticle'], ['auth', 'can:newsroom.view']);
$router->get('/newsroom/{id}/export-pdf', [NewsroomController::class, 'exportArticlePdf'], ['auth', 'can:newsroom.view']);
$router->post('/newsroom/{id}/delete', [NewsroomController::class, 'delete'], ['auth', 'csrf', 'can:newsroom.manage']);

// Social Media Center
$router->get('/social-media', [SocialMediaController::class, 'index'], ['auth', 'can:social.view']);
$router->post('/social-media', [SocialMediaController::class, 'store'], ['auth', 'csrf', 'can:social.manage']);
$router->post('/social-media/auto-publish/config', [SocialMediaController::class, 'saveAutoPublishConfig'], ['auth', 'csrf', 'can:social.approve']);
$router->post('/social-media/{id}/update', [SocialMediaController::class, 'update'], ['auth', 'csrf', 'can:social.manage']);
$router->post('/social-media/{id}/status', [SocialMediaController::class, 'updateStatus'], ['auth', 'csrf', 'can:social.manage']);
$router->post('/social-media/{id}/delete', [SocialMediaController::class, 'delete'], ['auth', 'csrf', 'can:social.manage']);
$router->get('/social-media/{id}/export-doc', [SocialMediaController::class, 'exportDoc'], ['auth', 'can:social.view']);
$router->get('/social-media/{id}/export-pdf', [SocialMediaController::class, 'exportPdf'], ['auth', 'can:social.view']);
$router->get('/social-media/export', [SocialMediaController::class, 'exportCsv'], ['auth', 'can:social.view']);

// Creative Studio
$router->get('/creative-studio', [CreativeStudioController::class, 'index'], ['auth', 'can:creative.view']);
$router->post('/creative-studio', [CreativeStudioController::class, 'store'], ['auth', 'csrf', 'can:creative.manage']);
$router->post('/creative-studio/{id}/delete', [CreativeStudioController::class, 'delete'], ['auth', 'csrf', 'can:creative.manage']);

// Media Library
$router->get('/media-library', [MediaLibraryController::class, 'index'], ['auth', 'can:media.view']);
$router->post('/media-library/folder', [MediaLibraryController::class, 'createFolder'], ['auth', 'csrf', 'can:media.manage']);
$router->post('/media-library/upload', [MediaLibraryController::class, 'upload'], ['auth', 'csrf', 'can:media.manage']);
$router->post('/media-library/{id}/delete', [MediaLibraryController::class, 'delete'], ['auth', 'csrf', 'can:media.manage']);

// Media Monitoring
$router->get('/media-monitoring', [MediaMonitoringController::class, 'index'], ['auth', 'can:monitoring.view']);
$router->post('/media-monitoring/source', [MediaMonitoringController::class, 'storeSource'], ['auth', 'csrf', 'can:monitoring.manage']);
$router->post('/media-monitoring/fetch', [MediaMonitoringController::class, 'fetchSources'], ['auth', 'csrf', 'can:monitoring.manage']);
$router->post('/media-monitoring/manual', [MediaMonitoringController::class, 'storeManual'], ['auth', 'csrf', 'can:monitoring.manage']);
$router->get('/media-monitoring/export', [MediaMonitoringController::class, 'exportCsv'], ['auth', 'can:monitoring.view']);

// Information Center, UDD PMI Jateng & Layanan Mobil Jenazah (MJ)
$router->get('/information-center', [InformationCenterController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/information-center', [InformationCenterController::class, 'store'], ['auth', 'csrf', 'can:info.view']);
$router->post('/information-center/{id}/update', [InformationCenterController::class, 'update'], ['auth', 'csrf', 'can:info.view']);
$router->post('/information-center/{id}/verify', [InformationCenterController::class, 'verify'], ['auth', 'csrf', 'can:info.verify']);
$router->get('/information-center/{id}/export-doc', [InformationCenterController::class, 'exportDoc'], ['auth', 'can:info.view']);
$router->get('/information-center/{id}/export-pdf', [InformationCenterController::class, 'exportPdf'], ['auth', 'can:info.view']);
$router->get('/udd-jateng', [UddController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/udd-jateng/sync', [UddController::class, 'sync'], ['auth', 'csrf', 'can:info.view']);
$router->get('/layanan-mj', [MjController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/layanan-mj/config', [MjController::class, 'saveConfig'], ['auth', 'csrf', 'can:info.view']);
$router->post('/layanan-mj/{id}/status', [MjController::class, 'updateStatus'], ['auth', 'csrf', 'can:info.view']);
$router->post('/layanan-mj/{id}/resend', [MjController::class, 'resendWa'], ['auth', 'csrf', 'can:info.view']);
$router->post('/layanan-mj/{id}/delete', [MjController::class, 'delete'], ['auth', 'csrf', 'can:info.view']);
$router->get('/bmkg-alert', [BmkgController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/bmkg-alert/config', [BmkgController::class, 'saveConfig'], ['auth', 'csrf', 'can:info.view']);
$router->post('/bmkg-alert/poll', [BmkgController::class, 'pollNow'], ['auth', 'csrf', 'can:info.view']);
$router->post('/bmkg-alert/{id}/send', [BmkgController::class, 'sendAlert'], ['auth', 'csrf', 'can:info.view']);
$router->get('/bmkg-alert/shakemap/{id}', [BmkgController::class, 'shakemap'], ['auth', 'can:info.view']);
$router->post('/bmkg-alert/weather/config', [BmkgController::class, 'saveWeatherConfig'], ['auth', 'csrf', 'can:info.view']);
$router->post('/bmkg-alert/weather/poll', [BmkgController::class, 'pollWeatherNow'], ['auth', 'csrf', 'can:info.view']);
$router->post('/bmkg-alert/weather/{id}/send', [BmkgController::class, 'sendWeatherAlert'], ['auth', 'csrf', 'can:info.view']);

// Pendataan Posko Natal & Tahun Baru (Nataru) — Admin & Public Form
$router->get('/posko-nataru', [NataruPoskoController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/posko-nataru', [NataruPoskoController::class, 'store'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/{id}/update', [NataruPoskoController::class, 'update'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/{id}/delete', [NataruPoskoController::class, 'delete'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/config', [NataruPoskoController::class, 'saveWaConfig'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/send-recap', [NataruPoskoController::class, 'sendRecapWa'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/remind-pics', [NataruPoskoController::class, 'remindAllPics'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/{id}/remind-pic', [NataruPoskoController::class, 'remindSinglePic'], ['auth', 'csrf', 'can:info.view']);
$router->get('/posko-nataru/export', [NataruPoskoController::class, 'exportCsv'], ['auth', 'can:info.view']);
$router->get('/posko-nataru/infografis', [NataruPoskoController::class, 'infografis']);
$router->post('/posko-nataru/updates', [NataruPoskoController::class, 'storeUpdate'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/updates/{id}/delete', [NataruPoskoController::class, 'deleteUpdate'], ['auth', 'csrf', 'can:info.view']);
$router->post('/posko-nataru/updates/send-recap', [NataruPoskoController::class, 'sendDailyUpdatesRecapWa'], ['auth', 'csrf', 'can:info.view']);
$router->get('/form/posko-nataru', [NataruPoskoController::class, 'publicForm']);
$router->post('/form/posko-nataru', [NataruPoskoController::class, 'submitPublicForm'], ['csrf', 'rate:30']);
$router->get('/form/posko-nataru/update', [NataruPoskoController::class, 'publicUpdateForm']);
$router->post('/form/posko-nataru/update', [NataruPoskoController::class, 'submitPublicUpdate'], ['csrf', 'rate:40']);
$router->get('/infografis/posko-nataru', [NataruPoskoController::class, 'infografis']);

// Rekap Laporan Grup WA (AI) — Kejadian, Tautan Instagram & Posko
$router->get('/group-ai-recap', [WaGroupRecapController::class, 'index'], ['auth', 'can:info.view']);
$router->post('/group-ai-recap/generate', [WaGroupRecapController::class, 'generate'], ['auth', 'csrf', 'can:info.view']);
$router->post('/group-ai-recap/config', [WaGroupRecapController::class, 'saveConfig'], ['auth', 'csrf', 'can:info.view']);
$router->post('/group-ai-recap/{id}/update', [WaGroupRecapController::class, 'updateReport'], ['auth', 'csrf', 'can:info.view']);
$router->post('/group-ai-recap/{id}/send-wa', [WaGroupRecapController::class, 'sendWa'], ['auth', 'csrf', 'can:info.view']);
$router->post('/group-ai-recap/{id}/delete', [WaGroupRecapController::class, 'delete'], ['auth', 'csrf', 'can:info.view']);
$router->get('/group-ai-recap/{id}/export-doc', [WaGroupRecapController::class, 'exportDoc'], ['auth', 'can:info.view']);
$router->get('/group-ai-recap/{id}/export-pdf', [WaGroupRecapController::class, 'exportPdf'], ['auth', 'can:info.view']);

// Presensi Petugas Piket Posko — Public Shared Link & Admin Monitoring
$router->get('/presensi', [PresensiPoskoController::class, 'publicIndex']);
$router->get('/presensi/claim/{token}', [PresensiPoskoController::class, 'claimMagicLink'], ['rate:30']);
$router->get('/presensi/verify-status', [PresensiPoskoController::class, 'verifyStatus'], ['rate:120']);
$router->post('/presensi/verify-refresh', [PresensiPoskoController::class, 'refreshChallenge'], ['csrf', 'rate:15']);
$router->post('/presensi/check-location', [PresensiPoskoController::class, 'checkLocation'], ['csrf', 'rate:60']);
$router->post('/presensi/checkin', [PresensiPoskoController::class, 'checkIn'], ['csrf', 'rate:20']);
$router->post('/presensi/checkout', [PresensiPoskoController::class, 'checkOut'], ['csrf', 'rate:20']);
$router->post('/presensi/logout-session', [PresensiPoskoController::class, 'logoutSession'], ['csrf']);

$router->get('/presensi-posko', [PresensiPoskoController::class, 'adminIndex'], ['auth', 'can:admin_office.view']);
$router->get('/presensi-posko/detail/{id}', [PresensiPoskoController::class, 'adminDetail'], ['auth', 'can:admin_office.view']);
$router->post('/presensi-posko/{id}/correct', [PresensiPoskoController::class, 'adminCorrect'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/settings', [PresensiPoskoController::class, 'saveSettings'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/petugas/toggle', [PresensiPoskoController::class, 'togglePetugas'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/petugas/save-roster', [PresensiPoskoController::class, 'savePetugasRoster'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/petugas/add-relawan', [PresensiPoskoController::class, 'storeRelawan'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/sessions/{id}/revoke', [PresensiPoskoController::class, 'revokeSession'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/share-wa', [PresensiPoskoController::class, 'shareToWa'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/recap/config', [PresensiPoskoController::class, 'saveRecapShiftConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/presensi-posko/recap/send', [PresensiPoskoController::class, 'sendShiftRecapNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->get('/presensi-posko/export', [PresensiPoskoController::class, 'exportReport'], ['auth', 'can:admin_office.view']);

// Public Form Layanan Mobil Jenazah & 1-Click Posko Officer Claim (No Login Required)
$router->get('/layanan/mobil-jenazah', [MjController::class, 'publicForm']);
$router->post('/layanan/mobil-jenazah', [MjController::class, 'submitPublicForm'], ['csrf', 'rate:20']);
$router->get('/layanan/mobil-jenazah/claim/{token}', [MjController::class, 'claimForm']);
$router->post('/layanan/mobil-jenazah/claim/{token}', [MjController::class, 'submitClaim'], ['csrf', 'rate:30']);

// WhatsApp AI Chatbot (Group & Personal Rules)
$router->get('/wa-chatbot', [WhatsAppBotController::class, 'index'], ['auth', 'can:ai.configure']);
$router->post('/wa-chatbot/settings', [WhatsAppBotController::class, 'saveSettings'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/rules', [WhatsAppBotController::class, 'storeRule'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/rules/{id}/update', [WhatsAppBotController::class, 'updateRule'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/rules/{id}/delete', [WhatsAppBotController::class, 'deleteRule'], ['auth', 'csrf', 'can:ai.configure']);
$router->get('/wa-services', [WhatsAppBotController::class, 'serviceMenus'], ['auth', 'can:ai.configure']);
$router->post('/wa-services/main-menu', [WhatsAppBotController::class, 'saveMainMenuConfig'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/responses', [WhatsAppBotController::class, 'storeResponse'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/responses/{id}/update', [WhatsAppBotController::class, 'updateResponse'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/responses/{id}/toggle', [WhatsAppBotController::class, 'toggleResponse'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/responses/{id}/delete', [WhatsAppBotController::class, 'deleteResponse'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/send', [WhatsAppBotController::class, 'sendManualMessage'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/morning/config', [WhatsAppBotController::class, 'saveMorningConfig'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/wa-chatbot/morning/send-now', [WhatsAppBotController::class, 'sendMorningNow'], ['auth', 'csrf', 'can:ai.configure']);

// Task Management
$router->get('/tasks', [TasksController::class, 'index'], ['auth', 'can:tasks.view']);
$router->post('/tasks', [TasksController::class, 'store'], ['auth', 'csrf', 'can:tasks.manage']);
$router->get('/tasks/{id}', [TasksController::class, 'show'], ['auth', 'can:tasks.view']);
$router->post('/tasks/{id}/status', [TasksController::class, 'updateStatus'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/tasks/{id}/checklist', [TasksController::class, 'addChecklist'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/tasks/{id}/comment', [TasksController::class, 'addComment'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/tasks/{id}/attachment', [TasksController::class, 'uploadAttachment'], ['auth', 'csrf', 'can:tasks.manage']);
$router->post('/tasks/{id}/delete', [TasksController::class, 'delete'], ['auth', 'csrf', 'can:tasks.manage']);

// Administration
$router->get('/administration', [AdministrationController::class, 'index'], ['auth', 'can:admin_office.view']);
$router->post('/administration/incoming', [AdministrationController::class, 'storeIncoming'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/administration/outgoing', [AdministrationController::class, 'storeOutgoing'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/administration/memo', [AdministrationController::class, 'storeMemo'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/administration/document', [AdministrationController::class, 'storeDocument'], ['auth', 'csrf', 'can:admin_office.manage']);

// Data Pegawai & Automated WA Birthday Greetings
$router->get('/employees', [EmployeesController::class, 'index'], ['auth', 'can:admin_office.view']);
$router->post('/employees', [EmployeesController::class, 'store'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/import', [EmployeesController::class, 'importCsv'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/sync-eoffice', [EmployeesController::class, 'syncEoffice'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->get('/eoffice-ops', [EofficeOpsController::class, 'index'], ['auth', 'can:admin_office.view']);
$router->post('/eoffice-ops/vehicles/config', [EofficeOpsController::class, 'saveVehicleConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/vehicles/recap/send', [EofficeOpsController::class, 'sendVehicleRecapNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/vehicles/poll', [EofficeOpsController::class, 'pollVehicles'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/vehicles/{id}/send', [EofficeOpsController::class, 'sendVehicleAlert'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/finance/config', [EofficeOpsController::class, 'saveFinanceConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/finance/{id}/send', [EofficeOpsController::class, 'sendFinanceAlert'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/approvals/config', [EofficeOpsController::class, 'saveApprovalConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/approvals/{id}/send', [EofficeOpsController::class, 'sendApprovalAlert'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/attendance/recap/config', [EofficeOpsController::class, 'saveAttendanceRecapConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/attendance/recap/send', [EofficeOpsController::class, 'sendAttendanceRecapNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/tax/config', [EofficeOpsController::class, 'saveTaxConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/tax/send', [EofficeOpsController::class, 'sendTaxAlertNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/inspection/config', [EofficeOpsController::class, 'saveInspectionConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/eoffice-ops/inspection/recap/send', [EofficeOpsController::class, 'sendInspectionRecapNow'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/{id}/update', [EmployeesController::class, 'update'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/api/employees/{id}/groups', [EmployeesController::class, 'updateGroups'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/{id}/toggle', [EmployeesController::class, 'toggleActive'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/{id}/delete', [EmployeesController::class, 'delete'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/birthday/config', [EmployeesController::class, 'saveBirthdayConfig'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->post('/employees/birthday/send', [EmployeesController::class, 'sendTodayBirthdays'], ['auth', 'csrf', 'can:admin_office.manage']);
$router->get('/employees/export', [EmployeesController::class, 'exportCsv'], ['auth', 'can:admin_office.view']);

// Agenda & Meeting Management
$router->get('/meetings', [MeetingsController::class, 'index'], ['auth', 'can:meetings.view']);
$router->post('/meetings/agenda', [MeetingsController::class, 'storeAgenda'], ['auth', 'csrf', 'can:meetings.manage']);
$router->post('/meetings/sync-eoffice', [MeetingsController::class, 'syncEoffice'], ['auth', 'csrf', 'can:meetings.manage']);
$router->post('/meetings', [MeetingsController::class, 'storeMeeting'], ['auth', 'csrf', 'can:meetings.manage']);
$router->get('/meetings/{id}', [MeetingsController::class, 'show'], ['auth', 'can:meetings.view']);
$router->post('/meetings/{id}/minutes', [MeetingsController::class, 'saveMinutes'], ['auth', 'csrf', 'can:meetings.manage']);
$router->post('/meetings/{id}/action', [MeetingsController::class, 'addAction'], ['auth', 'csrf', 'can:meetings.manage']);

// Knowledge Base (RAG)
$router->get('/knowledge-base', [KnowledgeBaseController::class, 'index'], ['auth', 'can:kb.view']);
$router->post('/knowledge-base', [KnowledgeBaseController::class, 'store'], ['auth', 'csrf', 'can:kb.manage']);
$router->post('/knowledge-base/{id}/delete', [KnowledgeBaseController::class, 'delete'], ['auth', 'csrf', 'can:kb.manage']);

// Reports & Analytics
$router->get('/reports', [ReportsController::class, 'index'], ['auth', 'can:reports.view']);
$router->get('/reports/export', [ReportsController::class, 'export'], ['auth', 'can:reports.export']);

// System Administration
$router->get('/system/users', [UsersController::class, 'index'], ['auth', 'can:system.users']);
$router->post('/system/users', [UsersController::class, 'store'], ['auth', 'csrf', 'can:system.users']);
$router->post('/system/users/{id}/update', [UsersController::class, 'update'], ['auth', 'csrf', 'can:system.users']);
$router->post('/system/users/{id}/toggle', [UsersController::class, 'toggleStatus'], ['auth', 'csrf', 'can:system.users']);
$router->post('/system/roles/{id}/permissions', [UsersController::class, 'updateRolePermissions'], ['auth', 'csrf', 'can:system.roles']);

$router->get('/system/ai-config', [AIController::class, 'config'], ['auth', 'can:ai.configure']);
$router->post('/system/ai-config/provider', [AIController::class, 'saveProvider'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/system/ai-config/model', [AIController::class, 'saveModel'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/system/ai-config/agent', [AIController::class, 'storeAgent'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/system/ai-config/agent/{id}', [AIController::class, 'updateAgent'], ['auth', 'csrf', 'can:ai.configure']);
$router->post('/system/ai-config/agent/{id}/delete', [AIController::class, 'deleteAgent'], ['auth', 'csrf', 'can:ai.configure']);

$router->get('/system/automation', [AutomationController::class, 'index'], ['auth', 'can:system.automation']);
$router->post('/system/automation', [AutomationController::class, 'store'], ['auth', 'csrf', 'can:system.automation']);
$router->post('/system/automation/{id}/toggle', [AutomationController::class, 'toggle'], ['auth', 'csrf', 'can:system.automation']);
$router->post('/system/automation/retry/{id}', [AutomationController::class, 'retryLog'], ['auth', 'csrf', 'can:system.automation']);

$router->get('/system/settings', [SettingsController::class, 'index'], ['auth', 'can:system.settings']);
$router->post('/system/settings', [SettingsController::class, 'save'], ['auth', 'csrf', 'can:system.settings']);
$router->post('/system/departments', [SettingsController::class, 'storeDepartment'], ['auth', 'csrf', 'can:system.settings']);
$router->post('/system/departments/{id}/delete', [SettingsController::class, 'deleteDepartment'], ['auth', 'csrf', 'can:system.settings']);
$router->post('/system/backup/create', [SettingsController::class, 'createBackup'], ['auth', 'csrf', 'can:system.settings']);
$router->get('/system/backup/download/{file}', [SettingsController::class, 'downloadBackup'], ['auth', 'can:system.settings']);

$router->get('/system/audit', [AuditController::class, 'index'], ['auth', 'can:system.audit']);
$router->get('/system/audit/export', [AuditController::class, 'exportCsv'], ['auth', 'can:system.audit']);
