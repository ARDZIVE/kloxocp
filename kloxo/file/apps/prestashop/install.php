<?php
/**
 * Click Install: PrestaShop first-run setup.
 * The official download is a zip that contains the shop as a second zip.
 * This unpacks that inner zip inside the new folder, then runs PrestaShop's
 * own install/index_cli.php. Passwords stay in the environment: a child PHP
 * builds argv in memory, so they never reach `ps`.
 * Runs as the site's Unix user. Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "PrestaShop setup did not finish\n");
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

/** Unpack one zip under $dest. Refuses symlinks, absolute paths and ... */
function kl_unpack(string $zipPath, string $dest): void
{
    if (!class_exists('ZipArchive')) {
        kl_fail('PHP zip is missing');
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        kl_fail('cannot open the PrestaShop shop archive');
    }
    $bytes = 0;
    $files = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $opsys = 0;
        $attr = 0;
        $zip->getExternalAttributesIndex($i, $opsys, $attr);
        if ((($attr >> 16) & 0170000) === 0120000) {
            $zip->close();
            kl_fail('the shop archive contains a link');
        }
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) === 1) {
            $zip->close();
            kl_fail('the shop archive contains an unsafe path');
        }
        $target = $dest . '/' . $name;
        if (str_ends_with($name, '/')) {
            if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
                $zip->close();
                kl_fail('cannot create a shop folder');
            }
            continue;
        }
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $zip->close();
            kl_fail('cannot create a shop folder');
        }
        $in = $zip->getStream($name);
        if ($in === false) {
            $zip->close();
            kl_fail('cannot read the shop archive');
        }
        $out = fopen($target, 'wb');
        if ($out === false) {
            fclose($in);
            $zip->close();
            kl_fail('cannot write a shop file');
        }
        $wrote = stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        if ($wrote === false) {
            $zip->close();
            kl_fail('cannot write a shop file');
        }
        $bytes += (int) $wrote;
        $files++;
        if ($bytes > 838860800 || $files > 200000) {
            $zip->close();
            kl_fail('the shop archive is too large');
        }
        @chmod($target, 0644);
    }
    $zip->close();
}

$dir = kl_env('TARGET_DIR');
$url = parse_url(kl_env('SITE_URL'));
$host = (string) ($url['host'] ?? '');
if ($host === '' || preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
    kl_fail('bad site url');
}
$https = (($url['scheme'] ?? '') === 'https');
$base = (string) ($url['path'] ?? '/');
if ($base === '' || $base[0] !== '/') {
    $base = '/' . $base;
}
if (!str_ends_with($base, '/')) {
    $base .= '/';
}
$inner = $dir . '/prestashop.zip';
if (!is_file($inner)) {
    kl_fail("PrestaShop's shop archive is missing from the download");
}
if (is_file($dir . '/app/config/parameters.php')) {
    kl_fail('this folder already holds a PrestaShop');
}
kl_unpack($inner, $dir);
@unlink($inner);
if (!is_file($dir . '/install/index_cli.php') || !is_file($dir . '/index.php')) {
    kl_fail("PrestaShop's installer is missing from the download");
}

$dbHost = kl_env('DB_HOST');
$dbPort = '';
if (preg_match('/^(.+):(\d{1,5})$/', $dbHost, $m) === 1) {
    $dbHost = $m[1];
    $dbPort = $m[2];
}
$server = $dbPort === '' ? $dbHost : $dbHost . ':' . $dbPort;

// Fixed code: no value is interpolated into it.
$boot = '$a = array("install/index_cli.php",'
    . '"--language=en", "--timezone=UTC", "--country=us", "--fixtures=0", "--rewrite=1",'
    . '"--firstname=Admin", "--lastname=Shop", "--prefix=ps_");'
    . '$a[] = "--domain=" . getenv("KP_DOMAIN");'
    . '$a[] = "--base_uri=" . getenv("KP_BASE");'
    . '$a[] = "--name=" . getenv("KP_NAME");'
    . '$a[] = "--email=" . getenv("KP_EMAIL");'
    . '$a[] = "--password=" . getenv("KP_PASS");'
    . '$a[] = "--db_server=" . getenv("KP_DB_HOST");'
    . '$a[] = "--db_name=" . getenv("KP_DB_NAME");'
    . '$a[] = "--db_user=" . getenv("KP_DB_USER");'
    . '$a[] = "--db_password=" . getenv("KP_DB_PASS");'
    . '$a[] = "--ssl=" . getenv("KP_SSL");'
    . '$_SERVER["argv"] = $argv = $a; $_SERVER["argc"] = $argc = count($a);'
    . 'chdir(getenv("KP_DIR")); require "install/index_cli.php";';

$p = proc_open(
    array(PHP_BINARY, '-d', 'memory_limit=1024M', '-d', 'display_errors=stderr', '-r', $boot),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir,
    array(
        'PATH' => '/usr/local/bin:/usr/bin:/bin',
        'KP_DIR' => $dir,
        'KP_DOMAIN' => $host,
        'KP_BASE' => $base,
        'KP_NAME' => kl_env('SITE_TITLE'),
        'KP_EMAIL' => kl_env('ADMIN_EMAIL'),
        'KP_PASS' => kl_env('ADMIN_PASS'),
        'KP_DB_HOST' => $server,
        'KP_DB_NAME' => kl_env('DB_NAME'),
        'KP_DB_USER' => kl_env('DB_USER'),
        'KP_DB_PASS' => kl_env('DB_PASS'),
        'KP_SSL' => $https ? '1' : '0',
    )
);
if (!is_resource($p)) {
    kl_fail('cannot start the PrestaShop installer');
}
$out = stream_get_contents($pipes[1]);
$err = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$rc = proc_close($p);
$cfg = $dir . '/app/config/parameters.php';
if ($rc !== 0 || !is_file($cfg)) {
    $why = trim($err !== '' ? $err : (string) $out);
    $lines = array_slice(array_filter(array_map('trim', preg_split('/\R/', $why) ?: array())), -4);
    kl_fail('PrestaShop installer failed: ' . ($lines === array() ? 'exit ' . $rc : implode(' | ', $lines)));
}
@chmod($cfg, 0640);

$done = true;
exit(0);
