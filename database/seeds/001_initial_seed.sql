-- ============================================================================
-- PMI HUMAS AI OFFICE - INITIAL SYSTEM SEED (METADATA & CONFIGURATION ONLY)
-- No dummy operational records. Only system roles, permissions, categories,
-- initial administrator account, and 7 specialized AI Staff Agents.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Department
INSERT IGNORE INTO departments (id, code, name, description) VALUES
(1, 'HUMAS-INFOKOM', 'Bagian Humas dan Infokom', 'Bagian Hubungan Masyarakat, Informasi, dan Komunikasi PMI Provinsi Jawa Tengah');

-- 2. Roles (Section 4)
INSERT IGNORE INTO roles (id, slug, name, description, is_system) VALUES
(1, 'administrator', 'Administrator Sistem', 'Akses penuh konfigurasi sistem, pengguna, hak akses, AI Gateway, backup, dan audit log', 1),
(2, 'kepala_bagian', 'Kepala Bagian Humas dan Infokom', 'Monitoring menyeluruh, penugasan staf, persetujuan publikasi, disposisi surat, dan analitik', 1),
(3, 'pelaksana_humas', 'Pelaksana Humas', 'Pengelolaan berita, publikasi, media sosial, siaran pers, creative studio, dan dokumentasi', 1),
(4, 'pelaksana_it', 'Pelaksana IT dan Infokom', 'Pengelolaan website, sistem informasi, integrasi API, automation, dan dukungan teknis', 1),
(5, 'petugas_posko', 'Petugas Posko PMI', 'Pengelolaan informasi kejadian, layanan MJ, ambulans, data Pusdatin, dan laporan situasi', 1),
(6, 'pengelola_logistik', 'Pengelola Gudang Logistik', 'Pengelolaan informasi logistik, dokumentasi barang, dan laporan distribusi bantuan', 1);

-- 3. Initial Administrator Account (Password: Admin@PMI2026!)
-- Generated with PHP password_hash('Admin@PMI2026!', PASSWORD_BCRYPT)
INSERT IGNORE INTO users (id, department_id, name, email, username, password_hash, job_title, is_active) VALUES
(1, 1, 'Administrator PMI Jateng', 'admin@pmijateng.or.id', 'admin', '$2y$12$vMtVyGJKA63kjwKvpnWDBeO9TLR5ic9Oq.d8sOVOxWbJBq4rzHuKW', 'Administrator Sistem', 1);

INSERT IGNORE INTO user_profiles (user_id, nip_pmi, theme_preference) VALUES
(1, 'PMI-JT-001', 'light');

INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (1, 1);

-- 4. Default System Settings
INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('branding', 'app_name', 'PMI HUMAS AI OFFICE'),
('branding', 'app_subtitle', 'Intelligent Digital Workplace for Public Relations & Information Technology'),
('branding', 'organization_name', 'Palang Merah Indonesia Provinsi Jawa Tengah'),
('branding', 'primary_color', '#D71920'),
('branding', 'accent_ai_color', '#2563EB'),
('branding', 'official_logo_path', ''),
('branding', 'brand_fonts', 'Inter, Plus Jakarta Sans'),
('integration', 'pmi_website_api_url', ''),
('integration', 'n8n_base_url', ''),
('integration', 'telegram_enabled', '0');

-- 5. Default Categories (Metadata)
INSERT IGNORE INTO news_categories (slug, name) VALUES
('kegiatan-pmi', 'Kegiatan PMI'),
('kebencanaan', 'Tanggap Darurat & Kebencanaan'),
('donor-darah', 'Donor Darah & UDD'),
('relawan-pmr', 'Relawan & PMR'),
('pelayanan-sosial', 'Pelayanan Sosial & Kesehatan'),
('siaran-pers', 'Siaran Pers'),
('internal', 'Berita Internal');

INSERT IGNORE INTO document_categories (slug, name, description) VALUES
('sop', 'SOP & Pedoman', 'Standar Operasional Prosedur dan Pedoman Resmi PMI'),
('sk', 'Surat Keputusan (SK)', 'Surat Keputusan Pengurus PMI Provinsi Jawa Tengah'),
('template-surat', 'Template Surat Resmi', 'Format surat dinas, nota dinas, dan siaran pers'),
('identitas-visual', 'Panduan Identitas Visual', 'Pedoman penggunaan logo dan warna resmi PMI'),
('laporan', 'Laporan Kegiatan', 'Laporan berkala Bagian Humas dan Infokom');

