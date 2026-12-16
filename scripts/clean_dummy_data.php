<?php
declare(strict_types=1);

/**
 * Remove sample/dummy records seeded earlier so only real production data remains.
 * Usage: php scripts/clean_dummy_data.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

Database::execute("DELETE FROM employees WHERE nip IN ('PMI-JT-101','PMI-JT-102','PMI-JT-103','PMI-JT-104','PMI-JT-105','PMI-JT-106')");
Database::execute("DELETE FROM agendas WHERE title IN ('Rapat Koordinasi Humas & Infokom PMI Provinsi Jawa Tengah','Aksi Donor Darah Sukarela & Kampanye Kemanusiaan')");
Database::execute("DELETE FROM news WHERE slug = 'pmi-jateng-tingkatkan-kesiapsiagaan-posko-infokom'");
Database::execute("DELETE FROM tasks WHERE title IN ('Finalisasi Publikasi Kegiatan Donor Darah & Media Sosial','Pembaruan Data Pegawai & Pengujian Chatbot WhatsApp')");
Database::execute("DELETE FROM knowledge_base WHERE title = 'Pedoman Komunikasi & Identitas Visual PMI Jawa Tengah'");

echo "[OK] Seluruh data dummy/sample berhasil dibersihkan.\n";
