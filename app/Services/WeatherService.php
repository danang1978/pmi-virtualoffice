<?php
declare(strict_types=1);

namespace App\Services;

final class WeatherService
{
    private const DEFAULT_CITY = 'Semarang, Jawa Tengah';
    private const DEFAULT_LAT = -6.9667;
    private const DEFAULT_LON = 110.4167;

    public static function isWeatherQuery(string $text): bool
    {
        return (bool) preg_match('/\b(cuaca|prakiraan\s+cuaca|suhu|hujan\s+tidak|bakal\s+hujan|ramalan\s+cuaca|bmkg)\b/iu', $text);
    }

    /**
     * Fetch live weather for explicit coordinates (Share Location), named city, or default Semarang (PMI Jateng).
     */
    public static function getWeatherReport(string $question, ?float $lat = null, ?float $lon = null): string
    {
        $usedDefault = false;
        $locationLabel = self::DEFAULT_CITY;

        if ($lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180) {
            $locationLabel = sprintf('Lokasi GPS Anda (%.4f, %.4f)', $lat, $lon);
        } else {
            $city = self::extractCityName($question);
            if ($city !== '') {
                $geo = self::geocodeIndonesia($city);
                if ($geo !== null) {
                    $lat = $geo['lat'];
                    $lon = $geo['lon'];
                    $locationLabel = $geo['label'];
                } else {
                    return "Maaf, lokasi *\"{$city}\"* tidak ditemukan.\nCoba sebutkan nama kota/kabupaten di Indonesia (contoh: *PMI cuaca Semarang*, *PMI cuaca Kudus*, *PMI cuaca Ungaran*).";
                }
            } else {
                $lat = self::DEFAULT_LAT;
                $lon = self::DEFAULT_LON;
                $locationLabel = self::DEFAULT_CITY;
                $usedDefault = true;
            }
        }

        $weather = self::fetchOpenMeteo($lat, $lon);
        if ($weather === null) {
            return "Maaf, layanan data cuaca sedang tidak dapat diakses saat ini. Silakan coba beberapa saat lagi atau cek langsung di https://www.bmkg.go.id.";
        }

        $cur = $weather['current'] ?? [];
        $daily = $weather['daily'] ?? [];

        $temp = isset($cur['temperature_2m']) ? round((float) $cur['temperature_2m'], 1) . '°C' : '-';
        $feels = isset($cur['apparent_temperature']) ? round((float) $cur['apparent_temperature'], 1) . '°C' : '-';
        $humidity = isset($cur['relative_humidity_2m']) ? (int) $cur['relative_humidity_2m'] . '%' : '-';
        $wind = isset($cur['wind_speed_10m']) ? round((float) $cur['wind_speed_10m'], 1) . ' km/jam' : '-';
        $code = (int) ($cur['weather_code'] ?? -1);
        $cond = self::describeWmoCode($code);

        $tMin = isset($daily['temperature_2m_min'][0]) ? round((float) $daily['temperature_2m_min'][0], 1) . '°C' : '-';
        $tMax = isset($daily['temperature_2m_max'][0]) ? round((float) $daily['temperature_2m_max'][0], 1) . '°C' : '-';
        $rainProb = isset($daily['precipitation_probability_max'][0]) ? (int) $daily['precipitation_probability_max'][0] . '%' : '-';
        $dailyCode = (int) ($daily['weather_code'][0] ?? $code);
        $dailyCond = self::describeWmoCode($dailyCode);

        $msg = "🌤️ *Informasi Cuaca Terkini — {$locationLabel}*\n"
            . "📅 " . date('d M Y, H:i') . " WIB\n\n"
            . "• *Kondisi Saat Ini:* {$cond}\n"
            . "• *Suhu:* {$temp} (terasa seperti {$feels})\n"
            . "• *Kelembaban:* {$humidity}\n"
            . "• *Angin:* {$wind}\n\n"
            . "*Prakiraan Hari Ini:*\n"
            . "• *Cuaca:* {$dailyCond}\n"
            . "• *Suhu Min / Maks:* {$tMin} – {$tMax}\n"
            . "• *Peluang Hujan:* {$rainProb}";

        if ($usedDefault) {
            $msg .= "\n\n_Catatan: WhatsApp tidak mengirimkan GPS pada pesan teks biasa, sehingga ditampilkan cuaca default Semarang (PMI Jateng). Untuk daerah lain, ketik nama kota (cth: *PMI cuaca Kudus* / *PMI cuaca Ungaran*)._";
        }

        return $msg;
    }

