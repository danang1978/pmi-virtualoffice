<?php
declare(strict_types=1);

return [
    'dashboard.view' => ['name' => 'Lihat Command Center', 'module' => 'dashboard'],
    'dashboard.all_stats' => ['name' => 'Lihat Statistik Seluruh Bagian', 'module' => 'dashboard'],

    'ai.use' => ['name' => 'Gunakan AI Chat Workspace', 'module' => 'ai'],
    'ai.secretary' => ['name' => 'Gunakan AI Secretary', 'module' => 'ai'],
    'ai.journalist' => ['name' => 'Gunakan AI Journalist', 'module' => 'ai'],
    'ai.social_media' => ['name' => 'Gunakan AI Social Media', 'module' => 'ai'],
    'ai.creative_designer' => ['name' => 'Gunakan AI Creative Designer', 'module' => 'ai'],
    'ai.media_analyst' => ['name' => 'Gunakan AI Media Analyst', 'module' => 'ai'],
    'ai.information_officer' => ['name' => 'Gunakan AI Information Officer', 'module' => 'ai'],
    'ai.it_assistant' => ['name' => 'Gunakan AI IT Assistant', 'module' => 'ai'],
    'ai.orchestrator' => ['name' => 'Gunakan AI Orchestrator', 'module' => 'ai'],
    'ai.configure' => ['name' => 'Konfigurasi AI Gateway & Agen', 'module' => 'ai'],

    'newsroom.view' => ['name' => 'Lihat Berita & Siaran Pers', 'module' => 'newsroom'],
    'newsroom.manage' => ['name' => 'Kelola Berita & Siaran Pers', 'module' => 'newsroom'],
    'newsroom.approve' => ['name' => 'Setujui & Publikasikan Berita', 'module' => 'newsroom'],

    'social.view' => ['name' => 'Lihat Social Media Center', 'module' => 'social'],
    'social.manage' => ['name' => 'Kelola Konten Media Sosial', 'module' => 'social'],
    'social.approve' => ['name' => 'Setujui Konten Media Sosial', 'module' => 'social'],

    'creative.view' => ['name' => 'Lihat Creative Studio', 'module' => 'creative'],
    'creative.manage' => ['name' => 'Kelola Aset & Konsep Desain', 'module' => 'creative'],

    'media.view' => ['name' => 'Lihat Media Library', 'module' => 'media'],
    'media.manage' => ['name' => 'Upload & Kelola Dokumentasi', 'module' => 'media'],

    'monitoring.view' => ['name' => 'Lihat Media Monitoring', 'module' => 'monitoring'],
    'monitoring.manage' => ['name' => 'Kelola Sumber & Kliping Media', 'module' => 'monitoring'],

    'info.view' => ['name' => 'Lihat Information Center', 'module' => 'info'],
    'info.posko' => ['name' => 'Kelola Data Posko, Ambulans, MJ & Pusdatin', 'module' => 'info'],
    'info.logistik' => ['name' => 'Kelola Data Gudang & Distribusi Logistik', 'module' => 'info'],
    'info.verify' => ['name' => 'Verifikasi Informasi Publikasi', 'module' => 'info'],

    'tasks.view' => ['name' => 'Lihat Tugas', 'module' => 'tasks'],
    'tasks.manage' => ['name' => 'Kelola Tugas Sendiri/Tim', 'module' => 'tasks'],
    'tasks.assign' => ['name' => 'Buat & Berikan Penugasan Staf', 'module' => 'tasks'],

    'admin_office.view' => ['name' => 'Lihat Administrasi Surat & Arsip', 'module' => 'administration'],
    'admin_office.manage' => ['name' => 'Kelola Surat, Nota Dinas & Arsip', 'module' => 'administration'],
    'admin_office.dispose' => ['name' => 'Disposisi & Persetujuan Surat', 'module' => 'administration'],

    'kb.view' => ['name' => 'Akses Knowledge Base', 'module' => 'knowledge_base'],
    'kb.manage' => ['name' => 'Kelola Dokumen Knowledge Base & RAG', 'module' => 'knowledge_base'],

    'meetings.view' => ['name' => 'Lihat Agenda & Rapat', 'module' => 'meetings'],
    'meetings.manage' => ['name' => 'Kelola Agenda, Rapat & Notulen', 'module' => 'meetings'],

    'reports.view' => ['name' => 'Lihat Laporan & Analitik', 'module' => 'reports'],
    'reports.export' => ['name' => 'Ekspor Laporan PDF/Excel/CSV', 'module' => 'reports'],

    'system.users' => ['name' => 'Kelola Pengguna & Jabatan', 'module' => 'system'],
    'system.roles' => ['name' => 'Kelola Role & Hak Akses', 'module' => 'system'],
    'system.automation' => ['name' => 'Kelola Automation Center (n8n/Webhook)', 'module' => 'system'],
    'system.settings' => ['name' => 'Kelola Pengaturan & Backup Sistem', 'module' => 'system'],
    'system.audit' => ['name' => 'Lihat Audit Log & System Log', 'module' => 'system'],
];
