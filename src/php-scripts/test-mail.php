<?php
declare(strict_types=1);

/**
 * Sends a test email through PHP's mail() so we can verify the
 * Mailpit pipeline end-to-end:
 *
 *   PHP mail()  →  sendmail_path  →  mhsendmail  →  mailpit:1025
 *                                                          ↓
 *                                          https://mailpit.local.test
 *
 * The sendmail_path is set in .warden/php/zz-config.ini.
 */

$sent       = null;   // null = not submitted, true = sent, false = failed
$lastError  = '';
$mailpitUrl = 'https://mailpit.local.test';

$defaults = [
    'to'      => 'someone@example.test',
    'subject' => 'Hello from local.test',
    'body'    => "This is a test email sent at " . date('Y-m-d H:i:s') . ".\n\n"
               . "If you're reading this in Mailpit, your sendmail pipeline works.\n",
    'from'    => 'noreply@local.test',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to      = trim((string)($_POST['to']      ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $body    = (string)($_POST['body']         ?? '');
    $from    = trim((string)($_POST['from']    ?? $defaults['from']));

    // Pass headers as an array (PHP 7.2+). Joining them with "\r\n" by hand
    // is the canonical way to silently break mail(): the joined string lacks
    // a trailing CRLF and collides with PHP's auto-injected To:/Subject:,
    // mhsendmail still exits 0, mail() returns true, and the message is
    // dropped before Mailpit ever sees it.
    $headers = [
        'From'         => $from,
        'Reply-To'     => $from,
        'Content-Type' => 'text/plain; charset=UTF-8',
        'X-Sent-By'    => 'test-mail.php',
    ];

    // Capture any warning mail() emits so we can show it to the user.
    set_error_handler(function ($_no, $msg) use (&$lastError) {
        $lastError = $msg;
    });
    $sent = mail($to, $subject, $body, $headers);
    restore_error_handler();
} else {
    // Pre-fill the form on first load.
    $to      = $defaults['to'];
    $subject = $defaults['subject'];
    $body    = $defaults['body'];
    $from    = $defaults['from'];
}

$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Mailpit · test mail</title>
    <style>
        body { font: 14px/1.5 system-ui, sans-serif; max-width: 640px; margin: 2rem auto; padding: 0 1rem; color: #222; }
        h1 { margin-bottom: 0.25rem; }
        p.lead { color: #666; margin-top: 0; }
        form { display: grid; gap: 0.75rem; margin: 1.5rem 0; }
        label { display: grid; gap: 0.25rem; font-weight: 600; }
        input, textarea { font: inherit; padding: 0.5rem 0.6rem; border: 1px solid #ccc; border-radius: 4px; }
        textarea { min-height: 8em; resize: vertical; font-family: ui-monospace, monospace; }
        button { font: inherit; padding: 0.55rem 1rem; background: #2563eb; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .result { padding: 0.85rem 1rem; border-radius: 4px; margin: 1rem 0; }
        .result.ok   { background: #ecfdf5; color: #065f46; border: 1px solid #6ee7b7; }
        .result.fail { background: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }
        .meta { background: #f3f4f6; border-radius: 4px; padding: 0.75rem 1rem; font-size: 13px; }
        .meta code { background: #fff; padding: 0.1em 0.4em; border-radius: 3px; }
        a { color: #2563eb; }
    </style>
</head>
<body>

<h1>Send a test email</h1>
<p class="lead">Drops a message into Mailpit via PHP's <code>mail()</code> function.</p>

<?php if ($sent === true): ?>
    <div class="result ok">
        Sent. Open <a href="<?= $h($mailpitUrl) ?>" target="_blank" rel="noopener">Mailpit</a> to view it.
    </div>
<?php elseif ($sent === false): ?>
    <div class="result fail">
        <strong>mail() returned false.</strong>
        <?php if ($lastError !== ''): ?><br><code><?= $h($lastError) ?></code><?php endif ?>
    </div>
<?php endif ?>

<form method="post">
    <label>To
        <input type="email" name="to" value="<?= $h($to) ?>" required>
    </label>
    <label>From
        <input type="email" name="from" value="<?= $h($from) ?>" required>
    </label>
    <label>Subject
        <input type="text" name="subject" value="<?= $h($subject) ?>" required>
    </label>
    <label>Body
        <textarea name="body" required><?= $h($body) ?></textarea>
    </label>
    <button type="submit">Send</button>
</form>

<div class="meta">
    <strong>Configured sendmail_path:</strong><br>
    <code><?= $h((string)ini_get('sendmail_path')) ?></code>
</div>

</body>
</html>
