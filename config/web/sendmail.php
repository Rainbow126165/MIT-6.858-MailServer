<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');
umask(027);

const MAIL_CONFIG_PATH  = '/etc/mailserver/config.json';
const MAIL_DB_PATH      = '/var/lib/mailserver/db/codes.sqlite';
const MAIL_ARCHIVE_DIR  = '/var/lib/mailserver/archive';
const MAIL_LOG_FILE     = '/var/lib/mailserver/logs/send.log';

function respond_text(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $message . "\n";
    exit;
}

function append_log(array $entry): void
{
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($line !== false) {
        @file_put_contents(MAIL_LOG_FILE, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

function valid_recipient(string $to, array $allowedDomains): bool
{
    if ($to === '' || strlen($to) > 254) {
        return false;
    }
    $at = strrpos($to, '@');
    if ($at === false) {
        return false;
    }
    $local = substr($to, 0, $at);
    $domain = strtolower(substr($to, $at + 1));
    if ($local === '' || strlen($local) > 64 || !preg_match('/^[A-Za-z0-9._%+\-]+$/D', $local)) {
        return false;
    }
    if ($local[0] === '.' || substr($local, -1) === '.' || strpos($local, '..') !== false) {
        return false;
    }
    $labels = explode('.', $domain);
    if (count($labels) < 2) {
        return false;
    }
    foreach ($labels as $label) {
        if (!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/D', $label)) {
            return false;
        }
    }
    foreach ($allowedDomains as $allowed) {
        if ($domain === $allowed || str_ends_with($domain, '.' . $allowed)) {
            return true;
        }
    }
    return false;
}

function relay_message(string $raw, string $fromAddress): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    // Always deliver a hidden backup copy to the configured sender mailbox.
    $command = ['/usr/sbin/sendmail', '-t', '-i', '-f', $fromAddress, $fromAddress];
    $process = @proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        return ['ok' => false, 'exit' => -1, 'queue_id' => null, 'error' => 'proc_open failed'];
    }

    fwrite($pipes[0], $raw);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $output = trim((string)$stdout . "\n" . (string)$stderr);

    $queueId = null;
    if (preg_match('/\bqueued as ([A-Za-z0-9]+)/', $output, $match)) {
        $queueId = $match[1];
    }
    $ok = ($exit === 0);
    return [
        'ok' => $ok,
        'exit' => $exit,
        'queue_id' => $queueId,
        'error' => $ok ? '' : substr($output, 0, 500),
    ];
}

$configRaw = @file_get_contents(MAIL_CONFIG_PATH);
$config = $configRaw === false ? null : json_decode($configRaw, true);
if (!is_array($config)) {
    respond_text(500, 'Mail service temporarily unavailable.');
}

$fromAddr = isset($config['from_addr']) && is_string($config['from_addr']) ? trim($config['from_addr']) : '';
$fromName = isset($config['from_name']) && is_string($config['from_name']) ? trim($config['from_name']) : '';
$publicHost = isset($config['public_host']) && is_string($config['public_host']) ? trim($config['public_host']) : '';
$mailSubject = isset($config['mail_subject']) && is_string($config['mail_subject']) ? trim($config['mail_subject']) : '';
$allowedDomains = [];
if (isset($config['allowed_domains']) && is_array($config['allowed_domains'])) {
    foreach ($config['allowed_domains'] as $configuredDomain) {
        if (is_string($configuredDomain)) {
            $configuredDomain = strtolower(trim($configuredDomain));
            if ($configuredDomain !== '') {
                $allowedDomains[] = $configuredDomain;
            }
        }
    }
}
if ($fromAddr === '' || $fromName === '' || $publicHost === '' || $mailSubject === '' || count($allowedDomains) === 0) {
    respond_text(500, 'Mail service temporarily unavailable.');
}
$allowedDomainsDisplay = implode(', ', $allowedDomains);
$sampleRecipient = 'student@' . $allowedDomains[0];

$toRaw = $_GET['to'] ?? $_POST['to'] ?? null;
$payloadRaw = $_GET['payload'] ?? $_POST['payload'] ?? null;

/* Serve the MIT-style information page when no arguments are supplied. */
if ($toRaw === null && $payloadRaw === null) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $lang = $_GET['lang'] ?? 'zh';
    if (!is_string($lang) || !in_array($lang, ['zh', 'en'], true)) {
        $lang = 'zh';
    }
    $langFile = __DIR__ . '/lang/' . $lang . '.php';
    if (!is_file($langFile)) {
        $lang = 'zh';
        $langFile = __DIR__ . '/lang/zh.php';
    }
    $t = require $langFile;
    $template = file_get_contents(__DIR__ . '/sendmail-page.html');
    $page = strtr($template, [
        '{{HTML_LANG}}' => $lang === 'en' ? 'en' : 'zh-CN',
        '{{ZH_SELECTED}}' => $lang === 'zh' ? 'selected' : '',
        '{{EN_SELECTED}}' => $lang === 'en' ? 'selected' : '',
        '{{LANG_LABEL}}' => $t['lang_label'],
        '{{PAGE_TITLE}}' => $t['page_title'],
        '{{PAGE_H1}}' => $t['page_h1'],
        '{{INTRO}}' => $t['intro'],
        '{{RANDOM}}' => $t['random'],
        '{{TEST_HEADING}}' => $t['test_heading'],
        '{{TEST_INTRO}}' => $t['test_intro'],
        '{{FORM_TO}}' => $t['form_to'],
        '{{FORM_TO_HINT}}' => $t['form_to_hint'],
        '{{FORM_PAYLOAD}}' => $t['form_payload'],
        '{{FORM_SUBMIT}}' => $t['form_submit'],
        '{{FORM_SUBMIT_HINT}}' => $t['form_submit_hint'],
    ]);
    echo strtr($page, [
        '{{PUBLIC_HOST}}' => $publicHost,
        '{{ALLOWED_DOMAINS}}' => $allowedDomainsDisplay,
        '{{FROM_ADDR}}' => $fromAddr,
        '{{EXAMPLE_RECIPIENT}}' => $sampleRecipient,
    ]);
    exit;
}

