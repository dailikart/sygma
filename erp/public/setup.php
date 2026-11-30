<?php
/**
 * Sygma Solar Suite — one-time setup of the multi-company (SaaS) version.
 *
 * Open https://admin.<your-domain>/setup.php once, fill the form, and the .env file is written
 * (database, encryption key, owner login, email). It works only while there is no .env;
 * afterwards it refuses, so it cannot be used to take over an installed system.
 * Companies are then added in the owner panel; .env is never edited again.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$env  = $root . '/.env';
$h    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

/** Already set up? (an .env with a database name) */
function installed(string $env): bool
{
    return is_file($env) && preg_match('/^\s*database\.default\.database\s*=\s*[\'"]?[^\'"\s]+/m', (string) file_get_contents($env));
}

/** A value for .env: single quotes, or double quotes when it contains a single quote. */
function envq(string $v): string
{
    if (preg_match('/[\r\n]/', $v)) {
        throw new RuntimeException('Values cannot contain line breaks.');
    }

    return ! str_contains($v, "'") ? "'" . $v . "'" : '"' . addcslashes($v, "\"\\$") . '"';
}

$host    = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
$https   = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$guess   = preg_replace('/^(admin|www)\./', '', $host);
$errors  = [];
$done    = null;
$v       = static fn (string $k, string $d = '') => isset($_POST[$k]) ? trim((string) $_POST[$k]) : $d;

