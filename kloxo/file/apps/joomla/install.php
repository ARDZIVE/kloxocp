<?php
/**
 * Click Install: Joomla first-run setup (Joomla's own command line installer).
 * Runs as the site's Unix user inside the new Joomla folder.
 * Values arrive in the environment, never on a command line: Joomla's installer only
 * reads options from argv, so a child PHP is started with a fixed bootstrap that builds
 * argv in memory from its own environment (the passwords never reach `ps`).
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "Joomla setup did not finish\n");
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
$vals = array(
    'site-name' => kl_env('SITE_TITLE'),
    'admin-user' => kl_env('ADMIN_USER'),
    'admin-username' => kl_env('ADMIN_USER'),
    'admin-password' => kl_env('ADMIN_PASS'),
    'admin-email' => kl_env('ADMIN_EMAIL'),
    'db-host' => kl_env('DB_HOST'),
    'db-user' => kl_env('DB_USER'),
    'db-pass' => kl_env('DB_PASS'),
    'db-name' => kl_env('DB_NAME'),
);
if (!is_file($dir . '/installation/joomla.php')) {
    fwrite(STDERR, "Joomla's installer is missing from the download\n");
    exit(4);
}

// Fixed code: no value is interpolated into it.
$boot = '$a = array("installation/joomla.php", "install", "--no-interaction", "--db-type=mysqli", "--db-prefix=jml_", "--db-encryption=0");'
    . 'foreach (array("site-name","admin-user","admin-username","admin-password","admin-email","db-host","db-user","db-pass","db-name") as $k) {'
    . '$a[] = "--" . $k . "=" . getenv("KJ_" . strtoupper(str_replace("-", "_", $k))); }'
    . '$_SERVER["argv"] = $argv = $a; $_SERVER["argc"] = $argc = count($a);'
    . 'chdir(getenv("KJ_DIR")); require "installation/joomla.php";';

$env = array('PATH' => '/usr/local/bin:/usr/bin:/bin', 'KJ_DIR' => $dir);
foreach ($vals as $k => $v) {
    $env['KJ_' . strtoupper(str_replace('-', '_', $k))] = $v;
}
chdir($dir);
$p = proc_open(
    array(PHP_BINARY, '-d', 'memory_limit=512M', '-d', 'display_errors=stderr', '-r', $boot),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir,
    $env
);
if (!is_resource($p)) {
    fwrite(STDERR, "cannot start the Joomla installer\n");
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
    fwrite(STDERR, 'Joomla installer failed: ' . implode(' | ', $lines) . "\n");
    exit(4);
}
if (!is_file($dir . '/configuration.php') || filesize($dir . '/configuration.php') < 200) {
    fwrite(STDERR, "Joomla did not write its configuration.php\n");
    exit(4);
}
@chmod($dir . '/configuration.php', 0640);

$done = true;
exit(0);
