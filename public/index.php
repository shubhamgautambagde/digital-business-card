<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/lib.php';
$r = (string) ($_GET['r'] ?? 'home');
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function marketing_page(string $r): void {
    $name = app_name();
    if ($r === 'home') {
        page_head('Digital business cards', ['desc' => $GLOBALS['DEF']['tagline']]);
        echo '<section class="hero"><h1>' . e($GLOBALS['DEF']['tagline']) . '</h1>'
            . '<p>Create a card, choose exactly which fields are public, share it with a QR code or link, '
            . 'and let visitors save you to their contacts with one tap (vCard). Exchange-contact leads land in your inbox.</p>'
            . '<p><a class="btn" href="' . url('register') . '">Create your card</a> <a class="btn ghost" href="' . url('pricing') . '">See sample pricing</a></p></section>'
            . '<section class="grid3">'
            . '<div class="card"><h3>QR + link sharing</h3><p>Real scannable QR generated on this server (no external API). The same URL works written to an NFC tag.</p></div>'
            . '<div class="card"><h3>Save Contact (.vcf)</h3><p>Standard vCard 3.0 download with only the fields you chose to show.</p></div>'
            . '<div class="card"><h3>Leads + analytics</h3><p>Exchange-contact form, views and button-click counts with daily unique estimates.</p></div></section>'
            . '<p class="muted">Apple/Google Wallet passes are <strong>not connected</strong> — the .vcf download is the save-to-contacts method.</p>';
    } elseif ($r === 'features') {
        page_head('Features');
        echo '<h1>Features</h1><div class="grid3">'
            . '<div class="card"><h3>Multiple cards</h3><p>One account, many cards (work, personal, event), each with its own slug, theme and default card.</p></div>'
            . '<div class="card"><h3>Per-field visibility</h3><p>Hide phone, email, address and more from the public page <em>and</em> the vCard.</p></div>'
            . '<div class="card"><h3>Themes</h3><p>Color presets or your own brand color, photo or initials avatar.</p></div>'
            . '<div class="card"><h3>Tap actions</h3><p>Call, WhatsApp, email and website buttons, counted in analytics.</p></div>'
            . '<div class="card"><h3>Lead inbox</h3><p>Exchange-contact submissions with read/delete and CSV export.</p></div>'
            . '<div class="card"><h3>Publish control</h3><p>Unpublish instantly revokes the public page, QR target and vCard.</p></div></div>'
            . '<p class="muted">Not connected: Apple/Google Wallet passes, payments, email delivery. NFC: write your card URL to any NFC tag — no special integration needed.</p>';
    } elseif ($r === 'pricing') {
        page_head('Pricing');
        echo '<h1>Pricing <span class="badge">SAMPLE</span></h1><p class="muted">Sample pricing for layout only — no payment gateway is connected, nothing can be purchased, and plan limits are not enforced in this build.</p>'
            . '<div class="grid3">'
            . '<div class="card"><h3>Free</h3><p class="price">₹0</p><ul><li>1 card</li><li>QR + vCard</li><li>Lead capture</li></ul></div>'
            . '<div class="card"><h3>Pro</h3><p class="price">₹199/mo*</p><ul><li>Unlimited cards</li><li>Custom color</li><li>Analytics</li></ul></div>'
            . '<div class="card"><h3>Team</h3><p class="price">₹999/mo*</p><ul><li>Team templates</li><li>Aggregate analytics</li><li>Admin moderation</li></ul></div></div>'
            . '<p class="muted">*Sample figures set by the owner before launch.</p>';
    } elseif ($r === 'faq') {
        page_head('FAQ');
        echo '<h1>FAQ</h1>'
            . '<div class="card"><h3>How do people save my contact?</h3><p>They tap “Save Contact” on your card page and get a standard .vcf file their phone imports. Wallet passes are not connected.</p></div>'
            . '<div class="card"><h3>Can I hide my phone number?</h3><p>Yes — per-field visibility toggles hide fields from both the public page and the vCard.</p></div>'
            . '<div class="card"><h3>Does it work with NFC cards?</h3><p>Yes. Write your card URL to an NFC tag with any NFC writer app; taps open the same page as the QR.</p></div>'
            . '<div class="card"><h3>What happens when I unpublish?</h3><p>The public page, vCard and lead form immediately return 404. Your data stays in your account.</p></div>';
    } elseif ($r === 'privacy' || $r === 'terms') {
        page_head(ucfirst($r));
        echo '<h1>' . ucfirst($r) . ' <span class="badge">PLACEHOLDER — owner review required</span></h1>'
            . '<div class="card"><p>This is placeholder text. The site owner must replace it with reviewed ' . $r . ' content before launch. '
            . 'Card fields you publish are public to anyone with the link; hidden fields are not shown on the page or in the vCard. '
            . 'Analytics store a daily-salted hash of visitor IPs, not raw IPs.</p></div>';
    }
    page_foot();
}