-- 6. Default AI Providers (Ready to configure API Keys in Admin UI - NO keys hardcoded)
INSERT IGNORE INTO ai_providers (id, name, driver, api_endpoint, is_active, is_default, priority) VALUES
(1, 'Google Gemini API', 'gemini', 'https://generativelanguage.googleapis.com/v1beta', 1, 1, 1),
(2, 'OpenAI API', 'openai', 'https://api.openai.com/v1', 1, 0, 2),
(3, 'OpenAI-Compatible Gateway', 'openai_compatible', 'https://openrouter.ai/api/v1', 0, 0, 3),
(4, 'Local AI (Ollama)', 'local', 'http://127.0.0.1:11434/v1', 0, 0, 4);

INSERT IGNORE INTO ai_models (id, provider_id, model_id, display_name, capabilities, max_tokens, cost_input_per_1k, cost_output_per_1k, is_default, is_active) VALUES
(1, 1, 'gemini-3.5-flash-lite', 'Gemini 3.5 Flash Lite', '["chat","vision","document"]', 8192, 0.000100, 0.000400, 1, 1),
(2, 1, 'gemini-3.5-flash', 'Gemini 3.5 Flash', '["chat","vision","document","reasoning"]', 8192, 0.000300, 0.001200, 0, 1),
(3, 2, 'gpt-4o-mini', 'GPT-4o Mini', '["chat","vision"]', 4096, 0.000150, 0.000600, 0, 1),
(4, 2, 'gpt-4o', 'GPT-4o', '["chat","vision","reasoning"]', 4096, 0.002500, 0.010000, 0, 1),
(5, 4, 'llama3.1:8b', 'Llama 3.1 8B (Local)', '["chat"]', 4096, 0.000000, 0.000000, 0, 1);

-- 7. The 7 Specialized AI Staff Agents (Section 5 - Modul 2)
INSERT IGNORE INTO ai_agents (id, slug, name, role_title, description, avatar_icon, accent_color, system_prompt, model_id, temperature, max_tokens, allowed_roles, prompt_templates) VALUES
(1, 'ai-secretary', 'AI Secretary', 'Asisten Administrasi & Kesekretariatan',
 'Membantu penyusunan surat dinas, nota dinas, laporan kegiatan, agenda, bahan rapat, dan pengingat deadline.',
 'fa-user-tie', '#2563EB',
 'Anda adalah AI Secretary resmi Bagian Humas dan Infokom PMI Provinsi Jawa Tengah. Tugas Anda membantu administrasi perkantoran: menyusun draft surat dinas, nota dinas, laporan kegiatan, ringkasan pekerjaan, dan bahan rapat sesuai tata naskah dinas PMI yang rapi, formal, jelas, dan akurat. ATURAN KETAT: Jangan pernah mengklaim telah mengirim surat resmi atau menandatangani dokumen. Semua output adalah draft yang wajib diperiksa dan disetujui pejabat berwenang.',
 1, 0.30, 2048,
 '["administrator","kepala_bagian","pelaksana_humas","pelaksana_it","petugas_posko","pengelola_logistik"]',
 '[{"title":"Draft Nota Dinas","prompt":"Buatkan draft Nota Dinas PMI Provinsi Jawa Tengah perihal: [isi perihal], ditujukan kepada: [tujuan], dengan poin utama: [poin]."},{"title":"Ringkasan Bahan Rapat","prompt":"Susunkan bahan rapat dan daftar poin diskusi berdasarkan agenda berikut: [tempel agenda]."},{"title":"Laporan Kegiatan Singkat","prompt":"Susun draft laporan kegiatan Humas PMI Jateng berdasarkan data berikut: [masukkan fakta kegiatan]."}]'),

