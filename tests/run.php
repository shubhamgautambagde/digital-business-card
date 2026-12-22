<?php
declare(strict_types=1);
/* Unit tests: php tests/run.php — temp SQLite, no network. Non-zero exit on failure. */
$tmp = sys_get_temp_dir() . '/card039-test-' . getmypid() . '.sqlite';
@unlink($tmp);
putenv('APP_SQLITE_PATH=' . $tmp);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/lib.php';

$pass = 0; $fail = 0;
function ok(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "ok - $label\n"; }
    else { $fail++; echo "FAIL - $label\n"; }
}
function eq($a, $b, string $label): void { ok($a === $b, $label . ($a === $b ? '' : ' (got ' . var_export($a, true) . ', want ' . var_export($b, true) . ')')); }

/* slugs */
eq(slug_error('demo-user'), null, 'valid slug accepted');
ok(slug_error('ab') !== null, 'too-short slug rejected');
ok(slug_error('-bad-') !== null, 'hyphen-edge slug rejected');
ok(slug_error('Admin') !== null, 'uppercase slug rejected (slugify first)');
ok(slug_error('admin') !== null, 'reserved slug rejected');
ok(slug_error('login') !== null, 'reserved login slug rejected');
eq(slugify('  Demo User!! 2026 '), 'demo-user-2026', 'slugify normalizes');

/* socials */
[$soc, $err] = validate_socials(['linkedin' => 'https://www.linkedin.com/in/demo', 'instagram' => 'https://evil.example/instagram.com', 'x' => 'javascript:alert(1)']);
eq($soc, ['linkedin' => 'https://www.linkedin.com/in/demo'], 'only valid social kept');
eq(count($err), 2, 'bad-host and javascript: socials rejected');

/* visibility + vCard */
$card = ['name' => 'Demo, User; Jr.', 'title' => 'Lead, Sales', 'company' => 'Acme; Inc', 'phone' => '+91 90000 00000',
    'whatsapp' => '+91 90000 00001', 'email' => 'demo@example.com', 'website' => 'https://example.com',
    'address' => "1 Main St, Town\nPIN 000000", 'bio' => "Line1\nLine2, with; punctuation \\ backslash",
    'socials' => json_encode(['linkedin' => 'https://www.linkedin.com/in/demo']),
    'services' => 'Design, Branding', 'theme' => 'indigo', 'color' => '',
    'visibility' => json_encode(['phone' => false, 'email' => false, 'address' => false])];
ok(visible($card, 'title'), 'visibility defaults to shown');
ok(!visible($card, 'phone'), 'hidden phone not visible');
$vcf = vcard_build($card, '', 'https://example.com/?r=card&slug=demo');
ok(str_contains($vcf, "BEGIN:VCARD\r\nVERSION:3.0\r\n"), 'vCard header with CRLF');
ok(!preg_match('/(?<!\r)\n/', $vcf), 'vCard has no bare LF');
ok(str_contains($vcf, 'FN:Demo\\, User\\; Jr.'), 'vCard FN escapes comma/semicolon');
ok(str_contains($vcf, 'ORG:Acme\\; Inc'), 'vCard ORG escapes semicolon');
ok(str_contains($vcf, 'NOTE:Line1\\nLine2\\, with\\; punctuation \\\\ backslash'), 'vCard NOTE escapes newline/comma/semicolon/backslash');
ok(!str_contains($vcf, '90000 00000'), 'hidden phone absent from vCard');
ok(!str_contains($vcf, 'demo@example.com'), 'hidden email absent from vCard');
ok(!str_contains($vcf, 'Main St'), 'hidden address absent from vCard');
ok(str_contains($vcf, 'TEL;TYPE=MSG:+91 90000 00001'), 'visible WhatsApp in vCard');
ok(str_contains($vcf, 'CATEGORIES:Design,Branding'), 'vCard categories');
ok(str_contains($vcf, 'URL;TYPE=LINKEDIN:https://www.linkedin.com/in/demo'), 'vCard social URL');
ok(str_ends_with($vcf, "END:VCARD\r\n"), 'vCard ends correctly');
$long = $card; $long['bio'] = str_repeat('Long bio text with ünicode. ', 12); $long['visibility'] = '{}';
$folded = vcard_build($long);
$maxLen = 0; foreach (explode("\r\n", $folded) as $line) $maxLen = max($maxLen, strlen($line));
ok($maxLen <= 75, "vCard lines folded to <=75 bytes (max $maxLen)");
ok(str_contains(str_replace("\r\n ", '', $folded), 'ünicode'), 'folding preserves UTF-8 content');

