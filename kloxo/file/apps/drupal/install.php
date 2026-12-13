<?php
/**
 * Click Install: Drupal first-run setup (Drupal's own installer API, the same call that
 * `core/scripts/drupal install` and Drush make, with MariaDB instead of SQLite).
 * Runs as the site's Unix user inside the new Drupal folder.
 * Values arrive in the environment; a child PHP runs a fixed bootstrap that reads them
 * from its own environment, so no password is ever on a command line.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "Drupal setup did not finish\n");
        exit(5);
    }
});

function kl_env(string $k): string
{
    $v = getenv('KLOXO_' . $k);
    if ($v === false || $v === '') {
        fwrite(STDERR, "missing value: $k\n");
        exit(2);
    }

    return $v;
}

$dir = kl_env('TARGET_DIR');
$url = parse_url(kl_env('SITE_URL'));
$host = (string) ($url['host'] ?? '');
if ($host === '' || preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
    fwrite(STDERR, "bad site url\n");
    exit(2);
}
$dbHost = kl_env('DB_HOST');
$dbPort = '';
if (preg_match('/^(.+):(\d{1,5})$/', $dbHost, $m) === 1) {
    $dbHost = $m[1];
    $dbPort = $m[2];
}
if (!is_file($dir . '/core/includes/install.core.inc') || !is_file($dir . '/sites/default/default.settings.php')) {
    fwrite(STDERR, "Drupal's installer is missing from the download\n");
    exit(4);
}
if (is_file($dir . '/sites/default/settings.php')) {
    fwrite(STDERR, "this folder already holds a Drupal site\n");
    exit(4);
}
if (!copy($dir . '/sites/default/default.settings.php', $dir . '/sites/default/settings.php')) {
    fwrite(STDERR, "cannot create settings.php\n");
    exit(4);
}
chmod($dir . '/sites/default/settings.php', 0644);
chmod($dir . '/sites/default', 0755);

// Fixed code: no value is interpolated into it.
$boot = 'chdir(getenv("KD_DIR"));'
    . '$_SERVER["HTTP_HOST"] = $_SERVER["SERVER_NAME"] = getenv("KD_HOST"); $_SERVER["REMOTE_ADDR"] = "127.0.0.1";'
    . '$_SERVER["REQUEST_URI"] = "/"; $_SERVER["SCRIPT_NAME"] = "/index.php"; $_SERVER["SCRIPT_FILENAME"] = getenv("KD_DIR") . "/index.php";'
    . '$autoloader = require "autoload.php"; require_once "core/includes/install.core.inc";'
    . '$drv = "Drupal\\\\mysql\\\\Driver\\\\Database\\\\mysql";'
    . '$db = array("database" => getenv("KD_DB_NAME"), "username" => getenv("KD_DB_USER"), "password" => getenv("KD_DB_PASS"), "host" => getenv("KD_DB_HOST"), "prefix" => "");'
    . 'if (getenv("KD_DB_PORT") !== "") { $db["port"] = getenv("KD_DB_PORT"); }'
    . '$p = array("interactive" => false, "site_path" => "sites/default",'
    . '"parameters" => array("profile" => "standard", "langcode" => "en"),'
    . '"forms" => array("install_settings_form" => array("driver" => $drv, $drv => $db),'
    . '"install_configure_form" => array("site_name" => getenv("KD_SITE_NAME"), "site_mail" => getenv("KD_ADMIN_EMAIL"),'
    . '"account" => array("name" => getenv("KD_ADMIN_USER"), "mail" => getenv("KD_ADMIN_EMAIL"), "pass" => array("pass1" => getenv("KD_ADMIN_PASS"), "pass2" => getenv("KD_ADMIN_PASS"))),'
    . '"enable_update_status_module" => true, "enable_update_status_emails" => null)));'
    . 'install_drupal($autoloader, $p);';

$env = array(
    'PATH' => '/usr/local/bin:/usr/bin:/bin',
    'KD_DIR' => $dir,
    'KD_HOST' => $host,
    'KD_SITE_NAME' => kl_env('SITE_TITLE'),
    'KD_ADMIN_USER' => kl_env('ADMIN_USER'),
    'KD_ADMIN_PASS' => kl_env('ADMIN_PASS'),
    'KD_ADMIN_EMAIL' => kl_env('ADMIN_EMAIL'),
    'KD_DB_NAME' => kl_env('DB_NAME'),
    'KD_DB_USER' => kl_env('DB_USER'),
    'KD_DB_PASS' => kl_env('DB_PASS'),
    'KD_DB_HOST' => $dbHost,
    'KD_DB_PORT' => $dbPort,
);
chdir($dir);
$p = proc_open(
    array(PHP_BINARY, '-d', 'memory_limit=768M', '-d', 'display_errors=stderr', '-r', $boot),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir,
    $env
);
if (!is_resource($p)) {
    fwrite(STDERR, "cannot start the Drupal installer\n");
    exit(4);
}
$out = stream_get_contents($pipes[1]);
$err = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$rc = proc_close($p);
if ($rc !== 0) {
    $why = trim($err !== '' ? $err : $out);
    $lines = array_slice(array_filter(array_map('trim', preg_split('/\R/', $why) ?: array())), -3);
    fwrite(STDERR, 'Drupal installer failed: ' . implode(' | ', $lines) . "\n");
    exit(4);
}
$settings = (string) file_get_contents($dir . '/sites/default/settings.php');
if (strpos($settings, "'database' =>") === false || strpos($settings, 'hash_salt') === false) {
    fwrite(STDERR, "Drupal did not write its database settings\n");
    exit(4);
}

// Only answer to this site's own host names.
@chmod($dir . '/sites/default/settings.php', 0644);
$pattern = '^(www\\.)?' . preg_quote(preg_replace('/^www\./', '', $host), '/') . '$';
$line = "\n\$settings['trusted_host_patterns'] = [" . var_export($pattern, true) . "];\n";
if (file_put_contents($dir . '/sites/default/settings.php', $line, FILE_APPEND) === false) {
    fwrite(STDERR, "could not restrict the trusted host names\n");
    exit(4);
}
@chmod($dir . '/sites/default/settings.php', 0444);

$done = true;
exit(0);
