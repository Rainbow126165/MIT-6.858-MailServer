<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script is CLI only.\n");
    exit(1);
}

date_default_timezone_set('Asia/Shanghai');
umask(027);

$usage = "Usage: mailserver-issue-code [--count N] [--days N]\n";
$count = 1;
$days = 7;
$args = $argv;
array_shift($args);
while (count($args) > 0) {
    $arg = array_shift($args);
    if ($arg === '--count' && count($args) > 0) {
        $count = max(1, min(100, (int)array_shift($args)));
    } elseif ($arg === '--days' && count($args) > 0) {
        $days = max(1, min(90, (int)array_shift($args)));
    } else {
        fwrite(STDERR, $usage);
        exit(2);
    }
}

$dbPath = '/var/lib/mailserver/db/codes.sqlite';
try {
    $db = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $db->exec('PRAGMA busy_timeout = 3000');
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec(
        'CREATE TABLE IF NOT EXISTS codes (' .
        'code TEXT PRIMARY KEY, ' .
        'created_at INTEGER NOT NULL, ' .
        'expires_at INTEGER NOT NULL, ' .
        'used_at INTEGER, ' .
        'recipient TEXT, ' .
        'message_id TEXT)'
    );
    $db->exec('CREATE INDEX IF NOT EXISTS idx_codes_expiry ON codes(expires_at)');

    $now = time();
    $expires = $now + $days * 86400;
    $insert = $db->prepare(
        'INSERT INTO codes (code, created_at, expires_at) VALUES (:code, :created_at, :expires_at)'
    );
    for ($i = 0; $i < $count; $i++) {
        while (true) {
            $code = 'grader#' . bin2hex(random_bytes(16));
            try {
                $insert->execute([
                    ':code' => $code,
                    ':created_at' => $now,
                    ':expires_at' => $expires,
                ]);
                break;
            } catch (PDOException $e) {
                if (str_contains($e->getMessage(), 'UNIQUE')) {
                    continue;
                }
                throw $e;
            }
        }
        echo $code . "\n";
    }
    $db = null;
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed to issue verification code: ' . $e->getMessage() . "\n");
    exit(1);
}