function auth_routes(string $r, PDO $pdo, string $method): bool {
    if ($r === 'register') {
        if ($method === 'POST') {
            csrf_check();
            $name = trim((string) ($_POST['name'] ?? '')); $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass = (string) ($_POST['password'] ?? '');
            $err = null;
            if ($name === '' || mb_strlen($name) > 120) $err = 'Name is required.';
            elseif (!valid_email($email)) $err = 'Valid email required.';
            elseif (strlen($pass) < 8) $err = 'Password must be at least 8 characters.';
            elseif (q1($pdo, 'SELECT id FROM users WHERE email=?', [$email])) $err = 'That email is already registered.';
            if ($err) { flash($err, 'err'); redirect('register'); }
            $role = (int) qv($pdo, 'SELECT COUNT(*) FROM users') === 0 ? 'admin' : 'user';
            $pdo->prepare('INSERT INTO users(name,email,pass_hash,role,created_at) VALUES(?,?,?,?,?)')
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, now()]);
            $uid = (int) $pdo->lastInsertId();
            audit($pdo, $uid, 'register', $role);
            session_regenerate_id(true); $_SESSION['uid'] = $uid; $_SESSION['csrf'] = bin2hex(random_bytes(32));
            flash($role === 'admin' ? 'Welcome — you are the first user, so you are the admin.' : 'Welcome!');
            redirect('dashboard');
        }
        page_head('Register', ['noindex' => true]);
        echo '<div class="card narrow"><h1>Create account</h1><form method="post">' . csrf_field()
            . '<label>Name<input name="name" required maxlength="120" autocomplete="name"></label>'
            . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
            . '<label>Password (min 8 chars)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
            . '<button class="btn" type="submit">Register</button></form></div>';
        page_foot(); return true;
    }
    if ($r === 'login') {
        if ($method === 'POST') {
            csrf_check();
            $email = strtolower(trim((string) ($_POST['email'] ?? ''))); $pass = (string) ($_POST['password'] ?? '');
            if (login_rate_limited($pdo, $email)) { flash('Too many failed attempts. Try again in 15 minutes.', 'err'); redirect('login'); }
            $u = q1($pdo, 'SELECT * FROM users WHERE email=?', [$email]);
            $ok = $u && $u['is_active'] && password_verify($pass, $u['pass_hash']);
            $pdo->prepare('INSERT INTO login_attempts(email,ip_hash,success,created_at) VALUES(?,?,?,?)')->execute([$email, ip_hash(), $ok ? 1 : 0, now()]);
            if (!$ok) { flash('Invalid email or password.', 'err'); redirect('login'); }
            session_regenerate_id(true); $_SESSION['uid'] = (int) $u['id']; $_SESSION['csrf'] = bin2hex(random_bytes(32));
            audit($pdo, (int) $u['id'], 'login');
            redirect('dashboard');
        }
        page_head('Login', ['noindex' => true]);
        echo '<div class="card narrow"><h1>Login</h1><form method="post">' . csrf_field()
            . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
            . '<label>Password<input name="password" type="password" required autocomplete="current-password"></label>'
            . '<button class="btn" type="submit">Login</button></form>'
            . '<p><a href="' . url('forgot') . '">Forgot password?</a></p></div>';
        page_foot(); return true;
    }
    if ($r === 'logout' && $method === 'POST') {
        csrf_check();
        if ($u = current_user()) audit($pdo, (int) $u['id'], 'logout');
        $_SESSION = []; session_destroy();
        header('Location: ' . url('home')); exit;
    }
    if ($r === 'forgot') {
        if ($method === 'POST') {
            csrf_check();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $u = q1($pdo, 'SELECT * FROM users WHERE email=?', [$email]);
            $link = null;
            if ($u) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)')
                    ->execute([(int) $u['id'], hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600), now()]);
                $link = abs_url('reset', ['token' => $token]);
                audit($pdo, (int) $u['id'], 'password_reset_requested');
            }
            page_head('Forgot password', ['noindex' => true]);
            echo '<div class="card narrow"><h1>Check your email</h1>';
            if (is_demo() && $link) echo '<div class="alert err">DEMO ONLY — email is NOT connected, so the reset link is shown here instead of emailed: <a href="' . e($link) . '">' . e($link) . '</a></div>';
            elseif (!is_demo()) echo '<p>If that email exists, a reset link would be emailed — but <strong>email delivery is not connected</strong> in this build, so no email was sent. The owner must connect SMTP (see README) or reset via the database.</p>';
            else echo '<p>If that email exists, a reset link was created.</p>';
            echo '</div>'; page_foot(); return true;
        }
        page_head('Forgot password', ['noindex' => true]);
        echo '<div class="card narrow"><h1>Forgot password</h1><form method="post">' . csrf_field()
            . '<label>Email<input name="email" type="email" required></label><button class="btn" type="submit">Send reset link</button></form>'
            . '<p class="muted">Email delivery is not connected in this build (demo shows the link on-screen, labeled).</p></div>';
        page_foot(); return true;
    }
    if ($r === 'reset') {
        $token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
        $row = $token !== '' ? q1($pdo, 'SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?', [hash('sha256', $token), now()]) : null;
        if (!$row) err_page(400, 'Reset link is invalid or expired.');
        if ($method === 'POST') {
            csrf_check();
            $pass = (string) ($_POST['password'] ?? '');
            if (strlen($pass) < 8) { flash('Password must be at least 8 characters.', 'err'); redirect('reset', ['token' => $token]); }
            $pdo->prepare('UPDATE users SET pass_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), (int) $row['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at=? WHERE id=?')->execute([now(), (int) $row['id']]);
            audit($pdo, (int) $row['user_id'], 'password_reset_done');
            flash('Password updated. Login with the new password.');
            redirect('login');
        }
        page_head('Reset password', ['noindex' => true]);
        echo '<div class="card narrow"><h1>Set new password</h1><form method="post">' . csrf_field()
            . '<input type="hidden" name="token" value="' . e($token) . '">'
            . '<label>New password<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
            . '<button class="btn" type="submit">Update password</button></form></div>';
        page_foot(); return true;
    }
    if ($r === 'profile') {
        $u = require_login();
        if ($method === 'POST') {
            csrf_check();
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '') { flash('Name required.', 'err'); redirect('profile'); }
            $pdo->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name, (int) $u['id']]);
            flash('Profile saved.'); redirect('profile');
        }
        page_head('Profile', ['noindex' => true]);
        echo '<h1>Profile</h1><div class="card narrow"><form method="post">' . csrf_field()
            . '<label>Name<input name="name" value="' . e($u['name']) . '" required></label>'
            . '<label>Email<input value="' . e($u['email']) . '" disabled></label>'
            . '<p class="muted">Role: ' . e($u['role']) . ' · Member since ' . e(substr($u['created_at'], 0, 10)) . '</p>'
            . '<button class="btn" type="submit">Save</button></form></div>'
            . '<div class="card narrow"><h2>Change password</h2><form method="post" action="' . url('profile_password') . '">' . csrf_field()
            . '<label>Current password<input name="current" type="password" required></label>'
            . '<label>New password<input name="password" type="password" required minlength="8"></label>'
            . '<button class="btn" type="submit">Change password</button></form></div>'
            . '<div class="card narrow"><h2>Your data</h2><p><a class="btn ghost" href="' . url('export_data') . '">Export my data (JSON)</a></p>'
            . '<form method="post" action="' . url('delete_account') . '" data-confirm="Delete your account and all its data permanently?">' . csrf_field()
            . '<label>Password to confirm deletion<input name="password" type="password" required></label>'
            . '<button class="btn danger" type="submit">Delete account</button></form></div>';
        page_foot(); return true;
    }
    if ($r === 'profile_password' && $method === 'POST') {
        $u = require_login(); csrf_check();
        if (!password_verify((string) ($_POST['current'] ?? ''), $u['pass_hash'])) { flash('Current password is wrong.', 'err'); redirect('profile'); }
        $pass = (string) ($_POST['password'] ?? '');
        if (strlen($pass) < 8) { flash('New password must be at least 8 characters.', 'err'); redirect('profile'); }
        $pdo->prepare('UPDATE users SET pass_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), (int) $u['id']]);
        session_regenerate_id(true);
        audit($pdo, (int) $u['id'], 'password_changed');
        flash('Password changed.'); redirect('profile');
    }
    return false;
}