/* QR structural */
eq(qr_format_bits(0), 0b101010000010010, 'format bits M/mask0 match spec table');
eq(qr_version_bits(7), 0x7C94, 'version info bits v7 match spec');
$url = 'https://example.com/?r=card&slug=demo-user';
$qr = qr_encode($url);
$m = $qr['matrix']; $size = $qr['size'];
eq($size, 17 + 4 * $qr['version'], 'QR size matches version');
ok($m[0][0] && $m[0][6] && $m[6][0] && $m[6][6] && !$m[1][1] && $m[3][3], 'top-left finder pattern');
ok($m[0][$size - 1] && $m[6][$size - 7] && $m[$size - 1][0] && $m[$size - 7][6], 'other finder patterns');
ok($m[6][8] && !$m[6][9] && $m[8][6], 'timing pattern alternates');
ok($m[$size - 8][8] === true, 'dark module set');
// format bits read back from matrix
$bitsRead = 0;
$pos = [[8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],[7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]];
foreach ($pos as $i => [$x, $y]) if ($m[$y][$x]) $bitsRead |= 1 << $i;
eq($bitsRead, qr_format_bits($qr['mask']), 'format bits in matrix match chosen mask');
// RS syndrome zero per block
[$exp] = gf_tables(); $synOk = true;
foreach ($qr['blocks'] as $b) {
    $all = array_merge($b['data'], $b['ec']);
    for ($i = 0; $i < count($b['ec']); $i++) {
        $s = 0; foreach ($all as $cw) $s = gf_mul($s, $exp[$i]) ^ $cw;
        if ($s !== 0) $synOk = false;
    }
}
ok($synOk, 'Reed-Solomon syndrome zero for every block');
// data codewords decode back to payload
$bitstr = '';
foreach ($qr['data_codewords'] as $cw) $bitstr .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
eq(substr($bitstr, 0, 4), '0100', 'byte mode indicator');
$lenBits = $qr['version'] < 10 ? 8 : 16;
eq(bindec(substr($bitstr, 4, $lenBits)), strlen($url), 'payload length field');
$decoded = '';
for ($i = 0; $i < strlen($url); $i++) $decoded .= chr(bindec(substr($bitstr, 4 + $lenBits + $i * 8, 8)));
eq($decoded, $url, 'payload round-trips through data codewords');
// matrix extraction (zigzag + unmask) equals interleaved codewords
$extracted = []; $func = $qr['function_map']; $mask = $qr['mask'];
for ($right = $size - 1; $right >= 1; $right -= 2) {
    if ($right === 6) $right = 5;
    for ($vert = 0; $vert < $size; $vert++) for ($j = 0; $j < 2; $j++) {
        $x = $right - $j; $y = ((($right + 1) & 2) === 0) ? $size - 1 - $vert : $vert;
        if ($func[$y][$x]) continue;
        $bit = $m[$y][$x];
        $inv = match ($mask) {
            0 => ($y + $x) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0,
            3 => ($y + $x) % 3 === 0, 4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => (($y * $x) % 2 + ($y * $x) % 3) === 0,
            6 => ((($y * $x) % 2 + ($y * $x) % 3) % 2) === 0,
            default => ((($y + $x) % 2 + ($y * $x) % 3) % 2) === 0,
        };
        $extracted[] = ($bit xor $inv) ? 1 : 0;
    }
}
$expBits = [];
foreach ($qr['codewords'] as $cw) for ($i = 7; $i >= 0; $i--) $expBits[] = ($cw >> $i) & 1;
eq(array_slice($extracted, 0, count($expBits)), $expBits, 'matrix zigzag extraction equals codewords');
eq(array_slice($extracted, count($expBits)), array_fill(0, QR_REMAINDER[$qr['version']], 0), 'remainder bits are zero');
eq(qr_encode('HELLO')['version'], 1, 'short payload uses version 1');
ok(qr_encode(str_repeat('a', 200))['version'] >= 9, 'long payload auto-selects larger version');
try { qr_encode(str_repeat('a', 300)); ok(false, 'oversize payload throws'); }
catch (InvalidArgumentException) { ok(true, 'oversize payload throws'); }
$png = qr_png($url, 4);
ok(str_starts_with($png, "\x89PNG\r\n\x1a\n"), 'PNG signature');
$ihdr = unpack('Nw/Nh', substr($png, 16, 8));
eq($ihdr['w'], ($size + 8) * 4, 'PNG width includes quiet zone');
ok(str_contains(qr_svg($url), '<svg') && str_contains(qr_svg($url), '<path'), 'SVG renders');

