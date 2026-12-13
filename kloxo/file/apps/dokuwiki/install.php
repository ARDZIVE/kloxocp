<?php
/**
 * Click Install: DokuWiki first-run setup (what DokuWiki's install.php does,
 * with the settings and page data kept OUTSIDE the web root so a web server
 * with no DokuWiki-specific rules cannot serve conf/users.auth.php).
 * Runs as the site's Unix user inside the new DokuWiki folder.
 * Values arrive in the environment, never on the command line.
 * Exit codes: 0 ok, 2 missing value, 4 write error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "DokuWiki setup did not finish\n");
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

function kl_copy(string $from, string $to): void
{
    if (is_link($from)) {
        return;
    }
    if (is_dir($from)) {
        if (!is_dir($to) && !mkdir($to, 0700, true)) {
            fwrite(STDERR, "cannot create $to\n");
            exit(4);
        }
        foreach (scandir($from) as $n) {
            if ($n !== '.' && $n !== '..') {
                kl_copy($from . '/' . $n, $to . '/' . $n);
            }
        }

        return;
    }
    if (!copy($from, $to)) {
        fwrite(STDERR, "cannot copy $from\n");
        exit(4);
    }
    chmod($to, 0600);
}

function kl_write(string $file, string $data, int $mode = 0600): void
{
    if (file_put_contents($file, $data) === false) {
        fwrite(STDERR, "cannot write $file\n");
        exit(4);
    }
    chmod($file, $mode);
}

$dir = kl_env('TARGET_DIR');
$priv = kl_env('PRIVATE_DIR');
$title = kl_env('SITE_TITLE');
$user = kl_env('ADMIN_USER');
$email = kl_env('ADMIN_EMAIL');
$pass = kl_env('ADMIN_PASS');

// settings and pages live outside the web root
kl_copy($dir . '/conf', $priv . '/conf');
kl_copy($dir . '/data', $priv . '/data');
kl_write(
    $dir . '/inc/preload.php',
    "<?php\n// Written by Kloxo CP Click Install: settings are outside the web root.\n"
    . "if (!defined('DOKU_CONF')) define('DOKU_CONF', " . var_export($priv . '/conf/', true) . ");\n",
    0644
);

$now = date('r');
kl_write(
    $priv . '/conf/local.php',
    "<?php\n// Written by Kloxo CP Click Install on $now\n"
    . '$conf[\'title\'] = ' . var_export($title, true) . ";\n"
    . "\$conf['lang'] = 'en';\n"
    . '$conf[\'savedir\'] = ' . var_export($priv . '/data', true) . ";\n"
    . "\$conf['useacl'] = 1;\n"
    . "\$conf['superuser'] = '@admin';\n"
    . "\$conf['disableactions'] = 'register';\n"
);
kl_write(
    $priv . '/conf/users.auth.php',
    "# users.auth.php\n# <?php exit()?>\n# Don't modify the lines above\n#\n# Userfile\n#\n"
    . "# login:passwordhash:Real Name:email:groups,comma,separated\n\n"
    . implode(':', array($user, password_hash($pass, PASSWORD_BCRYPT), $user, $email, 'admin,user')) . "\n"
);
kl_write(
    $priv . '/conf/acl.auth.php',
    "# acl.auth.php\n# <?php exit()?>\n# Don't modify the lines above\n#\n# Access Control Lists\n#\n"
    . "# Public wiki: everyone reads, registered users write.\n"
    . "*               @ALL          1\n*               @user         8\n"
);
kl_write(
    $priv . '/conf/plugins.local.php',
    "<?php\n\$plugins['authad']    = 0;\n\$plugins['authldap']  = 0;\n\$plugins['authmysql'] = 0;\n\$plugins['authpgsql'] = 0;\n"
);

$done = true;
exit(0);