    public static function extractCityName(string $text): string
    {
        $clean = trim($text);
        // Check for "di <city>" pattern, ignoring generic phrases like "tempat saya", "sini", "lokasi saya"
        if (preg_match('/\bdi\s+([a-zA-Z0-9\.\s\-]{2,45})/iu', $clean, $m)) {
            $cand = trim($m[1], " \t\n\r\0\x0B?!.,");
            $cand = preg_replace('/\b(hari\s+ini|sekarang|saat\s+ini|besok|malam\s+ini|pagi\s+ini|siang\s+ini|sore\s+ini)\b/iu', '', $cand) ?? $cand;
            $cand = trim($cand);
            if (!preg_match('/^(tempat\s+saya|lokasi\s+saya|sini|daerah\s+saya|rumah\s+saya|sekitar\s+saya|sekitar\s+sini)$/iu', $cand) && mb_strlen($cand) >= 3) {
                return preg_replace('/^(kab\.?|kabupaten|kota)\s+/iu', '', $cand) ?? $cand;
            }
        }

        // Also handle "cuaca <city>" directly (e.g. "cuaca Kudus", "cuaca Ungaran hari ini")
        if (preg_match('/\b(?:prakiraan\s+|ramalan\s+)?cuaca\s+(?:hari\s+ini\s+|sekarang\s+)?([a-zA-Z0-9\.\s\-]{3,40})/iu', $clean, $m)) {
            $cand = trim($m[1], " \t\n\r\0\x0B?!.,");
            $cand = preg_replace('/\b(hari\s+ini|sekarang|saat\s+ini|besok|bagaimana|gimana|ya|dong|di\s+tempat\s+saya|di\s+lokasi\s+saya|di\s+sini|tempat\s+saya|lokasi\s+saya)\b/iu', '', $cand) ?? $cand;
            $cand = trim($cand);
            if ($cand !== '' && mb_strlen($cand) >= 3 && !preg_match('/^(di|ini|itu|apa|bagaimana|gimana)$/iu', $cand)) {
                return preg_replace('/^(kab\.?|kabupaten|kota)\s+/iu', '', $cand) ?? $cand;
            }
        }

        return '';
    }

    private static function geocodeIndonesia(string $city): ?array
    {
        $url = 'https://geocoding-api.open-meteo.com/v1/search?name=' . urlencode($city) . '&count=5&language=id&format=json';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_USERAGENT => 'PMIVirtualOfficeBot/1.0',
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $json = json_decode($raw, true);
        $results = $json['results'] ?? [];
        if (empty($results) || !is_array($results)) {
            return null;
        }

        // Prefer Indonesian result (country_code === 'ID')
        $picked = $results[0];
        foreach ($results as $r) {
            if (($r['country_code'] ?? '') === 'ID') {
                $picked = $r;
                break;
            }
        }

        $parts = array_filter([
            (string) ($picked['name'] ?? $city),
            (string) ($picked['admin1'] ?? ''),
        ]);

        return [
            'lat' => (float) $picked['latitude'],
            'lon' => (float) $picked['longitude'],
            'label' => implode(', ', $parts),
        ];
    }

    private static function fetchOpenMeteo(float $lat, float $lon): ?array
    {
        $url = sprintf(
            'https://api.open-meteo.com/v1/forecast?latitude=%.4f&longitude=%.4f&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max&timezone=Asia%%2FJakarta&forecast_days=1',
            $lat,
            $lon
        );
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'PMIVirtualOfficeBot/1.0',
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $raw === '' || $code >= 400) {
            return null;
        }
        $json = json_decode($raw, true);
        return is_array($json) && isset($json['current']) ? $json : null;
    }

    private static function describeWmoCode(int $code): string
    {
        return match ($code) {
            0 => 'Cerah ☀️',
            1 => 'Cerah Berawan 🌤️',
            2 => 'Berawan Sebagian ⛅',
            3 => 'Berawan / Mendung ☁️',
            45, 48 => 'Berkabut 🌫️',
            51, 53, 55 => 'Gerimis 🌦️',
            61 => 'Hujan Ringan 🌧️',
            63 => 'Hujan Sedang 🌧️',
            65 => 'Hujan Lebat ⛈️',
            80, 81 => 'Hujan Lokal 🌦️',
            82 => 'Hujan Deras ⛈️',
            95 => 'Hujan Petir ⛈️',
            96, 99 => 'Badai Petir ⛈️',
            default => 'Berawan 🌤️',
        };
    }
}
