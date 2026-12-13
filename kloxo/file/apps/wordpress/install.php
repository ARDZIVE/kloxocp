<?php
/**
 * Click Install: WordPress first-run setup (what wp-admin/install.php does).
 * Runs as the site's Unix user inside the new WordPress folder.
 * Values arrive in the environment, never on the command line.
 * Exit codes: 0 ok, 2 missing value, 3 already installed, 4 install error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "WordPress setup did not finish\n");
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
$url = rtrim(kl_env('SITE_URL'), '/');
$parts = parse_url($url);
$host = (string) ($parts['host'] ?? '');
if ($host === '') {
    fwrite(STDERR, "bad site url\n");
    exit(2);
}
$_SERVER['HTTP_HOST'] = $host;
$_SERVER['SERVER_NAME'] = $host;
$_SERVER['REQUEST_URI'] = ($parts['path'] ?? '') . '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
if (($parts['scheme'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

define('WP_INSTALLING', true);
chdir($dir);
require $dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if (is_blog_installed()) {
    fwrite(STDERR, "WordPress is already installed in this database\n");
    exit(3);
}

$result = wp_install(
    kl_env('SITE_TITLE'),
    kl_env('ADMIN_USER'),
    kl_env('ADMIN_EMAIL'),
    true,
    '',
    kl_env('ADMIN_PASS')
);
if (is_wp_error($result)) {
    fwrite(STDERR, 'WordPress install error: ' . $result->get_error_message() . "\n");
    exit(4);
}
update_option('siteurl', $url);
update_option('home', $url);

$done = true;
exit(0);
