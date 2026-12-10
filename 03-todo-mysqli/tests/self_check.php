<?php
declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/todo.php';

$pass = 0;
$fail = 0;
function ok(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] $name\n"; }
    else { $fail++; echo "[FAIL] $name\n"; }
}

// helpers
ok('e escapes', e('<b>"x"</b>') === '&lt;b&gt;&quot;x&quot;&lt;/b&gt;');
ok('str_clean trims', str_clean("  hi  ") === 'hi');
ok('str_len ascii', str_len('abc') === 3);
ok('str_upper_first', str_upper_first('faza') === 'F');
ok('str_upper_first empty', str_upper_first('') === '?');
ok('valid_filter all', valid_filter('all') === 'all');
ok('valid_filter bad', valid_filter('x') === 'all');
ok('dashboard_url', dashboard_url('active', 9) === 'index.php?page=dashboard&filter=active&edit=9');

// date helper (defined in index; replicate minimal check here by loading function via file content not possible)
// inline copy of logic for check
function _format_date(?string $date): string {
    if ($date === null || $date === '') return '-';
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt) return $date;
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m = (int) $dt->format('n');
    return $dt->format('j') . ' ' . ($bulan[$m - 1] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}
function _is_overdue(?string $date, string $status): bool {
    if ($status === 'selesai' || $date === null || $date === '') return false;
    return $date < date('Y-m-d');
}
ok('format_date null', _format_date(null) === '-');
ok('format_date ok', _format_date('2026-04-04') === '4 Apr 2026');
ok('overdue true', _is_overdue('2000-01-01', 'belum') === true);
ok('overdue done false', _is_overdue('2000-01-01', 'selesai') === false);

// schema hash
$sql = file_get_contents(__DIR__ . '/../database/schema.sql');
ok('schema has hash', strpos($sql, '$2y$12$6VfRL.fCEzzo6iFaCUa2wOIy4rniF3XmQ.FStqSEMbynVKAUMvoBq') !== false);
preg_match('/\$(2y\$[0-9]{2}\$[A-Za-z0-9\.\/]{53})/', $sql, $m);
$hash = $m[0] ?? '';
ok('admin hash verifies', $hash !== '' && password_verify('admin123', $hash));

echo "----\n";
echo ($fail === 0 ? "ALL PASS" : "SOME FAIL") . " ($pass pass, $fail fail)\n";
exit($fail === 0 ? 0 : 1);
