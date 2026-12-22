<?php
declare(strict_types=1);
/* 039 domain logic: slugs, themes, visibility, vCard 3.0, pure-PHP QR encoder
   (byte mode, ECC level M, versions 1-10) + SVG/PNG renderers, leads, analytics. */

const THEMES = ['indigo'=>'#4f46e5','teal'=>'#0f766e','rose'=>'#be123c','amber'=>'#b45309','slate'=>'#334155','violet'=>'#7c3aed','green'=>'#15803d','navy'=>'#1e3a8a'];
const SOCIALS = ['linkedin'=>'linkedin.com','instagram'=>'instagram.com','x'=>'x.com','youtube'=>'youtube.com','facebook'=>'facebook.com'];
const VIS_KEYS = ['title','company','phone','whatsapp','email','website','address','bio','socials','services'];
const RESERVED_SLUGS = ['admin','login','register','logout','dashboard','cards','card','api','install','pricing','features','faq','privacy','terms','profile','leads','analytics','home','www','support','help','assets','public','qr','vcf','share','new','edit','delete'];

function slugify(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim(mb_substr($s, 0, 60), '-');
}
function slug_error(string $slug): ?string {
    if (!preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/', $slug)) return 'Slug must be 3-60 chars: lowercase letters, digits, hyphens (not at ends).';
    if (in_array($slug, RESERVED_SLUGS, true)) return 'That slug is reserved.';
    return null;
}
function card_color(array $card): string {
    $c = (string) ($card['color'] ?? '');
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $c)) return strtolower($c);
    return THEMES[$card['theme'] ?? 'indigo'] ?? THEMES['indigo'];
}
function visibility(array $card): array {
    $v = json_decode((string) ($card['visibility'] ?? '{}'), true);
    $out = [];
    foreach (VIS_KEYS as $k) $out[$k] = !isset($v[$k]) || (bool) $v[$k];
    return $out;
}
function visible(array $card, string $k): bool { $v = visibility($card); return $v[$k] ?? true; }
function socials_of(array $card): array {
    $s = json_decode((string) ($card['socials'] ?? '{}'), true);
    return is_array($s) ? array_intersect_key($s, SOCIALS) : [];
}
function validate_socials(array $in): array {
    $clean = []; $errors = [];
    foreach (SOCIALS as $k => $domain) {
        $u = trim((string) ($in[$k] ?? ''));
        if ($u === '') continue;
        $host = strtolower((string) parse_url($u, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
        $okHost = $host === $domain || str_ends_with($host, '.' . $domain) || ($k === 'x' && ($host === 'twitter.com' || str_ends_with($host, '.twitter.com')));
        if (!in_array($scheme, ['http', 'https'], true) || !$okHost) { $errors[] = ucfirst($k) . " URL must be an https://$domain link."; continue; }
        $clean[$k] = $u;
    }
    return [$clean, $errors];
}
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $s = '';
    foreach (array_slice($parts, 0, 2) as $p) $s .= mb_strtoupper(mb_substr($p, 0, 1));
    return $s !== '' ? $s : '?';
}
function get_owned_card(PDO $pdo, int $id, int $uid): ?array {
    return q1($pdo, 'SELECT * FROM cards WHERE id=? AND user_id=?', [$id, $uid]);
}
function get_card_by_slug(PDO $pdo, string $slug): ?array {
    return q1($pdo, 'SELECT * FROM cards WHERE slug=?', [$slug]);
}

/* ---------------- vCard 3.0 ---------------- */
function vc_escape(string $s): string {
    $s = str_replace('\\', '\\\\', $s);
    $s = str_replace(["\r\n", "\r", "\n"], '\\n', $s);
    return str_replace([',', ';'], ['\\,', '\\;'], $s);
}
function vc_fold(string $line): string {
    if (strlen($line) <= 75) return $line;
    $out = ''; $cur = ''; $limit = 75;
    foreach (mb_str_split($line) as $ch) {
        if (strlen($cur) + strlen($ch) > $limit) { $out .= $cur . "\r\n "; $cur = ''; $limit = 74; }
        $cur .= $ch;
    }
    return $out . $cur;
}
function vcard_build(array $card, string $photoUrl = '', string $cardUrl = ''): string {
    $lines = ['BEGIN:VCARD', 'VERSION:3.0'];
    $parts = preg_split('/\s+/', trim((string) $card['name'])) ?: [];
    $family = count($parts) > 1 ? array_pop($parts) : '';
    $given = implode(' ', $parts);
    $lines[] = 'N:' . vc_escape($family) . ';' . vc_escape($given) . ';;;';
    $lines[] = 'FN:' . vc_escape((string) $card['name']);
    if (visible($card, 'title') && $card['title'] !== '') $lines[] = 'TITLE:' . vc_escape((string) $card['title']);
    if (visible($card, 'company') && $card['company'] !== '') $lines[] = 'ORG:' . vc_escape((string) $card['company']);
    if (visible($card, 'phone') && $card['phone'] !== '') $lines[] = 'TEL;TYPE=CELL,VOICE:' . vc_escape((string) $card['phone']);
    if (visible($card, 'whatsapp') && $card['whatsapp'] !== '') $lines[] = 'TEL;TYPE=MSG:' . vc_escape((string) $card['whatsapp']);
    if (visible($card, 'email') && $card['email'] !== '') $lines[] = 'EMAIL;TYPE=INTERNET:' . vc_escape((string) $card['email']);
    if (visible($card, 'website') && $card['website'] !== '') $lines[] = 'URL:' . vc_escape((string) $card['website']);
    if (visible($card, 'socials')) foreach (socials_of($card) as $k => $u) $lines[] = 'URL;TYPE=' . strtoupper($k) . ':' . vc_escape((string) $u);
    if (visible($card, 'address') && $card['address'] !== '') $lines[] = 'ADR;TYPE=WORK:;;' . vc_escape((string) $card['address']) . ';;;;';
    if (visible($card, 'services') && trim((string) $card['services']) !== '') {
        $tags = array_filter(array_map('trim', explode(',', (string) $card['services'])));
        if ($tags) $lines[] = 'CATEGORIES:' . implode(',', array_map('vc_escape', $tags));
    }
    if (visible($card, 'bio') && $card['bio'] !== '') $lines[] = 'NOTE:' . vc_escape((string) $card['bio']);
    if ($photoUrl !== '') $lines[] = 'PHOTO;VALUE=URI:' . vc_escape($photoUrl);
    if ($cardUrl !== '') $lines[] = 'X-CARD-URL:' . vc_escape($cardUrl);
    $lines[] = 'REV:' . gmdate('Ymd\THis\Z');
    $lines[] = 'END:VCARD';
    return implode("\r\n", array_map('vc_fold', $lines)) . "\r\n";
}

/* ---------------- QR encoder (byte mode, ECC M, v1-10) ---------------- */
/* [totalCodewords, ecPerBlock, [[blocks, dataCwPerBlock], ...]] */
const QR_TABLE = [
    1 => [26, 10, [[1, 16]]], 2 => [44, 16, [[1, 28]]], 3 => [70, 26, [[1, 44]]],
    4 => [100, 18, [[2, 32]]], 5 => [134, 24, [[2, 43]]], 6 => [172, 16, [[4, 27]]],
    7 => [196, 18, [[4, 31]]], 8 => [242, 22, [[2, 38], [2, 39]]],
    9 => [292, 22, [[3, 36], [2, 37]]], 10 => [346, 26, [[4, 43], [1, 44]]],
];
const QR_ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];
const QR_REMAINDER = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0];

