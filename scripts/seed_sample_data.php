<?php
declare(strict_types=1);

/**
 * PMI VIRTUAL AI OFFICE - Optional Sample Data Seeder (for testing/demo)
 * Every seeded record can be edited or deleted directly from the UI.
 * Usage: php scripts/seed_sample_data.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;
use App\Services\RAGService;

echo "=== SEEDING SAMPLE DATA UNTUK PENGUJIAN ===\n";

// 1. Sample Departments (Unit Kerja)
$depts = [
    ['HUMAS-INFOKOM', 'Bagian Humas dan Infokom', 'Kehumasan, Publikasi & TI'],
    ['MARKAS-SDM', 'Bagian Markas & SDM', 'Administrasi Kepegawaian & Umum'],
    ['POSKO-PB', 'Posko & Penanggulangan Bencana', 'Tanggap Darurat, Ambulans & Pusdatin'],
    ['LOGISTIK', 'Gudang & Logistik', 'Pengelolaan & Distribusi Bantuan'],
];
$deptMap = [];
foreach ($depts as [$code, $name, $desc]) {
    $row = Database::fetch('SELECT id FROM departments WHERE code = ?', [$code]);
    $deptMap[$code] = $row ? (int) $row['id'] : Database::insert('departments', ['code' => $code, 'name' => $name, 'description' => $desc, 'is_active' => 1]);
}

// 2. Sample Employees (including 1 birthday TODAY for immediate testing!)
$todayMd = date('m-d');
$nextWeekMd = date('m-d', strtotime('+5 days'));
$sampleEmployees = [
    ['PMI-JT-101', 'Danang Priyono', 'Kepala Bagian Humas & Infokom', 'HUMAS-INFOKOM', 'tetap', '6281234567801', '1978-' . $todayMd],
    ['PMI-JT-102', 'Rina Kusuma', 'Pelaksana Humas & Jurnalistik', 'HUMAS-INFOKOM', 'tetap', '6281234567802', '1992-' . $nextWeekMd],
    ['PMI-JT-103', 'Budi Santoso', 'Pelaksana IT & Infokom', 'HUMAS-INFOKOM', 'tetap', '6281234567803', '1990-05-14'],
    ['PMI-JT-104', 'Agus Wijaya', 'Koordinator Posko PMI Jateng', 'POSKO-PB', 'tetap', '6281234567804', '1986-08-22'],
    ['PMI-JT-105', 'Siti Rahmawati', 'Pengelola Gudang Logistik', 'LOGISTIK', 'tetap', '6281234567805', '1994-11-03'],
    ['PMI-JT-106', 'Hendra Pratama', 'Staf Administrasi & SDM', 'MARKAS-SDM', 'kontrak', '6281234567806', '1996-02-19'],
];
$empInserted = 0;
foreach ($sampleEmployees as [$nip, $name, $pos, $dCode, $st, $wa, $dob]) {
    $exists = Database::fetch('SELECT id FROM employees WHERE nip = ? AND deleted_at IS NULL', [$nip]);
    if (!$exists) {
        Database::insert('employees', [
            'department_id' => $deptMap[$dCode] ?? 1,
            'nip' => $nip,
            'name' => $name,
            'position' => $pos,
            'employment_status' => $st,
            'phone_wa' => $wa,
            'birth_date' => $dob,
            'is_active' => 1,
            'created_by' => 1,
        ]);
        $empInserted++;
    }
}
echo "[OK] Sample Pegawai: +{$empInserted} ditambahkan (1 pegawai diset ulang tahun hari ini).\n";

// 3. Sample WhatsApp Chatbot Table Responses
$sampleResponses = [
    ['Data & Jumlah Pegawai', 'both', 'contains', 'jumlah pegawai, total pegawai, berapa pegawai, data pegawai, daftar pegawai, tampilkan pegawai, ulang tahun', 'db_employees', '', 5],
    ['Agenda Kegiatan Terbaru', 'both', 'contains', 'agenda, jadwal kegiatan, acara pmi', 'db_agendas', '', 10],
    ['Berita Terbaru PMI Jateng', 'both', 'contains', 'berita terbaru, info berita, kabar pmi', 'db_news', '', 15],
    ['Alamat & Kontak Resmi PMI Jateng', 'both', 'contains', 'alamat pmi, lokasi kantor, kontak pmi, nomor telepon', 'static_text', "*PMI Provinsi Jawa Tengah*\n📍 Jl. Mgr. Sugiyopranoto No. 31, Semarang\n🌐 https://pmijateng.or.id\n📞 Hubungi Posko 24 Jam melalui layanan resmi PMI Provinsi Jawa Tengah.", 20],
];
foreach ($sampleResponses as [$title, $scope, $match, $kw, $src, $txt, $prio]) {
    $exists = Database::fetch('SELECT id FROM wa_bot_responses WHERE title = ?', [$title]);
    if (!$exists) {
        Database::insert('wa_bot_responses', [
            'title' => $title,
            'chat_scope' => $scope,
            'match_type' => $match,
            'keywords' => $kw,
            'source_type' => $src,
            'response_text' => $txt ?: null,
            'priority' => $prio,
            'is_active' => 1,
            'created_by' => 1,
        ]);
    }
}
echo "[OK] Sample Tabel Jawaban Chatbot WA siap.\n";

// 4. Sample Agendas
if ((int) Database::fetchColumn('SELECT COUNT(*) FROM agendas') === 0) {
    Database::insert('agendas', [
        'title' => 'Rapat Koordinasi Humas & Infokom PMI Provinsi Jawa Tengah',
        'category' => 'Rapat Internal',
        'start_datetime' => date('Y-m-d 09:00:00', strtotime('+2 days')),
        'location' => 'Ruang Rapat Markas PMI Jateng, Semarang',
        'pic_user_id' => 1,
        'created_by' => 1,
    ]);
    Database::insert('agendas', [
        'title' => 'Aksi Donor Darah Sukarela & Kampanye Kemanusiaan',
        'category' => 'Kegiatan Publik',
        'start_datetime' => date('Y-m-d 08:30:00', strtotime('+5 days')),
        'location' => 'Simpang Lima Semarang',
        'pic_user_id' => 1,
        'created_by' => 1,
    ]);
    echo "[OK] Sample Agenda ditambahkan.\n";
}

// 5. Sample Published News
if ((int) Database::fetchColumn('SELECT COUNT(*) FROM news WHERE deleted_at IS NULL') === 0) {
    Database::insert('news', [
        'category_id' => 1,
        'title' => 'PMI Provinsi Jawa Tengah Tingkatkan Kesiapsiagaan Layanan Posko & Infokom',
        'slug' => 'pmi-jateng-tingkatkan-kesiapsiagaan-posko-infokom',
        'lead_paragraph' => 'PMI Provinsi Jawa Tengah memperkuat sistem informasi komunikasi dan kesiapsiagaan Posko 24 jam melalui platform digital terintegrasi.',
        'content' => 'Semarang — Palang Merah Indonesia (PMI) Provinsi Jawa Tengah terus memperkuat kualitas pelayanan kemanusiaan melalui digitalisasi pengelolaan informasi, publikasi, dan koordinasi lintas bagian.',
        'author_name' => 'Humas PMI Jateng',
        'author_id' => 1,
        'event_date' => date('Y-m-d'),
        'event_location' => 'Semarang, Jawa Tengah',
        'status' => 'published',
        'published_at' => date('Y-m-d H:i:s'),
    ]);
    echo "[OK] Sample Berita Published ditambahkan.\n";
}

// 6. Sample Tasks (for Dashboard & Virtual Office 2.5D progress bar)
if ((int) Database::fetchColumn('SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL') === 0) {
    Database::insert('tasks', [
        'title' => 'Finalisasi Publikasi Kegiatan Donor Darah & Media Sosial',
        'description' => 'Menyusun rilis berita 5W+1H, caption Instagram, dan poster kampanye resmi PMI Jateng.',
        'priority' => 'high',
        'status' => 'in_progress',
        'progress' => 70,
        'due_date' => date('Y-m-d 17:00:00', strtotime('+3 days')),
        'created_by' => 1,
        'assigned_lead_id' => 1,
    ]);
    Database::insert('tasks', [
        'title' => 'Pembaruan Data Pegawai & Pengujian Chatbot WhatsApp',
        'description' => 'Memastikan data pegawai, jadwal ulang tahun, dan integrasi WAGW berjalan normal.',
        'priority' => 'medium',
        'status' => 'review',
        'progress' => 90,
        'due_date' => date('Y-m-d 16:00:00', strtotime('+1 day')),
        'created_by' => 1,
        'assigned_lead_id' => 1,
    ]);
    echo "[OK] Sample Tugas Aktif ditambahkan.\n";
}

// 7. Sample Knowledge Base Document (RAG Indexed)
if ((int) Database::fetchColumn('SELECT COUNT(*) FROM knowledge_base WHERE deleted_at IS NULL') === 0) {
    $kbContent = "PEDOMAN KOMUNIKASI & IDENTITAS VISUAL PMI PROVINSI JAWA TENGAH\n\n"
        . "1. Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional: Kemanusiaan, Kesamaan, Kenetralan, Kemandirian, Kesukarelaan, Kesatuan, Kesemestaan.\n\n"
        . "2. Standar Identitas Visual: Warna utama Merah PMI (#D71920) dengan latar dominan putih bersih. Logo resmi PMI tidak boleh diubah bentuk, proporsi, atau warnanya.\n\n"
        . "3. Alur Publikasi Resmi: Seluruh rilis berita dan informasi kebencanaan wajib melalui verifikasi data Posko/Logistik dan persetujuan Kepala Bagian sebelum diterbitkan ke publik.";
    $kbId = Database::insert('knowledge_base', [
        'category' => 'Pedoman PMI',
        'title' => 'Pedoman Komunikasi & Identitas Visual PMI Jawa Tengah',
        'summary' => 'Standar komunikasi publik, prinsip dasar PMI, dan aturan penggunaan logo resmi.',
        'content' => $kbContent,
        'version' => '1.0',
        'created_by' => 1,
    ]);
    RAGService::indexKnowledgeItem($kbId, $kbContent);
    echo "[OK] Sample Knowledge Base (RAG) ditambahkan & diindeks.\n";
}

echo "=== SEEDING SAMPLE DATA SELESAI ===\n";
