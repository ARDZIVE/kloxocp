<?php
/**
 * Click Install: MediaWiki first-run setup (MediaWiki's own command line installer).
 * Runs as the site's Unix user inside the new MediaWiki folder.
 * Values arrive in the environment; the two passwords go to the installer through
 * 0600 temporary files (--passfile, --dbpassfile), never on a command line, and the
 * files are always removed.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
$tmp = array();
register_shutdown_function(static function () use (&$done, &$tmp): void {
    foreach ($tmp as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    if (!$done) {
        fwrite(STDERR, "MediaWiki setup did not finish\n");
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

function kl_secret_file(string $value, array &$tmp): string
{
    $f = tempnam(sys_get_temp_dir(), 'kmw-');
    if ($f === false) {
        fwrite(STDERR, "cannot create a temporary file\n");
        exit(4);
    }
    $tmp[] = $f;
    chmod($f, 0600);
    if (file_put_contents($f, $value) === false) {
        fwrite(STDERR, "cannot write a temporary file\n");
        exit(4);
    }

    return $f;
}

$dir = kl_env('TARGET_DIR');
$url = parse_url(kl_env('SITE_URL'));
$path = rtrim((string) ($url['path'] ?? ''), '/');   // '' for a site at the domain root
$scheme = (($url['scheme'] ?? '') === 'https') ? 'https' : 'http';
$server = $scheme . '://' . (string) ($url['host'] ?? '') . (isset($url['port']) ? ':' . (int) $url['port'] : '');
if (($url['host'] ?? '') === '') {
    fwrite(STDERR, "bad site url\n");
    exit(2);
}
$email = kl_env('ADMIN_EMAIL');
if (!is_file($dir . '/maintenance/run.php')) {
    fwrite(STDERR, "MediaWiki's installer is missing from the download\n");
    exit(4);
}
if (is_file($dir . '/LocalSettings.php')) {
    fwrite(STDERR, "this folder already holds a MediaWiki\n");
    exit(4);
}

$passFile = kl_secret_file(kl_env('ADMIN_PASS'), $tmp);
$dbPassFile = kl_secret_file(kl_env('DB_PASS'), $tmp);

chdir($dir);
$p = proc_open(
    array(
        PHP_BINARY, '-d', 'memory_limit=512M', 'maintenance/run.php', 'install',
        '--dbtype', 'mysql',
        '--dbserver', kl_env('DB_HOST'),
        '--dbname', kl_env('DB_NAME'),
        '--dbuser', kl_env('DB_USER'),
        '--dbpassfile', $dbPassFile,
        '--dbprefix', '',
        '--confpath', $dir,
        '--server', $server,
        '--scriptpath', $path,
        '--lang', 'en',
        '--passfile', $passFile,
        kl_env('SITE_TITLE'),
        kl_env('ADMIN_USER'),
    ),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir
);
if (!is_resource($p)) {
    fwrite(STDERR, "cannot start the MediaWiki installer\n");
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
    fwrite(STDERR, 'MediaWiki installer failed: ' . implode(' | ', $lines) . "\n");
    exit(4);
}
if (!is_file($dir . '/LocalSettings.php') || filesize($dir . '/LocalSettings.php') < 200) {
    fwrite(STDERR, "MediaWiki did not write its LocalSettings.php\n");
    exit(4);
}

// The installer has no email option: put the address on the admin account and in the settings.
$ls = (string) file_get_contents($dir . '/LocalSettings.php');
$ls = preg_replace('/^\$wgEmergencyContact = .*;$/m', '$wgEmergencyContact = ' . var_export($email, true) . ';', $ls) ?? $ls;
$ls = preg_replace('/^\$wgPasswordSender = .*;$/m', '$wgPasswordSender = ' . var_export($email, true) . ';', $ls) ?? $ls;
if (strpos($ls, '<?php') !== 0 || file_put_contents($dir . '/LocalSettings.php', $ls) === false) {
    fwrite(STDERR, "could not update LocalSettings.php\n");
    exit(4);
}
@chmod($dir . '/LocalSettings.php', 0640);
$q = proc_open(
    array(PHP_BINARY, 'maintenance/run.php', 'resetUserEmail', '--no-reset-password', kl_env('ADMIN_USER'), $email),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $qp,
    $dir
);
if (is_resource($q)) {
    stream_get_contents($qp[1]);
    stream_get_contents($qp[2]);
    fclose($qp[1]);
    fclose($qp[2]);
    if (proc_close($q) !== 0) {
        fwrite(STDERR, "note: could not set the admin email address\n");
    }
}

$done = true;
exit(0);
