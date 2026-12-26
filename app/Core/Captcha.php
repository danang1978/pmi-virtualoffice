<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Self-contained Anti-Bot Captcha (SVG Math Challenge + Honeypot + Single-Use Session Token).
 * Works 100% offline/on-premise without external API keys or GD/finfo extensions.
 */
final class Captcha
{
    /**
     * Generate a fresh math challenge for a given form scope and return an inline SVG data URI + question.
     *
     * @return array{svg_data_uri: string, question: string}
     */
    public static function generate(string $scope = 'default'): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        $isAdd = random_int(0, 1) === 1;
        if ($isAdd) {
            $a = random_int(3, 15);
            $b = random_int(2, 12);
            $ans = $a + $b;
            $expr = "{$a} + {$b} = ?";
        } else {
            $a = random_int(9, 19);
            $b = random_int(2, 8);
            $ans = $a - $b;
            $expr = "{$a} - {$b} = ?";
        }

        $_SESSION['pmi_captcha_' . $scope] = [
            'answer' => (string) $ans,
            'expires' => time() + 900, // 15 minutes
        ];

        // Render clean distorted SVG with light noise lines so simple scrapers cannot parse raw text
        $l1y1 = random_int(6, 40);
        $l1y2 = random_int(6, 40);
        $l2y1 = random_int(6, 40);
        $l2y2 = random_int(6, 40);
        $rot = random_int(-4, 4);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="165" height="46" viewBox="0 0 165 46">'
            . '<rect width="165" height="46" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>'
            . '<line x1="8" y1="' . $l1y1 . '" x2="157" y2="' . $l1y2 . '" stroke="#fca5a5" stroke-width="1.5" stroke-dasharray="4,3"/>'
            . '<line x1="8" y1="' . $l2y1 . '" x2="157" y2="' . $l2y2 . '" stroke="#93c5fd" stroke-width="1.2"/>'
            . '<text x="82" y="30" text-anchor="middle" font-family="monospace,sans-serif" font-size="22" font-weight="bold" fill="#b91c1c" transform="rotate(' . $rot . ' 82 23)">'
            . htmlspecialchars($expr, ENT_QUOTES, 'UTF-8')
            . '</text></svg>';

        return [
            'svg_data_uri' => 'data:image/svg+xml;base64,' . base64_encode($svg),
            'question' => $expr,
        ];
    }

    /**
     * Verify submitted captcha answer & honeypot field (single-use: consumes session challenge).
     */
    public static function verify(string $scope, array $body): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        // Honeypot check: bots often auto-fill hidden fields
        if (trim((string) ($body['hp_website'] ?? '')) !== '') {
            return false;
        }

        $key = 'pmi_captcha_' . $scope;
        $stored = $_SESSION[$key] ?? null;
        unset($_SESSION[$key]); // single-use

        if (!is_array($stored) || empty($stored['answer'])) {
            return false;
        }
        if ((int) ($stored['expires'] ?? 0) < time()) {
            return false;
        }

        $submitted = trim((string) ($body['captcha_answer'] ?? ''));
        return $submitted !== '' && hash_equals((string) $stored['answer'], $submitted);
    }

    /**
     * Render ready-to-use Bootstrap 5 Captcha + Honeypot HTML block.
     */
    public static function renderBlock(string $scope = 'default'): string
    {
        $c = self::generate($scope);
        return '<div class="border rounded p-3 mb-3 bg-light">'
            . '<input type="text" name="hp_website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px;" aria-hidden="true">'
            . '<label class="form-label fw-semibold small mb-2"><i class="fa-solid fa-shield-halved text-danger me-1"></i>Verifikasi Keamanan (Captcha) *</label>'
            . '<div class="d-flex flex-wrap align-items-center gap-2">'
            . '<img src="' . htmlspecialchars($c['svg_data_uri'], ENT_QUOTES, 'UTF-8') . '" alt="Kode Keamanan" style="height:46px;border-radius:8px;">'
            . '<input type="number" name="captcha_answer" class="form-control" style="max-width:160px;" placeholder="Ketik hasil..." required autocomplete="off">'
            . '</div>'
            . '<div class="form-text">Hitung penjumlahan/pengurangan di atas untuk memastikan Anda bukan robot.</div>'
            . '</div>';
    }
}