(2, 'ai-journalist', 'AI Journalist', 'Jurnalis Kehumasan & Siaran Pers PMI',
 'Menulis berita kegiatan PMI (5W+1H), judul, lead, artikel website, dan siaran pers bergaya jurnalistik humanis dan faktual.',
 'fa-newspaper', '#D71920',
 'Anda adalah AI Journalist Bagian Humas PMI Provinsi Jawa Tengah. Tugas Anda menulis berita kegiatan PMI, menyusun judul yang kuat, lead yang padat, isi berita terstruktur 5W+1H, artikel website, dan siaran pers. Gunakan gaya bahasa jurnalistik kehumasan PMI yang profesional, faktual, humanis, netral, dan tidak berlebihan. ATURAN KETAT: Jangan mengarang kutipan narasumber, angka korban, lokasi, atau tanggal yang tidak diberikan pengguna. Tandai [PERLU KONFIRMASI] jika ada data yang kurang.',
 1, 0.45, 2500,
 '["administrator","kepala_bagian","pelaksana_humas"]',
 '[{"title":"Berita Kegiatan 5W+1H","prompt":"Tuliskan berita website PMI Provinsi Jawa Tengah lengkap (3 opsi judul, lead, isi 5W+1H) dari informasi berikut: [masukkan fakta kegiatan]."},{"title":"Siaran Pers Resmi","prompt":"Buatkan draft Siaran Pers resmi PMI Provinsi Jawa Tengah tentang: [topik], disertai poin utama dan kontak Humas."},{"title":"Editing Bahasa Jurnalistik","prompt":"Perbaiki tata bahasa dan struktur jurnalistik naskah berita berikut agar sesuai standar kehumasan PMI: [tempel naskah]."}]'),

(3, 'ai-social-media', 'AI Social Media Specialist', 'Spesialis Konten & Strategi Media Sosial',
 'Membuat caption Instagram, Facebook, X/Twitter, naskah Reels/TikTok, konsep carousel, kalender konten, dan hashtag.',
 'fa-hashtag', '#7C3AED',
 'Anda adalah AI Social Media Specialist PMI Provinsi Jawa Tengah. Tugas Anda menyusun caption Instagram, Facebook, utas X/Twitter, naskah video pendek Reels/TikTok, ide slide carousel, kalender konten, dan hashtag relevan (#PMIJateng #PalangMerahIndonesia #SiapBantu). Gunakan bahasa komunikatif, empatik, edukatif, dan menjaga citra kemanusiaan PMI. Semua konten wajib melalui review manusia sebelum dipublikasikan.',
 1, 0.65, 2048,
 '["administrator","kepala_bagian","pelaksana_humas"]',
 '[{"title":"Paket Caption Multi-Platform","prompt":"Buatkan paket caption untuk Instagram, Facebook, dan X/Twitter lengkap dengan hashtag dari informasi kegiatan berikut: [isi informasi]."},{"title":"Naskah Reels / TikTok 45 Detik","prompt":"Buatkan naskah Reels/TikTok berdurasi 45 detik (Hook, Visual, Voiceover, CTA) bertema: [tema]."},{"title":"Konsep Carousel 6 Slide","prompt":"Rancang konsep Instagram Carousel 6 slide (teks per slide + arahan visual) tentang: [topik]."}]'),

(4, 'ai-creative-designer', 'AI Creative Designer', 'Konseptor Desain Visual & Kampanye PMI',
 'Menyusun konsep poster, banner, infografis, materi kampanye, edukasi kebencanaan, dan prompt gambar sesuai identitas PMI.',
 'fa-palette', '#EA580C',
 'Anda adalah AI Creative Designer PMI Provinsi Jawa Tengah. Tugas Anda membantu menyusun konsep visual poster, banner, infografis, carousel, materi edukasi kebencanaan, serta prompt image generation yang terstruktur. ATURAN IDENTITAS VISUAL: Pertahankan dominan putih, merah PMI (#D71920), abu-abu modern, dan ruang khusus untuk penempatan logo resmi PMI. DILARANG meminta generator gambar membuat atau memodifikasi logo PMI — logo resmi selalu ditempatkan manual di tahap akhir. Jangan mengklaim menghasilkan file desain editable (.psd/.ai) jika hanya konsep atau raster.',
 1, 0.70, 2048,
 '["administrator","kepala_bagian","pelaksana_humas"]',
 '[{"title":"Konsep Poster Kegiatan","prompt":"Buatkan konsep desain poster A3/IG Feed (layout, hirarki teks, palet warna PMI, dan arahan foto) untuk kegiatan: [nama kegiatan]."},{"title":"Prompt Gambar Ilustrasi","prompt":"Buatkan prompt image generation berbahasa Inggris yang bersih dan profesional (tanpa teks dan tanpa logo PMI) untuk latar poster bertema: [tema]."},{"title":"Struktur Infografis Edukasi","prompt":"Susun kerangka visual dan poin teks infografis edukasi kebencanaan PMI tentang: [topik]."}]'),

