<?php
/**
 * Click Install: Nextcloud first-run setup (Nextcloud's own `occ maintenance:install`).
 * Runs as the site's Unix user inside the new Nextcloud folder.
 * Values arrive in the environment. occ reads its options from argv only, so a child PHP is
 * started with a fixed bootstrap that builds argv in memory from its own environment
 * (the passwords never reach `ps`). The data folder lives outside the web root.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "Nextcloud setup did not finish\n");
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

/** @param array<int,string> $args @param array<string,string> $env */
function kl_run(string $dir, array $args, array $env, int $fail): string
{
    $p = proc_open(
        array_merge(array(PHP_BINARY, '-d', 'memory_limit=1024M', '-d', 'display_errors=stderr'), $args),
        array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes,
        $dir,
        array('PATH' => '/usr/local/bin:/usr/bin:/bin') + $env
    );
    if (!is_resource($p)) {
        fwrite(STDERR, "cannot start Nextcloud's occ\n");
        exit($fail);
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($p);
    if ($rc !== 0) {
        $why = trim($err !== '' ? $err : $out);
        $lines = array_slice(array_filter(array_map('trim', preg_split('/\R/', $why) ?: array())), -3);
        fwrite(STDERR, 'Nextcloud failed: ' . implode(' | ', $lines) . "\n");
        exit($fail);
    }

    return $out;
}

$dir = kl_env('TARGET_DIR');
$private = kl_env('PRIVATE_DIR');
$url = parse_url(kl_env('SITE_URL'));
$host = (string) ($url['host'] ?? '');
if ($host === '') {
    fwrite(STDERR, "bad site url\n");
    exit(2);
}
$https = (($url['scheme'] ?? '') === 'https');
$hostPort = $host . (isset($url['port']) ? ':' . (int) $url['port'] : '');
$base = rtrim((string) ($url['path'] ?? ''), '/');
if (!is_file($dir . '/occ')) {
    fwrite(STDERR, "occ is missing from the download\n");
    exit(4);
}
if (is_file($dir . '/config/config.php') && strpos((string) file_get_contents($dir . '/config/config.php'), 'installed') !== false) {
    fwrite(STDERR, "this folder already holds a Nextcloud\n");
    exit(4);
}
$data = rtrim($private, '/') . '/data';
if (!is_dir($data) && !mkdir($data, 0770, true)) {
    fwrite(STDERR, "cannot create the data folder\n");
    exit(4);
}
// Nextcloud refuses a data folder reached through a symlink (some hosts link /home elsewhere).
$data = realpath($data);
if ($data === false) {
    fwrite(STDERR, "cannot resolve the data folder\n");
    exit(4);
}

// Fixed code: no value is interpolated into it.
$boot = '$k = array("database-name"=>"DB_NAME","database-host"=>"DB_HOST","database-user"=>"DB_USER","database-pass"=>"DB_PASS",'
    . '"admin-user"=>"ADMIN_USER","admin-pass"=>"ADMIN_PASS","admin-email"=>"ADMIN_EMAIL","data-dir"=>"DATA_DIR");'
    . '$a = array("occ", "maintenance:install", "--no-interaction", "--no-warnings", "--database=mysql");'
    . 'foreach ($k as $o => $e) { $a[] = "--" . $o . "=" . getenv("KN_" . $e); }'
    . '$_SERVER["argv"] = $argv = $a; $_SERVER["argc"] = $argc = count($a);'
    . 'chdir(getenv("KN_DIR")); require "occ";';

kl_run($dir, array('-r', $boot), array(
    'KN_DIR' => $dir,
    'KN_DB_NAME' => kl_env('DB_NAME'),
    'KN_DB_HOST' => kl_env('DB_HOST'),
    'KN_DB_USER' => kl_env('DB_USER'),
    'KN_DB_PASS' => kl_env('DB_PASS'),
    'KN_ADMIN_USER' => kl_env('ADMIN_USER'),
    'KN_ADMIN_PASS' => kl_env('ADMIN_PASS'),
    'KN_ADMIN_EMAIL' => kl_env('ADMIN_EMAIL'),
    'KN_DATA_DIR' => $data,
), 4);

if (!is_file($dir . '/config/config.php') || strpos((string) file_get_contents($dir . '/config/config.php'), "'installed' => true") === false) {
    fwrite(STDERR, "Nextcloud did not finish installing\n");
    exit(4);
}

// Make the new domain a trusted one and fix the address the CLI/cron use.
$set = static function (array $a) use ($dir): void {
    kl_run($dir, array_merge(array('occ', 'config:system:set', '--no-warnings'), $a), array(), 4);
};
$set(array('trusted_domains', '0', '--value=' . $host));
$set(array('overwrite.cli.url', '--value=' . ($https ? 'https' : 'http') . '://' . $hostPort . $base . '/'));
if ($https) {
    $set(array('overwriteprotocol', '--value=https'));
}
@chmod($dir . '/config/config.php', 0640);

$done = true;
exit(0);