if (!is_string($toRaw) || !is_string($payloadRaw)) {
    respond_text(400, 'Invalid request.');
}

$to = trim($toRaw);
$code = trim($payloadRaw);

if (!valid_recipient($to, $allowedDomains)) {
    respond_text(403, 'Please use an ' . '@' . implode(' or @', $allowedDomains) . ' e-mail address');
}
if (!preg_match('/^[a-zA-Z0-9=#,]{0,200}$/D', $code)) {
    respond_text(400, 'Invalid payload. Only accepts strings of up to 200 characters made up of numbers, letters, or specific characters (including #=,).');
}

$db = null;
$messageId = null;
$now = time();
$messageId = '<' . bin2hex(random_bytes(16)) . '@' . $publicHost . '>';


$subject = $mailSubject;
$date = date('D, d M Y H:i:s O', $now);
$body = "This is an automated notification from the mailserver.\r\n\r\n" .
        "Verification code: " . $code . "\r\n" .
        "Recipient: " . $to . "\r\n" .
        "Sent at: " . $date . "\r\n" .
        "Message-ID: " . $messageId . "\r\n";

$headerLines = [
    'From: "' . $fromName . '" <' . $fromAddr . '>',
    'To: <' . $to . '>',
    'Subject: ' . $subject,
    'Date: ' . $date,
    'Message-ID: ' . $messageId,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'X-Mailer: Mailserver',
];
$rawMessage = implode("\r\n", $headerLines) . "\r\n\r\n" . $body;

$archiveDir = MAIL_ARCHIVE_DIR . '/' . date('Y/m/d', $now);
$archivePath = $archiveDir . '/' . date('Ymd-His', $now) . '-' .
    bin2hex(random_bytes(6)) . '.eml';
if (!is_dir($archiveDir)) {
    @mkdir($archiveDir, 0750, true);
}
if (@file_put_contents($archivePath, $rawMessage, LOCK_EX) === false) {
    append_log([
        'time' => date('c', $now),
        'recipient' => $to,
        'message_id' => $messageId,
        'status' => 'archive_failed',
        'exit_code' => null,
        'queue_id' => null,
        'error' => 'Could not write archive copy',
        'archive_path' => $archivePath,
        'backup_recipient' => $fromAddr,
        'client_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    respond_text(500, 'Mail service temporarily unavailable.');
}

$result = relay_message($rawMessage, $fromAddr);
append_log([
    'time' => date('c', $now),
    'recipient' => $to,
    'message_id' => $messageId,
    'status' => $result['ok'] ? 'queued' : 'relay_failed',
    'exit_code' => $result['exit'],
    'queue_id' => $result['queue_id'],
    'error' => $result['error'],
    'archive_path' => $archivePath,
    'backup_recipient' => $fromAddr,
    'client_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
]);

if (!$result['ok']) {
    respond_text(502, 'Mail service temporarily unavailable.');
}

respond_text(200, 'Sent!');