function gf_tables(): array {
    static $t = null;
    if ($t) return $t;
    $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0); $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) $x ^= 0x11d; }
    for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
    return $t = [$exp, $log];
}
function gf_mul(int $a, int $b): int {
    if ($a === 0 || $b === 0) return 0;
    [$exp, $log] = gf_tables();
    return $exp[$log[$a] + $log[$b]];
}
function rs_generator(int $deg): array {
    $poly = [1];
    [$exp] = gf_tables();
    for ($i = 0; $i < $deg; $i++) {
        $next = array_fill(0, count($poly) + 1, 0);
        for ($j = 0; $j < count($poly); $j++) {
            $next[$j] ^= gf_mul($poly[$j], $exp[$i]);
            $next[$j + 1] ^= $poly[$j];
        }
        $poly = $next;
    }
    return $poly; // coefficients low-to-high, leading coeff last = 1
}
function rs_encode(array $data, int $ecLen): array {
    $gen = rs_generator($ecLen);
    $res = array_fill(0, $ecLen, 0);
    foreach ($data as $b) {
        $factor = $b ^ $res[$ecLen - 1];
        for ($i = $ecLen - 1; $i > 0; $i--) $res[$i] = $res[$i - 1] ^ gf_mul($gen[$i], $factor);
        $res[0] = gf_mul($gen[0], $factor);
    }
    $out = [];
    for ($i = $ecLen - 1; $i >= 0; $i--) $out[] = $res[$i];
    return $out;
}
function qr_format_bits(int $mask): int {
    $data = $mask; // ECC M indicator bits = 00, so data = 00<<3 | mask
    $rem = $data;
    for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
    return (($data << 10) | $rem) ^ 0x5412;
}
function qr_version_bits(int $version): int {
    $rem = $version;
    for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1f25);
    return ($version << 12) | $rem;
}
function qr_encode(string $payload): array {
    $len = strlen($payload);
    $version = 0; $dataCwTotal = 0;
    foreach (QR_TABLE as $v => [$total, $ec, $groups]) {
        $dcw = 0; foreach ($groups as [$n, $d]) $dcw += $n * $d;
        $header = 4 + ($v < 10 ? 8 : 16);
        if ($header + $len * 8 <= $dcw * 8) { $version = $v; $dataCwTotal = $dcw; break; }
    }
    if ($version === 0) throw new InvalidArgumentException('Payload too long for QR version 10-M (max ~213 bytes).');
    [, $ecLen, $groups] = QR_TABLE[$version];
    // bitstream
    $bits = '';
    $push = function (int $val, int $n) use (&$bits) { for ($i = $n - 1; $i >= 0; $i--) $bits .= (($val >> $i) & 1) ? '1' : '0'; };
    $push(0b0100, 4);
    $push($len, $version < 10 ? 8 : 16);
    for ($i = 0; $i < $len; $i++) $push(ord($payload[$i]), 8);
    $cap = $dataCwTotal * 8;
    $bits .= str_repeat('0', min(4, $cap - strlen($bits)));
    while (strlen($bits) % 8 !== 0) $bits .= '0';
    $pads = [0xEC, 0x11]; $pi = 0;
    while (strlen($bits) < $cap) { $push($pads[$pi++ % 2], 8); }
    $dataCw = [];
    for ($i = 0; $i < $cap; $i += 8) $dataCw[] = bindec(substr($bits, $i, 8));
    // blocks + interleave
    $blocks = []; $off = 0;
    foreach ($groups as [$n, $d]) for ($k = 0; $k < $n; $k++) {
        $chunk = array_slice($dataCw, $off, $d); $off += $d;
        $blocks[] = ['data' => $chunk, 'ec' => rs_encode($chunk, $ecLen)];
    }
    $codewords = [];
    $maxD = max(array_map(fn($b) => count($b['data']), $blocks));
    for ($i = 0; $i < $maxD; $i++) foreach ($blocks as $b) if ($i < count($b['data'])) $codewords[] = $b['data'][$i];
    for ($i = 0; $i < $ecLen; $i++) foreach ($blocks as $b) $codewords[] = $b['ec'][$i];

    $size = 17 + 4 * $version;
    $mod = array_fill(0, $size, array_fill(0, $size, false));
    $func = array_fill(0, $size, array_fill(0, $size, false));
    $set = function (int $x, int $y, bool $v) use (&$mod, &$func, $size) {
        if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) { $mod[$y][$x] = $v; $func[$y][$x] = true; }
    };
    for ($i = 0; $i < $size; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy])
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $dist = max(abs($dx), abs($dy));
            $set($cx + $dx, $cy + $dy, $dist !== 2 && $dist !== 4);
        }
    $align = QR_ALIGN[$version];
    foreach ($align as $cy) foreach ($align as $cx) {
        if (($cx === $align[0] && $cy === $align[0]) || ($cx === $align[0] && $cy === end($align)) || ($cx === end($align) && $cy === $align[0])) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++)
            $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    // reserve format areas (values drawn per-mask later)
    $drawFormat = function (array &$m, int $mask) use ($size) {
        $bitsF = qr_format_bits($mask);
        $bit = fn(int $i) => (($bitsF >> $i) & 1) === 1;
        $put = function (int $x, int $y, bool $v) use (&$m) { $m[$y][$x] = $v; };
        for ($i = 0; $i <= 5; $i++) $put(8, $i, $bit($i));
        $put(8, 7, $bit(6)); $put(8, 8, $bit(7)); $put(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $put(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $put($size - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $put(8, $size - 15 + $i, $bit($i));
        $put(8, $size - 8, true); // dark module
    };
    // mark format cells as function
    $dummy = $mod; $drawFormat($dummy, 0);
    for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++)
        if (($x === 8 && ($y <= 8 || $y >= $size - 8)) || ($y === 8 && ($x <= 8 || $x >= $size - 8))) $func[$y][$x] = true;
    if ($version >= 7) {
        $vb = qr_version_bits($version);
        for ($i = 0; $i < 18; $i++) {
            $bit = (($vb >> $i) & 1) === 1;
            $set($size - 11 + $i % 3, intdiv($i, 3), $bit);
            $set(intdiv($i, 3), $size - 11 + $i % 3, $bit);
        }
    }
    // place data bits
    $totalBits = count($codewords) * 8 + QR_REMAINDER[$version];
    $idx = 0;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; $vert++) for ($j = 0; $j < 2; $j++) {
            $x = $right - $j;
            $upward = (($right + 1) & 2) === 0;
            $y = $upward ? $size - 1 - $vert : $vert;
            if (!$func[$y][$x]) {
                $mod[$y][$x] = $idx < count($codewords) * 8 && ((($codewords[intdiv($idx, 8)] >> (7 - $idx % 8)) & 1) === 1);
                $idx++;
            }
        }
    }
    // choose mask by penalty
    $best = null; $bestScore = PHP_INT_MAX; $bestMask = 0;
    for ($mask = 0; $mask < 8; $mask++) {
        $m = $mod;
        for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
            if ($func[$y][$x]) continue;
            $inv = match ($mask) {
                0 => ($y + $x) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0,
                3 => ($y + $x) % 3 === 0, 4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                5 => (($y * $x) % 2 + ($y * $x) % 3) === 0,
                6 => ((($y * $x) % 2 + ($y * $x) % 3) % 2) === 0,
                default => ((($y + $x) % 2 + ($y * $x) % 3) % 2) === 0,
            };
            if ($inv) $m[$y][$x] = !$m[$y][$x];
        }
        $drawFormat($m, $mask);
        $score = qr_penalty($m);
        if ($score < $bestScore) { $bestScore = $score; $best = $m; $bestMask = $mask; }
    }
    return ['matrix' => $best, 'version' => $version, 'mask' => $bestMask, 'size' => $size,
            'codewords' => $codewords, 'blocks' => $blocks, 'function_map' => $func, 'data_codewords' => $dataCw];
}
function qr_penalty(array $m): int {
    $size = count($m); $score = 0;
    $lines = [];
    for ($y = 0; $y < $size; $y++) { $lines[] = $m[$y]; $col = []; for ($x = 0; $x < $size; $x++) $col[] = $m[$x][$y]; $lines[] = $col; }
    foreach ($lines as $line) {
        $run = 1;
        for ($i = 1; $i <= $size; $i++) {
            if ($i < $size && $line[$i] === $line[$i - 1]) $run++;
            else { if ($run >= 5) $score += 3 + ($run - 5); $run = 1; }
        }
        $s = implode('', array_map(fn($b) => $b ? '1' : '0', $line));
        $score += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
    }
    for ($y = 0; $y < $size - 1; $y++) for ($x = 0; $x < $size - 1; $x++)
        if ($m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) $score += 3;
    $dark = 0; foreach ($m as $row) foreach ($row as $c) if ($c) $dark++;
    $total = $size * $size;
    $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
    if ($k > 0) $score += $k * 10;
    return $score;
}
function qr_svg(string $payload, int $px = 240): string {
    $qr = qr_encode($payload); $size = $qr['size']; $border = 4; $dim = $size + $border * 2;
    $path = '';
    for ($y = 0; $y < $size; $y++) {
        $x = 0;
        while ($x < $size) {
            if (!$qr['matrix'][$y][$x]) { $x++; continue; }
            $x0 = $x; while ($x < $size && $qr['matrix'][$y][$x]) $x++;
            $path .= 'M' . ($x0 + $border) . ' ' . ($y + $border) . 'h' . ($x - $x0) . 'v1h-' . ($x - $x0) . 'z';
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" viewBox="0 0 ' . $dim . ' ' . $dim . '" role="img" aria-label="QR code"><rect width="' . $dim . '" height="' . $dim . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
}
function qr_png(string $payload, int $scale = 10): string {
    $qr = qr_encode($payload); $size = $qr['size']; $border = 4;
    $dim = ($size + $border * 2) * $scale;
    $raw = '';
    for ($py = 0; $py < $dim; $py++) {
        $raw .= "\x00";
        $my = intdiv($py, $scale) - $border;
        for ($px = 0; $px < $dim; $px++) {
            $mx = intdiv($px, $scale) - $border;
            $dark = $mx >= 0 && $my >= 0 && $mx < $size && $my < $size && $qr['matrix'][$my][$mx];
            $raw .= $dark ? "\x00" : "\xff";
        }
    }
    $chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $dim, $dim, 8, 0, 0, 0, 0))
        . $chunk('IDAT', gzcompress($raw, 9))
        . $chunk('IEND', '');
}

