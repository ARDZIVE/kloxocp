<?php
/**
 * Click Install: phpBB first-run setup (phpBB's own command line installer).
 * Runs as the site's Unix user inside the new phpBB folder.
 * Values arrive in the environment, never on the command line; the installer's
 * config file (it holds the passwords) is a 0600 temporary file that is always removed.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
$cfg = '';
register_shutdown_function(static function () use (&$done, &$cfg): void {
    if ($cfg !== '' && is_file($cfg)) {
        @unlink($cfg);
    }
    if (!$done) {
        fwrite(STDERR, "phpBB setup did not finish\n");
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

function kl_q(string $v): string
{
    return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

$dir = kl_env('TARGET_DIR');
$url = parse_url(kl_env('SITE_URL'));
$host = (string) ($url['host'] ?? '');
if ($host === '') {
    fwrite(STDERR, "bad site url\n");
    exit(2);
}
$https = (($url['scheme'] ?? '') === 'https');
$port = (int) ($url['port'] ?? ($https ? 443 : 80));
$path = (string) ($url['path'] ?? '/');
if ($path === '' || $path[0] !== '/') {
    $path = '/' . $path;
}
$path = rtrim($path, '/') . '/';
$script = rtrim($path, '/');
$script = $script === '' ? '/' : $script;

$dbhost = kl_env('DB_HOST');
$dbport = '';
if (preg_match('/^(.+):(\d{1,5})$/', $dbhost, $m) === 1) {
    $dbhost = $m[1];
    $dbport = $m[2];
}

$yaml = "installer:\n"
    . "    admin:\n"
    . '        name: ' . kl_q(kl_env('ADMIN_USER')) . "\n"
    . '        password: ' . kl_q(kl_env('ADMIN_PASS')) . "\n"
    . '        email: ' . kl_q(kl_env('ADMIN_EMAIL')) . "\n"
    . "    board:\n"
    . "        lang: en\n"
    . '        name: ' . kl_q(kl_env('SITE_TITLE')) . "\n"
    . "        description: \"Discussion board\"\n"
    . "    database:\n"
    . "        dbms: mysqli\n"
    . '        dbhost: ' . kl_q($dbhost) . "\n"
    . '        dbport: ' . ($dbport === '' ? '~' : kl_q($dbport)) . "\n"
    . '        dbuser: ' . kl_q(kl_env('DB_USER')) . "\n"
    . '        dbpasswd: ' . kl_q(kl_env('DB_PASS')) . "\n"
    . '        dbname: ' . kl_q(kl_env('DB_NAME')) . "\n"
    . "        table_prefix: phpbb_\n"
    . "    email:\n"
    . "        enabled: true\n"
    . "        smtp_delivery: false\n"
    . "        smtp_host: ~\n"
    . "        smtp_port: ~\n"
    . "        smtp_auth: ~\n"
    . "        smtp_user: ~\n"
    . "        smtp_pass: ~\n"
    . "    server:\n"
    . '        cookie_secure: ' . ($https ? 'true' : 'false') . "\n"
    . '        server_protocol: ' . ($https ? 'https://' : 'http://') . "\n"
    . "        force_server_vars: false\n"
    . '        server_name: ' . kl_q($host) . "\n"
    . '        server_port: ' . $port . "\n"
    . '        script_path: ' . kl_q($script) . "\n"
    . "    extensions: []\n";

$cfg = tempnam(sys_get_temp_dir(), 'kphpbb-');
if ($cfg === false) {
    fwrite(STDERR, "cannot create a temporary file\n");
    exit(4);
}
chmod($cfg, 0600);
if (file_put_contents($cfg, $yaml) === false) {
    fwrite(STDERR, "cannot write the installer settings\n");
    exit(4);
}

chdir($dir);
$p = proc_open(
    array(PHP_BINARY, '-d', 'memory_limit=512M', 'install/phpbbcli.php', 'install', $cfg),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    $dir
);
if (!is_resource($p)) {
    fwrite(STDERR, "cannot start the phpBB installer\n");
    exit(4);
}
$out = stream_get_contents($pipes[1]);
$err = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$rc = proc_close($p);
@unlink($cfg);
if ($rc !== 0) {
    $why = trim($err !== '' ? $err : $out);
    $lines = array_slice(array_filter(array_map('trim', preg_split('/\R/', $why) ?: array())), -2);
    fwrite(STDERR, 'phpBB installer failed: ' . implode(' | ', $lines) . "\n");
    exit(4);
}
if (!is_file($dir . '/config.php') || filesize($dir . '/config.php') < 100) {
    fwrite(STDERR, "phpBB did not write its config.php\n");
    exit(4);
}

$done = true;
exit(0);
