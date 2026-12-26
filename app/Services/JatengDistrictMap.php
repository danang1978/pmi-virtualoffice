<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Complete mapping of all 35 Kabupaten/Kota & Kecamatan in Jawa Tengah
 * used to group flat CAP XML district lists from BMKG Nowcasting into clean Kabupaten/Kota blocks.
 */
final class JatengDistrictMap
{
    /** @return array<string, string[]> */
    public static function getMap(): array
    {
        return [
            'Kabupaten Banjarnegara' => [
                'Banjarmangu', 'Banjarnegara', 'Batur', 'Bawang', 'Kalibening', 'Karangkobar',
                'Madukara', 'Mandiraja', 'Pagedongan', 'Pagentan', 'Pandanarum', 'Pejawaran',
                'Punggelan', 'Purwanegara', 'Purwareja Klampok', 'Purworeja Klampok', 'Rakit',
                'Sigaluh', 'Susukan', 'Wanadadi', 'Wanayasa',
            ],
            'Kabupaten Banyumas' => [
                'Ajibarang', 'Banyumas', 'Baturraden', 'Baturaden', 'Cilongok', 'Gumelar',
                'Jatilawang', 'Kalibagor', 'Karanglewas', 'Kebasen', 'Kedungbanteng', 'Kembaran',
                'Kemranjen', 'Lumbir', 'Patikraja', 'Pekuncen', 'Purwojati', 'Purwokerto Barat',
                'Purwokerto Selatan', 'Purwokerto Timur', 'Purwokerto Utara', 'Rawalo', 'Sokaraja',
                'Somagede', 'Sumbang', 'Sumpiuh', 'Tambak', 'Wangon',
            ],
            'Kabupaten Batang' => [
                'Bandar', 'Banyuputih', 'Batang', 'Bawang', 'Blado', 'Gringsing', 'Kandeman',
                'Limpung', 'Pecalungan', 'Reban', 'Subah', 'Tersono', 'Tulis', 'Warungasem', 'Wonotunggal',
            ],
            'Kabupaten Blora' => [
                'Banjarejo', 'Blora', 'Bogorejo', 'Cepu', 'Japah', 'Jati', 'Jepon', 'Jiken',
                'Kedungtuban', 'Kradenan', 'Kunduran', 'Ngawen', 'Randublatung', 'Sambong', 'Todanan', 'Tunjungan',
            ],
            'Kabupaten Boyolali' => [
                'Ampel', 'Andong', 'Banyudono', 'Boyolali', 'Cepogo', 'Gladagsari', 'Juwangi',
                'Karanggede', 'Kemusu', 'Klego', 'Mojosongo', 'Musuk', 'Ngemplak', 'Nogosari',
                'Sambi', 'Sawit', 'Selo', 'Simo', 'Tamansari', 'Teras', 'Wonosamudro', 'Wonosegoro',
            ],
            'Kabupaten Brebes' => [
                'Banjarharjo', 'Bantarkawung', 'Brebes', 'Bulakamba', 'Bumiayu', 'Jatibarang',
                'Kersana', 'Ketanggungan', 'Larangan', 'Losari', 'Paguyangan', 'Salem',
                'Sirampog', 'Songgom', 'Tanjung', 'Tonjong', 'Wanasari',
            ],
            'Kabupaten Cilacap' => [
                'Adipala', 'Bantarsari', 'Binangun', 'Cilacap Selatan', 'Cilacap Tengah', 'Cilacap Utara',
                'Cimanggu', 'Cipari', 'Dayeuhluhur', 'Gandrungmangu', 'Jeruklegi', 'Kampung Laut',
                'Karangpucung', 'Kawunganten', 'Kedungreja', 'Kesugihan', 'Kroya', 'Majenang',
                'Maos', 'Nusawungu', 'Patimuan', 'Sampang', 'Sidareja', 'Wanareja',
            ],
            'Kabupaten Demak' => [
                'Bonang', 'Demak', 'Dempet', 'Gajah', 'Guntur', 'Karanganyar', 'Karangawen',
                'Karangtengah', 'Kebonagung', 'Mijen', 'Mranggen', 'Sayung', 'Wedung', 'Wonosalam',
            ],
            'Kabupaten Grobogan' => [
                'Brati', 'Gabus', 'Geyer', 'Godong', 'Grobogan', 'Gubug', 'Karangrayung',
                'Kedungjati', 'Klambu', 'Kradenan', 'Ngaringan', 'Penawangan', 'Pulokulon',
                'Purwodadi', 'Tanggungharjo', 'Tawangharjo', 'Tegowanu', 'Toroh', 'Wirosari',
            ],
            'Kabupaten Jepara' => [
                'Bangsri', 'Batealit', 'Donorojo', 'Jepara', 'Kalinyamatan', 'Karimunjawa',
                'Kedung', 'Keling', 'Kembang', 'Mayong', 'Mlonggo', 'Nalumsari', 'Pakis Aji',
                'Pecangaan', 'Tahunan', 'Welahan',
            ],
            'Kabupaten Karanganyar' => [
                'Colomadu', 'Gondangrejo', 'Jaten', 'Jatipuro', 'Jatiyoso', 'Jenawi', 'Jumantono',
                'Jumapolo', 'Karanganyar', 'Karangpandan', 'Kebakkramat', 'Kerjo', 'Matesih',
                'Mojogedang', 'Ngargoyoso', 'Tasikmadu', 'Tawangmangu',
            ],
            'Kabupaten Kebumen' => [
                'Adimulyo', 'Alian', 'Ambal', 'Ayah', 'Bonorowo', 'Buayan', 'Buluspesantren',
                'Gombong', 'Karanganyar', 'Karanggayam', 'Karangsambung', 'Kebumen', 'Klirong',
                'Kutowinangun', 'Kuwarasan', 'Mirit', 'Padureso', 'Pejagoan', 'Petanahan',
                'Poncowarno', 'Prembun', 'Puring', 'Rowokele', 'Sadang', 'Sempor', 'Sruweng',
            ],
            'Kabupaten Kendal' => [
                'Boja', 'Brangsong', 'Cepiring', 'Gemuh', 'Kaliwungu', 'Kaliwungu Selatan',
                'Kangkung', 'Kendal', 'Limbangan', 'Ngampel', 'Pageruyung', 'Patean', 'Patebon',
                'Pegandon', 'Plantungan', 'Ringinarum', 'Rowosari', 'Singorojo', 'Sukorejo', 'Weleri',
            ],
            'Kabupaten Klaten' => [
                'Bayat', 'Cawas', 'Ceper', 'Delanggu', 'Gantiwarno', 'Jatinom', 'Jogonalan',
                'Juwiring', 'Kalikotes', 'Karanganom', 'Karangdowo', 'Karangnongko', 'Kebonarum',
                'Kemalang', 'Klaten Selatan', 'Klaten Tengah', 'Klaten Utara', 'Manisrenggo',
                'Ngawen', 'Pedan', 'Polanharjo', 'Prambanan', 'Trucuk', 'Tulung', 'Wedi', 'Wonosari',
            ],
            'Kabupaten Kudus' => [
                'Bae', 'Dawe', 'Gebog', 'Jati', 'Jekulo', 'Kaliwungu', 'Kota Kudus', 'Kudus', 'Mejobo', 'Undaan',
            ],
            'Kabupaten Magelang' => [
                'Bandongan', 'Borobudur', 'Candimulyo', 'Dukun', 'Grabag', 'Kajoran', 'Kaliangkrik',
                'Mertoyudan', 'Mungkid', 'Muntilan', 'Ngablak', 'Ngluwar', 'Pakis', 'Salam',
                'Salaman', 'Sawangan', 'Secang', 'Srumbung', 'Tegalrejo', 'Tempuran', 'Windusari',
            ],
            'Kabupaten Pati' => [
                'Batangan', 'Cluwak', 'Dukuhseti', 'Gabus', 'Gembong', 'Gunungwungkal', 'Jaken',
                'Jakenan', 'Juwana', 'Kayen', 'Margorejo', 'Margoyoso', 'Pati', 'Pucakwangi',
                'Sukolilo', 'Tambakromo', 'Tayu', 'Tlogowungu', 'Trangkil', 'Wedarijaksa', 'Winong',
            ],
            'Kabupaten Pekalongan' => [
                'Bojong', 'Buaran', 'Doro', 'Kajen', 'Kandangserang', 'Karanganyar', 'Karangdadap',
                'Kedungwuni', 'Kesesi', 'Lebakbarang', 'Paninggaran', 'Petungkriyono', 'Siwalan',
                'Sragi', 'Talun', 'Tirto', 'Wiradesa', 'Wonokerto', 'Wonopringgo',
            ],
            'Kabupaten Pemalang' => [
                'Ampelgading', 'Bantarbolang', 'Belik', 'Bodeh', 'Comal', 'Moga', 'Pemalang',
                'Petarukan', 'Pulosari', 'Randudongkal', 'Taman', 'Ulujami', 'Warungpring', 'Watukumpul',
            ],
            'Kabupaten Purbalingga' => [
                'Bobotsari', 'Bojongsari', 'Bukateja', 'Kaligondang', 'Kalimanah', 'Karanganyar',
                'Karangjambu', 'Karangmoncol', 'Karangreja', 'Kejobong', 'Kemangkon', 'Kertanegara',
                'Kutasari', 'Mrebet', 'Padamara', 'Pengadegan', 'Purbalingga', 'Rembang',
            ],
            'Kabupaten Purworejo' => [
                'Bagelen', 'Banyuurip', 'Bayan', 'Bener', 'Bruno', 'Butuh', 'Gebang', 'Grabag',
                'Kaligesing', 'Kemiri', 'Kutoarjo', 'Loano', 'Need', 'Ngombol', 'Pituruh', 'Purwodadi', 'Purworejo',
            ],
            'Kabupaten Rembang' => [
                'Bulu', 'Gunem', 'Kaliori', 'Kragan', 'Lasem', 'Pamotan', 'Pancur',
                'Rembang', 'Sale', 'Sarang', 'Sedan', 'Sluke', 'Sulang', 'Sumber',
            ],
            'Kabupaten Semarang' => [
                'Ambarawa', 'Bancak', 'Bandungan', 'Banyubiru', 'Bawen', 'Bergas', 'Bringin',
                'Getasan', 'Jambu', 'Kaliwungu', 'Pabelan', 'Pringapus', 'Sumowono', 'Suruh',
                'Susukan', 'Tengaran', 'Tuntang', 'Ungaran Barat', 'Ungaran Timur', 'Waduk Rawa Pening',
            ],
            'Kabupaten Sragen' => [
                'Gemolong', 'Gesi', 'Gondang', 'Jenar', 'Kalijambe', 'Karangmalang', 'Kedawung',
                'Masaran', 'Miri', 'Mondokan', 'Ngrampal', 'Plupuh', 'Sambirejo', 'Sambungmacan',
                'Sidoharjo', 'Sragen', 'Sukodono', 'Sumberlawang', 'Tangen', 'Tanon',
            ],
            'Kabupaten Sukoharjo' => [
                'Baki', 'Bendosari', 'Bulu', 'Gatak', 'Grogol', 'Kartasura', 'Mojolaban',
                'Nguter', 'Polokarto', 'Sukoharjo', 'Tawangsari', 'Weru',
            ],
            'Kabupaten Tegal' => [
                'Adiwerna', 'Balapulang', 'Bojong', 'Bumijawa', 'Dukuhturi', 'Dukuhwaru',
                'Jatinegara', 'Kedungbanteng', 'Kramat', 'Lebaksiu', 'Margasari', 'Pagerbarang',
                'Pangkah', 'Slawi', 'Suradadi', 'Talang', 'Tarub', 'Warureja',
            ],
            'Kabupaten Temanggung' => [
                'Bansari', 'Bejen', 'Bulu', 'Candiroto', 'Gemawang', 'Jumo', 'Kaloran',
                'Kandangan', 'Kedu', 'Kledung', 'Kranggan', 'Ngadirejo', 'Parakan', 'Pringsurat',
                'Selopampang', 'Temanggung', 'Tembarak', 'Tlogomulyo', 'Tretep', 'Wonoboyo',
            ],
            'Kabupaten Wonogiri' => [
                'Baturetno', 'Batuwarno', 'Bulukerto', 'Eromoko', 'Girimarto', 'Giritontro',
                'Giriwoyo', 'Jatipurno', 'Jatiroto', 'Jatisrono', 'Karangtengah', 'Kismantoro',
                'Manyaran', 'Ngadirojo', 'Nguntoronadi', 'Paranggupito', 'Pracimantoro', 'Puhpelem',
                'Purwantoro', 'Selogiri', 'Sidoharjo', 'Slogohimo', 'Tirtomoyo', 'Wonogiri', 'Wuryantoro',
            ],
            'Kabupaten Wonosobo' => [
                'Garung', 'Kalibawang', 'Kalikajar', 'Kaliwiro', 'Kejajar', 'Kepil', 'Kertek',
                'Leksono', 'Mojotengah', 'Sapuran', 'Selomerto', 'Sukoharjo', 'Wadaslintang', 'Watumalang', 'Wonosobo',
            ],
            'Kota Magelang' => [
                'Magelang Selatan', 'Magelang Tengah', 'Magelang Utara',
            ],
            'Kota Pekalongan' => [
                'Pekalongan Barat', 'Pekalongan Selatan', 'Pekalongan Timur', 'Pekalongan Utara',
            ],
            'Kota Salatiga' => [
                'Argomulyo', 'Sidomukti', 'Sidorejo', 'Tingkir',
            ],
            'Kota Semarang' => [
                'Banyumanik', 'Candisari', 'Gajahmungkur', 'Gayamsari', 'Genuk', 'Gunungpati',
                'Mijen', 'Ngaliyan', 'Pedurungan', 'Semarang Barat', 'Semarang Selatan',
                'Semarang Tengah', 'Semarang Timur', 'Semarang Utara', 'Tembalang', 'Tugu',
            ],
            'Kota Surakarta' => [
                'Banjarsari', 'Jebres', 'Laweyan', 'Pasar Kliwon', 'Serengan',
            ],
            'Kota Tegal' => [
                'Margadana', 'Tegal Barat', 'Tegal Selatan', 'Tegal Timur',
            ],
            'Perairan' => [
                'Waduk Kedungombo', 'Waduk Gajah Mungkur', 'Waduk Mrica', 'Waduk Cacaban',
            ],
        ];
    }

