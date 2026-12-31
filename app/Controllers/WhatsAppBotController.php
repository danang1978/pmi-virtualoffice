<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AIGatewayService;
use App\Services\BmkgAlertService;
use App\Services\DailyAgendaBroadcastService;
use App\Services\EofficeAgendaSyncService;
use App\Services\EofficeEmployeesSyncService;
use App\Services\EofficeOpsService;
use App\Services\MorningGreetingService;
use App\Services\NewsSearchService;
use App\Services\UddSyncService;
use App\Services\WaContentGeneratorService;
use App\Services\WaGroupRecapService;
use App\Services\WeatherService;

final class WhatsAppBotController
{
    public function index(Request $request): void
    {
        $settings = $this->getSettings();
        $hasToken = !empty($settings['wagw_token_encrypted']);
        $hasHmac = !empty($settings['wagw_hmac_secret_encrypted']);
        unset($settings['wagw_token_encrypted'], $settings['wagw_hmac_secret_encrypted']);

        $rules = Database::fetchAll('SELECT * FROM wa_bot_rules ORDER BY chat_type ASC, id DESC');
        $responses = Database::fetchAll('SELECT * FROM wa_bot_responses ORDER BY priority ASC, id DESC');
        $messages = Database::fetchAll('SELECT * FROM wa_messages ORDER BY id DESC LIMIT 60');
        $agents = Database::fetchAll('SELECT id, name, role_title FROM ai_agents WHERE is_active = 1 ORDER BY id ASC');

        $stats = [
            'total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM wa_messages'),
            'replied' => (int) Database::fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE status = 'replied'"),
            'group_count' => (int) Database::fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE chat_type = 'group'"),
            'private_count' => (int) Database::fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE chat_type = 'private'"),
        ];

        $baseUrl = rtrim((string) Env::get('APP_URL', url('/')), '/');
        $adminWaPhones = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_admin_phones' LIMIT 1") ?: '');
        $internalWaPhones = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_internal_phones' LIMIT 1") ?: '');