if (installed($env)) {
    http_response_code(403);
    $blocked = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $domain = strtolower(preg_replace('#^https?://#', '', rtrim($v('domain'), '/')));
    $domain = preg_replace('/^(admin|www)\./', '', $domain);
    $email  = strtolower($v('owner_email'));
    $pass   = (string) ($_POST['owner_password'] ?? '');
    $db     = ['host' => $v('db_host', 'localhost'), 'name' => $v('db_name'), 'user' => $v('db_user'), 'pass' => (string) ($_POST['db_pass'] ?? ''), 'port' => (int) $v('db_port', '3306')];

    if (! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain)) {
        $errors[] = 'Enter your main domain, e.g. sygmasolar.in (without https:// or admin.).';
    }
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter your email for the owner login.';
    }
    if (strlen($pass) < 10 || $pass !== (string) ($_POST['owner_password2'] ?? '')) {
        $errors[] = 'Owner password: at least 10 characters, typed the same twice.';
    }
    if (! in_array(strtolower($db['host']), ['localhost', '127.0.0.1', '::1'], true)) {
        $errors[] = 'The database must be on this server (host: localhost).';
    }
    if ($db['name'] === '' || $db['user'] === '') {
        $errors[] = 'Enter the database name and user (hPanel → Databases).';
    }
    if (! $errors) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $link = @mysqli_connect($db['host'], $db['user'], $db['pass'], $db['name'], $db['port']);
        if (! $link) {
            $errors[] = 'Cannot connect to the database: ' . mysqli_connect_error() . '. Check the name, user and password in hPanel → Databases.';
        } else {
            $res = mysqli_query($link, 'SHOW TABLES');
            $n   = $res ? mysqli_num_rows($res) : 0;
            $own = $res ? array_filter(array_map(static fn ($r) => $r[0], mysqli_fetch_all($res)), static fn ($t) => ! str_starts_with($t, 't_') && ! str_starts_with($t, 'saas_')) : [];
            mysqli_close($link);
            if ($own) {
                $errors[] = 'This database already has other tables (' . implode(', ', array_slice($own, 0, 4)) . (count($own) > 4 ? ', …' : '') . '). Use a new, empty database for the multi-company version.';
            }
        }
    }
    $smtpUser = $v('smtp_user');
    if ($smtpUser !== '' && ! filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email sender: enter the full mailbox address, e.g. noreply@' . ($domain ?: 'yourdomain.com');
    }
    if (! $errors) {
        try {
            $scheme = $v('scheme', $https ? 'https' : 'http') === 'http' ? 'http' : 'https';
            $lines  = [
                '# Written by setup.php on ' . date('Y-m-d H:i') . '. Multi-company (SaaS) version of Sygma Solar Suite.',
                '# Companies are added in the owner panel; this file does not change for them.',
                'CI_ENVIRONMENT = production',
                "app.baseURL = '{$scheme}://admin.{$domain}/'",
                'app.forceGlobalSecureRequests = ' . ($scheme === 'https' ? 'true' : 'false'),
                'encryption.key = hex2bin:' . bin2hex(random_bytes(32)),
                '',
                'database.default.hostname = ' . envq($db['host']),
                'database.default.database = ' . envq($db['name']),
                'database.default.username = ' . envq($db['user']),
                'database.default.password = ' . envq($db['pass']),
                'database.default.DBDriver = MySQLi',
                'database.default.port = ' . $db['port'],
                '',
                'saas.enabled = true',
                "saas.ownerHosts = 'admin.{$domain}'",
                "saas.baseDomain = '{$domain}'",
                'saas.ownerName = ' . envq($v('owner_name', 'Owner') ?: 'Owner'),
                'saas.ownerEmail = ' . envq($email),
                "saas.ownerPasswordHash = '" . password_hash($pass, PASSWORD_DEFAULT) . "'",
            ];
            if ($smtpUser !== '') {
                array_push($lines, '', 'email.fromEmail = ' . envq($smtpUser), 'email.fromName = ' . envq($v('smtp_name', 'Sygma Solar Suite') ?: 'Sygma Solar Suite'),
                    'email.protocol = smtp', 'email.SMTPHost = ' . envq($v('smtp_host', 'smtp.hostinger.com') ?: 'smtp.hostinger.com'),
                    'email.SMTPUser = ' . envq($smtpUser), 'email.SMTPPass = ' . envq((string) ($_POST['smtp_pass'] ?? '')), 'email.SMTPPort = 465', 'email.SMTPCrypto = ssl');
            }
            if (@file_put_contents($env, implode("\n", $lines) . "\n", LOCK_EX) === false) {
                throw new RuntimeException('Could not write ' . $env . '. Make the erp folder writable (File Manager → Permissions 755) and try again.');
            }
            @chmod($env, 0600);
            foreach (['cache', 'logs', 'session', 'uploads'] as $d) {
                @mkdir($root . '/writable/' . $d, 0775, true);
            }
            $done = ['owner' => "{$scheme}://admin.{$domain}/owner", 'domain' => $domain, 'email' => $email];
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}
$base = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/setup.php')), '/');

/**
 * System check: PHP, extensions, writable folders and the uploaded vendor/ folder
 * (an interrupted upload leaves files out; these are the ones the ERP cannot run without).
 * @return list<array{0:string,1:bool,2:string}> [label, ok, hint]
 */
function systemCheck(string $root): array
{
    $c   = [];
    $c[] = ['PHP 8.2 or newer (now ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.2.0', '>='), 'hPanel → Advanced → PHP Configuration → choose PHP 8.2 or 8.3.'];
    foreach (['intl', 'mbstring', 'mysqli', 'gd', 'curl', 'json', 'zip'] as $ext) {
        $c[] = ['PHP extension ' . $ext, extension_loaded($ext), 'hPanel → Advanced → PHP Configuration → PHP extensions → tick ' . $ext . '.'];
    }
    $w = $root . '/writable';
    $c[] = ['writable/ folder can be written', is_dir($w) && is_writable($w), 'File Manager → erp/writable → Permissions 755 (folders inside too).'];
    $c[] = ['erp/ folder can be written (for the settings file)', is_writable($root), 'File Manager → erp → Permissions 755.'];
    $v = $root . '/vendor';
    $need = [
        'autoload.php', 'composer/autoload_real.php', 'composer/autoload_static.php', 'composer/ClassLoader.php', 'composer/installed.php',
        'codeigniter4/framework/system/CodeIgniter.php', 'codeigniter4/framework/system/Boot.php', 'codeigniter4/framework/system/Database/MySQLi/Connection.php',
        'codeigniter4/shield/src/Auth.php', 'codeigniter4/settings/src/Settings.php', 'codeigniter4/queue/src/Queue.php',
        'mpdf/mpdf/src/Mpdf.php', 'mpdf/mpdf/ttfonts/DejaVuSans.ttf', 'mpdf/mpdf/ttfonts/DejaVuSans-Bold.ttf', 'mpdf/mpdf/ttfonts/DejaVuSansCondensed.ttf',
        'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet.php', 'setasign/fpdi/src/Fpdi.php', 'laminas/laminas-escaper/src/Escaper.php',
        'psr/log/src/LoggerInterface.php', 'maennchen/zipstream-php/src/ZipStream.php', 'myclabs/deep-copy/src/DeepCopy/DeepCopy.php',
    ];
    $missing = array_values(array_filter($need, static fn ($f) => ! is_file($v . '/' . $f)));
    // every file Composer loads on each request
    $files = is_file($v . '/composer/autoload_files.php') ? (array) (static fn () => include func_get_arg(0))($v . '/composer/autoload_files.php') : [];
    foreach ($files as $f) {
        if (! is_file($f)) {
            $missing[] = str_replace($v . '/', '', $f);
        }
    }
    // the PDF fonts used by invoices / quotations (large files an interrupted upload often skips)
    $need  = ['DejaVuSans-Bold.ttf', 'DejaVuSans-BoldOblique.ttf', 'DejaVuSans-Oblique.ttf', 'DejaVuSans.ttf', 'DejaVuSansCondensed-Bold.ttf', 'DejaVuSansCondensed-BoldOblique.ttf', 'DejaVuSansCondensed-Oblique.ttf', 'DejaVuSansCondensed.ttf', 'DejaVuSansMono-Bold.ttf', 'DejaVuSansMono-BoldOblique.ttf', 'DejaVuSansMono-Oblique.ttf', 'DejaVuSansMono.ttf', 'DejaVuSerif-Bold.ttf', 'DejaVuSerif-BoldItalic.ttf', 'DejaVuSerif-Italic.ttf', 'DejaVuSerif.ttf', 'DejaVuSerifCondensed-Bold.ttf', 'DejaVuSerifCondensed-BoldItalic.ttf', 'DejaVuSerifCondensed-Italic.ttf', 'DejaVuSerifCondensed.ttf', 'DejaVuinfo.txt'];
    $fonts = count(array_filter($need, static fn ($f) => is_file($v . '/mpdf/mpdf/ttfonts/' . $f)));
    $c[] = ['vendor/ folder complete' . ($missing ? ' (' . count($missing) . ' file(s) missing, e.g. ' . implode(', ', array_slice($missing, 0, 3)) . ')' : ''), ! $missing,
        'Upload vendor again as one zip: zip the vendor folder on your computer, upload vendor.zip to erp/ in hPanel File Manager, Extract, then delete the zip.'];
    $c[] = ['PDF fonts present (' . $fonts . ' of ' . count($need) . ')', $fonts === count($need), 'Some fonts did not upload: upload vendor again as one zip (see above).'];

    return $c;
}
$checks = systemCheck($root);
$allOk  = ! in_array(false, array_column($checks, 1), true);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Setup | Sygma Solar Suite</title>
<link href="<?= $h($base) ?>/assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f7f5f2}.top{background:#1c1917}.card{border:0;box-shadow:0 1px 3px rgba(0,0,0,.06)}.btn-primary{--bs-btn-bg:#d97706;--bs-btn-border-color:#d97706;--bs-btn-hover-bg:#b45309;--bs-btn-hover-border-color:#b45309}</style>
</head>
<body>
<div class="top py-3 mb-4"><div class="container" style="max-width:760px"><img src="<?= $h($base) ?>/logo-sm.png" alt="" style="height:30px"> <img src="<?= $h($base) ?>/wordmark-light.png" alt="Sygma Solar Suite" style="height:22px"> <span class="badge text-bg-warning ms-1">Setup</span></div></div>
<main class="container pb-5" style="max-width:760px">
<?php if (! empty($blocked)): ?>
    <div class="card card-body"><h1 class="h5">Already set up</h1><p class="mb-0">This system already has its settings. Open the owner panel at <b>https://admin.&lt;your-domain&gt;/owner</b>. (To run the setup again, the file <code>.env</code> must first be deleted in File Manager.)</p></div>
