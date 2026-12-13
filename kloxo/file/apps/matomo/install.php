<?php
/**
 * Click Install: Matomo first-run setup.
 * Matomo has no command line installer, so this runs Matomo's own web installer against a
 * short-lived PHP built-in server that listens on 127.0.0.1 only. Every request must carry
 * a random token (a router file outside the web root refuses anything else), so another
 * user on the machine cannot reach the half-installed site; the server is always stopped.
 * Runs as the site's Unix user inside the new Matomo folder. Values arrive in the environment.
 * Exit codes: 0 ok, 2 missing value, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
$server = null;
$tmp = array();
$stop = static function () use (&$server, &$tmp): void {
    if (is_resource($server)) {
        @proc_terminate($server);
        for ($i = 0; $i < 20; $i++) {
            $st = proc_get_status($server);
            if (!$st['running']) {
                break;
            }
            usleep(100000);
        }
        $st = proc_get_status($server);
        if ($st['running']) {
            @proc_terminate($server, 9);
        }
        @proc_close($server);
        $server = null;
    }
    foreach ($tmp as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
};
register_shutdown_function(static function () use (&$done, $stop): void {
    $stop();
    if (!$done) {
        fwrite(STDERR, "Matomo setup did not finish\n");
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
$siteUrl = kl_env('SITE_URL');
$url = parse_url($siteUrl);
$host = (string) ($url['host'] ?? '');
if ($host === '' || preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
    kl_fail('bad site url');
}
$https = (($url['scheme'] ?? '') === 'https');
$hostHeader = $host . (isset($url['port']) ? ':' . (int) $url['port'] : '');
if (!is_file($dir . '/index.php') || !is_dir($dir . '/plugins/Installation')) {
    kl_fail("Matomo's installer is missing from the download");
}
if (is_file($dir . '/config/config.ini.php')) {
    kl_fail('this folder already holds a Matomo configuration');
}

// Router: the only job is to refuse requests without the token.
$token = bin2hex(random_bytes(16));
$router = tempnam(sys_get_temp_dir(), 'kmt-');
if ($router === false) {
    kl_fail('cannot create a temporary file');
}
$tmp[] = $router;
chmod($router, 0600);
file_put_contents($router, "<?php\nif ((\$_SERVER['HTTP_X_KLOXO_TOKEN'] ?? '') !== " . var_export($token, true)
    . ") { http_response_code(403); exit; }\nreturn false;\n");

$port = 0;
for ($try = 0; $try < 20 && $server === null; $try++) {
    $port = random_int(20000, 60000);
    $probe = @stream_socket_server('tcp://127.0.0.1:' . $port, $en, $es);
    if ($probe === false) {
        continue;
    }
    fclose($probe);
    $server = proc_open(
        array(PHP_BINARY, '-d', 'memory_limit=512M', '-d', 'max_execution_time=300', '-d', 'display_errors=0',
            '-S', '127.0.0.1:' . $port, '-t', $dir, $router),
        array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')),
        $pipes,
        $dir,
        array('PATH' => '/usr/local/bin:/usr/bin:/bin')
    );
}
if (!is_resource($server)) {
    kl_fail('cannot start the temporary installer server');
}
$up = false;
for ($i = 0; $i < 100; $i++) {
    $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
    if (is_resource($c)) {
        fclose($c);
        $up = true;
        break;
    }
    usleep(100000);
}
if (!$up) {
    kl_fail('the temporary installer server did not start');
}

$cookies = array();
/** @param array<string,string> $post @return array{0:int,1:string,2:string} status, redirect target, body */
$req = static function (string $query, ?array $post = null) use (&$cookies, $port, $token, $hostHeader): array {
    $headers = array('Host: ' . $hostHeader, 'X-Kloxo-Token: ' . $token, 'Accept: text/html');
    if ($cookies !== array()) {
        $pairs = array();
        foreach ($cookies as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $opts = array('method' => $post === null ? 'GET' : 'POST', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 280);
    if ($post !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post, '', '&');
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = @file_get_contents('http://127.0.0.1:' . $port . '/index.php?' . $query, false, stream_context_create(array('http' => $opts)));
    $status = 0;
    $loc = '';
    foreach ((array) ($http_response_header ?? array()) as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
            $status = (int) $m[1];
        } elseif (stripos($line, 'Location:') === 0) {
            $loc = trim(substr($line, 9));
        } elseif (stripos($line, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $line, $m) === 1) {
            if ($m[2] === 'deleted' || $m[2] === '') {
                unset($cookies[$m[1]]);
            } else {
                $cookies[$m[1]] = $m[2];
            }
        }
    }

    return array($status, $loc, $body === false ? '' : $body);
};
/** The first form error of an installer page, for a readable message. */
$why = static function (string $html): string {
    if (preg_match('/Please fix the following errors:(.*?)<\/(?:div|ul)>/s', $html, $m) === 1) {
        $t = trim(preg_replace('/\s+/', ' ', strip_tags($m[1])) ?? '');
        if ($t !== '') {
            return $t;
        }
    }

    return 'no error text';
};

// 1. Open the installer (creates the session cookie).
[$st] = $req('action=welcome');
if ($st !== 200) {
    kl_fail("Matomo's installer did not answer (HTTP $st)");
}

// 2. Database.
$dbHost = kl_env('DB_HOST');
[$st, $loc, $html] = $req('action=databaseSetup', array(
    'host' => $dbHost,
    'username' => kl_env('DB_USER'),
    'password' => kl_env('DB_PASS'),
    'dbname' => kl_env('DB_NAME'),
    'tables_prefix' => 'matomo_',
    'adapter' => extension_loaded('pdo_mysql') ? 'PDO\\MYSQL' : 'MYSQLI',
    'schema' => 'Mysql',
    'clientProtocol' => $https ? 'https' : 'http',
    'submit' => 'Next',
));
if ($st !== 302) {
    kl_fail('Matomo database step failed: ' . $why($html));
}

// 3. Tables.
[$st] = $req('action=tablesCreation');
if ($st !== 200) {
    kl_fail("Matomo could not create its tables (HTTP $st)");
}

// 4. Super user.
[$st, $loc, $html] = $req('action=setupSuperUser', array(
    'login' => kl_env('ADMIN_USER'),
    'password' => kl_env('ADMIN_PASS'),
    'password_bis' => kl_env('ADMIN_PASS'),
    'email' => kl_env('ADMIN_EMAIL'),
    'submit' => 'Next',
));
if ($st !== 302) {
    kl_fail('Matomo admin step failed: ' . $why($html));
}

// 5. First website.
[$st, $loc, $html] = $req('action=firstWebsiteSetup', array(
    'siteName' => kl_env('SITE_TITLE'),
    'url' => rtrim($siteUrl, '/'),
    'timezone' => 'UTC',
    'ecommerce' => '0',
    'submit' => 'Next',
));
if ($st !== 302) {
    kl_fail('Matomo website step failed: ' . $why($html));
}
$query = '';
if ($loc !== '' && preg_match('/\?(.*)$/', $loc, $m) === 1) {
    $query = $m[1];
}
if ($query !== '') {
    $req($query);   // tracking code page; nothing to submit
}

// 6. Finish: no GeoIP download during the install, keep IP anonymisation on.
[$st, $loc, $html] = $req('action=finished', array('anonymise_ip' => '1', 'submit' => 'Continue'));
if ($st !== 302) {
    kl_fail('Matomo final step failed: ' . $why($html));
}

$cfg = (string) @file_get_contents($dir . '/config/config.ini.php');
if ($cfg === '' || strpos($cfg, '[database]') === false || preg_match('/^installation_in_progress\s*=/m', $cfg) === 1) {
    kl_fail('Matomo did not finish its installation');
}
@chmod($dir . '/config/config.ini.php', 0640);
$stop();

$done = true;
exit(0);
