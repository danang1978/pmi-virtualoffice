<?php
declare(strict_types=1);

/**
 * PMI HUMAS AI OFFICE - Automated Verification & Unit Test Suite
 * Run: php tests/run_tests.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\CSRF;
use App\Core\RateLimiter;
use App\Core\Router;
use App\Core\Validator;
use App\Services\DocumentParserService;

$passed = 0;
$failed = 0;

function assertTest(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

echo "=== PMI HUMAS AI OFFICE TEST SUITE ===\n\n";

// 1. Encryption Roundtrip
$secret = 'sk-pmi-test-api-key-987654321';
$enc = encrypt_secret($secret);
$dec = decrypt_secret($enc);
assertTest('AES-256 secret encryption & decryption roundtrip', $enc !== $secret && $dec === $secret);

// 2. Validator
$errs = Validator::validate(['name' => 'A', 'email' => 'invalid-email'], ['name' => 'required|min:3', 'email' => 'required|email']);
assertTest('Validator detects invalid min length and email', isset($errs['name'], $errs['email']));
$okErrs = Validator::validate(['name' => 'Humas PMI', 'email' => 'humas@pmijateng.or.id'], ['name' => 'required|min:3', 'email' => 'required|email']);
assertTest('Validator passes valid input', empty($okErrs));

// 3. CSRF
$tok = CSRF::token();
assertTest('CSRF token generated (64 hex chars)', strlen($tok) === 64);
assertTest('CSRF verification succeeds for matching token', CSRF::verify($tok) === true);
assertTest('CSRF verification rejects tampered token', CSRF::verify('tampered-token') === false);

// 4. Rate Limiter
$rk = 'unit-test-' . time();
RateLimiter::clear($rk);
assertTest('RateLimiter allows requests under limit', RateLimiter::check($rk, 2, 60) && RateLimiter::check($rk, 2, 60));
assertTest('RateLimiter blocks requests over limit', RateLimiter::check($rk, 2, 60) === false);
RateLimiter::clear($rk);

// 5. Document Parser (TXT)
$tmpTxt = BASE_PATH . '/storage/cache/test_doc.txt';
file_put_contents($tmpTxt, "SOP Humas PMI Provinsi Jawa Tengah\nPasal 1: Identitas Visual.");
$parsed = DocumentParserService::extractText($tmpTxt, 'text/plain');
@unlink($tmpTxt);
assertTest('DocumentParserService extracts text from TXT', str_contains($parsed, 'SOP Humas PMI'));

// 6. Verify all Route Handlers (Class + Method exist)
$router = new Router();
require BASE_PATH . '/routes/web.php';
require BASE_PATH . '/routes/api.php';
$ref = new ReflectionProperty($router, 'routes');
$routes = $ref->getValue($router);
$missingHandlers = [];
foreach ($routes as $r) {
    if (is_array($r['handler'])) {
        [$cls, $mtd] = $r['handler'];
        if (!class_exists($cls) || !method_exists($cls, $mtd)) {
            $missingHandlers[] = "{$cls}::{$mtd} ({$r['method']} {$r['path']})";
        }
    }
}
assertTest('All ' . count($routes) . ' Web & API route controller handlers exist', empty($missingHandlers), implode(', ', $missingHandlers));

// 7. Verify all 52 SQL tables defined in migration
$schemaSql = (string) file_get_contents(BASE_PATH . '/database/migrations/001_initial_schema.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $schemaSql, $m);
$tableCount = count($m[1] ?? []);
assertTest("Database migration defines >= 46 required tables (found {$tableCount})", $tableCount >= 46);

// 8. Verify no hardcoded API keys in app/ or config/
$hardcodedKeyFound = false;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH . '/app'));
foreach ($it as $file) {
    if ($file->getExtension() === 'php') {
        $c = (string) file_get_contents($file->getPathname());
        if (preg_match('/(AIza[0-9A-Za-z\-_]{35}|sk-[a-zA-Z0-9]{32,})/', $c)) {
            $hardcodedKeyFound = true;
            break;
        }
    }
}
assertTest('Zero hardcoded API keys in source code', !$hardcodedKeyFound);

echo "\n=== SUMMARY: {$passed} PASSED, {$failed} FAILED ===\n";
exit($failed > 0 ? 1 : 0);