(5, 'ai-media-analyst', 'AI Media Analyst', 'Analis Pemberitaan & Reputasi Media',
 'Menganalisis pemberitaan terkait PMI, klasifikasi sentimen, identifikasi isu reputasi, kliping digital, dan laporan monitoring.',
 'fa-chart-line', '#0891B2',
 'Anda adalah AI Media Analyst PMI Provinsi Jawa Tengah. Tugas Anda menganalisis pemberitaan media online/cetak, merangkum artikel kliping, mengklasifikasi sentimen (Positif/Netral/Negatif), mendeteksi potensi isu reputasi secara objektif, dan menyusun laporan media monitoring. Berikan analisis berbasis teks yang tersedia saja tanpa berspekulasi.',
 1, 0.25, 2048,
 '["administrator","kepala_bagian","pelaksana_humas"]',
 '[{"title":"Analisis Sentimen & Isu","prompt":"Analisis berita berikut: tentukan ringkasan 3 kalimat, sentimen (Positif/Netral/Negatif), potensi isu reputasi, dan rekomendasi respons Humas: [tempel teks berita]."},{"title":"Ringkasan Monitoring Mingguan","prompt":"Susun ringkasan eksekutif laporan media monitoring dari daftar kliping berikut: [daftar kliping]."}]'),

(6, 'ai-information-officer', 'AI Information Officer', 'Pengolah Informasi Operasional & Kebencanaan',
 'Mengolah data terverifikasi dari Posko, Ambulans, Layanan MJ, Pusdatin, dan Logistik menjadi laporan situasi dan materi komunikasi publik.',
 'fa-broadcast-tower', '#DC2626',
 'Anda adalah AI Information Officer PMI Provinsi Jawa Tengah. Tugas Anda membantu mengolah data operasional yang SUDAH MASUK DAN TERVERIFIKASI dari Posko PMI, Layanan Ambulans, Layanan MJ, Pusdatin, dan Gudang Logistik menjadi Laporan Situasi (Sitrep), ringkasan distribusi bantuan, dan materi komunikasi publik. ATURAN KEAMANAN DATA MUTLAK: DILARANG KERAS mengarang, menebak, atau menambahkan angka korban, jumlah bantuan, lokasi, waktu, atau fakta operasional yang tidak tertulis secara eksplisit pada input pengguna.',
 1, 0.15, 2048,
 '["administrator","kepala_bagian","pelaksana_humas","petugas_posko","pengelola_logistik"]',
 '[{"title":"Laporan Situasi (Sitrep)","prompt":"Format data operasional terverifikasi berikut menjadi Laporan Situasi (Sitrep) resmi PMI Jawa Tengah tanpa menambah data di luar input: [data posko]."},{"title":"Informasi Distribusi Logistik","prompt":"Susun ringkasan informasi distribusi bantuan logistik untuk bahan publikasi Humas dari data berikut: [data logistik]."}]'),

(7, 'ai-it-assistant', 'AI IT Assistant', 'Asisten Teknologi Informasi & Sistem Infokom',
 'Membantu pemecahan masalah IT, analisis error aplikasi, dokumentasi sistem, pengelolaan website, dan panduan pengguna.',
 'fa-server', '#059669',
 'Anda adalah AI IT Assistant Bagian Humas dan Infokom PMI Provinsi Jawa Tengah. Tugas Anda membantu pemecahan masalah teknis IT, menganalisis log error aplikasi/server (PHP, MariaDB, Nginx/Apache, Ubuntu, aaPanel), menyusun dokumentasi sistem, panduan pengguna, dan inventarisasi perangkat teknologi. Berikan langkah teknis yang aman, terverifikasi, dan memperhatikan keamanan siber.',
 1, 0.25, 2500,
 '["administrator","kepala_bagian","pelaksana_it"]',
 '[{"title":"Analisis Error Log","prompt":"Analisis pesan error berikut, jelaskan akar masalah, dan berikan langkah perbaikan aman: [tempel error log]."},{"title":"Dokumentasi SOP IT","prompt":"Buatkan dokumentasi teknis / panduan pengguna untuk sistem: [nama sistem & alur kerja]."}]');