function card_form(array $c, array $errors = []): void {
    $vis = visibility($c); $soc = socials_of($c);
    foreach ($errors as $er) echo '<div class="alert err">' . e($er) . '</div>';
    echo '<form method="post" enctype="multipart/form-data">' . csrf_field();
    if (!empty($c['id'])) echo '<input type="hidden" name="id" value="' . (int) $c['id'] . '">';
    $f = fn($k, $label, $type = 'text', $extra = '') => '<label>' . $label . '<input name="' . $k . '" type="' . $type . '" value="' . e($c[$k] ?? '') . '" ' . $extra . '></label>';
    echo '<div class="grid2"><div>' . $f('name', 'Full name *', 'text', 'required maxlength="120"')
        . $f('title', 'Job title') . $f('company', 'Company')
        . '<label>Slug (public URL) *<input name="slug" value="' . e($c['slug'] ?? '') . '" required pattern="[a-z0-9-]{3,60}" placeholder="your-name"></label>'
        . '<label>Photo (JPG/PNG/GIF/WebP, max 2 MB)<input name="photo" type="file" accept="image/*"></label>'
        . ($c['photo_file'] ? '<p class="muted">Current photo set. <label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label></p>' : '')
        . '</div><div>' . $f('phone', 'Phone', 'tel') . $f('whatsapp', 'WhatsApp number', 'tel')
        . $f('email', 'Email', 'email') . $f('website', 'Website (https://…)', 'url')
        . $f('address', 'Address') . '</div></div>'
        . '<label>Bio<textarea name="bio" rows="3" maxlength="600">' . e($c['bio'] ?? '') . '</textarea></label>'
        . '<label>Services / tags (comma separated)<input name="services" value="' . e($c['services'] ?? '') . '" maxlength="600" placeholder="Design, Branding, SEO"></label>'
        . '<h3>Social links</h3><div class="grid2">';
    foreach (SOCIALS as $k => $d) echo '<label>' . ucfirst($k) . '<input name="social_' . $k . '" type="url" value="' . e($soc[$k] ?? '') . '" placeholder="https://' . $d . '/…"></label>';
    echo '</div><h3>Theme</h3><div class="grid2"><label>Preset<select name="theme">';
    foreach (THEMES as $k => $hex) echo '<option value="' . $k . '"' . (($c['theme'] ?? 'indigo') === $k ? ' selected' : '') . '>' . ucfirst($k) . ' (' . $hex . ')</option>';
    echo '</select></label><label>Custom color (optional, overrides preset)<input name="color" type="color" value="' . e(preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['color'] ?? '')) ? $c['color'] : card_color($c)) . '">'
        . '<span class="muted"><label class="check"><input type="checkbox" name="use_custom_color" value="1"' . (!empty($c['color']) ? ' checked' : '') . '> Use custom color</label></span></label></div>'
        . '<h3>Public visibility</h3><p class="muted">Unchecked fields are hidden from the public page <strong>and</strong> the vCard download.</p><div class="checks">';
    foreach (VIS_KEYS as $k) echo '<label class="check"><input type="checkbox" name="vis_' . $k . '" value="1"' . ($vis[$k] ? ' checked' : '') . '> Show ' . $k . '</label>';
    echo '</div><div class="checks">'
        . '<label class="check"><input type="checkbox" name="is_published" value="1"' . (!empty($c['is_published']) ? ' checked' : '') . '> Published (public page live)</label>'
        . '<label class="check"><input type="checkbox" name="is_default" value="1"' . (!empty($c['is_default']) ? ' checked' : '') . '> Default card</label></div>'
        . '<p><button class="btn" type="submit">Save card</button> <a class="btn ghost" href="' . url('cards') . '">Cancel</a></p></form>';
}
function card_from_post(PDO $pdo, array $u, ?array $existing): array {
    $c = $existing ?? ['id' => 0, 'photo_file' => ''];
    foreach (['name','title','company','phone','whatsapp','email','website','address','bio','services'] as $k)
        $c[$k] = trim((string) ($_POST[$k] ?? ''));
    $c['slug'] = slugify((string) ($_POST['slug'] ?? '')) ?: slugify($c['name']);
    $c['theme'] = isset(THEMES[$_POST['theme'] ?? '']) ? $_POST['theme'] : 'indigo';
    $c['color'] = !empty($_POST['use_custom_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_POST['color'] ?? '')) ? strtolower($_POST['color']) : '';
    $vis = []; foreach (VIS_KEYS as $k) $vis[$k] = !empty($_POST['vis_' . $k]);
    $c['visibility'] = json_encode($vis);
    $socIn = []; foreach (SOCIALS as $k => $d) $socIn[$k] = $_POST['social_' . $k] ?? '';
    [$soc, $socErr] = validate_socials($socIn);
    $c['socials'] = json_encode($soc);
    $c['is_published'] = !empty($_POST['is_published']) ? 1 : 0;
    $c['is_default'] = !empty($_POST['is_default']) ? 1 : 0;
    $errors = $socErr;
    if ($c['name'] === '') $errors[] = 'Name is required.';
    if ($e = slug_error($c['slug'])) $errors[] = $e;
    $dupe = q1($pdo, 'SELECT id FROM cards WHERE slug=? AND id<>?', [$c['slug'], (int) ($c['id'] ?? 0)]);
    if ($dupe) $errors[] = 'That slug is already taken.';
    if ($c['email'] !== '' && !valid_email($c['email'])) $errors[] = 'Card email looks invalid.';
    if ($c['website'] !== '' && !preg_match('#^https?://#i', $c['website'])) $errors[] = 'Website must start with http:// or https://';
    foreach (['phone','whatsapp'] as $k) if ($c[$k] !== '' && !preg_match('/^[+0-9][0-9 ()-]{5,30}$/', $c[$k])) $errors[] = ucfirst($k) . ' looks invalid.';
    if (mb_strlen($c['bio']) > 600 || mb_strlen($c['services']) > 600) $errors[] = 'Bio/services too long (max 600 chars).';
    if (!empty($_POST['remove_photo']) && $c['photo_file']) { @unlink(APP_ROOT . '/storage/private/photos/' . basename($c['photo_file'])); $c['photo_file'] = ''; }
    if (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$fn, $perr] = photo_store($_FILES['photo']);
        if ($perr) $errors[] = $perr;
        else { if ($c['photo_file']) @unlink(APP_ROOT . '/storage/private/photos/' . basename($c['photo_file'])); $c['photo_file'] = $fn; }
    }
    return [$c, $errors];
}
function save_card(PDO $pdo, array $u, array $c): int {
    $cols = ['slug','name','title','company','photo_file','phone','whatsapp','email','website','address','bio','socials','services','theme','color','visibility','is_published','is_default'];
    if (!empty($c['is_default'])) $pdo->prepare('UPDATE cards SET is_default=0 WHERE user_id=?')->execute([(int) $u['id']]);
    if (!empty($c['id'])) {
        $set = implode(',', array_map(fn($k) => "$k=?", $cols));
        $pdo->prepare("UPDATE cards SET $set, updated_at=? WHERE id=? AND user_id=?")
            ->execute([...array_map(fn($k) => $c[$k], $cols), now(), (int) $c['id'], (int) $u['id']]);
        return (int) $c['id'];
    }
    $pdo->prepare('INSERT INTO cards(user_id,' . implode(',', $cols) . ',created_at,updated_at) VALUES(?,' . implode(',', array_fill(0, count($cols), '?')) . ',?,?)')
        ->execute([(int) $u['id'], ...array_map(fn($k) => $c[$k], $cols), now(), now()]);
    return (int) $pdo->lastInsertId();
}

function app_routes(string $r, PDO $pdo, string $method): bool {
    if ($r === 'dashboard') {
        $u = require_login(); $uid = (int) $u['id'];
        $cards = q($pdo, 'SELECT * FROM cards WHERE user_id=? ORDER BY is_default DESC, id', [$uid]);
        $sum = analytics_summary($pdo, $uid);
        $leads = (int) qv($pdo, 'SELECT COUNT(*) FROM leads l JOIN cards c ON c.id=l.card_id WHERE c.user_id=?', [$uid]);
        $unread = (int) qv($pdo, 'SELECT COUNT(*) FROM leads l JOIN cards c ON c.id=l.card_id WHERE c.user_id=? AND l.is_read=0', [$uid]);
        page_head('Dashboard', ['noindex' => true]);
        echo '<h1>Dashboard</h1><div class="grid4">'
            . '<div class="card stat"><strong>' . count($cards) . '</strong><span>Cards (' . count(array_filter($cards, fn($c) => $c['is_published'])) . ' published)</span></div>'
            . '<div class="card stat"><strong>' . $sum['totals']['view'] . '</strong><span>Views (14 days, ~' . $sum['unique_viewers_est'] . ' unique)</span></div>'
            . '<div class="card stat"><strong>' . ($sum['totals']['call'] + $sum['totals']['whatsapp'] + $sum['totals']['email'] + $sum['totals']['vcf']) . '</strong><span>Button clicks (14 days)</span></div>'
            . '<div class="card stat"><strong>' . $leads . '</strong><span>Leads (' . $unread . ' unread)</span></div></div>';
        if (!$cards) echo '<div class="card"><p>No cards yet.</p><p><a class="btn" href="' . url('card_new') . '">Create your first card</a></p></div>';
        else {
            echo '<div class="card"><h2>Your cards</h2>';
            foreach ($cards as $c) echo '<p><strong>' . e($c['name']) . '</strong> ' . ($c['is_default'] ? '<span class="badge">default</span>' : '')
                . ' ' . ($c['is_published'] ? '<span class="badge ok">published</span>' : '<span class="badge">unpublished</span>')
                . ' — <a href="' . url('card', ['slug' => $c['slug']]) . '">' . e(abs_url('card', ['slug' => $c['slug']])) . '</a>'
                . ' · <a href="' . url('card_edit', ['id' => $c['id']]) . '">Edit</a> · <a href="' . url('card_qr', ['id' => $c['id']]) . '">QR / Share</a></p>';
            echo '<p><a class="btn" href="' . url('card_new') . '">New card</a></p></div>';
        }
        page_foot(); return true;
    }
    if ($r === 'cards') {
        $u = require_login();
        $cards = q($pdo, 'SELECT * FROM cards WHERE user_id=? ORDER BY is_default DESC, id', [(int) $u['id']]);
        page_head('My Cards', ['noindex' => true]);
        echo '<h1>My Cards</h1><p><a class="btn" href="' . url('card_new') . '">New card</a></p>';
        if (!$cards) echo '<div class="card">No cards yet.</div>';
        foreach ($cards as $c) {
            echo '<div class="card row"><div><strong>' . e($c['name']) . '</strong> <span class="muted">' . e($c['title']) . ($c['company'] ? ' · ' . e($c['company']) : '') . '</span><br>'
                . '<a href="' . url('card', ['slug' => $c['slug']]) . '">' . e($c['slug']) . '</a> '
                . ($c['is_published'] ? '<span class="badge ok">published</span>' : '<span class="badge">unpublished</span>')
                . ($c['is_default'] ? ' <span class="badge">default</span>' : '') . '</div><div class="actions">'
                . '<a class="btn small ghost" href="' . url('card_edit', ['id' => $c['id']]) . '">Edit</a>'
                . '<a class="btn small ghost" href="' . url('card_qr', ['id' => $c['id']]) . '">QR</a>'
                . '<form method="post" action="' . url('card_toggle') . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button class="btn small ghost" type="submit">' . ($c['is_published'] ? 'Unpublish' : 'Publish') . '</button></form>'
                . '<form method="post" action="' . url('card_default') . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button class="btn small ghost" type="submit">Make default</button></form>'
                . '<form method="post" action="' . url('card_delete') . '" class="inline" data-confirm="Delete this card, its leads and analytics?">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button class="btn small danger" type="submit">Delete</button></form>'
                . '</div></div>';
        }
        page_foot(); return true;
    }
    if ($r === 'card_new' || $r === 'card_edit') {
        $u = require_login();
        $existing = null;
        if ($r === 'card_edit') {
            $existing = get_owned_card($pdo, (int) ($_GET['id'] ?? $_POST['id'] ?? 0), (int) $u['id']);
            if (!$existing) err_page(404, 'Card not found.');
        }
        if ($method === 'POST') {
            csrf_check();
            [$c, $errors] = card_from_post($pdo, $u, $existing);
            if (!$errors) {
                $id = save_card($pdo, $u, $c);
                audit($pdo, (int) $u['id'], $existing ? 'card_updated' : 'card_created', $c['slug']);
                flash('Card saved' . ($c['is_published'] ? ' and published.' : ' (unpublished).'));
                redirect('cards');
            }
            page_head($existing ? 'Edit card' : 'New card', ['noindex' => true]);
            echo '<h1>' . ($existing ? 'Edit card' : 'New card') . '</h1><div class="card">';
            card_form($c, $errors);
            echo '</div>'; page_foot(); return true;
        }
        $c = $existing ?? ['name' => $u['name'], 'email' => $u['email'], 'slug' => slugify($u['name']), 'theme' => 'indigo', 'color' => '', 'photo_file' => '', 'visibility' => '{}', 'socials' => '{}', 'is_published' => 1, 'is_default' => 0, 'title' => '', 'company' => '', 'phone' => '', 'whatsapp' => '', 'website' => '', 'address' => '', 'bio' => '', 'services' => ''];
        page_head($existing ? 'Edit card' : 'New card', ['noindex' => true]);
        echo '<h1>' . ($existing ? 'Edit card' : 'New card') . '</h1><div class="card">';
        card_form($c);
        echo '</div>'; page_foot(); return true;
    }
    if (in_array($r, ['card_toggle', 'card_default', 'card_delete'], true) && $method === 'POST') {
        $u = require_login(); csrf_check();
        $c = get_owned_card($pdo, (int) ($_POST['id'] ?? 0), (int) $u['id']);
        if (!$c) err_page(404, 'Card not found.');
        if ($r === 'card_toggle') {
            $pdo->prepare('UPDATE cards SET is_published=1-is_published, updated_at=? WHERE id=?')->execute([now(), $c['id']]);
            audit($pdo, (int) $u['id'], 'card_publish_toggled', $c['slug']);
            flash($c['is_published'] ? 'Card unpublished — public page now returns 404.' : 'Card published.');
        } elseif ($r === 'card_default') {
            $pdo->prepare('UPDATE cards SET is_default=0 WHERE user_id=?')->execute([(int) $u['id']]);
            $pdo->prepare('UPDATE cards SET is_default=1 WHERE id=?')->execute([$c['id']]);
            flash('Default card updated.');
        } else {
            if ($c['photo_file']) @unlink(APP_ROOT . '/storage/private/photos/' . basename($c['photo_file']));
            $pdo->prepare('DELETE FROM leads WHERE card_id=?')->execute([$c['id']]);
            $pdo->prepare('DELETE FROM card_events WHERE card_id=?')->execute([$c['id']]);
            $pdo->prepare('DELETE FROM cards WHERE id=?')->execute([$c['id']]);
            audit($pdo, (int) $u['id'], 'card_deleted', $c['slug']);
            flash('Card deleted.');
        }
        redirect('cards');
    }
    if ($r === 'card_qr') {
        $u = require_login();
        $c = get_owned_card($pdo, (int) ($_GET['id'] ?? 0), (int) $u['id']);
        if (!$c) err_page(404, 'Card not found.');
        $link = abs_url('card', ['slug' => $c['slug']]);
        page_head('QR / Share', ['noindex' => true]);
        echo '<h1>Share “' . e($c['name']) . '”</h1><div class="card center">'
            . ($c['is_published'] ? '' : '<div class="alert err">This card is unpublished — the QR/link will 404 until you publish it.</div>')
            . qr_svg($link, 260)
            . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>'
            . '<p><button class="btn" type="button" data-share data-share-url="' . e($link) . '" data-share-title="' . e($c['name']) . '">Share</button> '
            . '<button class="btn ghost" type="button" data-copy="' . e($link) . '">Copy link</button> '
            . '<a class="btn ghost" href="' . url('qr_png', ['slug' => $c['slug']]) . '">Download QR PNG</a> '
            . '<a class="btn ghost" href="' . url('vcf', ['slug' => $c['slug']]) . '">Download .vcf</a></p>'
            . '<p class="muted">NFC: write this URL to any NFC tag with a writer app — taps open the same page. '
            . 'Apple/Google Wallet passes are <strong>not connected</strong>; the .vcf is the save method.</p></div>';
        page_foot(); return true;
    }
    if ($r === 'leads') {
        $u = require_login();
        $rows = q($pdo, 'SELECT l.*, c.name card_name, c.slug FROM leads l JOIN cards c ON c.id=l.card_id WHERE c.user_id=? ORDER BY l.id DESC LIMIT 200', [(int) $u['id']]);
        page_head('Leads', ['noindex' => true]);
        echo '<h1>Leads inbox</h1><p><a class="btn ghost" href="' . url('leads_csv') . '">Export CSV</a></p>';
        if (!$rows) echo '<div class="card">No leads yet. Share your card QR/link to collect exchange-contact submissions.</div>';
        foreach ($rows as $l) {
            echo '<div class="card row"><div>' . ($l['is_read'] ? '' : '<span class="badge ok">new</span> ')
                . '<strong>' . e($l['name']) . '</strong> <span class="muted">via ' . e($l['card_name']) . ' · ' . e($l['created_at']) . ' UTC</span><br>'
                . ($l['phone'] ? 'Phone: <a href="tel:' . e($l['phone']) . '">' . e($l['phone']) . '</a> ' : '')
                . ($l['email'] ? 'Email: <a href="mailto:' . e($l['email']) . '">' . e($l['email']) . '</a>' : '')
                . ($l['message'] ? '<br>' . nl2br(e($l['message'])) : '') . '</div><div class="actions">'
                . ($l['is_read'] ? '' : '<form method="post" action="' . url('lead_read') . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $l['id'] . '"><button class="btn small ghost" type="submit">Mark read</button></form>')
                . '<form method="post" action="' . url('lead_delete') . '" class="inline" data-confirm="Delete this lead?">' . csrf_field() . '<input type="hidden" name="id" value="' . $l['id'] . '"><button class="btn small danger" type="submit">Delete</button></form>'
                . '</div></div>';
        }
        page_foot(); return true;
    }
    if (in_array($r, ['lead_read', 'lead_delete'], true) && $method === 'POST') {
        $u = require_login(); csrf_check();
        $l = q1($pdo, 'SELECT l.id FROM leads l JOIN cards c ON c.id=l.card_id WHERE l.id=? AND c.user_id=?', [(int) ($_POST['id'] ?? 0), (int) $u['id']]);
        if (!$l) err_page(404, 'Lead not found.');
        if ($r === 'lead_read') $pdo->prepare('UPDATE leads SET is_read=1 WHERE id=?')->execute([$l['id']]);
        else $pdo->prepare('DELETE FROM leads WHERE id=?')->execute([$l['id']]);
        redirect('leads');
    }
    if ($r === 'leads_csv') {
        $u = require_login();
        $rows = q($pdo, 'SELECT l.created_at,c.slug,l.name,l.phone,l.email,l.message,l.is_read FROM leads l JOIN cards c ON c.id=l.card_id WHERE c.user_id=? ORDER BY l.id', [(int) $u['id']]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['created_at_utc', 'card_slug', 'name', 'phone', 'email', 'message', 'is_read']);
        foreach ($rows as $row) fputcsv($out, array_values($row));
        fclose($out); exit;
    }
    if ($r === 'analytics') {
        $u = require_login();
        $sum = analytics_summary($pdo, (int) $u['id']);
        $max = max(1, max($sum['per_day_views']));
        page_head('Analytics', ['noindex' => true]);
        echo '<h1>Analytics (last 14 days)</h1><div class="card"><h2>Card views per day</h2><div class="chart">';
        foreach ($sum['per_day_views'] as $day => $n)
            echo '<div class="bar-wrap" title="' . e($day) . ': ' . $n . ' views"><div class="bar" style="height:' . max(2, (int) round($n / $max * 120)) . 'px"></div><span>' . e(substr($day, 5)) . '</span><strong>' . $n . '</strong></div>';
        echo '</div><p class="muted">Unique viewers are a daily estimate from salted IP hashes (raw IPs are never stored).</p></div>'
            . '<div class="card"><h2>Totals</h2><table><tr><th>Event</th><th>Count</th></tr>';
        foreach ($sum['totals'] as $k => $n) echo '<tr><td>' . e($k) . '</td><td>' . $n . '</td></tr>';
        echo '<tr><td>Unique viewers (est.)</td><td>' . $sum['unique_viewers_est'] . '</td></tr></table></div>';
        $per = q($pdo, 'SELECT c.name, c.slug, e.kind, COUNT(*) n FROM cards c LEFT JOIN card_events e ON e.card_id=c.id AND e.day>=? WHERE c.user_id=? GROUP BY c.id, e.kind ORDER BY c.id', [gmdate('Y-m-d', time() - 13 * 86400), (int) $u['id']]);
        echo '<div class="card"><h2>Per card</h2><table><tr><th>Card</th><th>Kind</th><th>Count</th></tr>';
        foreach ($per as $row) echo '<tr><td>' . e($row['name']) . ' (' . e($row['slug']) . ')</td><td>' . e($row['kind'] ?? '—') . '</td><td>' . (int) $row['n'] . '</td></tr>';
        echo '</table></div>';
        page_foot(); return true;
    }
    if ($r === 'export_data') {
        $u = require_login();
        $data = ['user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'created_at' => $u['created_at']],
                 'cards' => q($pdo, 'SELECT * FROM cards WHERE user_id=?', [(int) $u['id']]),
                 'leads' => q($pdo, 'SELECT l.* FROM leads l JOIN cards c ON c.id=l.card_id WHERE c.user_id=?', [(int) $u['id']])];
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="my-data.json"');
        echo json_encode($data, JSON_PRETTY_PRINT); exit;
    }
    if ($r === 'delete_account' && $method === 'POST') {
        $u = require_login(); csrf_check();
        if (!password_verify((string) ($_POST['password'] ?? ''), $u['pass_hash'])) { flash('Password wrong — account not deleted.', 'err'); redirect('profile'); }
        foreach (q($pdo, 'SELECT photo_file FROM cards WHERE user_id=?', [(int) $u['id']]) as $c)
            if ($c['photo_file']) @unlink(APP_ROOT . '/storage/private/photos/' . basename($c['photo_file']));
        $pdo->prepare('DELETE FROM leads WHERE card_id IN (SELECT id FROM cards WHERE user_id=?)')->execute([(int) $u['id']]);
        $pdo->prepare('DELETE FROM card_events WHERE card_id IN (SELECT id FROM cards WHERE user_id=?)')->execute([(int) $u['id']]);
        $pdo->prepare('DELETE FROM cards WHERE user_id=?')->execute([(int) $u['id']]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([(int) $u['id']]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([(int) $u['id']]);
        $_SESSION = []; session_destroy();
        header('Location: ' . url('home')); exit;
    }
    return false;
}

function public_card_or_404(PDO $pdo, string $slug): array {
    $c = get_card_by_slug($pdo, $slug);
    $u = current_user();
    $isOwner = $u && $c && (int) $u['id'] === (int) $c['user_id'];
    if (!$c || (!$c['is_published'] && !$isOwner)) err_page(404, 'This card is not available (unpublished or does not exist).');
    return [$c, $isOwner];
}
function public_routes(string $r, PDO $pdo, string $method): bool {
    if ($r === 'card') {
        [$c, $isOwner] = public_card_or_404($pdo, (string) ($_GET['slug'] ?? ''));
        if ($c['is_published'] && !$isOwner) record_event($pdo, (int) $c['id'], 'view');
        $color = card_color($c); $link = abs_url('card', ['slug' => $c['slug']]);
        send_headers();
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . e($c['name']) . ($c['title'] && visible($c, 'title') ? ' · ' . e($c['title']) : '') . '</title>'
            . '<meta property="og:title" content="' . e($c['name']) . '"><meta property="og:type" content="profile">'
            . '<link rel="stylesheet" href="assets/style.css"></head><body class="public-body">'
            . (is_demo() ? '<div class="demo-banner">DEMO MODE — sample deployment.</div>' : '')
            . (!$c['is_published'] ? '<div class="demo-banner">PREVIEW — unpublished, only you can see this.</div>' : '')
            . '<main class="pubcard"><div class="pubhead" style="background:' . e($color) . '">';
        if ($c['photo_file']) echo '<img class="avatar" src="' . e(url('photo', ['slug' => $c['slug']])) . '" alt="' . e($c['name']) . '">';
        else echo '<div class="avatar initials" aria-hidden="true">' . e(initials($c['name'])) . '</div>';
        echo '<h1>' . e($c['name']) . '</h1>';
        if (visible($c, 'title') && $c['title']) echo '<p class="pubtitle">' . e($c['title']) . '</p>';
        if (visible($c, 'company') && $c['company']) echo '<p class="pubcompany">' . e($c['company']) . '</p>';
        echo '</div><div class="pubbody">' . flashes();
        if (visible($c, 'bio') && $c['bio']) echo '<p>' . nl2br(e($c['bio'])) . '</p>';
        if (visible($c, 'services') && trim($c['services']) !== '') {
            echo '<p class="chips">';
            foreach (array_filter(array_map('trim', explode(',', $c['services']))) as $t) echo '<span class="chip">' . e($t) . '</span>';
            echo '</p>';
        }
        echo '<div class="actions-grid">';
        if (visible($c, 'phone') && $c['phone']) echo '<a class="btn" style="background:' . e($color) . '" href="' . e(url('click', ['slug' => $c['slug'], 'kind' => 'call'])) . '">Call</a>';
        if (visible($c, 'whatsapp') && $c['whatsapp']) echo '<a class="btn" style="background:' . e($color) . '" href="' . e(url('click', ['slug' => $c['slug'], 'kind' => 'whatsapp'])) . '">WhatsApp</a>';
        if (visible($c, 'email') && $c['email']) echo '<a class="btn" style="background:' . e($color) . '" href="' . e(url('click', ['slug' => $c['slug'], 'kind' => 'email'])) . '">Email</a>';
        if (visible($c, 'website') && $c['website']) echo '<a class="btn" style="background:' . e($color) . '" href="' . e(url('click', ['slug' => $c['slug'], 'kind' => 'website'])) . '">Website</a>';
        echo '<a class="btn big" style="background:' . e($color) . '" href="' . e(url('vcf', ['slug' => $c['slug']])) . '">Save Contact</a>'
            . '<button class="btn ghost big" type="button" data-share data-share-url="' . e($link) . '" data-share-title="' . e($c['name']) . '">Share</button></div>';
        $details = [];
        if (visible($c, 'phone') && $c['phone']) $details[] = ['Phone', $c['phone']];
        if (visible($c, 'email') && $c['email']) $details[] = ['Email', $c['email']];
        if (visible($c, 'address') && $c['address']) $details[] = ['Address', $c['address']];
        if ($details) { echo '<dl class="details">'; foreach ($details as [$k, $v]) echo '<dt>' . $k . '</dt><dd>' . e($v) . '</dd>'; echo '</dl>'; }
        if (visible($c, 'socials') && socials_of($c)) {
            echo '<p class="socials">';
            foreach (socials_of($c) as $k => $u2) echo '<a href="' . e($u2) . '" rel="noopener noreferrer" target="_blank">' . ucfirst($k) . '</a> ';
            echo '</p>';
        }
        echo '<div class="qrbox">' . qr_svg($link, 150) . '<p class="muted">Scan to open this card. This URL also works on an NFC tag.</p></div>'
            . '<h2>Exchange contact</h2><form method="post" action="' . url('lead_submit') . '">' . csrf_field()
            . '<input type="hidden" name="slug" value="' . e($c['slug']) . '">'
            . '<input type="text" name="website_hp" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">'
            . '<label>Your name *<input name="name" required maxlength="120"></label>'
            . '<label>Phone<input name="phone" type="tel"></label>'
            . '<label>Email<input name="email" type="email"></label>'
            . '<label>Message<textarea name="message" rows="3" maxlength="1000"></textarea></label>'
            . '<button class="btn" style="background:' . e($color) . '" type="submit">Send my contact</button></form>'
            . '<p class="muted center">Powered by ' . e(app_name()) . ' · Wallet passes not connected — Save Contact downloads a .vcf.</p>'
            . '</div></main><script src="assets/app.js" defer></script></body></html>';
        return true;
    }
    if ($r === 'vcf') {
        [$c, $isOwner] = public_card_or_404($pdo, (string) ($_GET['slug'] ?? ''));
        if ($c['is_published'] && !$isOwner) record_event($pdo, (int) $c['id'], 'vcf');
        $photoUrl = $c['photo_file'] ? abs_url('photo', ['slug' => $c['slug']]) : '';
        header('Content-Type: text/vcard; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $c['slug'] . '.vcf"');
        echo vcard_build($c, $photoUrl, abs_url('card', ['slug' => $c['slug']]));
        return true;
    }
    if ($r === 'qr_png') {
        [$c] = public_card_or_404($pdo, (string) ($_GET['slug'] ?? ''));
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="' . $c['slug'] . '-qr.png"');
        echo qr_png(abs_url('card', ['slug' => $c['slug']]));
        return true;
    }
    if ($r === 'photo') {
        [$c] = public_card_or_404($pdo, (string) ($_GET['slug'] ?? ''));
        if (!$c['photo_file']) err_page(404, 'No photo.');
        $path = APP_ROOT . '/storage/private/photos/' . basename($c['photo_file']);
        if (!is_file($path)) err_page(404, 'No photo.');
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        return true;
    }
    if ($r === 'click') {
        [$c, $isOwner] = public_card_or_404($pdo, (string) ($_GET['slug'] ?? ''));
        $kind = (string) ($_GET['kind'] ?? '');
        $targets = [];
        if (visible($c, 'phone') && $c['phone']) $targets['call'] = 'tel:' . preg_replace('/[^+0-9]/', '', $c['phone']);
        if (visible($c, 'whatsapp') && $c['whatsapp']) $targets['whatsapp'] = 'https://wa.me/' . preg_replace('/[^0-9]/', '', $c['whatsapp']);
        if (visible($c, 'email') && $c['email']) $targets['email'] = 'mailto:' . $c['email'];
        if (visible($c, 'website') && $c['website']) $targets['website'] = $c['website'];
        if (!isset($targets[$kind])) err_page(404, 'That action is not available on this card.');
        if ($c['is_published'] && !$isOwner) record_event($pdo, (int) $c['id'], $kind);
        header('Location: ' . $targets[$kind]);
        return true;
    }
    if ($r === 'lead_submit' && $method === 'POST') {
        csrf_check();
        $slug = (string) ($_POST['slug'] ?? '');
        [$c] = public_card_or_404($pdo, $slug);
        if (!$c['is_published']) err_page(404, 'This card is not accepting leads.');
        if (trim((string) ($_POST['website_hp'] ?? '')) !== '') { flash('Thanks — your contact was sent.'); redirect('card', ['slug' => $slug]); } // honeypot: silently drop
        $recent = (int) qv($pdo, 'SELECT COUNT(*) FROM leads WHERE ip_hash=? AND created_at>?', [ip_hash(), gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= 10) { flash('Too many submissions from this connection. Try later.', 'err'); redirect('card', ['slug' => $slug]); }
        [$lead, $errors] = lead_validate($_POST);
        if ($errors) { flash(implode(' ', $errors), 'err'); redirect('card', ['slug' => $slug]); }
        $pdo->prepare('INSERT INTO leads(card_id,name,phone,email,message,ip_hash,created_at) VALUES(?,?,?,?,?,?,?)')
            ->execute([(int) $c['id'], $lead['name'], $lead['phone'], $lead['email'], $lead['message'], ip_hash(), now()]);
        flash('Thanks — your contact was sent to ' . $c['name'] . '.');
        redirect('card', ['slug' => $slug]);
    }
    return false;
}

function admin_routes(string $r, PDO $pdo, string $method): bool {
    if ($r === 'admin') {
        $u = require_admin();
        page_head('Admin', ['noindex' => true]);
        echo '<h1>Admin</h1><div class="grid4">'
            . '<div class="card stat"><strong>' . (int) qv($pdo, 'SELECT COUNT(*) FROM users') . '</strong><span>Users</span></div>'
            . '<div class="card stat"><strong>' . (int) qv($pdo, 'SELECT COUNT(*) FROM cards') . '</strong><span>Cards (' . (int) qv($pdo, 'SELECT COUNT(*) FROM cards WHERE is_published=1') . ' published)</span></div>'
            . '<div class="card stat"><strong>' . (int) qv($pdo, 'SELECT COUNT(*) FROM leads') . '</strong><span>Leads</span></div>'
            . '<div class="card stat"><strong>' . (int) qv($pdo, 'SELECT COUNT(*) FROM card_events') . '</strong><span>Events</span></div></div>'
            . '<div class="card"><h2>Users</h2><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Cards</th><th>Status</th><th></th></tr>';
        foreach (q($pdo, 'SELECT u.*, (SELECT COUNT(*) FROM cards c WHERE c.user_id=u.id) nc FROM users u ORDER BY u.id') as $row) {
            echo '<tr><td>' . e($row['name']) . '</td><td>' . e($row['email']) . '</td><td>' . e($row['role']) . '</td><td>' . $row['nc'] . '</td><td>' . ($row['is_active'] ? 'active' : 'disabled') . '</td><td>'
                . ((int) $row['id'] !== (int) $u['id'] ? '<form method="post" action="' . url('admin_toggle_user') . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $row['id'] . '"><button class="btn small ghost" type="submit">' . ($row['is_active'] ? 'Disable' : 'Enable') . '</button></form>' : '')
                . '</td></tr>';
        }
        echo '</table></div><div class="card"><h2>Card moderation</h2><table><tr><th>Card</th><th>Owner</th><th>State</th><th></th></tr>';
        foreach (q($pdo, 'SELECT c.*, u.email owner FROM cards c JOIN users u ON u.id=c.user_id ORDER BY c.id DESC LIMIT 100') as $row) {
            echo '<tr><td>' . e($row['name']) . ' (' . e($row['slug']) . ')</td><td>' . e($row['owner']) . '</td><td>' . ($row['is_published'] ? 'published' : 'unpublished') . '</td><td>'
                . '<form method="post" action="' . url('admin_card_unpublish') . '" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $row['id'] . '"><button class="btn small ghost" type="submit">Unpublish</button></form> '
                . '<form method="post" action="' . url('admin_card_delete') . '" class="inline" data-confirm="Delete this card (moderation)?">' . csrf_field() . '<input type="hidden" name="id" value="' . $row['id'] . '"><button class="btn small danger" type="submit">Delete</button></form></td></tr>';
        }
        echo '</table></div><div class="card"><h2>Audit log (latest 50)</h2><table><tr><th>When (UTC)</th><th>User</th><th>Action</th><th>Detail</th></tr>';
        foreach (q($pdo, 'SELECT a.*, u.email FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 50') as $row)
            echo '<tr><td>' . e($row['created_at']) . '</td><td>' . e($row['email'] ?? '—') . '</td><td>' . e($row['action']) . '</td><td>' . e($row['detail']) . '</td></tr>';
        echo '</table></div>';
        page_foot(); return true;
    }
    if (in_array($r, ['admin_toggle_user', 'admin_card_unpublish', 'admin_card_delete'], true) && $method === 'POST') {
        $u = require_admin(); csrf_check();
        $id = (int) ($_POST['id'] ?? 0);
        if ($r === 'admin_toggle_user' && $id !== (int) $u['id']) {
            $pdo->prepare('UPDATE users SET is_active=1-is_active WHERE id=?')->execute([$id]);
            audit($pdo, (int) $u['id'], 'admin_toggle_user', (string) $id);
        } elseif ($r === 'admin_card_unpublish') {
            $pdo->prepare('UPDATE cards SET is_published=0 WHERE id=?')->execute([$id]);
            audit($pdo, (int) $u['id'], 'admin_card_unpublish', (string) $id);
        } elseif ($r === 'admin_card_delete') {
            $c = q1($pdo, 'SELECT * FROM cards WHERE id=?', [$id]);
            if ($c && $c['photo_file']) @unlink(APP_ROOT . '/storage/private/photos/' . basename($c['photo_file']));
            $pdo->prepare('DELETE FROM leads WHERE card_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM card_events WHERE card_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM cards WHERE id=?')->execute([$id]);
            audit($pdo, (int) $u['id'], 'admin_card_delete', (string) $id);
        }
        redirect('admin');
    }
    return false;
}

if (in_array($r, ['home', 'features', 'pricing', 'faq', 'privacy', 'terms'], true)) marketing_page($r);
elseif (auth_routes($r, $pdo, $method)) { /* handled */ }
elseif (app_routes($r, $pdo, $method)) { /* handled */ }
elseif (public_routes($r, $pdo, $method)) { /* handled */ }
elseif (admin_routes($r, $pdo, $method)) { /* handled */ }
else err_page(404, 'Page not found.');
