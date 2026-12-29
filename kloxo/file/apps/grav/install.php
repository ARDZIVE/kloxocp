<?php
/**
 * Click Install: Grav first-run setup. Writes the site title and the first
 * admin account. Runs as the site's Unix user inside the new Grav folder.
 * Values arrive in the environment, never on the command line.
 * Exit codes: 0 ok, 2 missing value, 4 write error, 5 did not finish.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$done = false;
register_shutdown_function(static function () use (&$done): void {
    if (!$done) {
        fwrite(STDERR, "Grav setup did not finish\n");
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

function kl_yaml(string $value): string
{
    return "'" . str_replace("'", "''", $value) . "'";
}

function kl_write(string $file, string $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        fwrite(STDERR, "cannot create $dir\n");
        exit(4);
    }
    if (file_put_contents($file, $data) === false) {
        fwrite(STDERR, "cannot write $file\n");
        exit(4);
    }
    chmod($file, 0640);
}

$dir = kl_env('TARGET_DIR');
$title = kl_env('SITE_TITLE');
$user = kl_env('ADMIN_USER');
$email = kl_env('ADMIN_EMAIL');
$pass = kl_env('ADMIN_PASS');

if (!is_file($dir . '/index.php')) {
    fwrite(STDERR, "Grav files are missing\n");
    exit(4);
}
if (preg_match('/^[a-z][a-z0-9._-]{2,29}$/', $user) !== 1) {
    fwrite(STDERR, "admin username is not valid\n");
    exit(4);
}

kl_write(
    $dir . '/user/config/site.yaml',
    'title: ' . kl_yaml($title) . "\n"
    . "author:\n"
    . '  name: ' . kl_yaml($user) . "\n"
    . '  email: ' . kl_yaml($email) . "\n"
    . "metadata:\n"
    . "  description: ''\n"
);

$hash = password_hash($pass, PASSWORD_DEFAULT);
if (!is_string($hash) || $hash === '') {
    fwrite(STDERR, "cannot hash the admin password\n");
    exit(4);
}

kl_write(
    $dir . '/user/accounts/' . $user . '.yaml',
    'email: ' . kl_yaml($email) . "\n"
    . 'fullname: ' . kl_yaml($user) . "\n"
    . "title: Administrator\n"
    . "state: enabled\n"
    . "access:\n"
    . "  admin:\n"
    . "    login: true\n"
    . "    super: true\n"
    . "  api:\n"
    . "    login: true\n"
    . "    super: true\n"
    . "  site:\n"
    . "    login: true\n"
    . 'hashed_password: ' . kl_yaml($hash) . "\n"
);

$done = true;
exit(0);