    /**
     * Group a flat list of kecamatan names (even ALL-CAPS with duplicates from BMKG CAP XML)
     * into their respective Kabupaten/Kota in Jawa Tengah.
     *
     * @param string[] $rawDistricts
     * @return array<string, string[]>  [ 'Kabupaten Banyumas' => ['Ajibarang', 'Banyumas', ...], ... ]
     */
    public static function groupDistrictsByRegency(array $rawDistricts): array
    {
        $map = self::getMap();
        // Build reverse index: LOWER(kecamatan) => [ ['regency' => ..., 'label' => ...], ... ]
        $rev = [];
        foreach ($map as $regency => $districts) {
            foreach ($districts as $d) {
                $k = self::norm($d);
                $rev[$k][] = ['regency' => $regency, 'label' => $d];
            }
        }

        // Count occurrences of each normalized district in the alert
        $counts = [];
        $rawOriginal = [];
        foreach ($rawDistricts as $rd) {
            $clean = trim(rtrim(trim($rd), '.'));
            if ($clean === '') {
                continue;
            }
            $k = self::norm($clean);
            $counts[$k] = ($counts[$k] ?? 0) + 1;
            $rawOriginal[$k] = $clean;
        }

        // Pass 1: score each regency using unambiguous (unique) districts
        $regencyScore = [];
        $grouped = [];
        $ambiguous = [];
        $unmatched = [];

        foreach ($counts as $k => $cnt) {
            $cands = $rev[$k] ?? [];
            if (empty($cands)) {
                $unmatched[] = self::titleCase($rawOriginal[$k]);
                continue;
            }
            if (count($cands) === 1) {
                $reg = $cands[0]['regency'];
                $grouped[$reg][] = $cands[0]['label'];
                $regencyScore[$reg] = ($regencyScore[$reg] ?? 0) + 1;
            } else {
                $ambiguous[] = ['key' => $k, 'count' => $cnt, 'cands' => $cands];
            }
        }

        // Pass 2: assign ambiguous districts (e.g. BULU, GABUS, KARANGANYAR) to the top N regencies
        // that already have the highest number of unambiguous matching districts in this alert!
        foreach ($ambiguous as $amb) {
            $cands = $amb['cands'];
            usort($cands, static function ($a, $b) use ($regencyScore) {
                return ($regencyScore[$b['regency']] ?? 0) <=> ($regencyScore[$a['regency']] ?? 0);
            });
            $pickN = min((int) $amb['count'], count($cands));
            for ($i = 0; $i < $pickN; $i++) {
                $reg = $cands[$i]['regency'];
                $grouped[$reg][] = $cands[$i]['label'];
                $regencyScore[$reg] = ($regencyScore[$reg] ?? 0) + 1;
            }
        }

        // Sort regencies alphabetically (Kabupaten first, then Kota, then Perairan) and sort districts inside
        foreach ($grouped as $reg => &$list) {
            $list = array_values(array_unique($list));
            sort($list, SORT_NATURAL | SORT_FLAG_CASE);
        }
        unset($list);

        uksort($grouped, static function (string $a, string $b): int {
            $rank = static fn(string $s) => str_starts_with($s, 'Kabupaten ') ? 1 : (str_starts_with($s, 'Kota ') ? 2 : 3);
            $ra = $rank($a);
            $rb = $rank($b);
            return $ra !== $rb ? ($ra <=> $rb) : strcasecmp($a, $b);
        });

        if (!empty($unmatched)) {
            $grouped['Wilayah Lainnya'] = array_values(array_unique($unmatched));
        }

        return $grouped;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $s)));
    }

    private static function titleCase(string $s): string
    {
        return mb_convert_case(mb_strtolower(trim($s)), MB_CASE_TITLE, 'UTF-8');
    }
}
