<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/modulus.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
]);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

$senders = [
    'ornazo', 'entryshop', 'entry', 'arionshop', 'dook',
    'modestore', 'telestore', 'onetime', 'alora', 'entrytv',
];

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'POST') {
    $expected = $_SESSION['form_token'] ?? '';
    if ($expected === '' || !hash_equals($expected, field('token'))) {
        http_response_code(403);
        exit('Η φόρμα έχει λήξει. Ανανεώστε τη σελίδα και δοκιμάστε ξανά.');
    }

    unset($_SESSION['form_token']);
    $sender = field('sender');
    $recipient = field('recipient');
    $message = str_replace(["\r\n", "\r"], "\n", field('message'));
    $number = str_replace([' ', '-', '(', ')'], '', $recipient);

    if (preg_match('/^69[0-9]{8}$/D', $number)) {
        $number = '+30' . $number;
    } elseif (str_starts_with($number, '00')) {
        $number = '+' . substr($number, 2);
    }

    $errors = [];
    $validSender = in_array($sender, $senders, true);
    if (!$validSender) {
        $errors[] = 'Επιλέξτε έναν έγκυρο αποστολέα.';
    }
    if (!preg_match('/^\+[1-9][0-9]{6,14}$/D', $number)) {
        $errors[] = 'Πληκτρολογήστε έναν ελληνικό αριθμό κινητού ή έναν διεθνή αριθμό που αρχίζει με +.';
    }
    if ($message === '' || strlen($message) > 4000 || !preg_match('//u', $message)) {
        $errors[] = 'Πληκτρολογήστε ένα έγκυρο μήνυμα έως 1.000 χαρακτήρες.';
    } elseif (preg_match_all('/./us', $message) > 1000) {
        $errors[] = 'Το μήνυμα μπορεί να έχει έως 1.000 χαρακτήρες.';
    }

    $result = $errors === [] ? sendSms($number, $message, $sender) : ['errors' => $errors];
    if (isset($result['errors'])) {
        $result['sender'] = $validSender ? $sender : '';
        $result['recipient'] = substr($recipient, 0, 40);
        $result['message'] = substr($message, 0, 4000);
    }
    $_SESSION['result'] = $result;

    session_write_close();
    header('Location: ./', true, 303);
    exit;
}

if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$result = $_SESSION['result'] ?? [];
unset($_SESSION['result']);
$token = $_SESSION['form_token'] ??= bin2hex(random_bytes(32));
session_write_close();
$styleVersion = hash_file('sha256', __DIR__ . '/style.css');
?>
<!doctype html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sms</title>
    <link rel="stylesheet" href="style.css?v=<?= escape($styleVersion) ?>">
</head>
<body>
<main>
    <header class="masthead"></header>
    <section aria-labelledby="title">
        <h1 id="title">SMS</h1>
        <?php if (isset($result['status'])): ?>
            <p class="notice" role="status"><?= escape($result['status']) ?></p>
        <?php endif; ?>
        <?php if (isset($result['errors'])): ?>
            <ul class="notice error" role="alert">
                <?php foreach ($result['errors'] as $error): ?>
                    <li><?= escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="token" value="<?= escape($token) ?>">
            <label for="sender">Αποστολέας</label>
            <select id="sender" name="sender" required>
                <option value="" disabled<?= ($result['sender'] ?? '') === '' ? ' selected' : '' ?>>Επιλέξτε αποστολέα</option>
                <?php foreach ($senders as $sender): ?>
                    <option value="<?= escape($sender) ?>"<?= ($result['sender'] ?? '') === $sender ? ' selected' : '' ?>><?= escape($sender) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="recipient">Παραλήπτης</label>
            <input id="recipient" name="recipient" type="tel" autocomplete="off" maxlength="40"
                   placeholder="+30 691 234 5678" aria-describedby="recipient-help" required
                   value="<?= escape($result['recipient'] ?? '') ?>">
            <small id="recipient-help">Το +30 είναι προαιρετικό.</small>
            <label for="message">Μήνυμα</label>
            <textarea id="message" name="message" rows="6" maxlength="1000"
                      placeholder="Γράψτε το μήνυμά σας…" required><?= escape($result['message'] ?? '') ?></textarea>
            <button type="submit">Αποστολή</button>
        </form>
    </section>
</main>
</body>
</html>