/* leads */
[$lead, $lerr] = lead_validate(['name' => 'Visitor', 'phone' => '+91 90000 00000', 'email' => '', 'message' => 'Hi']);
eq($lerr, [], 'valid lead accepted');
[, $lerr2] = lead_validate(['name' => '', 'phone' => '', 'email' => 'nope', 'message' => '']);
eq(count($lerr2), 2, 'invalid lead rejected (name + bad email)');
[, $lerr3] = lead_validate(['name' => 'V', 'phone' => '', 'email' => '', 'message' => '']);
ok(count($lerr3) === 1, 'lead without any contact method rejected');

/* DB: ownership + analytics */
$pdo = db();
$pdo->prepare('INSERT INTO users(name,email,pass_hash,role,created_at) VALUES(?,?,?,?,?)')
    ->execute(['Owner', 'owner@example.com', password_hash('password123', PASSWORD_DEFAULT), 'admin', now()]);
$uid = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users(name,email,pass_hash,role,created_at) VALUES(?,?,?,?,?)')
    ->execute(['Other', 'other@example.com', password_hash('password123', PASSWORD_DEFAULT), 'user', now()]);
$uid2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO cards(user_id,slug,name,socials,visibility,is_published,created_at,updated_at) VALUES(?,?,'Owner','{}','{}',1,?,?)")
    ->execute([$uid, 'owner-card', now(), now()]);
$cid = (int) $pdo->lastInsertId();
ok(get_owned_card($pdo, $cid, $uid) !== null, 'owner can fetch own card');
eq(get_owned_card($pdo, $cid, $uid2), null, 'other user cannot fetch card (ownership)');
record_event($pdo, $cid, 'view'); record_event($pdo, $cid, 'view'); record_event($pdo, $cid, 'call');
record_event($pdo, $cid, 'bogus-kind');
$sum = analytics_summary($pdo, $uid);
eq($sum['totals']['view'], 2, 'analytics counts views');
eq($sum['totals']['call'], 1, 'analytics counts clicks');
eq($sum['unique_viewers_est'], 1, 'same IP counts once in daily uniques');
eq($sum['per_day_views'][gmdate('Y-m-d')], 2, 'per-day views bucketed today');
eq(analytics_summary($pdo, $uid2)['totals']['view'], 0, 'analytics isolated per user');

/* photo validation */
$bad = tempnam(sys_get_temp_dir(), 'ph'); file_put_contents($bad, 'not an image');
[, $perr] = photo_store(['error' => UPLOAD_ERR_OK, 'size' => 12, 'tmp_name' => $bad]);
ok($perr !== null, 'non-image photo rejected');
$good = tempnam(sys_get_temp_dir(), 'ph'); file_put_contents($good, qr_png('x', 2));
[$fn, $perr2] = photo_store(['error' => UPLOAD_ERR_OK, 'size' => filesize($good), 'tmp_name' => $good]);
ok($perr2 === null && str_ends_with($fn, '.png'), 'real PNG photo accepted with random name');
@unlink(APP_ROOT . '/storage/private/photos/' . $fn);
@rmdir(APP_ROOT . '/storage/private/photos');
[, $perr3] = photo_store(['error' => UPLOAD_ERR_OK, 'size' => 3 * 1024 * 1024, 'tmp_name' => $bad]);
ok($perr3 !== null && str_contains($perr3, '2 MB'), 'oversize photo rejected');

@unlink($tmp);
echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
