<?php
declare(strict_types=1);

require __DIR__ . '/../app/Core/Bootstrap.php';

use App\Services\PresensiPoskoService;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Haversine distance test (same point = 0m; ~111m per 0.001 deg lat)
$d0 = PresensiPoskoService::haversineDistanceMeters(-7.030175, 110.455337, -7.030175, 110.455337);
assertTrue($d0 === 0.0, 'Haversine same coordinate equals 0.0m');

$d1 = PresensiPoskoService::haversineDistanceMeters(-7.030175, 110.455337, -7.031175, 110.455337);
assertTrue($d1 > 105 && $d1 < 115, "Haversine ~0.001 deg lat is ~111m (got {$d1}m)");

// 2. Geofence & GPS accuracy validation
$settings = [
    'nama_posko' => 'Posko Uji',
    'latitude' => -7.030175,
    'longitude' => 110.455337,
    'radius_meter' => 100,
    'max_gps_accuracy' => 150,
    'geofence_enabled' => 1,
];

$inside = PresensiPoskoService::validateLocation(-7.030300, 110.455400, 25.0, $settings);
assertTrue($inside['valid'] === true && $inside['in_radius'] === true, 'GPS inside 100m radius passes validation');

$outside = PresensiPoskoService::validateLocation(-7.035000, 110.455337, 20.0, $settings);
assertTrue($outside['valid'] === false && $outside['in_radius'] === false, 'GPS outside 100m radius is rejected');

$lowAcc = PresensiPoskoService::validateLocation(-7.030175, 110.455337, 300.0, $settings);
assertTrue($lowAcc['valid'] === false && !empty($lowAcc['accuracy_too_low']), 'GPS with accuracy > max_gps_accuracy is rejected');

$zeroCoord = PresensiPoskoService::validateLocation(0.0, 0.0, 10.0, $settings);
assertTrue($zeroCoord['valid'] === false, 'Zero (0,0) coordinates are rejected');

// 3. Phone masking & duration formatting
assertTrue(PresensiPoskoService::maskPhone('62818296667') === '6281****667', 'Phone masking hides middle digits');
assertTrue(PresensiPoskoService::formatDuration(4980) === '1 jam 23 menit', 'Duration formatting 4980s -> 1 jam 23 menit');

// 4. Verification code detection & extraction
assertTrue(PresensiPoskoService::isVerificationMessage('Halo PMI Jateng, kode: VERIF-A1B2C3D4'), 'Detects VERIF-XXXXXXXX code');
assertTrue(PresensiPoskoService::extractVerificationCode('kode verif-deadbeef ok') === 'VERIF-DEADBEEF', 'Extracts uppercase verification code');
assertTrue(PresensiPoskoService::isVerificationMessage('Presensi hari ini') === false, 'Does not false-trigger on regular message');

// 5. 2-Shift detection tests (Shift Pagi 07:00-19:00, Shift Malam 19:00-07:00)
$sPagiStart = PresensiPoskoService::determineShiftInfo(strtotime('2026-12-31 07:00:00'));
assertTrue($sPagiStart['shift_type'] === 'pagi' && $sPagiStart['shift_date'] === '2026-12-31', '07:00 maps to Shift Pagi same day');

$sPagiEnd = PresensiPoskoService::determineShiftInfo(strtotime('2026-12-31 18:59:00'));
assertTrue($sPagiEnd['shift_type'] === 'pagi' && $sPagiEnd['shift_date'] === '2026-12-31', '18:59 maps to Shift Pagi same day');

$sMalamStart = PresensiPoskoService::determineShiftInfo(strtotime('2026-12-31 19:00:00'));
assertTrue($sMalamStart['shift_type'] === 'malam' && $sMalamStart['shift_date'] === '2026-12-31', '19:00 maps to Shift Malam same day');

$sMalamOvernight = PresensiPoskoService::determineShiftInfo(strtotime('2027-01-01 02:30:00'));
assertTrue($sMalamOvernight['shift_type'] === 'malam' && $sMalamOvernight['shift_date'] === '2026-12-31', '02:30 overnight maps to Shift Malam previous day');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
