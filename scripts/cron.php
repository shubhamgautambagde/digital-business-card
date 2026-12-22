<?php
declare(strict_types=1);
/* CLI cron: php scripts/cron.php — prunes expired reset tokens, old login
   attempts and analytics events older than 400 days. Safe to run daily. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = db();
$jobs = [
    ['expired password resets', 'DELETE FROM password_resets WHERE expires_at<?', [now()]],
    ['login attempts >30d', 'DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]],
    ['card events >400d', 'DELETE FROM card_events WHERE day<?', [gmdate('Y-m-d', time() - 400 * 86400)]],
];
foreach ($jobs as [$label, $sql, $p]) {
    $s = $pdo->prepare($sql); $s->execute($p);
    echo $label . ': ' . $s->rowCount() . " deleted\n";
}
echo "cron done\n";
