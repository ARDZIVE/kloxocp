<?php
/**
 * Click Install: Moodle first-run setup (Moodle's own admin/cli/install.php).
 * Runs as the site's Unix user inside the new Moodle folder.
 * Values arrive in the environment. The installer reads options from argv only,
 * so a child PHP builds argv in memory from its own environment.
 * The data folder lives outside the web root. The panel later points the site
 * at public/, so config.php and admin/cli stay outside the document root.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "Moodle setup did not finish\n");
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

function kl_fail(string $msg): void
{
    fwrite(STDERR, $msg . "\n");
    exit(4);
}

$dir = kl_env('TARGET_DIR');
$private = kl_env('PRIVATE_DIR');
$url = parse_url(kl_env('SITE_URL'));
$host = (string) ($url['host'] ?? '');
if ($host === '' || preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
    kl_fail('bad site url');
}
if (!is_file($dir . '/admin/cli/install.php') || !is_file($dir . '/public/index.php') || !is_file($dir . '/config-dist.php')) {
    kl_fail("Moodle's installer is missing from the download");
}
if (is_file($dir . '/config.php')) {
    kl_fail('this folder already holds a Moodle');
}
$data = rtrim($private, '/') . '/moodledata';
if (!is_dir($data) && !mkdir($data, 0770, true)) {
    kl_fail('cannot create the data folder');
}
$data = realpath($data);
if ($data === false) {
    kl_fail('cannot resolve the data folder');
}

$dbHost = kl_env('DB_HOST');
$dbPort = '';
if (preg_match('/^(.+):(\d{1,5})$/', $dbHost, $m) === 1) {
    $dbHost = $m[1];
    $dbPort = $m[2];
}
$title = kl_env('SITE_TITLE');
$short = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $title));
if ($short === '') {
    $short = 'moodle';
}
$short = substr($short, 0, 20);
$www = rtrim(kl_env('SITE_URL'), '/');

// Fixed code: no value is interpolated into it.
$boot = '$a = array("admin/cli/install.php", "--non-interactive", "--agree-license", "--lang=en", "--dbtype=mariadb", "--prefix=mdl_");'
    . '$a[] = "--wwwroot=" . getenv("KM_WWW");'
    . '$a[] = "--dataroot=" . getenv("KM_DATA");'
    . '$a[] = "--dbhost=" . getenv("KM_DB_HOST");'
    . 'if (getenv("KM_DB_PORT") !== false && getenv("KM_DB_PORT") !== "") { $a[] = "--dbport=" . getenv("KM_DB_PORT"); }'
    . '$a[] = "--dbname=" . getenv("KM_DB_NAME");'
    . '$a[] = "--dbuser=" . getenv("KM_DB_USER");'
    . '$a[] = "--dbpass=" . getenv("KM_DB_PASS");'
    . '$a[] = "--fullname=" . getenv("KM_TITLE");'
    . '$a[] = "--shortname=" . getenv("KM_SHORT");'
    . '$a[] = "--adminuser=" . getenv("KM_ADMIN");'
    . '$a[] = "--adminpass=" . getenv("KM_PASS");'
    . '$a[] = "--adminemail=" . getenv("KM_EMAIL");'
    . '$_SERVER["argv"] = $argv = $a; $_SERVER["argc"] = $argc = count($a);'
    . 'chdir(getenv("KM_DIR")); require "admin/cli/install.php";';

$p = proc_open(
    array(PHP_BINARY, '-d', 'memory_limit=1024M', '-d', 'max_input_vars=5000', '-d', 'display_errors=stderr', '-r', $boot),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir,
    array(
        'PATH' => '/usr/local/bin:/usr/bin:/bin',
        'KM_DIR' => $dir,
        'KM_WWW' => $www,
        'KM_DATA' => $data,
        'KM_DB_HOST' => $dbHost,
        'KM_DB_PORT' => $dbPort,
        'KM_DB_NAME' => kl_env('DB_NAME'),
        'KM_DB_USER' => kl_env('DB_USER'),
        'KM_DB_PASS' => kl_env('DB_PASS'),
        'KM_TITLE' => $title,
        'KM_SHORT' => $short,
        'KM_ADMIN' => kl_env('ADMIN_USER'),
        'KM_PASS' => kl_env('ADMIN_PASS'),
        'KM_EMAIL' => kl_env('ADMIN_EMAIL'),
    )
);
if (!is_resource($p)) {
    kl_fail('cannot start the Moodle installer');
}
$out = stream_get_contents($pipes[1]);
$err = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$rc = proc_close($p);
if ($rc !== 0 || !is_file($dir . '/config.php')) {
    $why = trim(((string) $out) . "\n" . ((string) $err));
    $lines = array_slice(array_filter(array_map('trim', preg_split('/\R/', $why) ?: array())), -6);
    kl_fail('Moodle installer failed: ' . ($lines === array() ? 'exit ' . $rc : implode(' | ', $lines)));
}
@chmod($dir . '/config.php', 0640);

$done = true;
exit(0);