/* ---------------- leads + analytics ---------------- */
function lead_validate(array $in): array {
    $name = trim((string) ($in['name'] ?? ''));
    $phone = trim((string) ($in['phone'] ?? ''));
    $email = trim((string) ($in['email'] ?? ''));
    $message = trim((string) ($in['message'] ?? ''));
    $errors = [];
    if ($name === '' || mb_strlen($name) > 120) $errors[] = 'Your name is required (max 120 chars).';
    if ($phone === '' && $email === '') $errors[] = 'Give a phone number or an email so they can reach you.';
    if ($email !== '' && !valid_email($email)) $errors[] = 'Email looks invalid.';
    if ($phone !== '' && !preg_match('/^[+0-9][0-9 ()-]{5,30}$/', $phone)) $errors[] = 'Phone looks invalid.';
    if (mb_strlen($message) > 1000) $errors[] = 'Message too long (max 1000 chars).';
    return [['name' => $name, 'phone' => $phone, 'email' => $email, 'message' => $message], $errors];
}
const EVENT_KINDS = ['view', 'call', 'whatsapp', 'email', 'vcf', 'website'];
function record_event(PDO $pdo, int $cardId, string $kind): void {
    if (!in_array($kind, EVENT_KINDS, true)) return;
    $pdo->prepare('INSERT INTO card_events(card_id,kind,ip_hash,day,created_at) VALUES(?,?,?,?,?)')
        ->execute([$cardId, $kind, ip_hash(), gmdate('Y-m-d'), now()]);
}
function analytics_summary(PDO $pdo, int $uid, int $days = 14): array {
    $since = gmdate('Y-m-d', time() - ($days - 1) * 86400);
    $rows = q($pdo, 'SELECT e.day, e.kind, COUNT(*) c, COUNT(DISTINCT e.ip_hash) u FROM card_events e JOIN cards c ON c.id=e.card_id WHERE c.user_id=? AND e.day>=? GROUP BY e.day,e.kind ORDER BY e.day', [$uid, $since]);
    $perDay = []; $totals = array_fill_keys(EVENT_KINDS, 0); $uniques = 0;
    for ($i = $days - 1; $i >= 0; $i--) $perDay[gmdate('Y-m-d', time() - $i * 86400)] = 0;
    foreach ($rows as $r) {
        $totals[$r['kind']] = ($totals[$r['kind']] ?? 0) + (int) $r['c'];
        if ($r['kind'] === 'view') { $perDay[$r['day']] = (int) $r['c']; $uniques += (int) $r['u']; }
    }
    return ['per_day_views' => $perDay, 'totals' => $totals, 'unique_viewers_est' => $uniques];
}
function photo_store(array $file): array {
    /* returns [filename, error] ; validates size + real image type; stored private */
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return ['', null];
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK) return ['', 'Photo upload failed.'];
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) return ['', 'Photo must be 2 MB or smaller.'];
    $info = @getimagesize($file['tmp_name'] ?? '');
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) return ['', 'Photo must be a JPG, PNG, GIF or WebP image.'];
    $dir = APP_ROOT . '/storage/private/photos';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(16)) . '.' . $map[$info[2]];
    $dest = $dir . '/' . $name;
    $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : rename($file['tmp_name'], $dest);
    return $ok ? [$name, null] : ['', 'Could not save photo.'];
}