<?php elseif ($done): ?>
    <div class="card card-body">
        <h1 class="h5 text-success">Setup complete</h1>
        <p>The settings file is written. Next:</p>
        <ol>
            <li>Make sure the <b>wildcard sub-domain</b> <code>*.<?= $h($done['domain']) ?></code> points to this ERP folder and has SSL (hPanel → Domains → Sub-domains, and Security → SSL).</li>
            <li>Open the owner panel: <a href="<?= $h($done['owner']) ?>"><b><?= $h($done['owner']) ?></b></a> and sign in with <b><?= $h($done['email']) ?></b> and the password you chose.</li>
            <li>Click <b>New company</b> to add your first client. Its address will be <code>code.<?= $h($done['domain']) ?></code> and works at once.</li>
        </ol>
        <p class="small text-muted mb-0">This setup page is now switched off. You never need to edit <code>.env</code> to add companies.</p>
    </div>
<?php else: ?>
    <h1 class="h4">Set up the multi-company version</h1>
    <p class="text-muted">Fill this once. It writes the settings file for you (database, a new encryption key, your owner login and email). Before you start: create an <b>empty database</b> in hPanel → Databases, and the <b>wildcard sub-domain</b> <code>*</code> pointing to this ERP folder.</p>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6 d-flex align-items-center gap-2">System check <span class="badge text-bg-<?= $allOk ? 'success' : 'danger' ?>"><?= $allOk ? 'All good' : 'Fix the red items first' ?></span></h2>
        <ul class="list-unstyled small mb-0">
        <?php foreach ($checks as [$label, $ok, $hint]): ?>
            <li class="mb-1"><?= $ok ? '<span class="text-success">✔</span>' : '<span class="text-danger">✘</span>' ?> <?= $h($label) ?><?= $ok ? '' : '<div class="text-danger ms-3">' . $h($hint) . '</div>' ?></li>
        <?php endforeach ?>
        </ul>
    </div></div>
    <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= $h($e) ?></li><?php endforeach ?></ul></div><?php endif ?>
    <form method="post" autocomplete="off">
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">1. Your domain</h2>
        <div class="row g-2">
            <div class="col-md-8"><label class="form-label small">Main domain *</label><input name="domain" class="form-control" required value="<?= $h($v('domain', $guess)) ?>" placeholder="sygmasolar.in">
                <div class="form-text">The owner panel will be at <b>admin.</b>domain, companies at <b>code.</b>domain.</div></div>
            <div class="col-md-4"><label class="form-label small">Secure address</label><select name="scheme" class="form-select"><option value="https" <?= $v('scheme', $https ? 'https' : 'http') === 'https' ? 'selected' : '' ?>>https (SSL installed)</option><option value="http" <?= $v('scheme', $https ? 'https' : 'http') === 'http' ? 'selected' : '' ?>>http (no SSL yet)</option></select></div>
        </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">2. Database (from hPanel → Databases)</h2>
        <div class="row g-2">
            <div class="col-md-6"><label class="form-label small">Database name *</label><input name="db_name" class="form-control" required value="<?= $h($v('db_name')) ?>" placeholder="u123456789_saas"></div>
            <div class="col-md-6"><label class="form-label small">Database user *</label><input name="db_user" class="form-control" required value="<?= $h($v('db_user')) ?>" placeholder="u123456789_saas"></div>
            <div class="col-md-6"><label class="form-label small">Database password</label><input type="password" name="db_pass" class="form-control" autocomplete="new-password"></div>
            <div class="col-md-4"><label class="form-label small">Host</label><input name="db_host" class="form-control" value="<?= $h($v('db_host', 'localhost')) ?>" readonly></div>
            <div class="col-md-2"><label class="form-label small">Port</label><input name="db_port" class="form-control" value="<?= $h($v('db_port', '3306')) ?>"></div>
        </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">3. Your owner login</h2>
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label small">Your name</label><input name="owner_name" class="form-control" value="<?= $h($v('owner_name')) ?>"></div>
            <div class="col-md-8"><label class="form-label small">Email *</label><input type="email" name="owner_email" class="form-control" required value="<?= $h($v('owner_email')) ?>"></div>
            <div class="col-md-6"><label class="form-label small">Password * (min 10)</label><input type="password" name="owner_password" class="form-control" required minlength="10" autocomplete="new-password"></div>
            <div class="col-md-6"><label class="form-label small">Password again *</label><input type="password" name="owner_password2" class="form-control" required minlength="10" autocomplete="new-password"></div>
        </div>
        <div class="form-text">Only a secure hash of the password is stored.</div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6">4. Email sender <span class="text-muted fw-normal">(optional, can be added later)</span></h2>
        <div class="row g-2">
            <div class="col-md-6"><label class="form-label small">Mailbox (hPanel → Emails)</label><input type="email" name="smtp_user" class="form-control" value="<?= $h($v('smtp_user')) ?>" placeholder="noreply@<?= $h($guess ?: 'yourdomain.com') ?>"></div>
            <div class="col-md-6"><label class="form-label small">Mailbox password</label><input type="password" name="smtp_pass" class="form-control" autocomplete="new-password"></div>
            <div class="col-md-6"><label class="form-label small">Sender name</label><input name="smtp_name" class="form-control" value="<?= $h($v('smtp_name', 'Sygma Solar Suite')) ?>"></div>
            <div class="col-md-6"><label class="form-label small">SMTP server</label><input name="smtp_host" class="form-control" value="<?= $h($v('smtp_host', 'smtp.hostinger.com')) ?>"></div>
        </div>
    </div></div>
    <button class="btn btn-primary btn-lg">Save settings</button>
    </form>
<?php endif ?>
</main>
</body>
</html>