        View::render('Communication/wa_chatbot', [
            'pageTitle' => 'WhatsApp AI Chatbot — Pengaturan Grup & Personal',
            'activeMenu' => 'wa-chatbot',
            'breadcrumbs' => [
                ['label' => 'Communication', 'url' => url('/wa-chatbot')],
                ['label' => 'WhatsApp AI Chatbot', 'url' => url('/wa-chatbot')],
            ],
            'settings' => $settings,
            'adminWaPhones' => $adminWaPhones,
            'internalWaPhones' => $internalWaPhones,
            'hasToken' => $hasToken,
            'hasHmac' => $hasHmac,
            'rules' => $rules,
            'responses' => $responses,
            'messages' => $messages,
            'agents' => $agents,
            'stats' => $stats,
            'waGroups' => self::getKnownGroups(),
            'morningConfig' => MorningGreetingService::getConfig(),
            'dailyAgendaConfig' => DailyAgendaBroadcastService::getConfig(),
            'birthdayConfig' => [
                'enabled' => !empty($settings['birthday_auto_enabled']),
                'send_time' => EmployeesController::getBirthdaySendTime(),
                'group_jids' => EmployeesController::parseGroupJids((string) ($settings['birthday_group_jid'] ?? '')),
            ],
            'n8nReplyEndpoint' => $baseUrl . '/api/wa-bot/reply',
            'directWebhookEndpoint' => $baseUrl . '/api/webhooks/wagw',
        ]);
    }

    public function saveSettings(Request $request): void
    {
        $b = $request->body;
        $data = [
            'is_enabled' => isset($b['is_enabled']) ? 1 : 0,
            'reply_engine_mode' => in_array($b['reply_engine_mode'] ?? 'table_then_ai', ['table_then_ai', 'table_only', 'ai_only'], true) ? $b['reply_engine_mode'] : 'table_then_ai',
            'wagw_base_url' => rtrim(trim((string) ($b['wagw_base_url'] ?? 'https://wagw.pmi-jateng.or.id')), '/'),
            'wagw_device_key' => trim((string) ($b['wagw_device_key'] ?? '')),
            'bot_mention_id' => trim((string) ($b['bot_mention_id'] ?? '')),

            'allow_private_chat' => isset($b['allow_private_chat']) ? 1 : 0,
            'private_mode' => in_array($b['private_mode'] ?? 'all', ['all', 'whitelist_only', 'blacklist'], true) ? $b['private_mode'] : 'all',
            'private_system_prompt' => trim((string) ($b['private_system_prompt'] ?? '')),

            'allow_group_chat' => isset($b['allow_group_chat']) ? 1 : 0,
            'group_mode' => in_array($b['group_mode'] ?? 'all_groups', ['all_groups', 'whitelist_only', 'blacklist'], true) ? $b['group_mode'] : 'all_groups',
            'group_trigger_mode' => in_array($b['group_trigger_mode'] ?? 'keyword_or_mention', ['keyword_or_mention', 'keyword_only', 'mention_only', 'always'], true) ? $b['group_trigger_mode'] : 'keyword_or_mention',
            'group_trigger_keywords' => trim((string) ($b['group_trigger_keywords'] ?? 'PMI')),
            'group_reply_to_bot' => isset($b['group_reply_to_bot']) ? 1 : 0,
            'group_system_prompt' => trim((string) ($b['group_system_prompt'] ?? '')),

            'ai_agent_id' => (int) ($b['ai_agent_id'] ?? 0) ?: null,
            'use_rag' => isset($b['use_rag']) ? 1 : 0,
            'use_verified_info' => isset($b['use_verified_info']) ? 1 : 0,
            'max_tokens' => max(100, min(2048, (int) ($b['max_tokens'] ?? 350))),
            'updated_by' => Auth::id(),
        ];

        $token = trim((string) ($b['wagw_token'] ?? ''));
        $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
        if ($token !== '' && $token !== '********') {
            $data['wagw_token_encrypted'] = encrypt_secret($token);
        }

        $hmac = trim((string) ($b['wagw_hmac_secret'] ?? ''));
        if ($hmac !== '' && $hmac !== '********') {
            $data['wagw_hmac_secret_encrypted'] = encrypt_secret($hmac);
        }

        $exists = Database::fetch('SELECT id FROM wa_bot_settings WHERE id = 1');
        if ($exists) {
            Database::update('wa_bot_settings', $data, 'id = ?', [1]);
        } else {
            $data['id'] = 1;
            Database::insert('wa_bot_settings', $data);
        }

        // Save authorized Admin WA numbers (for destructive/admin WA commands like hapus data)
        if (array_key_exists('admin_wa_phones', $b)) {
            MorningGreetingService::upsertSetting('wa_admin_phones', trim((string) $b['admin_wa_phones']), Auth::id());
        }
        // Save additional Internal WA numbers (besides employees table & WA groups)
        if (array_key_exists('internal_wa_phones', $b)) {
            MorningGreetingService::upsertSetting('wa_internal_phones', trim((string) $b['internal_wa_phones']), Auth::id());
        }

        AuditLogger::log('wa_bot_settings_updated', 'wa_chatbot', 'wa_bot_settings', '1', 'Memperbarui pengaturan WhatsApp AI Chatbot (Grup & Personal)');
        flash('success', 'Pengaturan WhatsApp AI Chatbot berhasil disimpan.');
        Response::redirect('/wa-chatbot');
    }

    public function storeRule(Request $request): void
    {
        $chatType = ($request->input('chat_type') === 'private') ? 'private' : 'group';
        $jid = trim((string) $request->input('jid_or_phone', ''));
        $label = trim((string) $request->input('label', ''));
        $action = (string) $request->input('access_action', 'allow');
        if ($jid === '' || $label === '') {
            flash('error', 'JID/Nomor dan Label wajib diisi.');
            Response::redirect('/wa-chatbot');
        }

        $exists = Database::fetch('SELECT id FROM wa_bot_rules WHERE chat_type = ? AND jid_or_phone = ?', [$chatType, $jid]);
        $payload = [
            'chat_type' => $chatType,
            'jid_or_phone' => $jid,
            'label' => $label,
            'access_action' => in_array($action, ['allow', 'block', 'custom_prompt'], true) ? $action : 'allow',
            'custom_prompt' => trim((string) $request->input('custom_prompt', '')) ?: null,
            'is_active' => 1,
            'created_by' => Auth::id(),
        ];

        if ($exists) {
            Database::update('wa_bot_rules', $payload, 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('wa_bot_rules', $payload);
        }

        AuditLogger::log('wa_bot_rule_saved', 'wa_chatbot', 'wa_bot_rule', $jid, "Menyimpan aturan WA ({$chatType}): {$label} -> {$action}");
        flash('success', "Aturan {$chatType} untuk \"{$label}\" berhasil disimpan.");
        Response::redirect('/wa-chatbot');
    }

    public function updateRule(Request $request): void
    {
        $id = (int) $request->param('id');
        $chatType = ($request->input('chat_type') === 'private') ? 'private' : 'group';
        $action = (string) $request->input('access_action', 'allow');
        Database::update('wa_bot_rules', [
            'chat_type' => $chatType,
            'jid_or_phone' => trim((string) $request->input('jid_or_phone', '')),
            'label' => trim((string) $request->input('label', '')),
            'access_action' => in_array($action, ['allow', 'block', 'custom_prompt'], true) ? $action : 'allow',
            'custom_prompt' => trim((string) $request->input('custom_prompt', '')) ?: null,
            'is_active' => isset($request->body['is_active']) ? 1 : 0,
        ], 'id = ?', [$id]);
        AuditLogger::log('wa_bot_rule_updated', 'wa_chatbot', 'wa_bot_rule', (string) $id, "Memperbarui aturan WA #{$id}");
        flash('success', 'Aturan grup/kontak berhasil diperbarui.');
        Response::redirect('/wa-chatbot');
    }

    public function deleteRule(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM wa_bot_rules WHERE id = ?', [$id]);
        AuditLogger::log('wa_bot_rule_deleted', 'wa_chatbot', 'wa_bot_rule', (string) $id, "Menghapus aturan WA #{$id}");
        flash('success', 'Aturan grup/kontak dihapus.');
        Response::redirect('/wa-chatbot');
    }

    public function storeResponse(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $keywords = trim((string) $request->input('keywords', ''));
        $sourceType = (string) $request->input('source_type', 'static_text');
        $responseText = trim((string) $request->input('response_text', ''));

        if ($title === '' || $keywords === '') {
            flash('error', 'Judul dan kata kunci pemicu wajib diisi.');
            Response::redirect('/wa-chatbot');
        }
        if ($sourceType === 'static_text' && $responseText === '') {
            flash('error', 'Teks jawaban wajib diisi untuk sumber jawaban Teks Statis.');
            Response::redirect('/wa-chatbot');
        }

        $id = Database::insert('wa_bot_responses', [
            'title' => $title,
            'chat_scope' => in_array($request->input('chat_scope'), ['both', 'group', 'private'], true) ? $request->input('chat_scope') : 'both',
            'match_type' => in_array($request->input('match_type'), ['contains', 'exact', 'starts_with'], true) ? $request->input('match_type') : 'contains',
            'keywords' => $keywords,
            'source_type' => in_array($sourceType, ['static_text', 'db_agendas', 'db_news', 'db_info_verified', 'db_tasks', 'db_employees'], true) ? $sourceType : 'static_text',
            'response_text' => $responseText ?: null,
            'priority' => max(1, (int) $request->input('priority', 10)),
            'is_active' => 1,
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('wa_bot_response_created', 'wa_chatbot', 'wa_bot_response', (string) $id, "Menambahkan jawaban tabel WA: {$title}");
        flash('success', "Menu layanan \"{$title}\" berhasil disimpan.");
        $redir = (string) $request->input('redirect_to', '/wa-chatbot');
        Response::redirect(in_array($redir, ['/wa-services', '/wa-chatbot'], true) ? $redir : '/wa-chatbot');
    }

    public function serviceMenus(Request $request): void
    {
        $responses = Database::fetchAll('SELECT * FROM wa_bot_responses ORDER BY priority DESC, id ASC');
        $mainMenu = self::getMainMenuConfig();
        $menuPreview = self::buildDynamicServiceMenuReply();

        View::render('Communication/wa_service_menus', [
            'pageTitle' => 'Menu Layanan & Kata Kunci WhatsApp',
            'activeMenu' => 'wa-services',
            'breadcrumbs' => [
                ['label' => 'Communication', 'url' => url('/wa-chatbot')],
                ['label' => 'Menu Layanan WA', 'url' => url('/wa-services')],
            ],
            'responses' => $responses,
            'mainMenu' => $mainMenu,
            'menuPreview' => $menuPreview,
        ]);
    }

    public static function getMainMenuConfig(): array
    {
        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        $rows = Database::fetchAll("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'wa_main_menu_%'");
        $map = [];
        foreach ($rows as $r) {
            $map[$r['setting_key']] = (string) ($r['setting_value'] ?? '');
        }
        return [
            'enabled' => ($map['wa_main_menu_enabled'] ?? '1') === '1',
            'keywords' => trim($map['wa_main_menu_keywords'] ?? 'menu, layanan, menu layanan, daftar layanan, bantuan, help, mulai, start'),
            'greeting' => trim($map['wa_main_menu_greeting'] ?? "Halo! Senang bisa membantu Anda di *{$orgName}* 😊❤️\n\nAda yang bisa kami bantu hari ini? Silakan pilih nomor atau ketik langsung kebutuhan Anda di bawah ini:"),
            'footer' => trim($map['wa_main_menu_footer'] ?? "_Balas dengan *angka menu* (misal: *1*) atau ketik *kata kunci* layanan yang diinginkan. Di grup WA, awali dengan *PMI* atau *@mention*._"),
            'show_builtin' => ($map['wa_main_menu_show_builtin'] ?? '1') === '1',
        ];
    }

    public function saveMainMenuConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        MorningGreetingService::upsertSetting('wa_main_menu_enabled', isset($b['wa_main_menu_enabled']) ? '1' : '0', $uid);
        MorningGreetingService::upsertSetting('wa_main_menu_keywords', trim((string) ($b['wa_main_menu_keywords'] ?? 'menu, layanan, bantuan')), $uid);
        MorningGreetingService::upsertSetting('wa_main_menu_greeting', trim((string) ($b['wa_main_menu_greeting'] ?? '')), $uid);
        MorningGreetingService::upsertSetting('wa_main_menu_footer', trim((string) ($b['wa_main_menu_footer'] ?? '')), $uid);
        MorningGreetingService::upsertSetting('wa_main_menu_show_builtin', isset($b['wa_main_menu_show_builtin']) ? '1' : '0', $uid);

        AuditLogger::log('wa_main_menu_updated', 'wa_chatbot', 'settings', 'wa_main_menu', 'Memperbarui Menu Utama & Sapaan Layanan WA');
        flash('success', 'Pengaturan Menu Utama (Sapaan & Daftar Layanan WA) berhasil disimpan.');
        Response::redirect('/wa-services');
    }

    public function toggleResponse(Request $request): void
    {
        $id = (int) $request->param('id');
        $row = Database::fetch('SELECT id, title, is_active FROM wa_bot_responses WHERE id = ?', [$id]);
        if ($row) {
            $next = !empty($row['is_active']) ? 0 : 1;
            Database::update('wa_bot_responses', ['is_active' => $next], 'id = ?', [$id]);
            AuditLogger::log('wa_bot_response_toggled', 'wa_chatbot', 'wa_bot_response', (string) $id, "Menu layanan \"{$row['title']}\" diubah menjadi " . ($next ? 'Aktif' : 'Nonaktif'));
            flash('success', "Menu layanan \"{$row['title']}\" sekarang " . ($next ? 'AKTIF' : 'NONAKTIF') . '.');
        }
        $redir = (string) $request->input('redirect_to', '/wa-services');
        Response::redirect(in_array($redir, ['/wa-services', '/wa-chatbot'], true) ? $redir : '/wa-services');
    }

    public static function buildDynamicServiceMenuReply(bool $isInternal = true): string
    {
        $cfg = self::getMainMenuConfig();
        $internalOnlySources = ['db_employees', 'db_tasks', 'db_info_verified', 'db_agendas'];
        $activeRules = Database::fetchAll('SELECT title, keywords, source_type FROM wa_bot_responses WHERE is_active = 1 ORDER BY priority DESC, id ASC LIMIT 25');
        if (!$isInternal) {
            $activeRules = array_values(array_filter(
                $activeRules,
                fn($r) => !in_array((string) ($r['source_type'] ?? ''), $internalOnlySources, true)
            ));
        }

        $lines = [];
        $no = 1;
        foreach ($activeRules as $r) {
            $kws = array_values(array_filter(array_map('trim', explode(',', (string) ($r['keywords'] ?? '')))));
            $sampleKw = !empty($kws) ? implode(' / ', array_slice($kws, 0, 2)) : '-';
            $lines[] = "*{$no}. {$r['title']}*\n   👉 Ketik *{$no}* atau `{$sampleKw}`";
            $no++;
        }

        $msg = $cfg['greeting'] . "\n\n";

        if (!empty($lines)) {
            $msg .= "*📌 DAFTAR MENU LAYANAN:*\n" . implode("\n", $lines);
        }

        if ($cfg['show_builtin']) {
            $msg .= (!empty($lines) ? "\n\n" : '') . "*⚡ LAYANAN PUBLIK REAL-TIME PMI JATENG:*\n"
                . "• *Stok Darah & Mobile Unit (36 UDD):* `stok darah` / `jadwal mobile unit` / `alamat udd`\n"
                . "• *Layanan Mobil Jenazah (MJ):* `layanan mobil jenazah`\n"
                . "• *Info Gempa BMKG & Cuaca:* `info gempa` / `cuaca hari ini`";

            if ($isInternal) {
                $msg .= "\n\n*🏢 LAYANAN INTERNAL E-OFFICE & HUMAS:*\n"
                    . "• *E-Office Internal:* `presensi hari ini` / `daftar cuti` / `daftar dinas luar` / `kendaraan digunakan` / `rekap kendaraan` / `surat masuk` / `pengadaan` / `kasbon`\n"
                    . "• *Buat Konten Humas:* `buatkan caption medsos ...` / `buatkan rilis ...` / `buatkan laporan kegiatan ...` / `template undangan` / `template pengumuman`";
            }
        }

        if ($cfg['footer'] !== '') {
            $msg .= "\n\n" . $cfg['footer'];
        }

        return $msg;
    }

    public function updateResponse(Request $request): void
    {
        $id = (int) $request->param('id');
        $sourceType = (string) $request->input('source_type', 'static_text');
        Database::update('wa_bot_responses', [
            'title' => trim((string) $request->input('title', '')),
            'chat_scope' => in_array($request->input('chat_scope'), ['both', 'group', 'private'], true) ? $request->input('chat_scope') : 'both',
            'match_type' => in_array($request->input('match_type'), ['contains', 'exact', 'starts_with'], true) ? $request->input('match_type') : 'contains',
            'keywords' => trim((string) $request->input('keywords', '')),
            'source_type' => in_array($sourceType, ['static_text', 'db_agendas', 'db_news', 'db_info_verified', 'db_tasks', 'db_employees'], true) ? $sourceType : 'static_text',
            'response_text' => trim((string) $request->input('response_text', '')) ?: null,
            'priority' => max(1, (int) $request->input('priority', 10)),
            'is_active' => isset($request->body['is_active']) ? 1 : 0,
        ], 'id = ?', [$id]);
        AuditLogger::log('wa_bot_response_updated', 'wa_chatbot', 'wa_bot_response', (string) $id, "Memperbarui jawaban tabel WA #{$id}");
        flash('success', 'Menu layanan berhasil diperbarui.');
        $redir = (string) $request->input('redirect_to', '/wa-chatbot');
        Response::redirect(in_array($redir, ['/wa-services', '/wa-chatbot'], true) ? $redir : '/wa-chatbot');
    }

    public function deleteResponse(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM wa_bot_responses WHERE id = ?', [$id]);
        AuditLogger::log('wa_bot_response_deleted', 'wa_chatbot', 'wa_bot_response', (string) $id, "Menghapus jawaban tabel WA #{$id}");
        flash('success', 'Menu layanan dihapus.');
        $redir = (string) $request->input('redirect_to', '/wa-chatbot');
        Response::redirect(in_array($redir, ['/wa-services', '/wa-chatbot'], true) ? $redir : '/wa-chatbot');
    }

    public function sendManualMessage(Request $request): void
    {
        $target = trim((string) $request->input('target', ''));
        $message = trim((string) $request->input('message', ''));
        if ($target === '' || $message === '') {
            flash('error', 'Target (nomor/JID) dan pesan wajib diisi.');
            Response::redirect('/wa-chatbot');
        }

        $settings = $this->getSettings();
        $res = $this->sendViaWagw($settings, $target, $message);

        Database::insert('wa_messages', [
            'chat_type' => str_contains($target, '@g.us') ? 'group' : 'private',
            'chat_jid' => $target,
            'sender_name' => Auth::user()['name'] ?? 'Admin',
            'incoming_text' => '[Kirim Manual dari Dashboard]',
            'reply_text' => $message,
            'status' => $res['success'] ? 'outbound_manual' : 'error',
            'reason' => $res['success'] ? 'Terkirim via WAGW' : $res['error'],
        ]);

        flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Pesan WhatsApp berhasil dikirim!' : 'Gagal mengirim WA: ' . $res['error']);
        Response::redirect('/wa-chatbot');
    }

    public function saveMorningConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['morning_greeting_enabled']) ? '1' : '0';
        $useAi = isset($b['morning_greeting_use_ai']) ? '1' : '0';
        $includeSummary = isset($b['morning_greeting_include_summary']) ? '1' : '0';
        $customNote = trim((string) ($b['morning_greeting_custom_note'] ?? ''));
        $sendTime = trim((string) ($b['morning_greeting_send_time'] ?? '06:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) {
            $sendTime = '06:00';
        }

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['morning_greeting_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['morning_greeting_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        MorningGreetingService::upsertSetting('morning_greeting_enabled', $enabled, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_send_time', $sendTime, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_use_ai', $useAi, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_include_summary', $includeSummary, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_custom_note', $customNote, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_group_jids', json_encode($selectedJids), $uid);

        AuditLogger::log('morning_greeting_config_updated', 'wa_chatbot', 'settings', 'morning_greeting', 'Memperbarui pengaturan Sapaan Pagi 06:00 (' . count($selectedJids) . ' grup WA)');
        flash('success', 'Pengaturan Salam Sapaan Pagi (06:00 WIB) berhasil disimpan (' . count($selectedJids) . ' grup tujuan).');
        Response::redirect('/wa-chatbot');
    }

    public function sendMorningNow(Request $request): void
    {
        $res = MorningGreetingService::dispatch(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/wa-chatbot');
    }

    /**
     * API Endpoint for n8n Hybrid Workflow (POST /api/wa-bot/reply)
     * Header: X-PMI-Webhook-Secret: <N8N_WEBHOOK_SECRET>
     */
    public function apiReplyFromN8n(Request $request): void
    {
        $secret = (string) Env::get('N8N_WEBHOOK_SECRET', '');
        $provided = (string) ($_SERVER['HTTP_X_PMI_WEBHOOK_SECRET'] ?? $request->input('secret', ''));
        if ($secret === '' || !hash_equals($secret, $provided)) {
            Response::json(['success' => false, 'message' => 'Invalid X-PMI-Webhook-Secret.'], 401);
        }

        $result = $this->processIncomingMessage($request->body);
        Response::json($result, 200);
    }

    /**
     * Direct Webhook Endpoint from WAGW (POST /api/webhooks/wagw)
     * Validates HMAC SHA-256 (X-WAGW-Signature) using encrypted secret in DB
     */
    public function webhookDirectWagw(Request $request): void
    {
        $settings = $this->getSettings();
        $hmacSecret = !empty($settings['wagw_hmac_secret_encrypted'])
            ? decrypt_secret((string) $settings['wagw_hmac_secret_encrypted'])
            : '';

        $rawBody = (string) file_get_contents('php://input');
        $sigHeader = (string) ($_SERVER['HTTP_X_WAGW_SIGNATURE'] ?? '');

        if ($hmacSecret !== '') {
            if (!str_starts_with($sigHeader, 'sha256=')) {
                $this->logMessage('', 'group', '', 'WAGW Webhook', '', '[Webhook diterima tanpa X-WAGW-Signature]', null, false, null, 'error', 'Missing X-WAGW-Signature header');
                Response::json(['success' => false, 'message' => 'Missing signature'], 401);
            }
            $expected = hash_hmac('sha256', $rawBody, $hmacSecret);
            $received = substr($sigHeader, 7);
            if (!hash_equals($expected, $received)) {
                $this->logMessage('', 'group', '', 'WAGW Webhook', '', '[Webhook ditolak: HMAC Secret tidak cocok]', null, false, null, 'error', 'Invalid HMAC signature — periksa WAGW HMAC Secret');
                Response::json(['success' => false, 'message' => 'Invalid signature'], 401);
            }
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || ($payload['event'] ?? '') !== 'message.received') {
            Response::json(['success' => true, 'message' => 'Ignored non-message event'], 200);
        }

        $data = $payload['data'] ?? [];
        $result = $this->processIncomingMessage($data);

        if (!empty($result['should_reply']) && !empty($result['reply_text'])) {
            $recipient = !empty($data['is_group']) ? (string) ($data['sender_jid'] ?? '') : (string) ($data['sender'] ?? '');
            if ($recipient !== '') {
                $this->sendViaWagw($settings, $recipient, (string) $result['reply_text']);
            }
        }

        Response::json(['success' => true, 'processed' => $result['should_reply'] ?? false]);
    }

    private function processIncomingMessage(array $data): array
    {
        $settings = $this->getSettings();
        $isGroup = !empty($data['is_group']);
        $chatType = $isGroup ? 'group' : 'private';
        $content = trim((string) ($data['content'] ?? $data['question'] ?? ''));
        $senderPhone = trim((string) ($data['sender'] ?? $data['participant'] ?? $data['author'] ?? ''));
        $senderName = trim((string) ($data['push_name'] ?? $senderPhone));
        $chatJid = trim((string) ($isGroup ? ($data['sender_jid'] ?? $data['group_jid'] ?? $data['recipient'] ?? '') : $senderPhone));
        $extMsgId = trim((string) ($data['raw_message_id'] ?? ''));

        if ($content === '') {
            return ['success' => true, 'should_reply' => false, 'reason' => 'Pesan kosong', 'choices' => []];
        }

        // 0. PRESENSI PETUGAS PIKET POSKO — One-time WhatsApp Verification (Private DM only)
        if (!$isGroup && \App\Services\PresensiPoskoService::isVerificationMessage($content)) {
            $extraCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
            $vRes = \App\Services\PresensiPoskoService::processWebhookVerification($senderPhone, $content, 'wagw', $extraCandidates);
            $replyText = (string) ($vRes['reply_text'] ?? 'Proses verifikasi selesai.');
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $replyText,
                false,
                'Presensi Piket Posko Verifier',
                !empty($vRes['success']) ? 'replied' : 'blocked',
                'Verifikasi Presensi Posko: ' . ($vRes['status'] ?? 'unknown')
            );
            return [
                'success' => true,
                'should_reply' => true,
                'reply_text' => $replyText,
                'reason' => 'Verifikasi Presensi Piket Posko',
                'choices' => [],
            ];
        }

        // 1. Master ON/OFF
        if (empty($settings['is_enabled'])) {
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'ignored', 'Chatbot sedang dinonaktifkan');
            return ['success' => true, 'should_reply' => false, 'reason' => 'Chatbot dinonaktifkan di pengaturan', 'choices' => []];
        }

        // 2. Check Personal / Group Toggle & Specific Rules
        $rule = $this->findMatchingRule($chatType, $chatJid, $senderPhone);

        if ($isGroup) {
            if (empty($settings['allow_group_chat'])) {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Mode chat grup dinonaktifkan');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Chat grup dinonaktifkan', 'choices' => []];
            }
            if ($settings['group_mode'] === 'whitelist_only' && (!$rule || $rule['access_action'] === 'block')) {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Grup tidak terdaftar di whitelist');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Grup tidak ada di whitelist', 'choices' => []];
            }
            if ($rule && $rule['access_action'] === 'block') {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Grup diblokir oleh aturan');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Grup diblokir', 'choices' => []];
            }

            // Group trigger check (keyword / mention / reply to bot)
            if (!$this->matchesGroupTrigger($settings, $content, $data)) {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'ignored', 'Tidak memenuhi pemicu grup (keyword/mention)');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Tidak memenuhi keyword/mention grup', 'choices' => []];
            }
        } else {
            if (empty($settings['allow_private_chat'])) {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Mode chat pribadi dinonaktifkan');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Chat pribadi dinonaktifkan', 'choices' => []];
            }
            if ($settings['private_mode'] === 'whitelist_only' && (!$rule || $rule['access_action'] === 'block')) {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Nomor tidak terdaftar di whitelist');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Nomor tidak ada di whitelist', 'choices' => []];
            }
            if ($rule && $rule['access_action'] === 'block') {
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, null, false, null, 'blocked', 'Nomor diblokir oleh aturan');
                return ['success' => true, 'should_reply' => false, 'reason' => 'Nomor diblokir', 'choices' => []];
            }
        }

        // 2.5. LAYER 0 — Authorized Admin Data Commands (hapus data / nonaktifkan data / aktifkan data)
        $adminResult = $this->handleAdminCommand($settings, $content, $senderPhone, $senderName, $chatType, $chatJid, $extMsgId, $data);
        if ($adminResult !== null) {
            return $adminResult;
        }

        // Resolve sender identity & Internal vs Public access level
        // Internal = Group WA, terdaftar di Data Pegawai/Pengurus/Relawan, Admin WA, atau Nomor WA Internal Tambahan
        $earlyClean = $this->stripInvisibleAndPrefixes($content, $settings);
        $earlyText = $earlyClean !== '' ? $earlyClean : $content;
        $senderCandidatesEarly = $this->extractSenderIdentifiers($senderPhone, $data);
        $senderEmpEarly = $this->resolveSenderEmployee($senderPhone, $senderName, $data);
        $isInternal = $this->isInternalAuthorized($isGroup, $senderEmpEarly, $senderCandidatesEarly);

        // 2.6. LAYER 0.5 — Pembuatan & Revisi Konten Humas via WA (Khusus Internal PMI)
        $revisionInst = WaContentGeneratorService::detectRevisionIntent($earlyText);
        if ($revisionInst !== null) {
            if (!$isInternal) {
                $pubMsg = $this->buildPublicOnlyNotice();
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari Revisi Konten Internal');
                return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
            }
            $agentEarly = !empty($settings['ai_agent_id'])
                ? Database::fetch('SELECT * FROM ai_agents WHERE id = ? AND is_active = 1', [(int) $settings['ai_agent_id']])
                : null;
            $revRes = WaContentGeneratorService::reviseLastDraft($revisionInst, $chatJid, $settings, $agentEarly, $senderEmpEarly, $senderName);
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $revRes['content'],
                false,
                $revRes['model_used'],
                $revRes['success'] ? 'replied' : 'error',
                'Humas WA Generator: ' . $revRes['label'] . (!empty($revRes['saved_id']) ? ' (Draft #' . $revRes['saved_id'] . ')' : '')
            );
            return $this->buildCommandResponse($chatType, $revRes['content'], $revRes['model_used']);
        }

        $contentIntent = WaContentGeneratorService::detectIntent($earlyText);
        if ($contentIntent !== null) {
            if (!$isInternal) {
                $pubMsg = $this->buildPublicOnlyNotice();
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari Generator Konten Internal');
                return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
            }
            $agentEarly = !empty($settings['ai_agent_id'])
                ? Database::fetch('SELECT * FROM ai_agents WHERE id = ? AND is_active = 1', [(int) $settings['ai_agent_id']])
                : null;
            $genRes = WaContentGeneratorService::generate($contentIntent, $settings, $agentEarly, $senderEmpEarly, $senderName, $chatType, $data);
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $genRes['content'],
                false,
                $genRes['model_used'],
                $genRes['success'] ? 'replied' : 'error',
                'Humas WA Generator: ' . $genRes['label'] . (!empty($genRes['saved_id']) ? ' (Draft #' . $genRes['saved_id'] . ')' : '')
            );
            return $this->buildCommandResponse($chatType, $genRes['content'], $genRes['model_used']);
        }

        // 3. LAYER 1 — Menu Utama (Sapaan + Daftar Layanan) & Database Table Responses (wa_bot_responses)
        $mainMenuCfg = self::getMainMenuConfig();
        if ($mainMenuCfg['enabled']) {
            $lowMenuCheck = mb_strtolower(trim($earlyText));
            $menuKeywords = array_values(array_filter(array_map(fn($k) => mb_strtolower(trim($k)), explode(',', $mainMenuCfg['keywords']))));
            if ($lowMenuCheck !== '' && in_array($lowMenuCheck, $menuKeywords, true)) {
                $menuReply = self::buildDynamicServiceMenuReply($isInternal);
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $menuReply, false, 'Menu Utama WA', 'replied', $isInternal ? 'Menu Utama (Internal)' : 'Menu Utama (Publik)');
                return $this->buildCommandResponse($chatType, $menuReply, 'Menu Utama WA');
            }
        }

        // Support replying with menu number ("1", "2", "3"...) corresponding to active wa_bot_responses order (filtered for public)
        $internalOnlySources = ['db_employees', 'db_tasks', 'db_info_verified', 'db_agendas'];
        if (preg_match('/^(\d{1,2})$/', trim($earlyText), $nm)) {
            $idx = (int) $nm[1];
            if ($idx >= 1 && $idx <= 25) {
                $activeList = Database::fetchAll('SELECT * FROM wa_bot_responses WHERE is_active = 1 ORDER BY priority DESC, id ASC LIMIT 25');
                if (!$isInternal) {
                    $activeList = array_values(array_filter($activeList, fn($r) => !in_array((string) ($r['source_type'] ?? ''), $internalOnlySources, true)));
                }
                if (isset($activeList[$idx - 1])) {
                    $chosen = $activeList[$idx - 1];
                    $replyText = $this->renderTableSource($chosen, $earlyText);
                    $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $replyText, false, 'Menu Layanan #' . $idx, 'replied', 'Pilih Menu #' . $idx . ': ' . $chosen['title']);
                    return $this->buildCommandResponse($chatType, $replyText, 'Menu Layanan #' . $idx);
                }
            }
        }

        $engineMode = (string) ($settings['reply_engine_mode'] ?? 'table_then_ai');
        if ($engineMode !== 'ai_only') {
            $tableHit = $this->matchTableResponse($content, $chatType);
            if ($tableHit !== null) {
                if (!$isInternal && in_array((string) ($tableHit['source_type'] ?? ''), $internalOnlySources, true)) {
                    $pubMsg = $this->buildPublicOnlyNotice();
                    $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari data internal: ' . $tableHit['title']);
                    return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
                }
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $tableHit['reply_text'],
                    false,
                    'Tabel DB: ' . $tableHit['source_label'],
                    'replied',
                    'Cocok aturan tabel: ' . $tableHit['title']
                );
                return [
                    'success' => true,
                    'should_reply' => true,
                    'chat_type' => $chatType,
                    'reply_source' => 'database_table',
                    'reply_text' => $tableHit['reply_text'],
                    'model_used' => 'Tabel DB: ' . $tableHit['source_label'],
                    'choices' => [
                        ['message' => ['role' => 'assistant', 'content' => $tableHit['reply_text']]],
                    ],
                ];
            }

            if ($engineMode === 'table_only') {
                $fallbackMsg = 'Maaf, informasi tersebut belum tersedia di tabel layanan otomatis kami. Silakan ketik kata kunci lain atau hubungi petugas.';
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $fallbackMsg, false, 'Tabel DB (No Match)', 'ignored', 'Mode Hanya Tabel — tidak ada kata kunci yang cocok');
                return [
                    'success' => true,
                    'should_reply' => false,
                    'reply_source' => 'none',
                    'reason' => 'Mode Hanya Tabel — tidak cocok dengan aturan tabel',
                    'choices' => [],
                ];
            }
        }

        // 4. LAYER 2 — AI Gateway + RAG Fallback (Custom Rule > Group/Private Prompt > Selected AI Agent)
        $agent = null;
        if (!empty($settings['ai_agent_id'])) {
            $agent = Database::fetch('SELECT * FROM ai_agents WHERE id = ? AND is_active = 1', [(int) $settings['ai_agent_id']]);
        }

        $appSettings = View::loadSettings();
        $orgName = (string) ($appSettings['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        $appName = (string) ($appSettings['app_name'] ?? 'PMI Virtual AI Office');

        $basePrompt = $isGroup
            ? (string) ($settings['group_system_prompt'] ?: "Anda adalah rekan asisten virtual resmi {$orgName} di grup WhatsApp. Berkomunikasilah secara hangat, santun, sigap, dan natural layaknya rekan kerja/staf Humas PMI yang ramah.")
            : (string) ($settings['private_system_prompt'] ?: "Anda adalah rekan asisten virtual resmi {$orgName} di WhatsApp. Berkomunikasilah secara hangat, empatik, ramah, dan natural seperti manusia yang sedang membantu lewat chat WhatsApp.");

        if ($rule && $rule['access_action'] === 'custom_prompt' && !empty($rule['custom_prompt'])) {
            $basePrompt = (string) $rule['custom_prompt'];
        }

        $identityGuard = "IDENTITAS & GAYA KOMUNIKASI HUMANIS:\n"
            . "- Nama Anda adalah *Asisten Virtual {$orgName}* (bagian dari *{$appName}*).\n"
            . "- Jika pengguna bertanya 'siapa kamu' atau tentang identitas Anda, perkenalkan diri dengan hangat sebagai Asisten Virtual Resmi {$orgName} yang siap membantu informasi, agenda, kehumasan, dan layanan kemanusiaan {$orgName}.\n"
            . "- DILARANG KERAS menyebut diri Anda sebagai 'model bahasa besar', 'dikembangkan oleh Google', 'Gemini', 'OpenAI', 'ChatGPT', atau vendor AI pihak ketiga mana pun.\n"
            . "- GAYA BAHASA MANUSIAWI & NATURAL:\n"
            . "  • Gunakan Bahasa Indonesia yang hangat, ramah, santun, dan mengalir seperti chat WhatsApp dengan rekan kerja atau petugas PMI yang baik hati — hindari gaya kaku, terlalu formal/birokratis, atau terdengar seperti template robot.\n"
            . "  • JANGAN mengulang perkenalan lengkap atau jabatan lengkap pengirim di setiap balasan (contoh yang dihindari: 'Halo Bapak X, ST (Kepala Bagian...)'). Cukup sapa singkat dan natural bila perlu (misalnya 'Siap Pak Danang,', 'Baik Bu,', 'Halo Kak,'), atau langsung lanjutkan obrolan jika sedang melanjutkan percakapan.\n"
            . "  • Untuk sapaan, ucapan terima kasih, atau pertanyaan ringan, balas dengan kalimat percakapan yang natural dan hangat (tidak perlu dipaksakan memakai bullet point). Gunakan poin/daftar hanya jika memang sedang merinci beberapa hal.\n"
            . "  • Jika pengguna sedang bingung, kelelahan, terburu-buru, atau menghadapi kondisi darurat/kemanusiaan (donor darah, mobil jenazah, bencana), dahulukan empati yang tulus sebelum memberi solusi.\n"
            . "  • JANGAN menutup setiap jawaban dengan kalimat template yang sama berulang-ulang (seperti 'Apakah ada hal lain yang bisa saya bantu terkait tugas kehumasan, agenda, atau operasional hari ini?'). Sesuaikan penutup dengan konteks percakapan atau cukup akhiri secara natural.\n"
            . "- ATURAN AKURASI: DILARANG KERAS mengarang data kejadian, korban, penyebab, jam, atau lokasi jika tidak ada di sumber berita/database. Jika data tidak ditemukan, sampaikan dengan jujur dan sopan.\n"
            . "- DILARANG MENGAKU SUDAH MENYINKRONKAN / MENGUBAH / MENGHAPUS DATA: Anda hanya menjawab teks; bila pengguna meminta sinkronisasi, arahkan dengan ramah untuk mengetik perintah *sinkronkan data* (atau *sinkronkan agenda / pegawai / udd / bmkg*).\n"
            . "- FORMAT WHATSAPP: Gunakan *tebal* atau _miring_ seperlunya agar enak dibaca di HP. DILARANG menggunakan tabel Markdown (|---|) atau tag HTML (<br>, <b>).\n\n"
            . "INSTRUKSI TAMBAHAN:\n";

        $sysPrompt = $identityGuard . $basePrompt;

        $mentionedContacts = $this->resolveMentionedContacts($content, $settings, $data);
        $mentionedEmployee = null;
        foreach ($mentionedContacts as $mc) {
            if (!empty($mc['employee']) && is_array($mc['employee'])) {
                $mentionedEmployee = $mc['employee'];
                break;
            }
        }
        $contentForClean = $content;
        foreach ($mentionedContacts as $mc) {
            if (!empty($mc['name']) && !empty($mc['digits'])) {
                $contentForClean = preg_replace('/@' . preg_quote((string) $mc['digits'], '/') . '\b/u', (string) $mc['name'], $contentForClean) ?? $contentForClean;
            }
        }

        $cleanQuestion = $this->stripInvisibleAndPrefixes($contentForClean, $settings);
        if ($cleanQuestion === '') {
            $cleanQuestion = $contentForClean;
        }

        // Resolve sender identity from employees table (matching WA phone number / push_name)
        $senderEmployee = $this->resolveSenderEmployee($senderPhone, $senderName, $data);

        // 3.2. WHO AM I ("siapa saya" / "saya siapa" / "profil saya" / "data saya")
        if (preg_match('/^(siapa\s+saya|saya\s+siapa|cek\s+profil(\s+saya)?|profil\s+saya|data\s+saya|identitas\s+saya|kenal\s+saya\s+tidak|kamu\s+kenal\s+saya)\??$/iu', $cleanQuestion)) {
            $whoReply = $this->formatSenderIdentityReply($senderEmployee, $senderPhone, $senderName, $data);
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $whoReply,
                false,
                'Tabel Pegawai (Identitas WA)',
                'replied',
                $senderEmployee ? 'Cocok pegawai #' . $senderEmployee['id'] . ': ' . $senderEmployee['name'] : 'Nomor WA belum terdaftar di tabel pegawai'
            );
            return $this->buildCommandResponse($chatType, $whoReply, 'Tabel Pegawai (Identitas WA)');
        }

        // 3.25. GROUP MEMBERS ("siapa saja di group ini" / "daftar anggota group ini")
        if (preg_match('/\b(siapa\s+(saja|aja)(\s+yang\s+ada)?\s+di\s+(group|grup)\s+ini|daftar\s+(anggota|member|peserta|nama|kontak)\s+(group|grup)(\s+ini)?|(anggota|member|peserta)\s+(group|grup)\s+ini|(list|cek)\s+(anggota|member|peserta|kontak)\s+(group|grup)(\s+ini)?)\b/iu', $cleanQuestion)) {
            if (!$isGroup) {
                $msg = 'Perintah daftar anggota grup hanya dapat digunakan di dalam grup WhatsApp ya, Bapak/Ibu.';
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $msg, false, 'Daftar Anggota Grup', 'replied', 'Dipanggil dari chat pribadi');
                return $this->buildCommandResponse($chatType, $msg, 'Daftar Anggota Grup');
            }
            if (!$isInternal) {
                $pubMsg = $this->buildPublicOnlyNotice();
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari daftar anggota grup');
                return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
            }
            $membersReply = $this->formatGroupMembersReply($chatJid, $settings, $data);
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $membersReply, false, 'Daftar Anggota Grup', 'replied', 'Daftar anggota grup ' . $chatJid);
            return $this->buildCommandResponse($chatType, $membersReply, 'Daftar Anggota Grup');
        }

        // 3.3. LAYANAN MOBIL JENAZAH (MJ) — Kirim link form publik yang auto-share ke Grup Layanan MJ
        if (preg_match('/\b(mobil\s+jenazah|mobile\s+jenazah|layanan\s+mj|permintaan\s+mj|ambulan[cs]?e?\s+jenazah|pesan\s+mj|butuh\s+mj)\b/iu', $cleanQuestion)) {
            $formUrl = MjController::publicFormUrl();
            $mjReply = "🚑 *Layanan Mobil Jenazah — {$orgName}* 🚑\n\n"
                . "Untuk mengajukan permintaan Mobil Jenazah, silakan mengisi formulir online berikut:\n"
                . "👉 {$formUrl}\n\n"
                . "*Ketentuan Tarif Layanan MJ:*\n"
                . "• *Dalam Kota:* GRATIS (Rp 0)\n"
                . "• *Luar Kota:* Tarif dasar Rp 50.000 + Rp 7.500/km + biaya tol & penyeberangan kapal (jika ada)\n\n"
                . "*Data yang perlu disiapkan:*\n"
                . "• Data Pemohon + Foto KTP Pemohon\n"
                . "• Data Jenazah (Nama, Alamat, Lokasi Penjemputan, Tujuan, Tanggal & Jam Pengantaran)\n\n"
                . "_Setelah formulir dikirim, data akan otomatis diteruskan ke Grup Layanan Mobil Jenazah PMI Jawa Tengah untuk segera ditindaklanjuti._ 🙏";
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $mjReply,
                false,
                'Layanan Mobil Jenazah',
                'replied',
                'Kirim link formulir publik Layanan MJ'
            );
            return $this->buildCommandResponse($chatType, $mjReply, 'Layanan Mobil Jenazah');
        }

        // 3.4. UDD PMI SE-JATENG (Stok Darah, Jadwal Mobile Unit, Alamat UDD — sync dari udd.pmi-jateng.or.id)
        if (UddSyncService::isUddQuery($cleanQuestion)) {
            $uddReply = UddSyncService::answerWhatsAppQuery($cleanQuestion);
            if ($uddReply !== null) {
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $uddReply,
                    false,
                    'Tabel UDD Jateng (Sync)',
                    'replied',
                    'Data UDD PMI Se-Jawa Tengah'
                );
                return $this->buildCommandResponse($chatType, $uddReply, 'Tabel UDD Jateng (Sync)');
            }
        }

        // 3.43. MENU, INPUT, UPDATE HARIAN, INFOGRAFIS & REKAP POSKO NATAL & TAHUN BARU (NATARU)
        if (preg_match('/\b(infografis\s+(posko\s+)?nataru|peta\s+posko\s+nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeInfografisLinkMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Infografis Posko Nataru', 'replied', 'Link Infografis Posko Nataru');
            return $this->buildCommandResponse($chatType, $nReply, 'Infografis Posko Nataru');
        }
        if (preg_match('/\b(rekap\s+layanan\s+nataru|layanan\s+posko\s+nataru|laporan\s+harian\s+nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeDailyUpdatesRecapMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Layanan Harian Posko Nataru', 'replied', 'Rekap Layanan Harian Posko Nataru');
            return $this->buildCommandResponse($chatType, $nReply, 'Layanan Harian Posko Nataru');
        }
        if (preg_match('/\b(rekap\s+posko(\s+nataru)?|data\s+posko\s+nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeRecapMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Posko Nataru PMI Jateng', 'replied', 'Rekap Posko Natal & Tahun Baru');
            return $this->buildCommandResponse($chatType, $nReply, 'Posko Nataru PMI Jateng');
        }
        if (preg_match('/\b(update\s+(kegiatan|layanan|posko)\s+nataru|update\s+nataru|laporan\s+nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeUpdateFormMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Form Update Posko Nataru', 'replied', 'Link Form Update Layanan Harian Posko Nataru');
            return $this->buildCommandResponse($chatType, $nReply, 'Form Update Posko Nataru');
        }
        if (preg_match('/\b(input\s+(data\s+)?(posko\s+)?nataru|daftar\s+posko\s+nataru|form\s+posko\s+nataru|pendataan\s+posko\s+nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeInputFormMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Form Input Posko Nataru', 'replied', 'Link Form Input Data Posko Nataru');
            return $this->buildCommandResponse($chatType, $nReply, 'Form Input Posko Nataru');
        }
        if (preg_match('/\b(posko\s+nataru|posko\s+natal|nataru)\b/iu', $cleanQuestion)) {
            $nReply = NataruPoskoController::composeMenuMessage();
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $nReply, false, 'Menu Posko Nataru', 'replied', 'Menu Pilihan Posko Natal & Tahun Baru');
            return $this->buildCommandResponse($chatType, $nReply, 'Menu Posko Nataru');
        }

        $bmkgContext = '';
        $asksForNews = (bool) preg_match('/\b(berita|beritanya|berita-?beritanya|pemberitaan|artikel|kliping|link\s+berita|tautan\s+berita|kabar|cari(kan)?\s+(info|informasi|berita))\b/iu', $cleanQuestion);

        // 3.44. PERINGATAN DINI CUACA JAWA TENGAH (BMKG NOWCASTING)
        if (BmkgAlertService::isWeatherWarningQuery($cleanQuestion)) {
            $wReply = BmkgAlertService::answerWeatherWarningWhatsApp();
            if ($asksForNews) {
                $bmkgContext = $wReply;
            } else {
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $wReply,
                    false,
                    'BMKG Nowcast Jateng',
                    'replied',
                    'Peringatan Dini Cuaca Jawa Tengah BMKG'
                );
                return $this->buildCommandResponse($chatType, $wReply, 'BMKG Nowcast Jateng');
            }
        }

        // 3.45. INFO GEMPA BMKG REAL-TIME
        if (BmkgAlertService::isEarthquakeQuery($cleanQuestion)) {
            $eqReply = BmkgAlertService::answerWhatsAppQuery();
            if ($asksForNews) {
                $bmkgContext = $eqReply;
            } else {
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $eqReply,
                    false,
                    'BMKG TEWS Real-Time',
                    'replied',
                    'Informasi gempa bumi terkini BMKG'
                );
                return $this->buildCommandResponse($chatType, $eqReply, 'BMKG TEWS Real-Time');
            }
        }

        // 3.46. SURAT MASUK / KELUAR HARI INI, PRESENSI, DINAS LUAR, KENDARAAN & PENGADAAN/KASBON E-OFFICE (Khusus Internal PMI)
        $hasMentionedAttendanceQuery = $mentionedEmployee !== null && (bool) preg_match('/\b(presensi|absen|absensi|hadir|masuk|pulang|cuti|izin|ijin|sakit|dinas\s+luar|\bdl\b)\b/iu', $cleanQuestion);
        if (EofficeOpsService::isLettersOrVehicleQuery($cleanQuestion) || $hasMentionedAttendanceQuery) {
            if (!$isInternal) {
                $pubMsg = $this->buildPublicOnlyNotice();
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari data internal E-Office');
                return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
            }
            $eoReply = EofficeOpsService::answerWhatsAppQuery($cleanQuestion, $senderEmployee, $mentionedEmployee);
            if ($eoReply !== null) {
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $eoReply,
                    false,
                    'E-Office Surat, Presensi & Kendaraan',
                    'replied',
                    'Informasi Surat/Presensi/Kendaraan E-Office'
                );
                return $this->buildCommandResponse($chatType, $eoReply, 'E-Office Surat, Presensi & Kendaraan');
            }
        }

        // 3.47. REKAP LAPORAN GRUP WA (AI) — Kejadian, Tautan Instagram & Posko (Khusus Internal PMI)
        if (WaGroupRecapService::isGroupRecapQuery($cleanQuestion)) {
            if (!$isInternal) {
                $pubMsg = $this->buildPublicOnlyNotice();
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $pubMsg, false, 'Akses Publik', 'replied', 'Masyarakat umum dibatasi dari rekap grup internal');
                return $this->buildCommandResponse($chatType, $pubMsg, 'Akses Publik');
            }
            $recapReply = WaGroupRecapService::answerWhatsAppRecapQuery($cleanQuestion, $isGroup, $chatJid);
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $recapReply, false, 'WA Group AI Recap', 'replied', 'Rekap laporan grup WA oleh AI');
            return $this->buildCommandResponse($chatType, $recapReply, 'WA Group AI Recap');
        }

        // 3.5. LIVE WEATHER CHECK (Real-time Open-Meteo — supports Share Location GPS, city name, or default Semarang)
        $locLat = isset($data['latitude']) ? (float) $data['latitude'] : (isset($data['location']['latitude']) ? (float) $data['location']['latitude'] : null);
        $locLon = isset($data['longitude']) ? (float) $data['longitude'] : (isset($data['location']['longitude']) ? (float) $data['location']['longitude'] : null);
        if (WeatherService::isWeatherQuery($cleanQuestion) || ($locLat !== null && $locLon !== null && $locLat != 0.0 && $locLon != 0.0)) {
            $weatherReply = WeatherService::getWeatherReport($cleanQuestion, $locLat, $locLon);
            $this->logMessage(
                $extMsgId,
                $chatType,
                $senderPhone,
                $senderName,
                $chatJid,
                $content,
                $weatherReply,
                false,
                'Open-Meteo Weather API',
                'replied',
                'Informasi cuaca real-time'
            );
            return $this->buildCommandResponse($chatType, $weatherReply, 'Open-Meteo Weather API');
        }

        // Optional Verified Information Center Context & Live News Search
        $extraContext = '';
        if ($bmkgContext !== '') {
            $extraContext .= "\n\n=== DATA RESMI BMKG TERKINI ===\n{$bmkgContext}\n";
        }
        $usedNewsSearch = false;
        if (NewsSearchService::isNewsOrIncidentQuery($cleanQuestion)) {
            $searchQuery = NewsSearchService::extractSearchQuery($cleanQuestion);
            if (NewsSearchService::isGenericNewsFollowup($cleanQuestion) && $chatJid !== '') {
                try {
                    $recentRows = Database::fetchAll(
                        "SELECT incoming_text, reply_text FROM wa_messages
                         WHERE chat_type = ? AND chat_jid = ? AND status = 'replied'
                           AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                         ORDER BY id DESC LIMIT 3",
                        [$chatType, $chatJid]
                    );
                    foreach ($recentRows as $rr) {
                        $prevReply = (string) ($rr['reply_text'] ?? '');
                        if (str_contains($prevReply, 'INFO GEMPA BUMI TERKINI') && preg_match('/Wilayah:\s*([^\n]+)/iu', $prevReply, $wm)) {
                            $rawLoc = trim((string) $wm[1]);
                            $cleanLoc = trim((string) preg_replace('/^\d+\s*km\s+[A-Za-z\-]+\s+/iu', '', $rawLoc));
                            $cleanLoc = trim(str_replace('-', ' ', $cleanLoc));
                            $searchQuery = $cleanLoc !== '' ? ('gempa ' . $cleanLoc) : 'gempa bumi hari ini';
                            break;
                        }
                        $prevIn = trim((string) ($rr['incoming_text'] ?? ''));
                        if ($prevIn !== '' && !NewsSearchService::isGenericNewsFollowup($prevIn)) {
                            $prevClean = $this->stripInvisibleAndPrefixes($prevIn, $settings);
                            $extracted = NewsSearchService::extractSearchQuery($prevClean !== '' ? $prevClean : $prevIn);
                            if ($extracted !== '') {
                                $searchQuery = $extracted;
                                break;
                            }
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $isLinkList = NewsSearchService::isLinkCollectionQuery($cleanQuestion);
            $newsResults = NewsSearchService::search($searchQuery, $isLinkList ? 10 : 6);
            if (empty($newsResults['web_news']) && stripos($searchQuery, 'gempa') !== false && mb_strtolower($searchQuery) !== 'gempa bumi hari ini') {
                $newsResults = NewsSearchService::search('gempa bumi hari ini', $isLinkList ? 10 : 6);
            }

            // If user specifically asks to collect news links/kliping, return clean clickable links directly (100% factual, 0 AI tokens)
            if ($isLinkList) {
                $linkReply = NewsSearchService::formatLinksForWhatsApp($searchQuery, $newsResults);
                $this->logMessage(
                    $extMsgId,
                    $chatType,
                    $senderPhone,
                    $senderName,
                    $chatJid,
                    $content,
                    $linkReply,
                    false,
                    'Google News RSS + DB',
                    'replied',
                    'Kumpulan link berita: ' . $searchQuery
                );
                return $this->buildCommandResponse($chatType, $linkReply, 'Google News RSS + DB');
            }

            $extraContext .= NewsSearchService::formatContextForAI($searchQuery, $newsResults);
            $usedNewsSearch = true;
        }
        if (!empty($data['member_context'])) {
            $extraContext .= "\n" . (string) $data['member_context'];
        }
        $hourNow = (int) date('G');
        $partOfDay = $hourNow < 11 ? 'pagi' : ($hourNow < 15 ? 'siang' : ($hourNow < 18 ? 'sore' : 'malam'));
        $extraContext = "\n\n=== KONTEKS WAKTU SAAT INI ===\n"
            . 'Waktu: ' . format_date_id(date('Y-m-d')) . ', pukul ' . date('H:i') . " WIB ({$partOfDay})\n"
            . $extraContext;

        if ($senderEmployee) {
            $ubs = implode(' / ', array_filter([$senderEmployee['unit_name'] ?? '', $senderEmployee['bagian_name'] ?? '', $senderEmployee['seksi_name'] ?? '']));
            $firstName = explode(' ', trim((string) $senderEmployee['name']))[0] ?? (string) $senderEmployee['name'];
            $extraContext .= "\n\n=== IDENTITAS PENGIRIM PESAN WA (TERVERIFIKASI DARI DATABASE) ===\n"
                . "Nama Lengkap: {$senderEmployee['name']}\n"
                . "Nama Panggilan Natural: {$firstName}\n"
                . "Kategori: {$senderEmployee['person_type']}\n"
                . "Jabatan: " . ($senderEmployee['position'] ?: '-') . "\n"
                . ($ubs !== '' ? "Unit/Bagian/Seksi: {$ubs}\n" : '')
                . "Status: " . (!empty($senderEmployee['is_active']) ? 'Aktif' : 'Nonaktif') . "\n";
        } elseif ($senderName !== '' && $senderName !== $senderPhone) {
            $extraContext .= "\n\n=== NAMA PROFIL WHATSAPP PENGIRIM ===\nNama Tampilan WA: {$senderName}\n";
        }
        if ($isInternal && !empty($mentionedContacts)) {
            $extraContext .= "\n\n=== KONTAK YANG DI-MENTION (@) DALAM PESAN INI ===\n";
            foreach ($mentionedContacts as $mc) {
                $mEmp = $mc['employee'] ?? null;
                if (is_array($mEmp)) {
                    $mUbs = implode(' / ', array_filter([$mEmp['unit_name'] ?? '', $mEmp['bagian_name'] ?? '', $mEmp['seksi_name'] ?? '']));
                    $extraContext .= "- {$mc['raw_mention']} adalah *{$mEmp['name']}* (Kategori: {$mEmp['person_type']}, Jabatan: " . ($mEmp['position'] ?: '-') . ($mUbs !== '' ? ", Unit: {$mUbs}" : '') . ", No. WA: " . ($mEmp['phone_wa'] ?: '-') . ")\n";
                } elseif (!empty($mc['name'])) {
                    $extraContext .= "- {$mc['raw_mention']} dikenali di riwayat WhatsApp dengan nama *{$mc['name']}* (belum terdaftar di tabel pegawai)\n";
                } else {
                    $extraContext .= "- {$mc['raw_mention']} (ID/Nomor WA belum terdaftar di database pegawai maupun riwayat WA)\n";
                }
            }
        }
        if ($isInternal && !empty($settings['use_verified_info'])) {
            $verifiedInfos = Database::fetchAll(
                "SELECT report_type, title, location, summary, incident_date FROM info_reports
                 WHERE deleted_at IS NULL AND verification_status IN ('verified','published_ready')
                 ORDER BY incident_date DESC LIMIT 5"
            );
            if (!empty($verifiedInfos)) {
                $extraContext .= "\n\n=== INFORMASI OPERASIONAL PMI JATENG TERVERIFIKASI TERBARU ===\n";
                foreach ($verifiedInfos as $vi) {
                    $extraContext .= "- [{$vi['report_type']}] {$vi['title']} ({$vi['location']}, {$vi['incident_date']}): {$vi['summary']}\n";
                }
            }
        }
        if (!$isInternal) {
            $sysPrompt .= "\n\nATURAN AKSES MASYARAKAT UMUM:\n"
                . "- Pengguna ini adalah MASYARAKAT UMUM (bukan pegawai/pengurus internal).\n"
                . "- DILARANG memberikan data internal (presensi pegawai, daftar pegawai/pengurus, surat dinas, kendaraan dinas, dinas luar, kasbon/pengadaan).\n"
                . "- Layani dengan ramah untuk kebutuhan publik PMI: donor darah/UDD, layanan mobil jenazah, info gempa/cuaca, kepalangmerahan, dan berita publik.\n";
        }

        // Inject Admin WA verified corrections (koreksi/ralat) so AI never repeats corrected mistakes
        try {
            $adminCorrections = Database::fetchAll(
                "SELECT content, created_at FROM knowledge_base
                 WHERE deleted_at IS NULL AND category = 'Koreksi Admin WA'
                 ORDER BY id DESC LIMIT 15"
            );
            if (!empty($adminCorrections)) {
                $extraContext .= "\n\n=== KOREKSI & ATURAN RESMI DARI ADMIN PMI (WAJIB DIIKUTI & DIUTAMAKAN) ===\n";
                foreach ($adminCorrections as $ac) {
                    $extraContext .= "- " . trim((string) $ac['content']) . "\n";
                }
            }
        } catch (\Throwable) {
        }

        // Load recent conversation turns (last 2 hours) so replies feel continuous and human
        $chatHistory = [];
        if ($chatJid !== '') {
            try {
                $recentMsgs = Database::fetchAll(
                    "SELECT incoming_text, reply_text FROM wa_messages
                     WHERE chat_type = ? AND chat_jid = ? AND status = 'replied'
                       AND reply_text IS NOT NULL AND reply_text != ''
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
                     ORDER BY id DESC LIMIT 5",
                    [$chatType, $chatJid]
                );
                foreach (array_reverse($recentMsgs) as $rm) {
                    $inTxt = trim((string) ($rm['incoming_text'] ?? ''));
                    $outTxt = trim((string) ($rm['reply_text'] ?? ''));
                    if ($inTxt !== '' && $outTxt !== '') {
                        $chatHistory[] = ['sender_type' => 'user', 'content' => mb_substr($inTxt, 0, 500)];
                        $chatHistory[] = ['sender_type' => 'assistant', 'content' => mb_substr($outTxt, 0, 800)];
                    }
                }
            } catch (\Throwable) {
            }
        }

        $virtualAgent = [
            'id' => $agent['id'] ?? null,
            'model_id' => $agent['model_id'] ?? null,
            'temperature' => $usedNewsSearch ? 0.2 : 0.65,
            'max_tokens' => max($usedNewsSearch ? 750 : 512, (int) ($settings['max_tokens'] ?? 600)),
            'system_prompt' => $sysPrompt,
        ];

        $aiRes = AIGatewayService::chat($cleanQuestion, $virtualAgent, $chatHistory, [
            'action_type' => 'wa_chatbot_' . $chatType,
            'use_rag' => !empty($settings['use_rag']),
            'document_context' => $extraContext,
        ]);

        $replyText = (string) ($aiRes['content'] ?? 'Maaf, layanan AI sedang mengalami gangguan.');
        $this->logMessage(
            $extMsgId,
            $chatType,
            $senderPhone,
            $senderName,
            $chatJid,
            $content,
            $replyText,
            !empty($aiRes['rag_sources']),
            $aiRes['model_used'] ?? null,
            $aiRes['success'] ? 'replied' : 'error',
            $aiRes['success'] ? 'OK' : 'AI Gateway error'
        );

        return [
            'success' => $aiRes['success'],
            'should_reply' => true,
            'chat_type' => $chatType,
            'reply_text' => $replyText,
            'model_used' => $aiRes['model_used'] ?? '',
            // OpenAI-compatible format so n8n HTTP Request - WAGW node works seamlessly!
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => $replyText,
                    ],
                ],
            ],
        ];
    }

    private function handleAdminCommand(
        array $settings,
        string $content,
        string $senderPhone,
        string $senderName,
        string $chatType,
        string $chatJid,
        string $extMsgId,
        array $data
    ): ?array {
        $clean = $this->stripInvisibleAndPrefixes($content, $settings);

        // 0. Share / Kirim / Teruskan Pesan Terakhir (atau Pesan Khusus) ke Grup WA Tertentu (khusus Admin WA)
        // Contoh: "share agenda ini ke group kabag", "kirim ini ke grup pengurus", "teruskan ke grup pmi center"
        if (preg_match('/^(?:tolong\s+|mohon\s+)?(?:share|kirim(?:kan)?|teruskan|bagikan|forward)\s+(?:(?:pesan|info|agenda|rilis|caption|laporan|pengumuman|undangan|hasil|draft)\s+)?(?:ini\s+|tadi\s+|terakhir\s+)?ke\s+(?:group|grup|wa\s+grup|wa\s+group)\s+([^:\n]+?)(?:\s*:\s*(.+))?$/isu', $clean, $sm)) {
            $groupQuery = trim((string) ($sm[1] ?? ''));
            $customBody = trim((string) ($sm[2] ?? ''));

            $senderCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
            if (!$this->isAuthorizedAdminSender($senderCandidates)) {
                $detected = !empty($senderCandidates) ? implode(' / ', $senderCandidates) : '(tidak terdeteksi)';
                $reply = "🔒 *Akses Ditolak.*\nPerintah *share/kirim ke grup WA* hanya dapat dijalankan oleh Nomor WA Admin yang terdaftar.\n\nID/Nomor pengirim Anda: `{$detected}`";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Share (Blocked)', 'blocked', 'Bukan Admin WA');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Share (Blocked)');
            }

            $knownGroups = self::getKnownGroups();
            $qLow = mb_strtolower($groupQuery);
            $qWords = array_values(array_filter(preg_split('/\s+/u', $qLow) ?: []));
            $matchedGroups = [];
            foreach ($knownGroups as $kg) {
                $gNameLow = mb_strtolower((string) ($kg['name'] ?? ''));
                $gJidLow = mb_strtolower((string) ($kg['jid'] ?? ''));
                if ($gNameLow === $qLow || $gJidLow === $qLow) {
                    $matchedGroups = [$kg];
                    break;
                }
                $allWordsHit = !empty($qWords);
                foreach ($qWords as $w) {
                    if (!str_contains($gNameLow, $w) && !str_contains($gJidLow, $w)) {
                        $allWordsHit = false;
                        break;
                    }
                }
                if ($allWordsHit) {
                    $matchedGroups[] = $kg;
                }
            }

            if (empty($matchedGroups)) {
                $avail = array_map(fn($g, $i) => ($i + 1) . '. ' . $g['name'], array_slice($knownGroups, 0, 15), array_keys(array_slice($knownGroups, 0, 15)));
                $reply = "❌ Grup WA dengan nama *{$groupQuery}* tidak ditemukan.\n\n*Daftar Grup WA yang tersedia:*\n"
                    . (!empty($avail) ? implode("\n", $avail) : '_Belum ada grup tersinkronisasi — klik Sync Grup WA di Virtual Office._');
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Share', 'replied', "Grup tidak ditemukan: {$groupQuery}");
                return $this->buildCommandResponse($chatType, $reply, 'Admin Share');
            }

            if (count($matchedGroups) > 1) {
                $opts = array_map(fn($g, $i) => ($i + 1) . '. *' . $g['name'] . '*', $matchedGroups, array_keys($matchedGroups));
                $reply = "⚠️ Ditemukan lebih dari 1 grup yang cocok dengan *{$groupQuery}*. Sebutkan nama grup lebih spesifik:\n\n" . implode("\n", $opts);
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Share', 'replied', "Grup ambigu: {$groupQuery}");
                return $this->buildCommandResponse($chatType, $reply, 'Admin Share');
            }

            $targetGrp = $matchedGroups[0];
            $msgToSend = $customBody;
            if ($msgToSend === '') {
                $lastMsg = Database::fetch(
                    "SELECT reply_text FROM wa_messages
                     WHERE chat_jid = ? AND status = 'replied' AND reply_text IS NOT NULL AND reply_text != ''
                       AND COALESCE(model_used, '') NOT LIKE 'Admin Share%'
                     ORDER BY id DESC LIMIT 1",
                    [$chatJid]
                );
                $msgToSend = trim((string) ($lastMsg['reply_text'] ?? ''));
            }
            if ($msgToSend === '' && stripos($clean, 'agenda') !== false) {
                $msgToSend = DailyAgendaBroadcastService::composeMessage();
            }

            if ($msgToSend === '') {
                $reply = "⚠️ Tidak ada pesan terakhir yang bisa dibagikan. Silakan minta infonya dulu atau ketik: *share ke grup {$targetGrp['name']}: isi pesan Anda*";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Share', 'replied', 'Pesan kosong');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Share');
            }

            $sendRes = $this->sendViaWagw($settings, (string) $targetGrp['jid'], $msgToSend);
            Database::insert('wa_messages', [
                'chat_type' => 'group',
                'chat_jid' => (string) $targetGrp['jid'],
                'sender_name' => 'Share Admin WA (' . $senderName . ')',
                'incoming_text' => '[Diteruskan via WA oleh ' . $senderName . ']',
                'reply_text' => $msgToSend,
                'model_used' => 'Admin Share to Group',
                'status' => $sendRes['success'] ? 'outbound_manual' : 'error',
                'reason' => $sendRes['success'] ? 'Berhasil diteruskan ke ' . $targetGrp['name'] : ($sendRes['error'] ?? 'Gagal'),
            ]);
            AuditLogger::log('wa_admin_share_group', 'wa_chatbot', 'wa_messages', (string) $targetGrp['jid'], "Admin WA ({$senderName}) meneruskan pesan ke grup {$targetGrp['name']}");

            if ($sendRes['success']) {
                $preview = mb_strimwidth(preg_replace('/\s+/', ' ', $msgToSend) ?? $msgToSend, 0, 120, '...');
                $reply = "✅ *Berhasil dikirim ke Grup WA!*\n\n"
                    . "• *Grup Tujuan:* *{$targetGrp['name']}*\n"
                    . "• *Ringkasan Pesan:* _{$preview}_";
            } else {
                $reply = "❌ Gagal mengirim ke grup *{$targetGrp['name']}*: " . ($sendRes['error'] ?? 'Kesalahan WAGW');
            }
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Share', $sendRes['success'] ? 'replied' : 'error', 'Share ke ' . $targetGrp['name']);
            return $this->buildCommandResponse($chatType, $reply, 'Admin Share');
        }

        // 0.5. Sinkronisasi Data NYATA via Chat WA (khusus Admin WA)
        // Contoh: "sinkronkan dulu datanya", "sinkronkan data", "sync agenda", "sync pegawai", "sync udd", "sync bmkg"
        if (preg_match('/^(?:tolong\s+|mohon\s+)?(?:sinkron(?:kan|isasi)?|sync|perbarui|refresh|update)\s+(?:dulu\s+)?(?:semua\s+)?(?:data(?:nya)?|agenda|pegawai|pengurus|udd|darah|bmkg|gempa|e-?office|kendaraan|surat)(?:\s+.*)?$/iu', $clean)) {
            $senderCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
            if (!$this->isAuthorizedAdminSender($senderCandidates)) {
                $detected = !empty($senderCandidates) ? implode(' / ', $senderCandidates) : '(tidak terdeteksi)';
                $reply = "🔒 *Akses Ditolak.*\nPerintah *sinkronisasi data* hanya dapat dijalankan oleh Nomor WA Admin yang terdaftar.\n\nID/Nomor pengirim Anda: `{$detected}`";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Sync (Blocked)', 'blocked', 'Bukan Admin WA');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Sync (Blocked)');
            }

            $lowSync = mb_strtolower($clean);
            $onlyAgenda = str_contains($lowSync, 'agenda');
            $onlyEmp = str_contains($lowSync, 'pegawai') || str_contains($lowSync, 'pengurus');
            $onlyUdd = str_contains($lowSync, 'udd') || str_contains($lowSync, 'darah');
            $onlyBmkg = str_contains($lowSync, 'bmkg') || str_contains($lowSync, 'gempa');
            $onlyOps = str_contains($lowSync, 'kendaraan') || str_contains($lowSync, 'surat');
            $runAll = !($onlyAgenda || $onlyEmp || $onlyUdd || $onlyBmkg || $onlyOps);

            $results = [];
            if ($runAll || $onlyAgenda) {
                try {
                    $r = EofficeAgendaSyncService::sync();
                    $results[] = ($r['success'] ? '✅' : '⚠️') . ' *Agenda E-Office:* ' . ($r['message'] ?? 'Selesai');
                } catch (\Throwable $e) {
                    $results[] = '❌ *Agenda E-Office:* ' . $e->getMessage();
                }
            }
            if ($runAll || $onlyEmp) {
                try {
                    $r = EofficeEmployeesSyncService::sync();
                    $results[] = ($r['success'] ? '✅' : '⚠️') . ' *Pegawai & Pengurus:* ' . ($r['message'] ?? 'Selesai');
                } catch (\Throwable $e) {
                    $results[] = '❌ *Pegawai & Pengurus:* ' . $e->getMessage();
                }
            }
            if ($runAll || $onlyOps) {
                try {
                    $r = EofficeOpsService::pollAllAlerts(false);
                    $results[] = ($r['success'] ? '✅' : '⚠️') . ' *Kendaraan & Surat E-Office:* ' . ($r['message'] ?? 'Selesai');
                } catch (\Throwable $e) {
                    $results[] = '❌ *Kendaraan & Surat E-Office:* ' . $e->getMessage();
                }
            }
            if ($runAll || $onlyUdd) {
                try {
                    $r = UddSyncService::syncAll();
                    $results[] = ($r['success'] ? '✅' : '⚠️') . ' *UDD Se-Jateng:* ' . ($r['message'] ?? 'Selesai');
                } catch (\Throwable $e) {
                    $results[] = '❌ *UDD Se-Jateng:* ' . $e->getMessage();
                }
            }
            if ($runAll || $onlyBmkg) {
                try {
                    $r = BmkgAlertService::pollAndAlert(false);
                    $results[] = ($r['success'] ? '✅' : '⚠️') . ' *BMKG Gempa:* ' . ($r['message'] ?? 'Selesai');
                } catch (\Throwable $e) {
                    $results[] = '❌ *BMKG Gempa:* ' . $e->getMessage();
                }
            }

            AuditLogger::log('wa_admin_sync', 'system', 'sync', date('Y-m-d'), "Sinkronisasi data dijalankan via WA oleh {$senderName}");
            $reply = "🔄 *Sinkronisasi Data Sistem Selesai (" . date('d M Y H:i') . " WIB)*\n\n"
                . implode("\n", $results)
                . "\n\n_Data sudah diperbarui langsung dari server E-Office, UDD & BMKG. Silakan tanyakan kembali data yang dibutuhkan._";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Sync', 'replied', 'Sinkronisasi nyata berhasil');
            return $this->buildCommandResponse($chatType, $reply, 'Admin Sync');
        }

        // A. Koreksi / Ralat Pengetahuan Bot via WA (khusus Admin WA) -> tersimpan permanen di Knowledge Base
        if (preg_match('/^(?:koreksi|ralat|perbaiki\s+info|perbaiki\s+jawaban|catat\s+koreksi|ingat\s+info)[\s:\-]+(.+)$/isu', $clean, $km)) {
            $fact = trim((string) ($km[1] ?? ''));
            $senderCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
            if (!$this->isAuthorizedAdminSender($senderCandidates)) {
                $detected = !empty($senderCandidates) ? implode(' / ', $senderCandidates) : '(tidak terdeteksi)';
                $reply = "🔒 *Akses Ditolak.*\nPerintah *koreksi/ralat* hanya dapat dijalankan oleh Nomor WA Admin yang terdaftar.\n\nID/Nomor pengirim Anda: `{$detected}`";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command (Blocked)', 'blocked', 'Bukan Admin WA');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Command (Blocked)');
            }
            if (mb_strlen($fact) < 5) {
                $reply = "⚠️ Mohon sertakan isi koreksi yang jelas.\nContoh: *koreksi: Alamat Markas PMI Jateng di Jl. Imam Bonjol No. 122 Semarang*";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Correction', 'replied', 'Isi koreksi terlalu pendek');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Correction');
            }
            $kbId = Database::insert('knowledge_base', [
                'category' => 'Koreksi Admin WA',
                'title' => mb_substr('Koreksi: ' . $fact, 0, 240),
                'summary' => mb_substr($fact, 0, 500),
                'content' => $fact,
                'version' => '1.0',
                'is_indexed' => 1,
            ]);
            AuditLogger::log('wa_admin_correction', 'knowledge_base', 'knowledge_base', (string) $kbId, "Koreksi Admin WA oleh {$senderName}: " . mb_substr($fact, 0, 140));
            $reply = "✅ *Koreksi Berhasil Dicatat & Langsung Aktif!*\n\n"
                . "📌 *Catatan:* {$fact}\n"
                . "🆔 Knowledge Base #{$kbId}\n\n"
                . "_Mulai sekarang Asisten Virtual PMI Jateng akan selalu mengutamakan koreksi ini. Anda juga bisa mengelola/menghapusnya di menu Knowledge Base._";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Correction', 'replied', "Koreksi KB #{$kbId}");
            return $this->buildCommandResponse($chatType, $reply, 'Admin Correction');
        }

        // B. Ubah Data Pegawai / Pengurus langsung via WA (khusus Admin WA)
        if (preg_match('/^(?:ubah|ganti|update|perbaiki)\s+(jabatan|bidang|unit|bagian|seksi|wa|whatsapp|no\s*wa|nomor\s*wa)\s+(.+?)\s+(?:menjadi|jadi|ke|=)\s+(.+)$/iu', $clean, $um)) {
            $fieldKey = mb_strtolower(preg_replace('/\s+/', '', (string) $um[1]) ?? '');
            $targetName = trim((string) $um[2]);
            $newVal = trim((string) $um[3]);

            $senderCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
            if (!$this->isAuthorizedAdminSender($senderCandidates)) {
                $detected = !empty($senderCandidates) ? implode(' / ', $senderCandidates) : '(tidak terdeteksi)';
                $reply = "🔒 *Akses Ditolak.*\nPerintah *ubah data* hanya dapat dijalankan oleh Nomor WA Admin yang terdaftar.\n\nID/Nomor pengirim Anda: `{$detected}`";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command (Blocked)', 'blocked', 'Bukan Admin WA');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Command (Blocked)');
            }

            $matches = $this->findEmployeesByName($targetName, '');
            if (empty($matches)) {
                $reply = "❌ Data dengan nama *{$targetName}* tidak ditemukan di database aktif.";
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Update', 'replied', "Tidak ditemukan: {$targetName}");
                return $this->buildCommandResponse($chatType, $reply, 'Admin Update');
            }
            if (count($matches) > 1) {
                $names = array_map(fn($r, $i) => ($i + 1) . ". *{$r['name']}* ({$r['position']})", $matches, array_keys($matches));
                $reply = "⚠️ Ditemukan lebih dari 1 nama cocok. Sebutkan nama lebih spesifik:\n\n" . implode("\n", $names);
                $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Update', 'replied', 'Nama ambigu');
                return $this->buildCommandResponse($chatType, $reply, 'Admin Update');
            }

            $emp = $matches[0];
            $colMap = [
                'jabatan' => ['col' => 'position', 'label' => 'Jabatan'],
                'bidang' => ['col' => 'bagian_name', 'label' => 'Bidang'],
                'bagian' => ['col' => 'bagian_name', 'label' => 'Bagian'],
                'unit' => ['col' => 'unit_name', 'label' => 'Unit'],
                'seksi' => ['col' => 'seksi_name', 'label' => 'Seksi'],
                'wa' => ['col' => 'phone_wa', 'label' => 'No. WhatsApp'],
                'whatsapp' => ['col' => 'phone_wa', 'label' => 'No. WhatsApp'],
                'nowa' => ['col' => 'phone_wa', 'label' => 'No. WhatsApp'],
                'nomorwa' => ['col' => 'phone_wa', 'label' => 'No. WhatsApp'],
            ];
            $meta = $colMap[$fieldKey] ?? ['col' => 'position', 'label' => 'Jabatan'];
            $valToSave = $newVal;
            if ($meta['col'] === 'phone_wa') {
                $valToSave = EmployeesController::normalizeWaPhone($newVal) ?? $newVal;
            } elseif ($fieldKey === 'bidang' && ($emp['person_type'] ?? '') === 'pengurus' && stripos($newVal, 'bidang') !== 0) {
                $valToSave = 'Bidang ' . $newVal;
            }
            $oldVal = (string) ($emp[$meta['col']] ?? '-');
            Database::update('employees', [$meta['col'] => $valToSave], 'id = ?', [(int) $emp['id']]);
            AuditLogger::log('wa_admin_update_employee', 'employees', 'employee', (string) $emp['id'], "Admin WA mengubah {$meta['label']} {$emp['name']}: {$oldVal} -> {$valToSave}");
            $reply = "✅ *Data Berhasil Diperbarui!*\n\n"
                . "• *Nama:* {$emp['name']}\n"
                . "• *{$meta['label']} Lama:* " . ($oldVal ?: '-') . "\n"
                . "• *{$meta['label']} Baru:* *{$valToSave}*";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Update', 'replied', "Update {$meta['label']} #{$emp['id']}");
            return $this->buildCommandResponse($chatType, $reply, 'Admin Update');
        }

        // C. Match: hapus data <nama> | hapus pegawai <nama> | hapus pengurus <nama>
        // Also: nonaktifkan data <nama> | aktifkan data <nama>
        if (!preg_match('/^(hapus|delete|nonaktifkan|non-?aktif|matikan|aktifkan|aktif)\s+(?:data\s+)?(?:(pegawai|pengurus)\s+)?(.+)$/iu', $clean, $m)) {
            return null;
        }

        $verb = mb_strtolower(trim($m[1]));
        $typeFilter = mb_strtolower(trim((string) ($m[2] ?? '')));
        $rawTarget = trim((string) $m[3]);
        // Strip leading bullets, dots, numbers like ". ", "1. ", "- ", ": "
        $target = trim((string) preg_replace('/^[\s\.\-\:\;\,\•\*\d\)]+/u', '', $rawTarget));

        if (mb_strlen($target) < 2) {
            $reply = "⚠️ Mohon sertakan nama pegawai/pengurus yang jelas.\nContoh: *hapus data Ariadi Wahyu Nugroho*";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command', 'replied', 'Nama target terlalu pendek');
            return $this->buildCommandResponse($chatType, $reply, 'Admin Command');
        }

        $action = match (true) {
            in_array($verb, ['hapus', 'delete'], true) => 'delete',
            in_array($verb, ['nonaktifkan', 'nonaktif', 'non-aktif', 'matikan'], true) => 'deactivate',
            default => 'activate',
        };

        // Authorization check (Human-in-the-loop: ONLY authorized Admin WA numbers/IDs)
        $senderCandidates = $this->extractSenderIdentifiers($senderPhone, $data);
        if (!$this->isAuthorizedAdminSender($senderCandidates)) {
            $detected = !empty($senderCandidates) ? implode(' / ', $senderCandidates) : '(tidak terdeteksi)';
            $reply = "🔒 *Akses Ditolak.*\nPerintah *{$verb} data* hanya dapat dijalankan oleh Nomor WA Admin yang terdaftar.\n\n"
                . "ID/Nomor pengirim Anda: `{$detected}`\n"
                . "_Silakan daftarkan nomor/ID tersebut di menu WhatsApp AI Chatbot → Nomor WA Admin._";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command', 'blocked', "Pengirim tidak terdaftar di Admin WA ({$detected})");
            return $this->buildCommandResponse($chatType, $reply, 'Admin Command (Blocked)');
        }

        // Search employee/pengurus (soft-deleted records excluded)
        $matches = $this->findEmployeesByName($target, $typeFilter);
        if (empty($matches)) {
            $reply = "❌ Data dengan nama *{$target}* tidak ditemukan di database aktif.";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command', 'replied', "Data tidak ditemukan: {$target}");
            return $this->buildCommandResponse($chatType, $reply, 'Admin Command');
        }

        if (count($matches) > 1) {
            $lines = [];
            foreach (array_slice($matches, 0, 10) as $i => $emp) {
                $lines[] = ($i + 1) . '. *' . $emp['name'] . '* (' . ucfirst((string) $emp['person_type']) . ')';
            }
            $reply = "⚠️ Ditemukan *" . count($matches) . " data* yang mirip dengan *{$target}*:\n\n"
                . implode("\n", $lines)
                . "\n\nDemi keamanan, ketik nama lengkap yang persis agar tidak salah eksekusi.";
            $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command', 'replied', 'Ambiguous match (' . count($matches) . ' data)');
            return $this->buildCommandResponse($chatType, $reply, 'Admin Command');
        }

        $emp = $matches[0];
        $empId = (int) $emp['id'];
        $typeLabel = ucfirst((string) ($emp['person_type'] ?? 'pegawai'));
        $actorDesc = ($senderName ?: 'Admin WA') . ' (' . ($senderCandidates[0] ?? $senderPhone) . ')';

        if ($action === 'delete') {
            Database::update('employees', [
                'deleted_at' => date('Y-m-d H:i:s'),
                'is_active' => 0,
            ], 'id = ?', [$empId]);
            AuditLogger::log(
                'wa_employee_deleted',
                'employees',
                'employee',
                (string) $empId,
                "Hapus data (soft-delete) {$emp['name']} ({$typeLabel}) via perintah WA oleh {$actorDesc}",
                ['name' => $emp['name'], 'person_type' => $emp['person_type'], 'is_active' => $emp['is_active']],
                ['deleted_at' => date('Y-m-d H:i:s'), 'is_active' => 0]
            );
            $reply = "✅ Data *{$emp['name']}* ({$typeLabel}) berhasil *dihapus* dari database.\n_(Tercatat di Audit Log sebagai soft-delete oleh {$senderName})_";
            $reason = "Admin WA menghapus data #{$empId}: {$emp['name']}";
        } elseif ($action === 'deactivate') {
            Database::update('employees', ['is_active' => 0], 'id = ?', [$empId]);
            AuditLogger::log(
                'wa_employee_deactivated',
                'employees',
                'employee',
                (string) $empId,
                "Menonaktifkan {$emp['name']} ({$typeLabel}) via perintah WA oleh {$actorDesc}"
            );
            $reply = "✅ Status *{$emp['name']}* ({$typeLabel}) berhasil diubah menjadi *Nonaktif*.";
            $reason = "Admin WA menonaktifkan data #{$empId}: {$emp['name']}";
        } else {
            Database::update('employees', ['is_active' => 1], 'id = ?', [$empId]);
            AuditLogger::log(
                'wa_employee_activated',
                'employees',
                'employee',
                (string) $empId,
                "Mengaktifkan kembali {$emp['name']} ({$typeLabel}) via perintah WA oleh {$actorDesc}"
            );
            $reply = "✅ Status *{$emp['name']}* ({$typeLabel}) berhasil diubah menjadi *Aktif*.";
            $reason = "Admin WA mengaktifkan data #{$empId}: {$emp['name']}";
        }

        $this->logMessage($extMsgId, $chatType, $senderPhone, $senderName, $chatJid, $content, $reply, false, 'Admin Command (DB)', 'replied', $reason);
        return $this->buildCommandResponse($chatType, $reply, 'Admin Command (DB)');
    }

    private function buildCommandResponse(string $chatType, string $replyText, string $modelLabel): array
    {
        return [
            'success' => true,
            'should_reply' => true,
            'chat_type' => $chatType,
            'reply_source' => 'admin_command',
            'reply_text' => $replyText,
            'model_used' => $modelLabel,
            'choices' => [
                ['message' => ['role' => 'assistant', 'content' => $replyText]],
            ],
        ];
    }

    private function stripInvisibleAndPrefixes(string $content, array $settings): string
    {
        // Remove invisible WhatsApp formatting chars (FSI/PDI/Word Joiner/ZWSP/BOM) & normalize NBSP
        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $content) ?? $content;
        $clean = str_replace("\xC2\xA0", ' ', $clean);
        $clean = trim($clean);

        // Strip bot's own @<id> mention (keep other @mentions intact; fallback to leading @digits if bot_mention_id unset)
        $botMentionId = preg_replace('/[^0-9]/', '', (string) ($settings['bot_mention_id'] ?? '')) ?? '';
        if ($botMentionId !== '') {
            $clean = trim((string) preg_replace('/@' . preg_quote($botMentionId, '/') . '\b/u', '', $clean));
        } else {
            $clean = trim((string) preg_replace('/^@\d+\b\s*/u', '', $clean));
        }
        $clean = trim((string) preg_replace('/^@?(?:pmi\s+jateng|pmi\s+jawa\s+tengah|halo\s+pmi|tanya\s+pmi|pmi)\b[\s,:;-]*/iu', '', $clean));

        // Also strip configured group trigger keywords if at start
        $keywords = array_values(array_filter(array_map('trim', explode(',', (string) ($settings['group_trigger_keywords'] ?? '')))));
        foreach ($keywords as $kw) {
            if ($kw !== '') {
                $clean = trim((string) preg_replace('/^@?' . preg_quote($kw, '/') . '\b[\s,:;-]*/iu', '', $clean));
            }
        }
        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    private function resolveSenderEmployee(string $senderPhone, string $senderName, array $data): ?array
    {
        $candidates = $this->extractSenderIdentifiers($senderPhone, $data);
        // 1. Exact phone_wa match against employees table
        foreach ($candidates as $candRaw) {
            $cand = (string) $candRaw;
            $row = Database::fetch(
                'SELECT * FROM employees WHERE deleted_at IS NULL AND phone_wa = ? LIMIT 1',
                [$cand]
            );
            if ($row) {
                return $row;
            }
            // Suffix match on last 9 digits (handles 08xxx vs 628xxx)
            if (strlen($cand) >= 9 && str_starts_with($cand, '62')) {
                $suffix = substr($cand, -9);
                $row2 = Database::fetch(
                    'SELECT * FROM employees WHERE deleted_at IS NULL AND phone_wa LIKE ? LIMIT 1',
                    ['%' . $suffix]
                );
                if ($row2) {
                    return $row2;
                }
            }
        }

        // 2. Fallback for WhatsApp group LID (when WAGW sends LID instead of phone): match push_name if unique
        $cleanName = trim($senderName);
        if ($cleanName !== '' && !preg_match('/^\d+$/', $cleanName) && mb_strlen($cleanName) >= 4) {
            $firstWord = preg_split('/\s+/u', $cleanName)[0] ?? '';
            $matches = Database::fetchAll(
                'SELECT * FROM employees WHERE deleted_at IS NULL AND (LOWER(name) = LOWER(?) OR name LIKE ?) LIMIT 3',
                [$cleanName, '%' . $cleanName . '%']
            );
            if (count($matches) === 1) {
                return $matches[0];
            }
            if (empty($matches) && mb_strlen($firstWord) >= 4) {
                $matches2 = Database::fetchAll(
                    'SELECT * FROM employees WHERE deleted_at IS NULL AND name LIKE ? LIMIT 3',
                    [$firstWord . '%']
                );
                if (count($matches2) === 1) {
                    return $matches2[0];
                }
            }
        }

        return null;
    }

    /**
     * Resolve @contact mentions (phone number or WhatsApp LID) in group messages to their real name/employee record.
     */
    private function resolveMentionedContacts(string $content, array $settings, array $data): array
    {
        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $content) ?? $content;
        $clean = str_replace("\xC2\xA0", ' ', $clean);

        $botIds = [];
        $botMentionId = preg_replace('/[^0-9]/', '', (string) ($settings['bot_mention_id'] ?? '')) ?? '';
        if ($botMentionId !== '') {
            $botIds[$botMentionId] = true;
        }
        try {
            $botWa = preg_replace('/[^0-9]/', '', \App\Services\PresensiPoskoService::resolveBotWaNumber([])) ?? '';
            if ($botWa !== '') {
                $botIds[$botWa] = true;
            }
        } catch (\Throwable) {
        }

        $mentionDigits = [];
        if (preg_match_all('/@(\d{7,20})\b/u', $clean, $m)) {
            foreach ($m[1] as $d) {
                if (!isset($botIds[$d])) {
                    $mentionDigits[$d] = true;
                }
            }
        }
        foreach (['mentioned_jids', 'mentions'] as $jk) {
            if (!empty($data[$jk]) && is_array($data[$jk])) {
                foreach ($data[$jk] as $jid) {
                    $base = explode(':', explode('@', (string) $jid)[0])[0];
                    $d = preg_replace('/[^0-9]/', '', $base) ?? '';
                    if (strlen($d) >= 7 && !isset($botIds[$d])) {
                        $mentionDigits[$d] = true;
                    }
                }
            }
        }

        $resolved = [];
        foreach (array_keys($mentionDigits) as $digitsRaw) {
            $digits = (string) $digitsRaw;
            $emp = $this->resolveSenderEmployee($digits, '', []);
            if ($emp) {
                $resolved[] = [
                    'raw_mention' => '@' . $digits,
                    'digits' => $digits,
                    'name' => (string) $emp['name'],
                    'employee' => $emp,
                    'source' => 'employees',
                ];
                continue;
            }

            // Fallback: check wa_messages history for WhatsApp group LID display name
            $waName = '';
            try {
                $waName = trim((string) (Database::fetchColumn(
                    "SELECT sender_name FROM wa_messages
                     WHERE sender_phone = ? AND sender_name IS NOT NULL AND sender_name != '' AND sender_name != sender_phone
                     ORDER BY id DESC LIMIT 1",
                    [$digits]
                ) ?: ''));
            } catch (\Throwable) {
            }

            if ($waName !== '') {
                $empByName = $this->resolveSenderEmployee('', $waName, []);
                $resolved[] = [
                    'raw_mention' => '@' . $digits,
                    'digits' => $digits,
                    'name' => $empByName ? (string) $empByName['name'] : $waName,
                    'employee' => $empByName,
                    'source' => $empByName ? 'employees' : 'wa_history',
                ];
                continue;
            }

            // Fallback: check users table phone
            $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
            $userRow = null;
            try {
                $userRow = Database::fetch('SELECT name, phone FROM users WHERE deleted_at IS NULL AND (phone = ? OR phone = ?) LIMIT 1', [$digits, $norm]);
            } catch (\Throwable) {
            }
            if ($userRow) {
                $resolved[] = [
                    'raw_mention' => '@' . $digits,
                    'digits' => $digits,
                    'name' => (string) $userRow['name'],
                    'employee' => null,
                    'source' => 'users',
                ];
                continue;
            }

            $resolved[] = [
                'raw_mention' => '@' . $digits,
                'digits' => $digits,
                'name' => '',
                'employee' => null,
                'source' => 'unknown',
            ];
        }

        // Also resolve text @NamaOrang mentions (e.g. "@M Nashir PMI Jateng cuti tidak")
        $seenEmpIds = [];
        foreach ($resolved as $r) {
            if (!empty($r['employee']['id'])) {
                $seenEmpIds[(int) $r['employee']['id']] = true;
            }
        }
        if (preg_match_all('/@([A-Za-z][A-Za-z0-9\.\'\-\s]{1,50})/u', $clean, $tm)) {
            foreach ($tm[1] as $rawText) {
                $phrase = trim((string) $rawText);
                // Strip trailing filler/question/org words repeatedly
                $prev = '';
                while ($phrase !== '' && $phrase !== $prev) {
                    $prev = $phrase;
                    $phrase = trim((string) preg_replace(
                        '/\s+(pmi\s+jateng|pmi\s+jawa\s+tengah|pmi|cuti|hadir|masuk|pulang|tidak|nggak|enggak|gak|ga|ndak|apa|apakah|absen|presensi|absensi|izin|ijin|sakit|dinas\s+luar|dl|hari\s+ini|besok|kemarin|atau|ya|kah|dong|sih|nih|kok|tuh)$/iu',
                        '',
                        $phrase
                    ));
                }
                $phraseNorm = trim((string) preg_replace('/\s+/', ' ', str_replace('.', '', $phrase)));
                if (mb_strlen($phraseNorm) < 2) {
                    continue;
                }

                $words = preg_split('/\s+/', $phraseNorm) ?: [];
                $candidates = [$phraseNorm];
                if (count($words) >= 2) {
                    $candidates[] = $words[0] . ' ' . $words[1];
                }
                foreach ($words as $w) {
                    if (mb_strlen($w) >= 3) {
                        $candidates[] = $w;
                    }
                }

                $empMatch = null;
                foreach (array_unique($candidates) as $cand) {
                    try {
                        $row = Database::fetch(
                            "SELECT * FROM employees
                             WHERE deleted_at IS NULL AND REPLACE(LOWER(name), '.', '') LIKE ?
                             ORDER BY is_active DESC, CHAR_LENGTH(name) ASC LIMIT 1",
                            ['%' . mb_strtolower($cand) . '%']
                        );
                        if ($row) {
                            $empMatch = $row;
                            break;
                        }
                    } catch (\Throwable) {
                    }
                }

                if ($empMatch && !isset($seenEmpIds[(int) $empMatch['id']])) {
                    $seenEmpIds[(int) $empMatch['id']] = true;
                    $resolved[] = [
                        'raw_mention' => '@' . trim((string) $rawText),
                        'digits' => '',
                        'name' => (string) $empMatch['name'],
                        'employee' => $empMatch,
                        'source' => 'employees_name',
                    ];
                }
            }
        }

        return $resolved;
    }

    private function formatSenderIdentityReply(?array $emp, string $senderPhone, string $senderName, array $data): string
    {
        if (!$emp) {
            $ids = $this->extractSenderIdentifiers($senderPhone, $data);
            $idStr = !empty($ids) ? implode(' / ', $ids) : ($senderPhone ?: '-');
            return "👤 *Identitas Pengirim WhatsApp*\n\n"
                . "Maaf, nomor/ID WhatsApp Anda (`{$idStr}`) belum terdaftar di database Pegawai/Pengurus PMI Provinsi Jawa Tengah.\n"
                . "Silakan hubungi Admin untuk melengkapi Nomor WhatsApp Anda di menu *Data Pegawai & Pengurus*.";
        }

        $typeLbl = match ($emp['person_type'] ?? 'pegawai') {
            'pengurus' => 'Pengurus',
            'dewan_kehormatan' => 'Dewan Kehormatan',
            'relawan' => 'Relawan (Posko)',
            default => 'Staf / Pegawai',
        };
        $ubs = implode(' / ', array_filter([$emp['unit_name'] ?? '', $emp['bagian_name'] ?? '', $emp['seksi_name'] ?? '']));
        $statusLbl = !empty($emp['is_active']) ? 'Aktif ✅' : 'Nonaktif';

        $msg = "👤 *Data Anda Terdaftar di Sistem PMI Provinsi Jawa Tengah:*\n\n"
            . "• *Nama:* *{$emp['name']}*\n"
            . "• *Kategori:* {$typeLbl}\n"
            . "• *Jabatan:* " . ($emp['position'] ?: '-') . "\n";
        if ($ubs !== '') {
            $msg .= "• *Unit / Bagian / Seksi:* {$ubs}\n";
        }
        $msg .= "• *No. WhatsApp:* " . ($emp['phone_wa'] ?: '-') . "\n"
            . (!empty($emp['birth_date']) ? "• *Tanggal Lahir:* " . format_date_id((string) $emp['birth_date']) . "\n" : '')
            . "• *Status:* {$statusLbl}";

        return $msg;
    }

    /**
     * Fetch live group participants list from WAGW API if supported.
     * Returns normalized list of ['id' => ..., 'phone' => ..., 'name' => ..., 'admin' => ...].
     */
    private function fetchWagwGroupParticipants(array $settings, string $chatJid): array
    {
        $baseUrl = rtrim((string) ($settings['wagw_base_url'] ?? ''), '/');
        $device = trim((string) ($settings['wagw_device_key'] ?? ''));
        $token = !empty($settings['wagw_token_encrypted']) ? decrypt_secret((string) $settings['wagw_token_encrypted']) : '';
        $token = preg_replace('/^Bearer\s+/i', '', trim($token)) ?? trim($token);

        if ($baseUrl === '' || $device === '' || $token === '' || $chatJid === '') {
            return [];
        }

        $endpoints = [
            "{$baseUrl}/api/v1/groups/" . urlencode($chatJid) . "?device=" . urlencode($device),
            "{$baseUrl}/api/v1/groups/" . urlencode($chatJid) . "/participants?device=" . urlencode($device),
            "{$baseUrl}/api/v1/groups/participants?device=" . urlencode($device) . "&group_jid=" . urlencode($chatJid),
            "{$baseUrl}/api/v1/devices/" . urlencode($device) . "/groups/" . urlencode($chatJid),
            "{$baseUrl}/api/v1/groups?device=" . urlencode($device),
        ];

        $normalizeItems = static function (array $items): array {
            $out = [];
            foreach ($items as $p) {
                if (is_string($p)) {
                    $base = explode(':', explode('@', $p)[0])[0];
                    $digits = preg_replace('/[^0-9]/', '', $base) ?? '';
                    if ($digits !== '') {
                        $out[] = ['id' => $p, 'phone' => $digits, 'name' => '', 'admin' => ''];
                    }
                    continue;
                }
                if (!is_array($p)) {
                    continue;
                }
                $rawId = (string) ($p['phone'] ?? $p['phoneNumber'] ?? $p['pn'] ?? $p['jid'] ?? $p['id'] ?? '');
                $base = explode(':', explode('@', $rawId)[0])[0];
                $digits = preg_replace('/[^0-9]/', '', $base) ?? '';
                $pName = trim((string) ($p['name'] ?? $p['notify'] ?? $p['pushName'] ?? $p['push_name'] ?? ''));
                $admin = (string) ($p['admin'] ?? '');
                if ($digits !== '' || $pName !== '') {
                    $out[] = [
                        'id' => $rawId,
                        'phone' => $digits,
                        'name' => $pName,
                        'admin' => $admin,
                    ];
                }
            }
            return $out;
        };

        foreach ($endpoints as $idx => $ep) {
            $ch = curl_init($ep);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $token,
                    'Accept: application/json',
                ],
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($err !== '' || $code < 200 || $code >= 300 || !is_string($raw)) {
                continue;
            }
            $json = json_decode($raw, true);
            if (!is_array($json)) {
                continue;
            }

            if ($idx === 4) {
                $groupList = $json['data'] ?? $json['groups'] ?? (array_is_list($json) ? $json : []);
                if (is_array($groupList)) {
                    foreach ($groupList as $g) {
                        if (!is_array($g)) {
                            continue;
                        }
                        $gJid = (string) ($g['jid'] ?? $g['id'] ?? $g['group_jid'] ?? '');
                        if ($gJid === $chatJid) {
                            $pList = $g['participants'] ?? $g['members'] ?? [];
                            if (is_array($pList) && !empty($pList)) {
                                $norm = $normalizeItems($pList);
                                if (!empty($norm)) {
                                    return $norm;
                                }
                            }
                        }
                    }
                }
                continue;
            }

            $candidates = $json['data']['participants']
                ?? $json['data']['members']
                ?? $json['participants']
                ?? $json['members']
                ?? (isset($json['data']) && is_array($json['data']) && array_is_list($json['data']) ? $json['data'] : []);

            if (is_array($candidates) && !empty($candidates)) {
                $norm = $normalizeItems($candidates);
                if (!empty($norm)) {
                    return $norm;
                }
            }
        }

        return [];
    }

    /**
     * Format daftar nama & kontak anggota grup WhatsApp (WAGW live participants + fallback riwayat wa_messages).
     */
    private function formatGroupMembersReply(string $chatJid, array $settings, array $data): string
    {
        $groupName = 'Grup Ini';
        foreach (self::getKnownGroups() as $g) {
            if (($g['jid'] ?? '') === $chatJid && !empty($g['name'])) {
                $groupName = (string) $g['name'];
                break;
            }
        }

        $botIds = [];
        $botMentionId = preg_replace('/[^0-9]/', '', (string) ($settings['bot_mention_id'] ?? '')) ?? '';
        if ($botMentionId !== '') {
            $botIds[$botMentionId] = true;
        }
        try {
            $botWa = preg_replace('/[^0-9]/', '', \App\Services\PresensiPoskoService::resolveBotWaNumber([])) ?? '';
            if ($botWa !== '') {
                $botIds[$botWa] = true;
            }
        } catch (\Throwable) {
        }

        $usedFallback = false;
        $rawMembers = $this->fetchWagwGroupParticipants($settings, $chatJid);
        if (empty($rawMembers)) {
            $usedFallback = true;
            try {
                $rows = Database::fetchAll(
                    "SELECT sender_phone,
                            MAX(CASE WHEN sender_name IS NOT NULL AND sender_name != '' AND sender_name != sender_phone THEN sender_name ELSE NULL END) AS last_name,
                            MAX(created_at) AS last_seen
                     FROM wa_messages
                     WHERE chat_jid = ?
                       AND sender_phone IS NOT NULL AND sender_phone != ''
                       AND status NOT IN ('outbound_manual')
                     GROUP BY sender_phone
                     ORDER BY last_seen DESC
                     LIMIT 80",
                    [$chatJid]
                );
                foreach ($rows as $r) {
                    $rawMembers[] = [
                        'id' => (string) ($r['sender_phone'] ?? ''),
                        'phone' => preg_replace('/[^0-9]/', '', (string) ($r['sender_phone'] ?? '')) ?? '',
                        'name' => trim((string) ($r['last_name'] ?? '')),
                        'admin' => '',
                    ];
                }
            } catch (\Throwable) {
            }
        }

        $members = [];
        $seen = [];
        foreach ($rawMembers as $rm) {
            $digits = preg_replace('/[^0-9]/', '', (string) ($rm['phone'] ?? '')) ?? '';
            if ($digits !== '' && isset($botIds[$digits])) {
                continue;
            }
            $waName = trim((string) ($rm['name'] ?? ''));
            $emp = $this->resolveSenderEmployee($digits, $waName, []);

            if (!$emp && $waName === '' && $digits !== '') {
                try {
                    $waName = trim((string) (Database::fetchColumn(
                        "SELECT sender_name FROM wa_messages
                         WHERE sender_phone = ? AND sender_name IS NOT NULL AND sender_name != '' AND sender_name != sender_phone
                         ORDER BY id DESC LIMIT 1",
                        [$digits]
                    ) ?: ''));
                } catch (\Throwable) {
                }
                if ($waName !== '') {
                    $emp = $this->resolveSenderEmployee('', $waName, []);
                }
            }

            if (!$emp && $waName === '' && $digits !== '') {
                try {
                    $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
                    $uRow = Database::fetch('SELECT name FROM users WHERE deleted_at IS NULL AND (phone = ? OR phone = ?) LIMIT 1', [$digits, $norm]);
                    if ($uRow && !empty($uRow['name'])) {
                        $waName = (string) $uRow['name'];
                    }
                } catch (\Throwable) {
                }
            }

            $dedupKey = $emp ? 'emp:' . (int) $emp['id'] : ($digits !== '' ? 'ph:' . $digits : 'nm:' . mb_strtolower($waName));
            if ($dedupKey === 'nm:' || isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;

            $displayName = $emp ? (string) $emp['name'] : ($waName !== '' ? $waName : ($digits !== '' ? $digits : 'Tanpa Nama'));
            $position = $emp ? trim((string) ($emp['position'] ?? '')) : '';

            $displayPhone = '';
            if ($emp && !empty($emp['phone_wa'])) {
                $displayPhone = trim((string) $emp['phone_wa']);
            } elseif ($digits !== '' && (str_starts_with($digits, '62') || str_starts_with($digits, '08')) && strlen($digits) <= 14) {
                $displayPhone = $digits;
            } elseif ($displayName === $digits && $digits !== '') {
                $displayPhone = $digits;
            }

            $isAdmin = in_array(strtolower((string) ($rm['admin'] ?? '')), ['admin', 'superadmin', '1', 'true'], true);

            $members[] = [
                'name' => $displayName,
                'position' => $position,
                'phone' => $displayPhone,
                'is_admin' => $isAdmin,
            ];
        }

        if (empty($members)) {
            return "👥 *Daftar Anggota Grup — {$groupName}*\n\nMaaf, belum ada data anggota yang tercatat di grup ini.";
        }

        $total = count($members);
        $shown = array_slice($members, 0, 60);
        $lines = [];
        foreach ($shown as $i => $m) {
            $line = ($i + 1) . ". *{$m['name']}*";
            if ($m['position'] !== '') {
                $line .= " ({$m['position']})";
            }
            if ($m['phone'] !== '' && $m['phone'] !== $m['name']) {
                $line .= " — {$m['phone']}";
            }
            if ($m['is_admin']) {
                $line .= " _(Admin)_";
            }
            $lines[] = $line;
        }

        $reply = "👥 *Daftar Anggota Grup — {$groupName}* ({$total} orang)\n\n" . implode("\n", $lines);
        if ($total > 60) {
            $reply .= "\n\n... dan " . ($total - 60) . " anggota lainnya.";
        }
        if ($usedFallback) {
            $reply .= "\n\n_Catatan: Menampilkan anggota yang tercatat aktif di grup ini (data peserta live dari WAGW belum tersedia)._";
        }
        return $reply;
    }

    private function extractSenderIdentifiers(string $senderPhone, array $data): array
    {
        $rawList = [
            $senderPhone,
            (string) ($data['sender'] ?? ''),
            (string) ($data['sender_phone'] ?? ''),
            (string) ($data['sender_pn'] ?? ''),
            (string) ($data['participant'] ?? ''),
            (string) ($data['author'] ?? ''),
        ];
        $ids = [];
        foreach ($rawList as $raw) {
            $raw = trim($raw);
            if ($raw === '' || str_contains($raw, '@g.us')) {
                continue;
            }
            $base = explode(':', explode('@', $raw)[0])[0];
            $digits = preg_replace('/[^0-9]/', '', $base) ?? '';
            if ($digits === '' || strlen($digits) < 6) {
                continue;
            }
            $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
            $ids[$norm] = true;
            $ids[$digits] = true;
        }
        return array_map('strval', array_keys($ids));
    }

    private function isAuthorizedAdminSender(array $senderCandidates): bool
    {
        if (empty($senderCandidates)) {
            return false;
        }

        $allowed = [];
        // 1. Configured Admin WA phones in settings
        $configured = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_admin_phones' LIMIT 1") ?: '');
        if ($configured !== '') {
            $parts = preg_split('/[\s,;]+/', $configured) ?: [];
            foreach ($parts as $p) {
                $digits = preg_replace('/[^0-9]/', '', trim($p)) ?? '';
                if ($digits !== '' && strlen($digits) >= 6) {
                    $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
                    $allowed[$norm] = true;
                    $allowed[$digits] = true;
                }
            }
        }

        // 2. Also allow phone numbers of active Administrator / Kepala Bagian users in DB
        try {
            $adminUsers = Database::fetchAll(
                "SELECT DISTINCT u.phone FROM users u
                 INNER JOIN user_roles ur ON ur.user_id = u.id
                 INNER JOIN roles r ON r.id = ur.role_id
                 WHERE u.is_active = 1 AND u.deleted_at IS NULL AND u.phone IS NOT NULL AND u.phone != ''
                   AND r.slug IN ('administrator', 'kepala_bagian')"
            );
            foreach ($adminUsers as $au) {
                $digits = preg_replace('/[^0-9]/', '', (string) $au['phone']) ?? '';
                if ($digits !== '' && strlen($digits) >= 6) {
                    $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
                    $allowed[$norm] = true;
                    $allowed[$digits] = true;
                }
            }
        } catch (\Throwable) {
        }

        foreach ($senderCandidates as $cand) {
            if (isset($allowed[$cand])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Determine whether sender is authorized to view internal PMI operational data
     * (Presensi, Dinas Luar, Kendaraan, Surat, Pengadaan/Kasbon, Pegawai, Humas Generator).
     * Allowed: WA Groups, any employee/pengurus/relawan in `employees`, Admin WA, or `wa_internal_phones`.
     */
    private function isInternalAuthorized(bool $isGroup, ?array $senderEmployee, array $senderCandidates): bool
    {
        if ($isGroup || $senderEmployee !== null) {
            return true;
        }
        if ($this->isAuthorizedAdminSender($senderCandidates)) {
            return true;
        }

        $configured = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_internal_phones' LIMIT 1") ?: '');
        if ($configured !== '' && !empty($senderCandidates)) {
            $allowed = [];
            foreach ((preg_split('/[\s,;]+/', $configured) ?: []) as $p) {
                $digits = preg_replace('/[^0-9]/', '', trim($p)) ?? '';
                if ($digits !== '' && strlen($digits) >= 6) {
                    $norm = EmployeesController::normalizeWaPhone($digits) ?? $digits;
                    $allowed[$norm] = true;
                    $allowed[$digits] = true;
                }
            }
            foreach ($senderCandidates as $cand) {
                if (isset($allowed[(string) $cand])) {
                    return true;
                }
            }
        }
        return false;
    }

    private function buildPublicOnlyNotice(): string
    {
        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        return "🔒 *Informasi Internal {$orgName}*\n\n"
            . "Maaf, informasi tersebut bersifat internal dan hanya dapat diakses oleh Pegawai, Pengurus, atau melalui Grup WhatsApp resmi {$orgName}.\n\n"
            . "Untuk masyarakat umum, saya siap membantu layanan berikut:\n"
            . "• 🩸 *Stok Darah & Jadwal Mobile Unit (36 UDD Se-Jateng)* — ketik `stok darah`, `jadwal mobile unit`, atau `alamat udd`\n"
            . "• 🚑 *Layanan Mobil Jenazah (MJ)* — ketik `layanan mobil jenazah`\n"
            . "• 🌋 *Info Gempa BMKG & Cuaca* — ketik `info gempa` atau `cuaca`\n"
            . "• 📋 *Menu Layanan Umum* — ketik `menu`";
    }

    private function findEmployeesByName(string $target, string $typeFilter = ''): array
    {
        $typeSql = in_array($typeFilter, ['pegawai', 'pengurus'], true) ? " AND person_type = '{$typeFilter}'" : '';
        $trimmedDot = rtrim($target, ". \t");

        // 1. Exact match (ignoring trailing dot & case)
        $exact = Database::fetchAll(
            "SELECT * FROM employees
             WHERE deleted_at IS NULL {$typeSql}
               AND (LOWER(TRIM(name)) = LOWER(?) OR LOWER(TRIM(TRAILING '.' FROM TRIM(name))) = LOWER(?))",
            [$target, $trimmedDot]
        );
        if (!empty($exact)) {
            return $exact;
        }

        // 2. Partial LIKE match
        $like = Database::fetchAll(
            "SELECT * FROM employees
             WHERE deleted_at IS NULL {$typeSql}
               AND (name LIKE ? OR name LIKE ?)
             ORDER BY name ASC LIMIT 15",
            ['%' . $target . '%', '%' . $trimmedDot . '%']
        );
        if (!empty($like) || $typeSql === '') {
            return $like;
        }

        // 3. Fallback without typeFilter if user wrote "hapus pegawai <nama pengurus>"
        return Database::fetchAll(
            "SELECT * FROM employees
             WHERE deleted_at IS NULL AND (name LIKE ? OR name LIKE ?)
             ORDER BY name ASC LIMIT 15",
            ['%' . $target . '%', '%' . $trimmedDot . '%']
        );
    }

    private function matchTableResponse(string $content, string $chatType): ?array
    {
        $rows = Database::fetchAll(
            "SELECT * FROM wa_bot_responses WHERE is_active = 1 AND (chat_scope = 'both' OR chat_scope = ?) ORDER BY priority ASC, id ASC",
            [$chatType]
        );
        if (empty($rows)) {
            return null;
        }

        // Strip common group prefix keywords (e.g. "PMI ") for cleaner matching
        $normalized = strtolower(trim($content));
        $normalizedNoPrefix = trim((string) preg_replace('/^(pmi|halo pmi|tanya pmi)\b[\s,:;-]*/i', '', $normalized));

        foreach ($rows as $r) {
            $keywords = array_values(array_filter(array_map('trim', explode(',', strtolower((string) $r['keywords'])))));
            $matched = false;
            foreach ($keywords as $kw) {
                if ($kw === '') {
                    continue;
                }
                foreach ([$normalized, $normalizedNoPrefix] as $text) {
                    if ($text === '') {
                        continue;
                    }
                    $hit = match ($r['match_type']) {
                        'exact' => $text === $kw,
                        'starts_with' => str_starts_with($text, $kw),
                        default => str_contains($text, $kw),
                    };
                    if ($hit) {
                        $matched = true;
                        break 2;
                    }
                }
            }

            if ($matched) {
                Database::execute('UPDATE wa_bot_responses SET hit_count = hit_count + 1 WHERE id = ?', [(int) $r['id']]);
                $reply = $this->renderTableSource($r, $normalized);
                $labels = [
                    'static_text' => 'Teks Tabel',
                    'db_agendas' => 'Tabel Agenda',
                    'db_news' => 'Tabel Berita',
                    'db_info_verified' => 'Tabel Info Terverifikasi',
                    'db_tasks' => 'Tabel Tugas',
                    'db_employees' => 'Tabel Pegawai',
                ];
                return [
                    'title' => $r['title'],
                    'source_type' => $r['source_type'],
                    'source_label' => $labels[$r['source_type']] ?? $r['source_type'],
                    'reply_text' => $reply,
                ];
            }
        }
        return null;
    }

    private function renderTableSource(array $rule, string $queryText = ''): string
    {
        $header = !empty($rule['response_text']) ? trim((string) $rule['response_text']) . "\n\n" : '';
        return match ($rule['source_type']) {
            'db_employees' => (function () use ($header, $queryText): string {
                $askSdm = (bool) preg_match('/\bsdm\b/i', $queryText);
                $askDewan = (bool) preg_match('/dewan\s*kehormatan|\bdk\b/i', $queryText);
                $askPengurus = (bool) preg_match('/pengurus/i', $queryText);
                $askPegawai = (bool) preg_match('/pegawai|karyawan|staf/i', $queryText);

                $formatTypeLabel = fn(string $t): string => match ($t) {
                    'pengurus' => 'Pengurus',
                    'dewan_kehormatan' => 'Dewan Kehormatan',
                    'relawan' => 'Relawan',
                    default => 'Staf/Pegawai',
                };

                // 0. Total SDM (Pegawai + Pengurus + Dewan Kehormatan + Relawan)
                if ($askSdm) {
                    $jmlPeg = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai'");
                    $jmlPng = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pengurus'");
                    $jmlDk = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'dewan_kehormatan'");
                    $jmlRel = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'relawan'");
                    $totSdm = $jmlPeg + $jmlPng + $jmlDk + $jmlRel;
                    return "👥 *Total SDM Aktif PMI Provinsi Jawa Tengah:* *{$totSdm} orang*\n\n"
                        . "• Staf / Pegawai Aktif: *{$jmlPeg} orang*\n"
                        . "• Pengurus Aktif: *{$jmlPng} orang*\n"
                        . "• Dewan Kehormatan Aktif: *{$jmlDk} orang*\n"
                        . "• Relawan Aktif: *{$jmlRel} orang*";
                }

                // 1. Birthday query (includes Aktif & Nonaktif; excludes Keluar/deleted_at IS NOT NULL)
                if (preg_match('/ulang tahun|ultah|birthday/i', $queryText)) {
                    $typeSql = $askDewan ? " AND e.person_type = 'dewan_kehormatan'"
                        : ($askPengurus && !$askPegawai ? " AND e.person_type = 'pengurus'"
                        : ($askPegawai && !$askPengurus ? " AND e.person_type = 'pegawai'" : ''));
                    $today = Database::fetchAll(
                        "SELECT e.name, e.person_type, e.position FROM employees e
                         WHERE e.deleted_at IS NULL AND e.birth_date IS NOT NULL {$typeSql}
                           AND MONTH(e.birth_date) = MONTH(CURDATE()) AND DAY(e.birth_date) = DAY(CURDATE()) ORDER BY e.name ASC"
                    );
                    if (!empty($today)) {
                        $lines = array_map(fn($r, $i) => ($i + 1) . ". *{$r['name']}* (" . $formatTypeLabel((string) $r['person_type']) . ")", $today, array_keys($today));
                        return ($header ?: "🎂 *Ulang Tahun Hari Ini:*\n\n") . implode("\n", $lines);
                    }
                    $month = Database::fetchAll(
                        "SELECT e.name, e.person_type, e.birth_date FROM employees e
                         WHERE e.deleted_at IS NULL AND e.birth_date IS NOT NULL {$typeSql} AND MONTH(e.birth_date) = MONTH(CURDATE())
                         ORDER BY DAY(e.birth_date) ASC LIMIT 15"
                    );
                    if (empty($month)) {
                        return $header . 'Tidak ada staf/pengurus/dewan kehormatan yang berulang tahun hari ini maupun bulan ini.';
                    }
                    $lines = array_map(fn($r, $i) => ($i + 1) . ". *{$r['name']}* (" . $formatTypeLabel((string) $r['person_type']) . ") — " . date('d M', strtotime((string) $r['birth_date'])), $month, array_keys($month));
                    return "Hari ini tidak ada yang berulang tahun.\n\n🎂 *Ulang Tahun Bulan Ini:*\n" . implode("\n", $lines);
                }

                $targetType = $askDewan ? 'dewan_kehormatan'
                    : ($askPengurus && !$askPegawai ? 'pengurus'
                    : ($askPegawai && !$askPengurus ? 'pegawai' : 'all'));
                // Exclude 'relawan' from Pegawai / Pengurus / Dewan Kehormatan counts & lists
                $typeWhere = $targetType === 'all'
                    ? " AND e.person_type IN ('pegawai','pengurus','dewan_kehormatan')"
                    : " AND e.person_type = '{$targetType}'";
                $labelCap = match ($targetType) {
                    'dewan_kehormatan' => 'Dewan Kehormatan',
                    'pengurus' => 'Pengurus',
                    'pegawai' => 'Staf / Pegawai',
                    default => 'Staf, Pengurus & Dewan Kehormatan',
                };

                $total = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees e WHERE e.deleted_at IS NULL AND e.is_active = 1 {$typeWhere}");
                if ($total === 0) {
                    return $header . "Belum ada data {$labelCap} aktif yang tercatat di database.";
                }

                // 2. Count query (Jumlah = grouped by Unit & Bagian; Total = total keseluruhan)
                if (preg_match('/berapa|jumlah|total/i', $queryText) && !preg_match('/tampilkan|daftar|list|siapa saja/i', $queryText)) {
                    if ($targetType === 'pegawai') {
                        $isTotalOnly = (bool) preg_match('/\btotal\b/i', $queryText) && !preg_match('/\bjumlah\b|per\s+unit|per\s+bagian/i', $queryText);
                        $rowsGrp = Database::fetchAll(
                            "SELECT COALESCE(NULLIF(TRIM(unit_name), ''), 'Lainnya / Belum Diatur') AS u_name,
                                    COALESCE(NULLIF(TRIM(bagian_name), ''), 'Umum / Tanpa Bagian') AS b_name,
                                    COUNT(*) AS cnt
                             FROM employees
                             WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai'
                             GROUP BY u_name, b_name
                             ORDER BY (u_name = 'Lainnya / Belum Diatur') ASC, u_name ASC, b_name ASC"
                        );
                        $byUnit = [];
                        foreach ($rowsGrp as $rg) {
                            $u = (string) $rg['u_name'];
                            $b = (string) $rg['b_name'];
                            $c = (int) $rg['cnt'];
                            if (!isset($byUnit[$u])) {
                                $byUnit[$u] = ['total' => 0, 'bagians' => []];
                            }
                            $byUnit[$u]['total'] += $c;
                            $byUnit[$u]['bagians'][] = ['name' => $b, 'count' => $c];
                        }

                        if ($isTotalOnly) {
                            $unitLines = [];
                            foreach ($byUnit as $uName => $uData) {
                                $unitLines[] = "• {$uName}: *{$uData['total']} orang*";
                            }
                            return "📊 *Total Keseluruhan Staf / Pegawai Aktif:* *{$total} orang*\n\n"
                                . "*Ringkasan per Unit:*\n" . implode("\n", $unitLines)
                                . "\n\n_Ketik *PMI jumlah pegawai* untuk rincian per Unit & Bagian, atau *PMI total SDM* untuk total Pegawai + Pengurus + DK + Relawan._";
                        }

                        $blocks = [];
                        foreach ($byUnit as $uName => $uData) {
                            $bLines = [];
                            foreach ($uData['bagians'] as $bg) {
                                $bLines[] = "   • {$bg['name']}: *{$bg['count']} orang*";
                            }
                            $blocks[] = "🏢 *{$uName}* (*{$uData['total']} orang*)\n" . implode("\n", $bLines);
                        }
                        return "👥 *Jumlah Staf / Pegawai Aktif per Unit & Bagian:*\n\n"
                            . implode("\n\n", $blocks)
                            . "\n\n📊 *Total Keseluruhan Pegawai Aktif:* *{$total} orang*";
                    }

                    if ($targetType === 'all') {
                        $jmlPeg = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai'");
                        $jmlPng = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pengurus'");
                        $jmlDk = (int) Database::fetchColumn("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'dewan_kehormatan'");
                        return "👥 *Jumlah Data Aktif:* *{$total} orang*\n• Staf / Pegawai Aktif: *{$jmlPeg} orang*\n• Pengurus Aktif: *{$jmlPng} orang*\n• Dewan Kehormatan Aktif: *{$jmlDk} orang*";
                    }
                    return "👥 *Jumlah {$labelCap} Aktif:* *{$total} orang*.";
                }

                // 3. List / Display active data
                $emps = Database::fetchAll(
                    "SELECT e.* FROM employees e
                     WHERE e.deleted_at IS NULL AND e.is_active = 1 {$typeWhere}
                     ORDER BY e.person_type DESC, e.name ASC LIMIT 50"
                );
                $lines = array_map(
                    function ($e, $i) use ($targetType, $formatTypeLabel): string {
                        $pos = trim((string) ($e['position'] ?? ''));
                        $ubs = array_filter([$e['unit_name'] ?? '', $e['bagian_name'] ?? '', $e['seksi_name'] ?? '']);
                        $metaParts = [];
                        if ($pos !== '') {
                            $metaParts[] = $pos;
                        }
                        if (!empty($ubs)) {
                            $metaParts[] = implode(' / ', $ubs);
                        } elseif ($targetType === 'all') {
                            $metaParts[] = $formatTypeLabel((string) $e['person_type']);
                        }
                        $meta = !empty($metaParts) ? ' — ' . implode(' | ', $metaParts) : '';
                        return ($i + 1) . ". *{$e['name']}*{$meta}";
                    },
                    $emps,
                    array_keys($emps)
                );
                $more = $total > 50 ? "\n\n_(Menampilkan 50 dari {$total} {$labelCap} aktif)_" : '';
                return ($header ?: "👥 *Daftar {$labelCap} Aktif ({$total} orang):*\n\n") . implode("\n", $lines) . $more;
            })(),
            'db_agendas' => (function () use ($header, $queryText): string {
                EofficeAgendaSyncService::ensureColumns();
                EofficeAgendaSyncService::ensureFresh(30);
                $formatLine = function (array $a, int $i): string {
                    $line = ($i + 1) . ". *{$a['title']}*\n"
                        . "   📅 " . format_date_id($a['start_datetime'], true)
                        . ($a['location'] ? " | 📍 {$a['location']}" : '')
                        . ($a['category'] ? " | 🏷️ {$a['category']}" : '');
                    if (!empty($a['pengurus_hadir'])) {
                        $line .= "\n   👔 *Pengurus:* {$a['pengurus_hadir']}";
                    }
                    if (!empty($a['staf_mendampingi'])) {
                        $line .= "\n   👥 *Pegawai/Staf:* {$a['staf_mendampingi']}";
                    }
                    return $line;
                };

                if (preg_match('/hari\s+ini/i', $queryText)) {
                    $items = Database::fetchAll("SELECT title, start_datetime, location, category, pengurus_hadir, staf_mendampingi FROM agendas WHERE DATE(start_datetime) = CURDATE() AND status != 'cancelled' ORDER BY start_datetime ASC LIMIT 10");
                    if (empty($items)) {
                        return $header . 'Tidak ada agenda kegiatan yang terjadwal untuk hari ini (' . date('d M Y') . ').';
                    }
                    $lines = array_map($formatLine, $items, array_keys($items));
                    return ($header ?: "📅 *Agenda Kegiatan Hari Ini (" . date('d M Y') . "):*\n\n") . implode("\n\n", $lines);
                }
                $items = Database::fetchAll("SELECT title, start_datetime, location, category, pengurus_hadir, staf_mendampingi FROM agendas WHERE DATE(start_datetime) >= CURDATE() AND status != 'cancelled' ORDER BY start_datetime ASC LIMIT 10");
                if (empty($items)) {
                    return $header . 'Saat ini belum ada agenda kegiatan mendatang yang terjadwal.';
                }
                $lines = array_map($formatLine, $items, array_keys($items));
                return ($header ?: "📅 *Agenda Kegiatan Mendatang:*\n\n") . implode("\n\n", $lines);
            })(),
            'db_news' => (function () use ($header): string {
                $items = Database::fetchAll("SELECT title, event_date, event_location FROM news WHERE deleted_at IS NULL AND status = 'published' ORDER BY published_at DESC, id DESC LIMIT 5");
                if (empty($items)) {
                    return $header . 'Belum ada berita terbit terbaru saat ini.';
                }
                $lines = array_map(fn($n, $i) => ($i + 1) . ". *{$n['title']}* (" . format_date_id($n['event_date']) . ")", $items, array_keys($items));
                return ($header ?: "*Berita Terbaru:*\n\n") . implode("\n", $lines);
            })(),
            'db_info_verified' => (function () use ($header): string {
                $items = Database::fetchAll("SELECT report_type, title, location, summary, incident_date FROM info_reports WHERE deleted_at IS NULL AND verification_status IN ('verified','published_ready') ORDER BY incident_date DESC LIMIT 5");
                if (empty($items)) {
                    return $header . 'Belum ada informasi operasional terverifikasi terbaru.';
                }
                $lines = array_map(fn($r, $i) => ($i + 1) . ". [" . strtoupper((string) $r['report_type']) . "] *{$r['title']}*\n   " . mb_substr((string) $r['summary'], 0, 140), $items, array_keys($items));
                return ($header ?: "*Informasi Operasional Terverifikasi:*\n\n") . implode("\n", $lines);
            })(),
            'db_tasks' => (function () use ($header): string {
                $items = Database::fetchAll("SELECT title, status, progress, due_date FROM tasks WHERE deleted_at IS NULL AND status IN ('todo','in_progress','review') ORDER BY due_date ASC LIMIT 5");
                if (empty($items)) {
                    return $header . 'Saat ini tidak ada tugas aktif yang tertunda.';
                }
                $lines = array_map(fn($t, $i) => ($i + 1) . ". {$t['title']} ({$t['status']} - {$t['progress']}%)", $items, array_keys($items));
                return ($header ?: "*Ringkasan Tugas Aktif:*\n\n") . implode("\n", $lines);
            })(),
            default => (string) ($rule['response_text'] ?? ''),
        };
    }

    private function matchesGroupTrigger(array $settings, string $content, array $data): bool
    {
        $mode = (string) ($settings['group_trigger_mode'] ?? 'keyword_or_mention');
        if ($mode === 'always') {
            return true;
        }

        // Strip invisible WhatsApp formatting chars so @⁨PMI Jateng⁩ matches cleanly
        $cleanContent = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $content) ?? $content;
        $cleanContent = trim(str_replace("\xC2\xA0", ' ', $cleanContent));

        $mentionId = trim((string) ($settings['bot_mention_id'] ?? ''));
        $mentionsBot = $mentionId !== '' && (bool) preg_match('/@' . preg_quote($mentionId, '/') . '(?!\d)/i', $cleanContent);

        $quoted = explode(':', explode('@', (string) ($data['quoted_participant'] ?? ''))[0])[0];
        $replyToBot = !empty($settings['group_reply_to_bot']) && !empty($data['is_reply']) && $mentionId !== '' && $quoted === $mentionId;

        $keywords = array_values(array_filter(array_map('trim', explode(',', (string) ($settings['group_trigger_keywords'] ?? 'PMI')))));
        $matchesKeyword = false;
        foreach ($keywords as $kw) {
            if ($kw !== '' && preg_match('/^@?' . preg_quote($kw, '/') . '\b/i', $cleanContent)) {
                $matchesKeyword = true;
                break;
            }
        }

        return match ($mode) {
            'keyword_only' => $matchesKeyword || $replyToBot,
            'mention_only' => $mentionsBot || $replyToBot,
            default => $matchesKeyword || $mentionsBot || $replyToBot,
        };
    }

    private function findMatchingRule(string $chatType, string $chatJid, string $senderPhone): ?array
    {
        $candidates = array_values(array_unique(array_filter([$chatJid, $senderPhone])));
        if (empty($candidates)) {
            return null;
        }
        foreach ($candidates as $c) {
            $row = Database::fetch(
                'SELECT * FROM wa_bot_rules WHERE chat_type = ? AND jid_or_phone = ? AND is_active = 1 LIMIT 1',
                [$chatType, $c]
            );
            if ($row) {
                return $row;
            }
        }
        return null;
    }

    public static function sendWagwStatic(array $settings, string $target, string $message): array
    {
        $ctrl = new self();
        return $ctrl->sendViaWagw($settings, $target, $message);
    }

    public static function getKnownGroups(): array
    {
        $map = [];

        // 1. Cached synced groups from WAGW
        $row = Database::fetch("SELECT setting_value FROM settings WHERE setting_key = 'wa_known_groups' LIMIT 1");
        if ($row && !empty($row['setting_value'])) {
            $decoded = json_decode((string) $row['setting_value'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $g) {
                    if (!empty($g['jid'])) {
                        $map[$g['jid']] = $g['name'] ?: $g['jid'];
                    }
                }
            }
        }

        // 2. Groups from wa_bot_rules
        foreach (Database::fetchAll("SELECT jid_or_phone, label FROM wa_bot_rules WHERE chat_type = 'group'") as $r) {
            if (!empty($r['jid_or_phone']) && !isset($map[$r['jid_or_phone']])) {
                $map[$r['jid_or_phone']] = $r['label'] ?: $r['jid_or_phone'];
            }
        }

        // 3. Groups from employees & wa_messages
        $defaultLabels = [
            '62818296667-1633141696@g.us' => 'Grup Pengurus PMI',
            '62818296667-1632226440@g.us' => 'Grup Pegawai PMI',
        ];
        try {
            foreach (Database::fetchAll("SELECT DISTINCT wa_group_jid FROM employees WHERE wa_group_jid IS NOT NULL AND wa_group_jid != ''") as $e) {
                $jid = (string) $e['wa_group_jid'];
                if (!isset($map[$jid])) {
                    $map[$jid] = $defaultLabels[$jid] ?? $jid;
                }
            }
        } catch (\Throwable) {
        }
        try {
            foreach (Database::fetchAll("SELECT DISTINCT chat_jid FROM wa_messages WHERE chat_type = 'group' AND chat_jid IS NOT NULL AND chat_jid LIKE '%@g.us%'") as $m) {
                $jid = (string) $m['chat_jid'];
                if (!isset($map[$jid])) {
                    $map[$jid] = $defaultLabels[$jid] ?? $jid;
                }
            }
        } catch (\Throwable) {
        }

        $result = [];
        foreach ($map as $jid => $name) {
            $result[] = ['jid' => $jid, 'name' => $name];
        }
        usort($result, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $result;
    }

    public function syncGroups(Request $request): void
    {
        $settings = $this->getSettings();
        $baseUrl = rtrim((string) ($settings['wagw_base_url'] ?? ''), '/');
        $device = trim((string) ($settings['wagw_device_key'] ?? ''));
        $token = !empty($settings['wagw_token_encrypted']) ? decrypt_secret((string) $settings['wagw_token_encrypted']) : '';
        $token = preg_replace('/^Bearer\s+/i', '', trim($token)) ?? trim($token);

        if ($baseUrl === '' || $device === '' || $token === '') {
            Response::json(['success' => false, 'message' => 'WAGW Base URL, Device Key, atau Bearer Token belum terisi.'], 422);
        }

        $endpoints = [
            "{$baseUrl}/api/v1/groups?device=" . urlencode($device),
            "{$baseUrl}/api/v1/devices/" . urlencode($device) . "/groups",
            "{$baseUrl}/api/v1/contacts/groups?device=" . urlencode($device),
        ];

        $groups = [];
        $lastErr = 'Tidak ada endpoint grup WAGW yang merespons daftar grup.';
        foreach ($endpoints as $ep) {
            $ch = curl_init($ep);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $token,
                    'Accept: application/json',
                ],
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($err !== '') {
                $lastErr = $err;
                continue;
            }
            if ($code >= 200 && $code < 300 && is_string($raw)) {
                $json = json_decode($raw, true);
                $list = $json['data'] ?? $json['groups'] ?? (is_array($json) && array_is_list($json) ? $json : []);
                if (is_array($list) && !empty($list)) {
                    foreach ($list as $g) {
                        if (!is_array($g)) {
                            continue;
                        }
                        $jid = (string) ($g['jid'] ?? $g['id'] ?? $g['group_jid'] ?? '');
                        $name = trim((string) ($g['name'] ?? $g['subject'] ?? $g['title'] ?? $jid));
                        if ($jid !== '') {
                            $groups[] = ['jid' => $jid, 'name' => $name];
                        }
                    }
                    if (!empty($groups)) {
                        break;
                    }
                }
            } else {
                $lastErr = "HTTP {$code}";
            }
        }

        if (empty($groups)) {
            Response::json([
                'success' => false,
                'message' => "Gagal menarik daftar grup dari WAGW ({$lastErr}). Anda tetap dapat menambahkan nama & JID grup di tab Whitelist/Blacklist agar muncul di dropdown.",
                'groups' => self::getKnownGroups(),
            ]);
        }

        $val = json_encode($groups, JSON_UNESCAPED_UNICODE);
        $exists = Database::fetch("SELECT id FROM settings WHERE setting_key = 'wa_known_groups'");
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => Auth::id()], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', ['setting_group' => 'wa_chatbot', 'setting_key' => 'wa_known_groups', 'setting_value' => $val, 'updated_by' => Auth::id()]);
        }

        AuditLogger::log('wa_groups_synced', 'wa_chatbot', 'settings', 'wa_known_groups', 'Menarik ' . count($groups) . ' grup WA dari WAGW');
        Response::json([
            'success' => true,
            'message' => 'Berhasil menyinkronkan ' . count($groups) . ' grup WA yang diikuti bot!',
            'groups' => self::getKnownGroups(),
        ]);
    }

    private function sendViaWagw(array $settings, string $target, string $message): array
    {
        $baseUrl = rtrim((string) ($settings['wagw_base_url'] ?? ''), '/');
        $device = trim((string) ($settings['wagw_device_key'] ?? ''));
        $token = !empty($settings['wagw_token_encrypted']) ? decrypt_secret((string) $settings['wagw_token_encrypted']) : '';
        $token = preg_replace('/^Bearer\s+/i', '', trim($token)) ?? trim($token);

        $missing = [];
        if ($baseUrl === '') $missing[] = 'WAGW Base URL';
        if ($device === '') $missing[] = 'Device Key';
        if ($token === '') $missing[] = 'Bearer Token';
        if (!empty($missing)) {
            return ['success' => false, 'error' => 'Field WAGW belum terisi: ' . implode(', ', $missing) . '. Pastikan sudah klik "Simpan Pengaturan".'];
        }

        $ch = curl_init($baseUrl . '/api/v1/messages/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'device' => $device,
                'target' => $target,
                'message' => $message,
                'type' => 'text',
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err !== '' || $code >= 400) {
            return ['success' => false, 'error' => $err ?: "HTTP {$code}: " . substr((string) $resp, 0, 200)];
        }
        return ['success' => true, 'error' => null];
    }

    private function logMessage(
        string $extId,
        string $chatType,
        string $senderPhone,
        string $senderName,
        string $chatJid,
        string $incoming,
        ?string $reply,
        bool $ragUsed,
        ?string $modelUsed,
        string $status,
        ?string $reason
    ): void {
        Database::insert('wa_messages', [
            'external_message_id' => $extId ?: null,
            'chat_type' => $chatType,
            'sender_phone' => $senderPhone ?: null,
            'sender_name' => $senderName ?: null,
            'chat_jid' => $chatJid ?: null,
            'incoming_text' => $incoming,
            'reply_text' => $reply,
            'rag_used' => $ragUsed ? 1 : 0,
            'model_used' => $modelUsed,
            'status' => $status,
            'reason' => $reason,
        ]);
    }

    private function getSettings(): array
    {
        $row = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1');
        if ($row) {
            return $row;
        }
        return [
            'is_enabled' => 1,
            'wagw_base_url' => 'https://wagw.pmi-jateng.or.id',
            'wagw_device_key' => '',
            'bot_mention_id' => '',
            'allow_private_chat' => 1,
            'private_mode' => 'all',
            'private_system_prompt' => '',
            'allow_group_chat' => 1,
            'group_mode' => 'all_groups',
            'group_trigger_mode' => 'keyword_or_mention',
            'group_trigger_keywords' => 'PMI',
            'group_reply_to_bot' => 1,
            'group_system_prompt' => '',
            'ai_agent_id' => null,
            'use_rag' => 1,
            'use_verified_info' => 1,
            'max_tokens' => 350,
        ];
    }
}
