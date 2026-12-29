<?php
declare(strict_types=1);

/**
 * Click Install: one-step install of open-source web apps (WordPress, ...) into
 * a customer's domain, subdomain or folder.
 *
 * Design (see kloxo_apps_worker.php for the part that runs as the customer):
 *  - The catalog is a set of manifests shipped in the repo (file/apps/<id>/).
 *    Each pins an https download URL and its SHA-256. There is no remote
 *    catalog and no customer-supplied script or URL.
 *  - Root side (this file): validate the form, check the site's PHP, download
 *    once into a root-owned cache and verify, create the MariaDB database,
 *    render the config templates, then hand a job to the worker, which runs as
 *    the site's Unix user. On any failure the database is dropped and the
 *    worker has already removed what it placed.
 *  - Secrets (DB password, admin password) reach the setup script only through
 *    the process environment and a 0400 job file; never argv, never the registry.
 *
 * The panel page and job runner are kloxo_apps_ui.php and kloxo_apps_jobs.php.
 * Everything external (download, MariaDB, process spawn, PHP probe) is
 * injectable through $deps so it is testable.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

require_once __DIR__ . '/kloxo_apps_worker.php';

final class KloxoAppsManifest
{
    /** Variables the installer defines itself; manifest fields/generators may not reuse them. */
    public const SYSTEM_VARS = array(
        'db_name', 'db_user', 'db_pass', 'db_host', 'domain', 'site_url',
        'site_host', 'site_path', 'docroot', 'target_dir', 'private_dir',
    );

    public const CATEGORIES = array('cms', 'blog', 'shop', 'forum', 'cloud', 'analytics', 'wiki', 'learning', 'tools');

    private static function bad(string $why): KloxoAppsException
    {
        return new KloxoAppsException('Invalid app manifest: ' . $why, 'bad_manifest');
    }

    private static function str(array $m, string $key, string $pattern, bool $required = true, string $default = ''): string
    {
        $v = $m[$key] ?? ($required ? null : $default);
        if (!is_string($v) || ($v === '' && $required) || ($v !== '' && preg_match($pattern, $v) !== 1)) {
            throw self::bad($key);
        }

        return $v;
    }

    /**
     * @param array<string,mixed> $m decoded manifest.json
     * @return array<string,mixed> normalised manifest
     */
    public static function validate(array $m): array
    {
        $out = array();
        $out['id'] = self::str($m, 'id', '/^[a-z][a-z0-9-]{1,30}$/');
        $out['name'] = self::str($m, 'name', '/^[\p{L}\p{N} ._+-]{1,60}$/u');
        $out['category'] = self::str($m, 'category', '/^[a-z]{2,20}$/');
        if (!in_array($out['category'], self::CATEGORIES, true)) {
            throw self::bad('category');
        }
        $out['version'] = self::str($m, 'version', '/^[0-9][A-Za-z0-9._-]{0,30}$/');
        $out['description'] = self::str($m, 'description', '/^[^\x00-\x1f]{1,300}$/u');
        $out['homepage'] = self::str($m, 'homepage', '#^https://[A-Za-z0-9.-]+(/[A-Za-z0-9._~/%?=&-]*)?$#');
        $out['license'] = self::str($m, 'license', '/^[A-Za-z0-9.+ -]{1,60}$/');
        $out['icon'] = self::str($m, 'icon', '/^[a-z][a-z0-9-]{0,30}$/', false, $out['id']);
        $out['admin_path'] = self::str($m, 'admin_path', '#^[A-Za-z0-9._/?=&:-]{0,100}$#', false, '');
        if (str_contains($out['admin_path'], '..') || str_starts_with($out['admin_path'], '/')) {
            throw self::bad('admin_path');
        }

        // Captions of the preview images in theme/img/apps/<id>/1.jpg ... 5.jpg (shown by the info button).
        $shots = $m['screenshots'] ?? array();
        if (!is_array($shots) || !array_is_list($shots) || count($shots) > 5) {
            throw self::bad('screenshots');
        }
        $out['screenshots'] = array();
        foreach ($shots as $cap) {
            if (!is_string($cap) || preg_match('/^[^\x00-\x1f<>"]{1,90}$/u', $cap) !== 1) {
                throw self::bad('screenshot caption');
            }
            $out['screenshots'][] = $cap;
        }

        $dl = $m['download'] ?? null;
        if (!is_array($dl)) {
            throw self::bad('download');
        }
        $url = self::str($dl, 'url', '#^https://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?/[A-Za-z0-9._~/%+-]+$#');
        $format = self::str($dl, 'format', '/^(zip|tgz)$/');
        $strip = $dl['strip'] ?? 0;
        $max = $dl['max_bytes'] ?? 0;
        $unpacked = $dl['unpacked_max_bytes'] ?? 0;
        if (!is_int($strip) || $strip < 0 || $strip > 3 || !is_int($max) || $max < 1024 || $max > 2147483648
            || !is_int($unpacked) || $unpacked < $max || $unpacked > 4294967296) {
            throw self::bad('download limits');
        }
        $out['download'] = array(
            'url' => $url,
            'sha256' => self::str($dl, 'sha256', '/^[a-f0-9]{64}$/'),
            'format' => $format,
            'strip' => $strip,
            'max_bytes' => $max,
            'unpacked_max_bytes' => $unpacked,
        );

        $rq = $m['requires'] ?? array();
        if (!is_array($rq)) {
            throw self::bad('requires');
        }
        $ext = static function ($list): array {
            if (!is_array($list)) {
                throw self::bad('extensions');
            }
            $o = array();
            foreach ($list as $e) {
                if (!is_string($e) || preg_match('/^[a-z0-9_]{2,30}$/', $e) !== 1) {
                    throw self::bad('extension name');
                }
                $o[] = $e;
            }

            return $o;
        };
        $out['requires'] = array(
            'php_min' => self::str($rq, 'php_min', '/^[0-9]+\.[0-9]+$/', false, '7.4'),
            'php_below' => self::str($rq, 'php_below', '/^[0-9]+\.[0-9]+$/', false, ''),
            'extensions' => $ext($rq['extensions'] ?? array()),
            'recommended' => $ext($rq['recommended'] ?? array()),
            'db' => !empty($rq['db']),
        );

        $out['private_dir'] = !empty($m['private_dir']);
        // A folder below the install target that must become the site document root
        // (Moodle serves only public/; config.php stays one level above it).
        $out['web_root'] = self::str($m, 'web_root', '/^[a-z][a-z0-9_-]{0,30}$/', false, '');

        $fields = $m['fields'] ?? array();
        if (!is_array($fields) || count($fields) > 20) {
            throw self::bad('fields');
        }
        $names = array();
        $out['fields'] = array();
        foreach ($fields as $f) {
            if (!is_array($f)) {
                throw self::bad('field');
            }
            $name = self::str($f, 'name', '/^[a-z][a-z0-9_]{0,40}$/');
            if (in_array($name, self::SYSTEM_VARS, true) || isset($names[$name])) {
                throw self::bad('field name ' . $name);
            }
            $type = self::str($f, 'type', '/^(text|email|password)$/');
            $pattern = $f['pattern'] ?? '';
            if (!is_string($pattern)) {
                throw self::bad('pattern');
            }
            if ($pattern !== '' && @preg_match(self::regex($pattern), '') === false) {
                throw self::bad('pattern of ' . $name);
            }
            $min = $f['min'] ?? ($type === 'password' ? 10 : 1);
            $maxLen = $f['max'] ?? ($type === 'password' ? 64 : 100);
            if (!is_int($min) || !is_int($maxLen) || $min < 0 || $maxLen < max(1, $min) || $maxLen > 500) {
                throw self::bad('length of ' . $name);
            }
            $out['fields'][] = array(
                'name' => $name,
                'label' => self::str($f, 'label', '/^[^\x00-\x1f]{1,80}$/u'),
                'type' => $type,
                'required' => !array_key_exists('required', $f) || !empty($f['required']),
                'default' => self::str($f, 'default', '/^[^\x00-\x1f]{0,100}$/u', false, ''),
                'help' => self::str($f, 'help', '/^[^\x00-\x1f]{0,200}$/u', false, ''),
                'pattern' => $pattern,
                'min' => $min,
                'max' => $maxLen,
            );
            $names[$name] = true;
        }

        $out['generate'] = array();
        $gen = $m['generate'] ?? array();
        if (!is_array($gen) || count($gen) > 30) {
            throw self::bad('generate');
        }
        foreach ($gen as $name => $spec) {
            if (!is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,40}$/', $name) !== 1
                || in_array($name, self::SYSTEM_VARS, true) || isset($names[$name])) {
                throw self::bad('generate name');
            }
            $s = is_int($spec) ? array('length' => $spec) : $spec;
            if (!is_array($s)) {
                throw self::bad('generate spec');
            }
            $len = $s['length'] ?? 0;
            $charset = $s['charset'] ?? 'alnum';
            $prefix = $s['prefix'] ?? '';
            $suffix = $s['suffix'] ?? '';
            if (!is_int($len) || $len < 4 || $len > 128 || !in_array($charset, array('alnum', 'hex', 'lower'), true)
                || !is_string($prefix) || preg_match('/^[a-z0-9_]{0,10}$/', $prefix) !== 1
                || !is_string($suffix) || preg_match('/^[a-z0-9_]{0,10}$/', $suffix) !== 1) {
                throw self::bad('generate spec of ' . $name);
            }
            $out['generate'][$name] = array('length' => $len, 'charset' => $charset, 'prefix' => $prefix, 'suffix' => $suffix);
            $names[$name] = true;
        }

        $known = array_merge(self::SYSTEM_VARS, array_keys($names));
        $out['config'] = array();
        foreach ((array) ($m['config'] ?? array()) as $c) {
            if (!is_array($c)) {
                throw self::bad('config');
            }
            $mode = self::str($c, 'mode', '/^0(600|640|644)$/', false, '0640');
            $out['config'][] = array(
                'template' => self::str($c, 'template', '/^[A-Za-z0-9._-]{1,60}$/'),
                'target' => self::relative($c['target'] ?? null, 'config target'),
                'mode' => (int) octdec($mode),
            );
        }
        $out['setup'] = array();
        foreach ((array) ($m['setup'] ?? array()) as $s) {
            if (!is_array($s)) {
                throw self::bad('setup');
            }
            $env = $s['env'] ?? array();
            if (!is_array($env)) {
                throw self::bad('setup env');
            }
            foreach ($env as $v) {
                if (!is_string($v) || !in_array($v, $known, true)) {
                    throw self::bad('setup env variable');
                }
            }
            $timeout = $s['timeout'] ?? 300;
            if (!is_int($timeout) || $timeout < 10 || $timeout > 1800) {
                throw self::bad('setup timeout');
            }
            $out['setup'][] = array(
                'script' => self::str($s, 'script', '/^[A-Za-z0-9._-]{1,60}$/'),
                'timeout' => $timeout,
                'env' => array_values($env),
            );
        }
        $out['remove'] = array();
        foreach ((array) ($m['remove'] ?? array()) as $r) {
            $out['remove'][] = self::relative($r, 'remove');
        }
        $out['keep'] = array();
        foreach ((array) ($m['keep'] ?? array()) as $k) {
            $out['keep'][] = self::relative($k, 'keep');
        }
        $out['upgrade'] = null;
        if (isset($m['upgrade'])) {
            if (!is_array($m['upgrade'])) {
                throw self::bad('upgrade');
            }
            $timeout = $m['upgrade']['timeout'] ?? 300;
            if (!is_int($timeout) || $timeout < 10 || $timeout > 1800) {
                throw self::bad('upgrade timeout');
            }
            $out['upgrade'] = array(
                'script' => self::str($m['upgrade'], 'script', '/^[A-Za-z0-9._-]{1,60}$/'),
                'timeout' => $timeout,
            );
        }
        $out['updates'] = null;
        if (isset($m['updates'])) {
            if (!is_array($m['updates'])) {
                throw self::bad('updates');
            }
            $pattern = self::str($m['updates'], 'pattern', '/^.{1,120}$/');
            if (@preg_match(self::regex($pattern), '') === false) {
                throw self::bad('updates pattern');
            }
            $out['updates'] = array(
                'url' => self::str($m['updates'], 'url', '#^https://[A-Za-z0-9.-]+(/[A-Za-z0-9._~/%?=&-]*)?$#'),
                'pattern' => $pattern,
            );
        }
        $out['clone'] = null;
        if (isset($m['clone'])) {
            if (!is_array($m['clone'])) {
                throw self::bad('clone');
            }
            $timeout = $m['clone']['timeout'] ?? 120;
            if (!is_int($timeout) || $timeout < 10 || $timeout > 1800) {
                throw self::bad('clone timeout');
            }
            $out['clone'] = array(
                'script' => self::str($m['clone'], 'script', '/^[A-Za-z0-9._-]{1,60}$/'),
                'timeout' => $timeout,
            );
        }
        $out['db_creds'] = array('file' => '', 'format' => '');
        if (isset($m['db_creds'])) {
            if (!is_array($m['db_creds']) || $out['requires']['db'] === false) {
                throw self::bad('db_creds');
            }
            $fmt = self::str($m['db_creds'], 'format', '/^(php-return|define|nextcloud|joomla|drupal|mediawiki|phpbb|moodle|matomo|prestashop)$/');
            $out['db_creds'] = array(
                'file' => self::relative($m['db_creds']['file'] ?? null, 'db_creds file'),
                'format' => $fmt,
            );
        }
        if ($out['requires']['db'] === false && in_array('db_pass', self::usedVars($out), true)) {
            throw self::bad('uses db_pass but requires.db is false');
        }

        return $out;
    }

    /** @param array<string,mixed> $m */
    private static function usedVars(array $m): array
    {
        $v = array();
        foreach ($m['setup'] as $s) {
            $v = array_merge($v, $s['env']);
        }

        return $v;
    }

    private static function relative($p, string $what): string
    {
        if (!is_string($p) || !KloxoAppsPaths::relativeOk($p)) {
            throw self::bad($what);
        }

        return $p;
    }

    public static function regex(string $pattern): string
    {
        return '~' . str_replace('~', '\\~', $pattern) . '~u';
    }
}

final class KloxoAppsTemplate
{
    /**
     * Fill {{name|filter}} placeholders. Every placeholder needs a filter so a
     * value can never land in a config file unescaped:
     *   php   single-quoted PHP string literal (quotes included)
     *   json  JSON string literal
     *   html  htmlspecialchars
     *   raw   only values of [A-Za-z0-9_.:/@-]
     *
     * @param array<string,string> $vars
     */
    public static function render(string $tpl, array $vars): string
    {
        $re = '/\{\{\s*([a-z][a-z0-9_]*)\s*\|\s*([a-z]+)\s*\}\}/';
        $rest = preg_replace($re, '', $tpl) ?? '';
        if (str_contains($rest, '{{') || str_contains($rest, '}}')) {
            throw new KloxoAppsException('A config template has a malformed placeholder.', 'bad_manifest');
        }

        return (string) preg_replace_callback($re, static function (array $mm) use ($vars): string {
            $name = $mm[1];
            if (!array_key_exists($name, $vars)) {
                throw new KloxoAppsException('A config template uses an unknown variable: ' . $name, 'bad_manifest');
            }
            $v = $vars[$name];
            switch ($mm[2]) {
                case 'php':
                    if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $v) === 1) {
                        throw new KloxoAppsException('A value contains control characters.', 'bad_value');
                    }

                    return "'" . addcslashes($v, "'\\") . "'";
                case 'json':
                    return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                case 'html':
                    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                case 'raw':
                    if (preg_match('/^[A-Za-z0-9_.:\/@-]*$/', $v) !== 1) {
                        throw new KloxoAppsException('A value is not safe to write unescaped.', 'bad_value');
                    }

                    return $v;
            }
            throw new KloxoAppsException('A config template uses an unknown filter: ' . $mm[2], 'bad_manifest');
        }, $tpl);
    }
}

/** Download once into a root-owned cache; verify size and SHA-256; reuse on later installs. */
final class KloxoAppsFetch
{
    public static string $cacheDir = '/var/cache/kloxo-apps';

    /** @param array<string,mixed> $dl normalised manifest download block */
    public static function ensureArchive(array $dl): string
    {
        $dir = rtrim(self::$cacheDir, '/');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new KloxoAppsException('Could not create the download cache.', 'download_failed');
        }
        @chmod($dir, 0755); // the site user reads the archive; a daemon umask must not hide it
        $path = $dir . '/' . $dl['sha256'] . '.' . $dl['format'];
        if (is_file($path)) {
            $h = @hash_file('sha256', $path);
            if (is_string($h) && hash_equals($dl['sha256'], $h)) {
                return $path;
            }
            @unlink($path);
        }
        $part = $path . '.part' . getmypid();
        try {
            self::download((string) $dl['url'], $part, (int) $dl['max_bytes']);
            $h = @hash_file('sha256', $part);
            if (!is_string($h) || !hash_equals($dl['sha256'], $h)) {
                throw new KloxoAppsException('The downloaded file does not match its checksum. Nothing was installed.', 'checksum');
            }
            @chmod($part, 0644);
            if (!@rename($part, $path)) {
                throw new KloxoAppsException('Could not store the download.', 'download_failed');
            }
        } finally {
            if (is_file($part)) {
                @unlink($part);
            }
        }

        return $path;
    }

    public static function download(string $url, string $dest, int $maxBytes): void
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])) {
            throw new KloxoAppsException('Only https downloads are allowed.', 'download_failed');
        }
        $ctx = stream_context_create(array(
            'http' => array(
                'method' => 'GET',
                'follow_location' => 1,
                'max_redirects' => 5,
                'timeout' => 60,
                // download.phpbb.com answers 403 to an unknown agent (and to an empty one) but
                // serves curl-like clients, so say who we are and that we behave like curl.
                'user_agent' => 'KloxoCP-ClickInstall/1 (+https://github.com/ARDZIVE/kloxocp; curl-compatible)',
                'ignore_errors' => true,
            ),
            'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
        ));
        $in = @fopen($url, 'rb', false, $ctx);
        if ($in === false) {
            throw new KloxoAppsException('Could not download ' . $p['host'] . '.', 'download_failed');
        }
        $status = 0;
        $meta = stream_get_meta_data($in);
        foreach ((array) ($meta['wrapper_data'] ?? array()) as $line) {
            if (is_string($line) && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $mm) === 1) {
                $status = (int) $mm[1];
            }
        }
        if ($status !== 200) {
            fclose($in);
            throw new KloxoAppsException('The download server answered ' . $status . '.', 'download_failed');
        }
        $out = @fopen($dest, 'wb');
        if ($out === false) {
            fclose($in);
            throw new KloxoAppsException('Could not write the download.', 'download_failed');
        }
        $total = 0;
        $deadline = time() + 900;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 262144);
                if ($chunk === false) {
                    throw new KloxoAppsException('The download was interrupted.', 'download_failed');
                }
                $total += strlen($chunk);
                if ($total > $maxBytes) {
                    throw new KloxoAppsException('The download is larger than expected.', 'download_failed');
                }
                if (time() > $deadline) {
                    throw new KloxoAppsException('The download took too long.', 'download_failed');
                }
                if ($chunk !== '' && fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new KloxoAppsException('Disk is full.', 'download_failed');
                }
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }
}

/** What is installed where. A small JSON file, written atomically under a lock. */
final class KloxoAppsRegistry
{
    public static string $path = '';

    private static function file(): string
    {
        return self::$path !== '' ? self::$path : dirname(__DIR__, 3) . '/etc/conf/apps-installed.json';
    }

    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        $raw = @file_get_contents(self::file());
        $j = is_string($raw) ? json_decode($raw, true) : null;
        $list = is_array($j) && isset($j['installs']) && is_array($j['installs']) ? $j['installs'] : array();

        return array_values(array_filter($list, 'is_array'));
    }

    /** @return list<array<string,mixed>> */
    public static function forOwner(string $owner): array
    {
        return array_values(array_filter(self::all(), static fn(array $r): bool => ($r['owner'] ?? '') === $owner));
    }

    /** @return array<string,mixed>|null */
    public static function findTarget(string $domain, string $subdir): ?array
    {
        foreach (self::all() as $r) {
            if (($r['domain'] ?? '') === $domain && ($r['subdir'] ?? '') === $subdir) {
                return $r;
            }
        }

        return null;
    }

    /** @return array<string,mixed>|null */
    public static function find(string $id): ?array
    {
        if (preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
            return null;
        }
        foreach (self::all() as $r) {
            if (($r['id'] ?? '') === $id) {
                return $r;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $record */
    public static function add(array $record): void
    {
        self::mutate(static function (array $list) use ($record): array {
            foreach ($list as $r) {
                if (($r['domain'] ?? '') === ($record['domain'] ?? '') && ($r['subdir'] ?? '') === ($record['subdir'] ?? '')) {
                    throw new KloxoAppsException('An app is already installed there.', 'already_installed');
                }
            }
            $list[] = $record;

            return $list;
        });
    }

    public static function remove(string $id): void
    {
        self::mutate(static fn(array $list): array => array_values(array_filter($list, static fn(array $r): bool => ($r['id'] ?? '') !== $id)));
    }

    /**
     * @param array<string,mixed> $patch
     */
    public static function update(string $id, array $patch): void
    {
        self::mutate(static function (array $list) use ($id, $patch): array {
            $found = false;
            foreach ($list as $i => $r) {
                if (($r['id'] ?? '') === $id) {
                    $list[$i] = $patch + $r;
                    $found = true;
                }
            }
            if (!$found) {
                throw new KloxoAppsException('This app is not installed.', 'not_found');
            }

            return $list;
        });
    }

    /** @param callable(list<array<string,mixed>>):list<array<string,mixed>> $fn */
    private static function mutate(callable $fn): void
    {
        $file = self::file();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new KloxoAppsException('Could not create ' . $dir, 'registry_failed');
        }
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new KloxoAppsException('Could not lock the app list.', 'registry_failed');
        }
        try {
            $new = $fn(self::all());
            $tmp = $file . '.tmp' . getmypid();
            $json = json_encode(array('version' => 1, 'installs' => array_values($new)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json . "\n") === false || !@rename($tmp, $file)) {
                @unlink($tmp);
                throw new KloxoAppsException('Could not save the app list.', 'registry_failed');
            }
            @chmod($file, 0644);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

final class KloxoApps
{
    /** Directory with <id>/manifest.json; tests point it elsewhere. */
    public static string $catalogDir = '';

    /** Absolute PHP CLI paths the panel accepts (Ubuntu: /usr/bin/phpX.Y). Tests widen it; never set from input. */
    public static string $phpBinPattern = '#^/(?:usr|opt)(?:/[A-Za-z0-9._-]+)*/php[0-9.]*$#';

    /** Host the apps use to reach MariaDB (socket). Tests point it at a throw-away server. */
    public static string $dbHost = 'localhost';

    /** Where the preview images live (tests point it at a temp tree). */
    public static string $screenshotsDir = '';

    public static function catalogDir(): string
    {
        return self::$catalogDir !== '' ? self::$catalogDir : dirname(__DIR__, 3) . '/file/apps';
    }

    // ---- catalog ------------------------------------------------------

    /**
     * @param array<string,string>|null $errors filled with id => reason for broken manifests
     * @return list<array<string,mixed>> summaries for the UI, sorted by name
     */
    public static function catalog(?array &$errors = null): array
    {
        $errors = array();
        $out = array();
        foreach ((array) glob(self::catalogDir() . '/*/manifest.json') as $file) {
            $id = basename(dirname((string) $file));
            try {
                $m = self::manifest($id);
            } catch (Throwable $e) {
                $errors[$id] = $e->getMessage();
                continue;
            }
            $out[] = array(
                'id' => $m['id'],
                'name' => $m['name'],
                'category' => $m['category'],
                'version' => $m['version'],
                'description' => $m['description'],
                'homepage' => $m['homepage'],
                'license' => $m['license'],
                'icon' => $m['icon'],
                'fields' => $m['fields'],
                'needs_db' => $m['requires']['db'],
                'web_root' => $m['web_root'],
                'screenshots' => self::screenshots($m),
            );
        }
        usort($out, static function (array $a, array $b): int {
            $aw = ((string) ($a['id'] ?? '')) === 'wordpress';
            $bw = ((string) ($b['id'] ?? '')) === 'wordpress';
            if ($aw !== $bw) {
                return $aw ? -1 : 1;
            }

            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $out;
    }

    /**
     * Preview images of one app: the manifest's captions paired with the files
     * that really exist (N.jpg, N from 1), so a missing file never shows a broken image.
     *
     * @param array<string,mixed> $m validated manifest
     * @return list<array{src:string,caption:string,w:int,h:int}>
     */
    public static function screenshots(array $m): array
    {
        $dir = (self::$screenshotsDir !== '' ? self::$screenshotsDir : dirname(__DIR__, 2) . '/theme/img/apps') . '/' . $m['id'];
        $out = array();
        foreach ((array) $m['screenshots'] as $i => $cap) {
            $file = $dir . '/' . ($i + 1) . '.jpg';
            $size = is_file($file) ? @getimagesize($file) : false;
            if (!is_array($size) || $size[0] < 1 || $size[1] < 1) {
                continue;
            }
            $out[] = array('src' => '/theme/img/apps/' . $m['id'] . '/' . ($i + 1) . '.jpg', 'caption' => (string) $cap,
                'w' => (int) $size[0], 'h' => (int) $size[1]);
        }

        return $out;
    }

    /**
     * Local application logo for the Click Install tiles and cards.
     * Empty when the id is not a catalog name or the file is missing.
     */
    public static function logoSrc(string $id): string
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,30}$/', $id) !== 1) {
            return '';
        }
        $dir = (self::$screenshotsDir !== '' ? self::$screenshotsDir : dirname(__DIR__, 2) . '/theme/img/apps') . '/' . $id;
        if (!is_file($dir . '/logo.svg')) {
            return '';
        }

        return '/theme/img/apps/' . $id . '/logo.svg';
    }

    /** @return array<string,mixed> */
    public static function manifest(string $id): array
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,30}$/', $id) !== 1) {
            throw new KloxoAppsException('Unknown app.', 'unknown_app');
        }
        $file = self::catalogDir() . '/' . $id . '/manifest.json';
        $raw = is_file($file) ? file_get_contents($file) : false;
        if (!is_string($raw)) {
            throw new KloxoAppsException('Unknown app.', 'unknown_app');
        }
        $j = json_decode($raw, true);
        if (!is_array($j)) {
            throw new KloxoAppsException('Invalid app manifest: not JSON', 'bad_manifest');
        }
        $m = KloxoAppsManifest::validate($j);
        if ($m['id'] !== $id) {
            throw new KloxoAppsException('Invalid app manifest: id does not match its folder', 'bad_manifest');
        }

        return $m;
    }

    // ---- form --------------------------------------------------------

    /**
     * Values to prefill the form so the customer only presses Install.
     *
     * @param array<string,mixed> $m
     * @param array{domain?:string,owner?:string,email?:string} $ctx
     * @return array<string,string>
     */
    public static function suggest(array $m, array $ctx): array
    {
        $domain = strtolower((string) ($ctx['domain'] ?? ''));
        $label = ucfirst(explode('.', $domain)[0] ?? '');
        $user = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($ctx['owner'] ?? ''))) ?? '';
        if (strlen($user) < 4) {
            $user = 'siteadmin';
        }
        $out = array();
        foreach ($m['fields'] as $f) {
            $v = $f['default'];
            switch ($f['name']) {
                case 'site_title':
                    $v = $label !== '' ? $label : $v;
                    break;
                case 'admin_user':
                    $v = substr($user, 0, 20);
                    break;
                case 'admin_email':
                    $v = (string) ($ctx['email'] ?? '');
                    break;
                case 'admin_pass':
                    $v = self::randomString(15, 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789')
                        . self::randomString(1, '!@#$%&*');
                    break;
            }
            $out[$f['name']] = $v;
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $m
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    public static function validateFields(array $m, array $input): array
    {
        $out = array();
        $err = array();
        $len = static fn(string $s): int => function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
        foreach ($m['fields'] as $f) {
            $name = $f['name'];
            $v = isset($input[$name]) && is_string($input[$name]) ? $input[$name] : '';
            if ($f['type'] !== 'password') {
                $v = trim($v);
            }
            if ($v === '') {
                if ($f['required']) {
                    $err[$name] = $f['label'] . ' is required.';
                } else {
                    $out[$name] = $f['default'];
                }
                continue;
            }
            if (preg_match('/[\x00-\x1f\x7f]/', $v) === 1) {
                $err[$name] = $f['label'] . ' has characters that are not allowed.';
            } elseif ($len($v) < $f['min'] || $len($v) > $f['max']) {
                $err[$name] = $f['label'] . ' must be ' . $f['min'] . ' to ' . $f['max'] . ' characters.';
            } elseif ($f['type'] === 'email' && (filter_var($v, FILTER_VALIDATE_EMAIL) === false || strlen($v) > 254)) {
                $err[$name] = 'Enter a valid email address.';
            } elseif ($f['pattern'] !== '' && preg_match(KloxoAppsManifest::regex($f['pattern']), $v) !== 1) {
                $err[$name] = $f['label'] . ($f['help'] !== '' ? ': ' . $f['help'] : ' has an invalid format.');
            }
            $out[$name] = $v;
        }
        if ($err !== array()) {
            throw new KloxoAppsException('Please check the form.', 'invalid_fields', $err);
        }

        return $out;
    }

    // ---- checks -------------------------------------------------------

    /**
     * @param array<string,mixed> $m
     * @param array{version:string,extensions:list<string>} $php
     * @return list<string> warnings (recommended extensions that are missing)
     */
    public static function checkRequirements(array $m, array $php): array
    {
        $rq = $m['requires'];
        $series = self::phpSeries($php['version']);
        if (version_compare($series, $rq['php_min'], '<')) {
            throw new KloxoAppsException(
                $m['name'] . ' needs PHP ' . $rq['php_min'] . ' or newer; this site uses PHP ' . $series . '. Choose a newer PHP for the site first.',
                'php_too_old'
            );
        }
        if ($rq['php_below'] !== '' && version_compare($series, $rq['php_below'], '>=')) {
            throw new KloxoAppsException(
                $m['name'] . ' does not support PHP ' . $series . ' yet. Choose an older PHP (below ' . $rq['php_below'] . ') for the site first.',
                'php_too_new'
            );
        }
        $have = array_map('strtolower', $php['extensions']);
        $missing = array_values(array_filter($rq['extensions'], static fn(string $e): bool => !in_array($e, $have, true)));
        if ($missing !== array()) {
            throw new KloxoAppsException(
                'PHP ' . $series . ' is missing: ' . implode(', ', $missing) . '. Install ' . implode(' ', self::extensionPackages($series, $missing)) . ' and try again.',
                'php_missing_extensions'
            );
        }
        $warn = array();
        foreach ($rq['recommended'] as $e) {
            if (!in_array($e, $have, true)) {
                $warn[] = 'PHP extension ' . $e . ' is not installed; some features of ' . $m['name'] . ' may be limited.';
            }
        }

        return $warn;
    }

    /**
     * Extensions the site PHP must load: the manifest list, plus zip or zlib
     * so the installer can unpack the pinned archive.
     *
     * @param array<string,mixed> $m
     * @return list<string>
     */
    public static function neededExtensions(array $m): array
    {
        $need = array_values(array_map('strval', $m['requires']['extensions'] ?? array()));
        $format = (string) ($m['download']['format'] ?? '');
        if ($format === 'zip') {
            $need[] = 'zip';
        } elseif ($format === 'tgz') {
            $need[] = 'zlib';
        }
        $out = array();
        foreach ($need as $e) {
            $e = strtolower($e);
            if ($e !== '' && !in_array($e, $out, true)) {
                $out[] = $e;
            }
        }

        return $out;
    }

    /**
     * Check PHP, unpack extensions and, when the app needs one, MariaDB.
     * Missing PHP packages are installed when $tryInstall is true; the caller
     * then sees the site PHP again. Nothing is installed when a check still fails.
     *
     * @param array<string,mixed> $m
     * @param array<string,mixed> $deps
     * @return list<string>
     */
    public static function ensureComponents(array $m, string $phpBin, array $deps, bool $tryInstall): array
    {
        $phpInfo = $deps['phpInfo'] ?? array(self::class, 'probePhp');
        $php = $phpInfo($phpBin);
        if (!is_array($php) || !isset($php['version'], $php['extensions']) || !is_array($php['extensions'])) {
            throw new KloxoAppsException('Could not run the site PHP.', 'php_unusable');
        }
        $reasons = array();
        $versionBad = false;
        try {
            self::checkRequirements($m, $php);
        } catch (KloxoAppsException $e) {
            if ($e->errorCode === 'php_too_old' || $e->errorCode === 'php_too_new') {
                $reasons[] = $e->getMessage();
                $versionBad = true;
            } elseif ($e->errorCode !== 'php_missing_extensions') {
                throw $e;
            }
        }

        $series = self::phpSeries((string) $php['version']);
        $missing = self::missingNeeded($m, $php);
        $installNote = '';
        if (!$versionBad && $missing !== array() && $tryInstall && isset($deps['installPackages']) && is_callable($deps['installPackages'])) {
            $packages = self::extensionPackages($series, $missing);
            $safe = array();
            foreach ($packages as $pkg) {
                if (preg_match('/^php[0-9]+\.[0-9]+-[a-z0-9]+$/', $pkg) === 1) {
                    $safe[] = $pkg;
                }
            }
            if ($safe !== array()) {
                $got = $deps['installPackages']($safe);
                if (!is_array($got) || empty($got['ok'])) {
                    $installNote = is_array($got) ? trim((string) ($got['error'] ?? '')) : '';
                }
                if (isset($deps['reloadFpm']) && is_callable($deps['reloadFpm'])) {
                    try {
                        $deps['reloadFpm']($series);
                    } catch (Throwable $e) {
                        $installNote = $installNote !== '' ? $installNote : 'PHP-FPM could not be reloaded.';
                    }
                }
                $php = $phpInfo($phpBin);
                if (!is_array($php) || !isset($php['extensions']) || !is_array($php['extensions'])) {
                    throw new KloxoAppsException('Could not run the site PHP.', 'php_unusable');
                }
                $missing = self::missingNeeded($m, $php);
            }
        }
        if ($missing !== array()) {
            $line = 'PHP ' . $series . ' is missing: ' . implode(', ', $missing) . '.';
            if ($tryInstall) {
                $line .= ' The panel tried to install ' . implode(' ', self::extensionPackages($series, $missing)) . ' and they are still missing.';
                if ($installNote !== '') {
                    $line .= ' ' . $installNote;
                }
            } else {
                $line .= ' Install ' . implode(' ', self::extensionPackages($series, $missing)) . ' and try again.';
            }
            $reasons[] = $line;
        }

        if ($reasons === array() && !empty($m['requires']['db']) && isset($deps['dbReady']) && is_callable($deps['dbReady'])) {
            $ready = (bool) $deps['dbReady']();
            if (!$ready && $tryInstall && isset($deps['dbStart']) && is_callable($deps['dbStart'])) {
                try {
                    $deps['dbStart']();
                } catch (Throwable $e) {
                    $ready = false;
                }
                $ready = (bool) $deps['dbReady']();
            }
            if (!$ready) {
                $reasons[] = 'MariaDB is not answering, and ' . $m['name'] . ' needs a database. Start MariaDB from Services and try again.';
            }
        }

        if ($reasons !== array()) {
            $code = 'missing_components';
            if ($versionBad) {
                $code = 'php_too_old';
                try {
                    self::checkRequirements($m, $php);
                } catch (KloxoAppsException $e) {
                    if ($e->errorCode === 'php_too_new' || $e->errorCode === 'php_too_old') {
                        $code = $e->errorCode;
                    }
                }
            } elseif (count($reasons) === 1 && $missing !== array() && !$tryInstall) {
                $code = 'php_missing_extensions';
            }
            $ex = new KloxoAppsException(implode(' ', $reasons), $code);
            $ex->reasons = $reasons;
            throw $ex;
        }

        return self::checkRequirements($m, $php);
    }

    /**
     * @param array<string,mixed> $m
     * @param array{version?:string,extensions:list<string>} $php
     * @return list<string>
     */
    public static function missingNeeded(array $m, array $php): array
    {
        $have = array_map('strtolower', $php['extensions']);

        return array_values(array_filter(self::neededExtensions($m), static fn(string $e): bool => !in_array($e, $have, true)));
    }

    /** @param list<string> $packages @return array{ok:bool,error:string} */
    public static function installExtensionPackages(array $packages): array
    {
        if (!class_exists('KloxoApt', false)) {
            require_once __DIR__ . '/kloxo_apt.php';
        }
        $r = KloxoApt::install($packages);

        return array('ok' => !empty($r['ok']), 'error' => (string) ($r['error'] ?? ''));
    }

    public static function reloadSiteFpm(string $series): void
    {
        if (!class_exists('KloxoPhpfpm', false)) {
            require_once __DIR__ . '/kloxo_phpfpm.php';
        }
        KloxoPhpfpm::reloadFpm($series);
    }

    public static function mariadbReady(): bool
    {
        try {
            if (!class_exists('KloxoMariadb', false)) {
                require_once __DIR__ . '/kloxo_mariadb.php';
            }
            KloxoMariadb::connectAdmin();

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function startMariadb(): void
    {
        $bin = '';
        foreach (array('/usr/bin/systemctl', '/bin/systemctl') as $p) {
            if (is_executable($p)) {
                $bin = $p;
                break;
            }
        }
        if ($bin === '') {
            return;
        }
        KloxoAppsProc::run(
            array($bin, 'start', 'mariadb'),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            null,
            40
        );
    }

    public static function phpSeries(string $version): string
    {
        return preg_match('/^(\d+\.\d+)/', $version, $mm) === 1 ? $mm[1] : '0.0';
    }

    /** @param list<string> $ext @return list<string> */
    public static function extensionPackages(string $series, array $ext): array
    {
        $map = array(
            'mysqli' => 'mysql', 'pdo_mysql' => 'mysql', 'mysqlnd' => 'mysql',
            'dom' => 'xml', 'simplexml' => 'xml', 'xmlreader' => 'xml', 'xmlwriter' => 'xml', 'xml' => 'xml',
        );
        $pk = array();
        foreach ($ext as $e) {
            $pk['php' . $series . '-' . ($map[$e] ?? $e)] = true;
        }

        return array_keys($pk);
    }

    /** @return array{domain:string,docroot:string,subdir:string,unix_user:string,home:string,scheme:string,php_bin:string,owner:string} */
    public static function checkRequest(array $req): array
    {
        $domain = strtolower(trim((string) ($req['domain'] ?? '')));
        if (preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/', $domain) !== 1) {
            throw new KloxoAppsException('Choose a valid domain.', 'bad_target', array('domain' => 'Choose a valid domain.'));
        }
        $docroot = (string) ($req['docroot'] ?? '');
        if (!KloxoAppsPaths::absoluteOk($docroot) || substr_count($docroot, '/') < 3) {
            throw new KloxoAppsException('The domain folder is not valid.', 'bad_target');
        }
        $user = (string) ($req['unix_user'] ?? '');
        if (preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $user) !== 1 || $user === 'root') {
            throw new KloxoAppsException('The site user is not valid.', 'bad_target');
        }
        $home = (string) ($req['home'] ?? '');
        if ($home === '' && function_exists('posix_getpwnam')) {
            $pw = posix_getpwnam($user);
            $home = is_array($pw) ? (string) $pw['dir'] : '';
        }
        if (!KloxoAppsPaths::absoluteOk($home) || substr_count($home, '/') < 2) {
            throw new KloxoAppsException('The site home folder is not valid.', 'bad_target');
        }
        $phpBin = (string) ($req['php_bin'] ?? '');
        if (preg_match(self::$phpBinPattern, $phpBin) !== 1) {
            throw new KloxoAppsException('The site PHP is not valid.', 'bad_target');
        }
        $scheme = (string) ($req['scheme'] ?? 'http');
        if (!in_array($scheme, array('http', 'https'), true)) {
            throw new KloxoAppsException('Scheme must be http or https.', 'bad_target');
        }

        return array(
            'domain' => $domain,
            'docroot' => rtrim($docroot, '/'),
            'subdir' => KloxoAppsPaths::cleanSubdir((string) ($req['subdir'] ?? '')),
            'unix_user' => $user,
            'home' => rtrim($home, '/'),
            'scheme' => $scheme,
            'php_bin' => $phpBin,
            'owner' => preg_replace('/[^A-Za-z0-9._@-]/', '', (string) ($req['owner'] ?? '')) ?? '',
        );
    }

    // ---- helpers -----------------------------------------------------

    public static function randomString(int $len, string $alphabet): string
    {
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }

        return $out;
    }

    /** @return array{0:string,1:string} database name and user (the same, <= 32 chars) and password */
    public static function dbNames(string $owner, string $appId): array
    {
        $o = substr(preg_replace('/[^a-z0-9]/', '', strtolower($owner)) ?? '', 0, 12);
        $a = substr(preg_replace('/[^a-z0-9]/', '', strtolower($appId)) ?? '', 0, 6);
        $name = ($o !== '' ? $o : 'site') . '_' . ($a !== '' ? $a : 'app') . '_' . self::randomString(6, '0123456789abcdef');

        return array($name, self::randomString(24, 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'));
    }

    /** @param array<string,mixed> $spec */
    private static function generate(array $spec): string
    {
        $alpha = array(
            'alnum' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
            'hex' => '0123456789abcdef',
            'lower' => 'abcdefghijklmnopqrstuvwxyz',
        );

        return $spec['prefix'] . self::randomString((int) $spec['length'], $alpha[$spec['charset']]) . $spec['suffix'];
    }

    // ---- default dependencies ----------------------------------------

    /** @return array<string,callable> */
    public static function defaultDeps(): array
    {
        return array(
            'phpInfo' => array(self::class, 'probePhp'),
            'fetch' => array(KloxoAppsFetch::class, 'ensureArchive'),
            'dbNames' => static function (string $owner, string $appId): array {
                list($n, $p) = self::dbNames($owner, $appId);

                return array($n, $n, $p);
            },
            'createDb' => static function (string $db, string $user, string $pass, string $owner = ''): void {
                if (!class_exists('KloxoMariadb', false)) {
                    require_once __DIR__ . '/kloxo_mariadb.php';
                }
                KloxoMariadb::connectAdmin()->createDatabase($db, $user, $pass);
            },
            'dropDb' => static function (string $db, string $user, string $owner = ''): void {
                if (!class_exists('KloxoMariadb', false)) {
                    require_once __DIR__ . '/kloxo_mariadb.php';
                }
                KloxoMariadb::connectAdmin()->dropDatabase($db, $user);
            },
            'spawn' => array(self::class, 'spawnWorker'),
            'publishWebRoot' => array(self::class, 'publishWebRoot'),
            'health' => array(self::class, 'siteAnswers'),
        );
    }

    /**
     * Point the site document root at $siteDir/$webRoot and regenerate the web config.
     * Used when an app must not serve its own parent folder.
     *
     * @return array<string,string> previous docroot per table
     */
    public static function publishWebRoot(string $domain, string $home, string $siteDir, string $webRoot): array
    {
        if (preg_match('/^[a-z][a-z0-9_-]{0,30}$/', $webRoot) !== 1) {
            throw new KloxoAppsException('The app web folder is not valid.', 'bad_manifest');
        }
        $realHome = realpath($home);
        $realSite = realpath($siteDir);
        $public = $siteDir . '/' . $webRoot;
        $realPublic = realpath($public);
        if ($realHome === false || $realSite === false || $realPublic === false
            || !is_dir($realPublic) || is_link($public) || !is_file($realPublic . '/index.php')
            || !str_starts_with($realSite, $realHome . '/') || !str_starts_with($realPublic, $realSite . '/')) {
            throw new KloxoAppsException('The app did not leave a usable web folder.', 'setup_failed');
        }
        $rel = substr($realPublic, strlen($realHome) + 1);
        if ($rel === '' || str_contains($rel, '..') || preg_match('#^[A-Za-z0-9._/-]+$#', $rel) !== 1) {
            throw new KloxoAppsException('The app web folder is not inside the site home.', 'bad_target');
        }
        if (!class_exists('Sqlite', false)) {
            $sql = dirname(__DIR__) . '/php/sqlitelib.php';
            if (!is_file($sql)) {
                throw new KloxoAppsException('The panel database is not available to publish the site folder.', 'bad_target');
            }
            require_once $sql;
        }
        $previous = array();
        foreach (array('web', 'domain') as $table) {
            $db = new Sqlite(null, $table);
            $rows = $db->getRows('nname', $domain, array('nname', 'docroot'));
            if (!is_array($rows) || !isset($rows[0])) {
                continue;
            }
            $previous[$table] = (string) ($rows[0]['docroot'] ?? '');
            $db->setRow('nname', $domain, array('docroot' => $rel));
            $again = $db->getRows('nname', $domain, array('docroot'));
            if (!is_array($again) || !isset($again[0]) || (string) ($again[0]['docroot'] ?? '') !== $rel) {
                throw new KloxoAppsException('The site folder could not be saved.', 'setup_failed');
            }
        }
        if ($previous === array()) {
            throw new KloxoAppsException('The site record was not found, so the web folder was not changed.', 'bad_target');
        }
        try {
            if (!function_exists('kloxo_domain_system_sync')) {
                throw new KloxoAppsException('The site configuration could not be updated.', 'setup_failed');
            }
            kloxo_domain_system_sync($domain);
        } catch (Throwable $e) {
            foreach ($previous as $table => $old) {
                try {
                    (new Sqlite(null, $table))->setRow('nname', $domain, array('docroot' => $old));
                } catch (Throwable $e2) {
                }
            }
            if ($e instanceof KloxoAppsException) {
                throw $e;
            }
            throw new KloxoAppsException('The site configuration could not be updated.', 'setup_failed');
        }

        return $previous;
    }

    /**
     * Put back the document root saved by publishWebRoot.
     *
     * @param array<string,string> $previous
     */
    public static function restoreWebRoot(string $domain, array $previous): void
    {
        if ($previous === array()) {
            return;
        }
        if (!class_exists('Sqlite', false)) {
            $sql = dirname(__DIR__) . '/php/sqlitelib.php';
            if (!is_file($sql)) {
                return;
            }
            require_once $sql;
        }
        foreach ($previous as $table => $old) {
            if (!in_array($table, array('web', 'domain'), true) || !is_string($old)) {
                continue;
            }
            try {
                (new Sqlite(null, $table))->setRow('nname', $domain, array('docroot' => $old));
            } catch (Throwable $e) {
            }
        }
        if (function_exists('kloxo_domain_system_sync')) {
            try {
                kloxo_domain_system_sync($domain);
            } catch (Throwable $e) {
            }
        }
    }

    /** @return array{version:string,extensions:list<string>} */
    public static function probePhp(string $phpBin): array
    {
        $r = KloxoAppsProc::run(
            array($phpBin, '-r', 'echo json_encode([PHP_VERSION, array_map("strtolower", get_loaded_extensions())]);'),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            null,
            20
        );
        $j = $r['code'] === 0 ? json_decode(trim($r['out']), true) : null;
        if (!is_array($j) || !is_string($j[0] ?? null) || !is_array($j[1] ?? null)) {
            throw new KloxoAppsException('Could not run the site PHP (' . basename($phpBin) . ').', 'php_unusable');
        }

        return array('version' => $j[0], 'extensions' => array_values(array_filter($j[1], 'is_string')));
    }

    /**
     * Run the worker as the site's Unix user (setpriv, else runuser; directly
     * when the panel is not root, as in tests).
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed> the worker's result
     */
    public static function spawnWorker(array $job, string $user, string $phpBin): array
    {
        $code = file_get_contents(__DIR__ . '/kloxo_apps_worker.php');
        if (!is_string($code)) {
            throw new KloxoAppsException('The installer worker is missing.', 'failed');
        }
        $script = $code . "\nexit(KloxoAppsWorker::main(\$argv));\n";
        $jobFile = tempnam(sys_get_temp_dir(), 'kapp-');
        if ($jobFile === false) {
            throw new KloxoAppsException('Could not create the install job.', 'failed');
        }
        try {
            @chmod($jobFile, 0600);
            if (file_put_contents($jobFile, json_encode($job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
                throw new KloxoAppsException('Could not write the install job.', 'failed');
            }
            $prefix = array();
            $isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
            if ($isRoot) {
                $pw = function_exists('posix_getpwnam') ? posix_getpwnam($user) : false;
                if (!is_array($pw) || (int) $pw['uid'] === 0) {
                    throw new KloxoAppsException('The site user does not exist.', 'bad_target');
                }
                @chown($jobFile, (int) $pw['uid']);
                @chgrp($jobFile, (int) $pw['gid']);
                $setpriv = self::firstExecutable(array('/usr/bin/setpriv', '/bin/setpriv'));
                $runuser = self::firstExecutable(array('/usr/sbin/runuser', '/sbin/runuser', '/usr/bin/runuser'));
                if ($setpriv !== '') {
                    $prefix = array($setpriv, '--reuid=' . (int) $pw['uid'], '--regid=' . (int) $pw['gid'], '--init-groups', '--');
                } elseif ($runuser !== '') {
                    $prefix = array($runuser, '-u', $user, '--');
                } else {
                    throw new KloxoAppsException('Cannot switch to the site user (setpriv/runuser missing).', 'failed');
                }
            }
            @chmod($jobFile, 0400);
            $argv = array_merge($prefix, array($phpBin, '-d', 'display_errors=stderr', '--', $jobFile));
            $r = KloxoAppsProc::run(
                $argv,
                array('PATH' => '/usr/local/bin:/usr/bin:/bin', 'LC_ALL' => 'C', 'HOME' => (string) ($job['home'] ?? '/tmp')),
                '/',
                3600,
                $script
            );
        } finally {
            @unlink($jobFile);
        }
        $lines = preg_split('/\R/', trim($r['out'])) ?: array();
        $last = (string) end($lines);
        $res = json_decode($last, true);
        if (!is_array($res) || !array_key_exists('ok', $res)) {
            $tail = trim($r['err'] !== '' ? $r['err'] : $r['out']);

            return array(
                'ok' => false,
                'code' => $r['timeout'] ? 'setup_timeout' : 'failed',
                'error' => $r['timeout'] ? 'The install took too long and was stopped.' : 'The installer stopped unexpectedly' . ($tail !== '' ? ': ' . substr($tail, -300) : '.'),
                'field_errors' => array(),
            );
        }

        return $res;
    }

    /** @param list<string> $paths */
    private static function firstExecutable(array $paths): string
    {
        foreach ($paths as $p) {
            if (is_executable($p)) {
                return $p;
            }
        }

        return '';
    }

    // ---- install -------------------------------------------------------

    /**
     * Install an app. Throws KloxoAppsException with a customer-readable message
     * (and fieldErrors for the form). On any failure nothing is left behind.
     *
     * @param array<string,mixed> $req app, owner, domain, docroot, subdir, unix_user, home, scheme, php_bin, fields
     * @param array<string,callable> $deps overrides for tests; optional 'progress' => fn(int $percent, string $label): void
     * @return array<string,mixed>
     */
    public static function install(array $req, array $deps = array()): array
    {
        $progress = isset($deps['progress']) && is_callable($deps['progress']) ? $deps['progress'] : null;
        unset($deps['progress']);
        $say = static function (int $pct, string $label) use ($progress): void {
            if ($progress !== null) {
                try {
                    $progress($pct, $label);
                } catch (Throwable $e) {
                    // A progress file that cannot be written must never fail the install.
                }
            }
        };
        $deps = $deps + self::defaultDeps();
        $say(5, 'Checking your site');
        $m = self::manifest((string) ($req['app'] ?? ''));
        $t = self::checkRequest($req);
        $fields = self::validateFields($m, (array) ($req['fields'] ?? array()));
        if (($m['web_root'] ?? '') !== '' && $t['subdir'] !== '') {
            throw new KloxoAppsException(
                $m['name'] . ' must be installed at the main address. Leave the folder empty.',
                'bad_target',
                array('subdir' => 'Leave the folder empty for ' . $m['name'] . '.')
            );
        }

        $warnings = self::ensureComponents($m, $t['php_bin'], $deps, isset($deps['installPackages']));
        $say(10, 'Checking PHP and the install location');

        if (KloxoAppsRegistry::findTarget($t['domain'], $t['subdir']) !== null) {
            throw new KloxoAppsException(
                'An app is already installed there.',
                'already_installed',
                array('subdir' => 'An app is already installed in this location.')
            );
        }

        // Download and verify first, so a bad network leaves no database behind.
        $say(15, 'Downloading ' . $m['name']);
        $archive = (string) $deps['fetch']($m['download']);

        $jobId = bin2hex(random_bytes(6));
        $path = '/' . ($t['subdir'] !== '' ? $t['subdir'] . '/' : '');
        $siteUrl = $t['scheme'] . '://' . $t['domain'] . $path;
        $targetDir = $t['subdir'] === '' ? $t['docroot'] : $t['docroot'] . '/' . $t['subdir'];
        $privateDir = $m['private_dir'] ? $t['home'] . '/.kloxo-apps/data/' . $jobId : '';

        $vars = $fields + array(
            'domain' => $t['domain'],
            'site_url' => $siteUrl,
            'site_host' => $t['domain'],
            'site_path' => $path,
            'docroot' => $t['docroot'],
            'target_dir' => $targetDir,
            'private_dir' => $privateDir,
            'db_host' => self::$dbHost,
            'db_name' => '',
            'db_user' => '',
            'db_pass' => '',
        );
        foreach ($m['generate'] as $name => $spec) {
            $vars[$name] = self::generate($spec);
        }

        $dbCreated = false;
        $dbOwner = '';
        if ($m['requires']['db']) {
            $dbOwner = $t['owner'] !== '' ? $t['owner'] : $t['unix_user'];
            list($dbName, $dbUser, $dbPass) = $deps['dbNames']($dbOwner, $m['id']);
            $vars['db_name'] = $dbName;
            $vars['db_user'] = $dbUser;
            $vars['db_pass'] = $dbPass;
        }

        $configs = array();
        foreach ($m['config'] as $c) {
            $tpl = self::catalogDir() . '/' . $m['id'] . '/' . $c['template'];
            $body = is_file($tpl) ? file_get_contents($tpl) : false;
            if (!is_string($body)) {
                throw new KloxoAppsException('The app is incomplete: missing ' . $c['template'], 'bad_manifest');
            }
            $configs[] = array('target' => $c['target'], 'mode' => $c['mode'], 'content' => KloxoAppsTemplate::render($body, $vars));
        }
        $setup = array();
        foreach ($m['setup'] as $s) {
            $file = self::catalogDir() . '/' . $m['id'] . '/' . $s['script'];
            $body = is_file($file) ? file_get_contents($file) : false;
            if (!is_string($body)) {
                throw new KloxoAppsException('The app is incomplete: missing ' . $s['script'], 'bad_manifest');
            }
            $env = array();
            foreach ($s['env'] as $name) {
                $env['KLOXO_' . strtoupper($name)] = (string) $vars[$name];
            }
            $setup[] = array('script' => $body, 'timeout' => $s['timeout'], 'env' => $env);
        }

        $say(45, 'Preparing the installation');
        $secrets = array();
        foreach (array('db_pass', 'admin_pass') as $k) {
            if (isset($vars[$k]) && $vars[$k] !== '') {
                $secrets[] = $vars[$k];
            }
        }

        $placed = false;
        $webPrev = array();
        try {
            if ($m['requires']['db']) {
                // Marked first: a createDb that fails half-way (database made, grant failed) is dropped too.
                $dbCreated = true;
                $say(50, 'Creating the database');
                $deps['createDb']($vars['db_name'], $vars['db_user'], $vars['db_pass'], $dbOwner);
            }
            $job = array(
                'job_id' => $jobId,
                'home' => $t['home'],
                'docroot' => $t['docroot'],
                'subdir' => $t['subdir'],
                'php_bin' => $t['php_bin'],
                'archive' => $archive,
                'sha256' => $m['download']['sha256'],
                'format' => $m['download']['format'],
                'strip' => $m['download']['strip'],
                'max_bytes' => $m['download']['unpacked_max_bytes'],
                'private' => $m['private_dir'],
                'configs' => $configs,
                'setup' => $setup,
                'remove' => $m['remove'],
                'secrets' => $secrets,
            );
            $say(60, 'Installing ' . $m['name'] . ' (this can take a minute)');
            $res = $deps['spawn']($job, $t['unix_user'], $t['php_bin']);
            if (empty($res['ok'])) {
                throw new KloxoAppsException(
                    (string) ($res['error'] ?? 'The install failed.'),
                    (string) ($res['code'] ?? 'failed'),
                    is_array($res['field_errors'] ?? null) ? $res['field_errors'] : array()
                );
            }
            $placed = true;
            if (($m['web_root'] ?? '') !== '') {
                $say(90, 'Pointing the site at the app');
                $prev = $deps['publishWebRoot']($t['domain'], $t['home'], $targetDir, (string) $m['web_root']);
                $webPrev = is_array($prev) ? $prev : array();
            }

            $adminPath = (string) $m['admin_path'];
            if ($m['id'] === 'prestashop') {
                foreach ((array) @scandir($targetDir) as $n) {
                    if (is_string($n) && preg_match('/^admin[0-9a-z]{2,40}$/', $n) === 1
                        && is_dir($targetDir . '/' . $n) && !is_link($targetDir . '/' . $n)) {
                        $adminPath = $n . '/';
                        break;
                    }
                }
            }

            $record = array(
                'id' => $jobId,
                'app' => $m['id'],
                'name' => $m['name'],
                'version' => $m['version'],
                'owner' => $t['owner'],
                'unix_user' => $t['unix_user'],
                'domain' => $t['domain'],
                'subdir' => $t['subdir'],
                'docroot' => $t['docroot'],
                'target_dir' => $targetDir,
                'url' => $siteUrl,
                'admin_url' => $siteUrl . $adminPath,
                'db_name' => $vars['db_name'],
                'db_user' => $vars['db_user'],
                'private_dir' => (string) ($res['private_dir'] ?? ''),
                'home' => $t['home'],
                'php_bin' => $t['php_bin'],
                'created' => array_values(array_filter((array) ($res['created'] ?? array()), 'is_string')),
                'web_prev' => $webPrev,
                'installed_at' => time(),
            );
            $say(97, 'Saving the installation');
            KloxoAppsRegistry::add($record);

            return array(
                'ok' => true,
                'id' => $jobId,
                'app' => $m['id'],
                'name' => $m['name'],
                'url' => $record['url'],
                'admin_url' => $record['admin_url'],
                'admin_user' => (string) ($fields['admin_user'] ?? ($fields['admin_email'] ?? '')),
                'db_name' => $record['db_name'],
                'db_user' => $record['db_user'],
                'files' => (int) ($res['files'] ?? 0),
                'warnings' => $warnings,
            );
        } catch (Throwable $e) {
            if (!empty($placed)) {
                try {
                    $deps['spawn'](array(
                        'action' => 'undo',
                        'home' => $t['home'],
                        'docroot' => $t['docroot'],
                        'subdir' => $t['subdir'],
                        'created' => array_values(array_filter((array) ($res['created'] ?? array()), 'is_string')),
                        'private_dir' => (string) ($res['private_dir'] ?? ''),
                    ), $t['unix_user'], $t['php_bin']);
                } catch (Throwable $e2) {
                    if (function_exists('log_log')) {
                        log_log('error', 'click-install: could not undo files: ' . $e2->getMessage());
                    }
                }
                if ($webPrev !== array()) {
                    try {
                        if (isset($deps['restoreWebRoot']) && is_callable($deps['restoreWebRoot'])) {
                            $deps['restoreWebRoot']($t['domain'], $webPrev);
                        } else {
                            self::restoreWebRoot($t['domain'], $webPrev);
                        }
                    } catch (Throwable $e2) {
                        if (function_exists('log_log')) {
                            log_log('error', 'click-install: could not restore the site folder: ' . $e2->getMessage());
                        }
                    }
                }
            }
            if ($dbCreated) {
                try {
                    $deps['dropDb']($vars['db_name'], $vars['db_user'], $dbOwner);
                } catch (Throwable $e2) {
                    // The original failure is the useful one; the leftover database is named in the log.
                    if (function_exists('log_log')) {
                        log_log('error', 'click-install: could not drop ' . $vars['db_name'] . ': ' . $e2->getMessage());
                    }
                }
            }
            throw $e;
        }
    }

    /**
     * Remove one installed app: files as the site user, then the database, then the registry row.
     *
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live home, unix_user and php_bin from the panel when available
     * @return array{ok:bool,id:string}
     */
    public static function uninstall(string $id, array $deps = array(), ?array $live = null): array
    {
        $deps = $deps + self::defaultDeps();
        $rec = KloxoAppsRegistry::find($id);
        if ($rec === null) {
            throw new KloxoAppsException('This app is not installed.', 'not_found');
        }
        $home = (string) ($live['home'] ?? ($rec['home'] ?? ''));
        $user = (string) ($live['unix_user'] ?? ($rec['unix_user'] ?? ''));
        $phpBin = (string) ($live['php_bin'] ?? ($rec['php_bin'] ?? ''));
        $docroot = (string) ($rec['docroot'] ?? '');
        $subdir = (string) ($rec['subdir'] ?? '');
        $domain = (string) ($rec['domain'] ?? '');
        if (!KloxoAppsPaths::absoluteOk($home) || !KloxoAppsPaths::absoluteOk($docroot)
            || preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $user) !== 1 || $user === 'root'
            || preg_match(self::$phpBinPattern, $phpBin) !== 1) {
            throw new KloxoAppsException('This install record cannot be removed safely.', 'bad_target');
        }
        $realHome = realpath($home);
        $realDoc = realpath($docroot);
        if ($realHome === false || $realDoc === false || !str_starts_with($realDoc, $realHome . '/') || is_link($docroot)) {
            throw new KloxoAppsException('The site folder is not usable.', 'bad_target');
        }
        $subdir = KloxoAppsPaths::cleanSubdir($subdir);
        $target = $subdir === '' ? $realDoc : $realDoc . '/' . $subdir;
        $created = $rec['created'] ?? null;
        if (!is_array($created) || !array_is_list($created)) {
            if (self::folderHasOtherContent($target)) {
                throw new KloxoAppsException(
                    'This install was recorded before file lists were kept, and the folder has other content. Remove it by hand.',
                    'refuse_delete'
                );
            }
            $created = array();
        }
        $undo = $deps['spawn'](array(
            'action' => 'undo',
            'home' => $realHome,
            'docroot' => $realDoc,
            'subdir' => $subdir,
            'created' => array_values(array_filter($created, 'is_string')),
            'private_dir' => (string) ($rec['private_dir'] ?? ''),
        ), $user, $phpBin);
        if (empty($undo['ok'])) {
            throw new KloxoAppsException((string) ($undo['error'] ?? 'The app files could not be removed.'), (string) ($undo['code'] ?? 'failed'));
        }
        $prev = $rec['web_prev'] ?? array();
        if (is_array($prev) && $prev !== array()) {
            if (isset($deps['restoreWebRoot']) && is_callable($deps['restoreWebRoot'])) {
                $deps['restoreWebRoot']($domain, $prev);
            } else {
                self::restoreWebRoot($domain, $prev);
            }
        }
        $db = (string) ($rec['db_name'] ?? '');
        $dbUser = (string) ($rec['db_user'] ?? '');
        if ($db !== '') {
            $deps['dropDb']($db, $dbUser, (string) ($rec['owner'] ?? $user));
        }
        KloxoAppsRegistry::remove($id);

        return array('ok' => true, 'id' => $id);
    }

    /**
     * Steps an uninstall will take, for the owner to read before anything is deleted.
     *
     * @return array{ok:bool,id:string,name:string,version:string,domain:string,folder:string,steps:list<string>}
     */
    public static function uninstallPlan(string $id): array
    {
        $rec = KloxoAppsRegistry::find($id);
        if ($rec === null) {
            throw new KloxoAppsException('This app is not installed.', 'not_found');
        }
        $domain = (string) ($rec['domain'] ?? '');
        $subdir = (string) ($rec['subdir'] ?? '');
        if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1) {
            throw new KloxoAppsException('This install record cannot be removed safely.', 'bad_target');
        }
        if ($subdir !== '' && preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,199}$#', $subdir) !== 1) {
            throw new KloxoAppsException('This install record cannot be removed safely.', 'bad_target');
        }
        $folder = $subdir === '' ? $domain : $domain . '/' . $subdir;
        $steps = array();
        $steps[] = 'Delete the files this install created in ' . $folder . '.';
        if ((string) ($rec['private_dir'] ?? '') !== '') {
            $steps[] = 'Delete the private folder that belongs to this install.';
        }
        $prev = $rec['web_prev'] ?? array();
        if (is_array($prev) && $prev !== array()) {
            $steps[] = 'Restore the previous document root of ' . $domain . '.';
        }
        $db = (string) ($rec['db_name'] ?? '');
        $dbUser = (string) ($rec['db_user'] ?? '');
        if ($db !== '') {
            $steps[] = 'Delete the database ' . $db . ' that was created for this install.';
            if ($dbUser !== '') {
                $steps[] = 'Delete the database user ' . $dbUser . ' that was created for that database.';
            }
        }
        $steps[] = 'Remove the installation record.';

        return array(
            'ok' => true,
            'id' => $id,
            'name' => (string) ($rec['name'] ?? ''),
            'version' => (string) ($rec['version'] ?? ''),
            'domain' => $domain,
            'folder' => $folder,
            'steps' => $steps,
        );
    }

    /**
     * Archive one install (files, private folder, database) as the site user.
     *
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live
     * @return array{ok:bool,id:string,stamp:string}
     */
    public static function backup(string $id, array $deps = array(), ?array $live = null): array
    {
        $ctx = self::manageContext($id, $deps, $live);
        $m = self::manifest((string) ($ctx['rec']['app'] ?? ''));
        $db = (string) ($ctx['rec']['db_name'] ?? '');
        if ($db !== '' && ($m['db_creds']['file'] ?? '') === '') {
            throw new KloxoAppsException('This app cannot be backed up: the database login file is not listed.', 'bad_manifest');
        }
        $job = array(
            'action' => 'backup',
            'home' => $ctx['home'],
            'docroot' => $ctx['docroot'],
            'subdir' => $ctx['subdir'],
            'install_id' => $id,
            'private_dir' => (string) ($ctx['rec']['private_dir'] ?? ''),
            'db_name' => $db,
            'db_user' => (string) ($ctx['rec']['db_user'] ?? ''),
            'creds_file' => (string) ($m['db_creds']['file'] ?? ''),
            'creds_format' => (string) ($m['db_creds']['format'] ?? ''),
            'dump_bin' => self::$dumpBin,
            'mysql_bin' => self::$mysqlBin,
        );
        $got = $ctx['deps']['spawn']($job, $ctx['user'], $ctx['php']);
        if (empty($got['ok']) || !isset($got['stamp']) || !is_string($got['stamp'])) {
            throw new KloxoAppsException((string) ($got['error'] ?? 'The backup failed.'), (string) ($got['code'] ?? 'backup_failed'));
        }
        KloxoAppsRegistry::update($id, array('last_backup' => $got['stamp']));

        return array('ok' => true, 'id' => $id, 'stamp' => $got['stamp']);
    }

    /**
     * Restore one install from a backup stamp (empty stamp = the last backup).
     *
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live
     * @return array{ok:bool,id:string,stamp:string}
     */
    public static function restoreBackup(string $id, string $stamp, array $deps = array(), ?array $live = null): array
    {
        $ctx = self::manageContext($id, $deps, $live);
        if ($stamp === '') {
            $stamp = (string) ($ctx['rec']['last_backup'] ?? '');
        }
        if (preg_match('/^[0-9]{8}-[0-9]{6}$/', $stamp) !== 1) {
            throw new KloxoAppsException('There is no backup to restore.', 'not_found');
        }
        $m = self::manifest((string) ($ctx['rec']['app'] ?? ''));
        $job = array(
            'action' => 'restore',
            'home' => $ctx['home'],
            'docroot' => $ctx['docroot'],
            'subdir' => $ctx['subdir'],
            'install_id' => $id,
            'stamp' => $stamp,
            'private_dir' => (string) ($ctx['rec']['private_dir'] ?? ''),
            'db_name' => (string) ($ctx['rec']['db_name'] ?? ''),
            'db_user' => (string) ($ctx['rec']['db_user'] ?? ''),
            'creds_file' => (string) ($m['db_creds']['file'] ?? ''),
            'creds_format' => (string) ($m['db_creds']['format'] ?? ''),
            'dump_bin' => self::$dumpBin,
            'mysql_bin' => self::$mysqlBin,
        );
        $got = $ctx['deps']['spawn']($job, $ctx['user'], $ctx['php']);
        if (empty($got['ok'])) {
            throw new KloxoAppsException((string) ($got['error'] ?? 'The restore failed.'), (string) ($got['code'] ?? 'restore_failed'));
        }

        return array('ok' => true, 'id' => $id, 'stamp' => $stamp);
    }

    /** Tests point these at fake mysqldump / mysql binaries. */
    public static string $dumpBin = '';
    public static string $mysqlBin = '';

    /**
     * Upgrade one install to the pinned catalog version.
     * A backup is taken first. On failure the backup is restored.
     *
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live
     * @return array{ok:bool,id:string,version:string}
     */
    public static function upgrade(string $id, array $deps = array(), ?array $live = null): array
    {
        $ctx = self::manageContext($id, $deps, $live);
        $m = self::manifest((string) ($ctx['rec']['app'] ?? ''));
        $have = (string) ($ctx['rec']['version'] ?? '');
        if ($have !== '' && version_compare($m['version'], $have, '<=')) {
            throw new KloxoAppsException('This app is already at the catalog version.', 'up_to_date');
        }
        self::backup($id, $ctx['deps'], $live);
        try {
            $archive = $ctx['deps']['fetch']($m['download']);
            $script = '';
            $timeout = 300;
            if (is_array($m['upgrade'])) {
                $file = self::catalogDir() . '/' . $m['id'] . '/' . $m['upgrade']['script'];
                $body = is_file($file) ? file_get_contents($file) : false;
                if (!is_string($body)) {
                    throw new KloxoAppsException('The app is incomplete: missing ' . $m['upgrade']['script'], 'bad_manifest');
                }
                $script = $body;
                $timeout = (int) $m['upgrade']['timeout'];
            }
            $got = $ctx['deps']['spawn'](array(
                'action' => 'upgrade',
                'home' => $ctx['home'],
                'docroot' => $ctx['docroot'],
                'subdir' => $ctx['subdir'],
                'install_id' => $id,
                'archive' => $archive,
                'sha256' => $m['download']['sha256'],
                'format' => $m['download']['format'],
                'strip' => $m['download']['strip'],
                'max_bytes' => $m['download']['unpacked_max_bytes'],
                'php_bin' => $ctx['php'],
                'keep' => $m['keep'],
                'upgrade_script' => $script,
                'upgrade_timeout' => $timeout,
            ), $ctx['user'], $ctx['php']);
            if (empty($got['ok'])) {
                throw new KloxoAppsException((string) ($got['error'] ?? 'The upgrade failed.'), (string) ($got['code'] ?? 'upgrade_failed'));
            }
            $url = (string) ($ctx['rec']['url'] ?? '');
            $domain = (string) ($ctx['rec']['domain'] ?? '');
            if (!isset($ctx['deps']['health']) || !is_callable($ctx['deps']['health'])
                || $ctx['deps']['health']($url, $domain) !== true) {
                throw new KloxoAppsException('The upgraded site did not answer.', 'upgrade_failed');
            }
            KloxoAppsRegistry::update($id, array('version' => $m['version']));

            return array('ok' => true, 'id' => $id, 'version' => $m['version']);
        } catch (Throwable $e) {
            try {
                self::restoreBackup($id, '', $ctx['deps'], $live);
            } catch (Throwable $e2) {
                if (function_exists('log_log')) {
                    log_log('error', 'click-install upgrade restore: ' . $e2->getMessage());
                }
            }
            if ($e instanceof KloxoAppsException) {
                throw $e;
            }
            throw new KloxoAppsException('The upgrade failed.', 'upgrade_failed');
        }
    }

    /** True when the site returns any HTTP response on loopback. */
    public static function siteAnswers(string $url, string $domain): bool
    {
        if ($domain === '' || preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1) {
            return false;
        }
        $path = '/';
        $parts = parse_url($url);
        if (is_array($parts) && isset($parts['path']) && is_string($parts['path']) && $parts['path'] !== '') {
            $path = $parts['path'];
        }
        if ($path[0] !== '/' || str_contains($path, "\r") || str_contains($path, "\n")) {
            return false;
        }
        $fp = @fsockopen('127.0.0.1', 80, $errno, $errstr, 5);
        if ($fp === false) {
            return false;
        }
        stream_set_timeout($fp, 8);
        $req = 'GET ' . $path . " HTTP/1.0\r\nHost: " . $domain . "\r\nConnection: close\r\n\r\n";
        fwrite($fp, $req);
        $line = (string) fgets($fp, 128);
        fclose($fp);

        return preg_match('#^HTTP/\d(?:\.\d)?\s+[1-4][0-9][0-9]#', $line) === 1;
    }

    /**
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live
     * @return array{rec:array<string,mixed>,deps:array<string,callable>,home:string,docroot:string,subdir:string,user:string,php:string}
     */
    private static function manageContext(string $id, array $deps, ?array $live): array
    {
        $deps = $deps + self::defaultDeps();
        $rec = KloxoAppsRegistry::find($id);
        if ($rec === null) {
            throw new KloxoAppsException('This app is not installed.', 'not_found');
        }
        $home = (string) ($live['home'] ?? ($rec['home'] ?? ''));
        $user = (string) ($live['unix_user'] ?? ($rec['unix_user'] ?? ''));
        $phpBin = (string) ($live['php_bin'] ?? ($rec['php_bin'] ?? ''));
        $docroot = (string) ($rec['docroot'] ?? '');
        $subdir = (string) ($rec['subdir'] ?? '');
        if (!KloxoAppsPaths::absoluteOk($home) || !KloxoAppsPaths::absoluteOk($docroot)
            || preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $user) !== 1 || $user === 'root'
            || preg_match(self::$phpBinPattern, $phpBin) !== 1) {
            throw new KloxoAppsException('This install record cannot be managed safely.', 'bad_target');
        }
        $realHome = realpath($home);
        $realDoc = realpath($docroot);
        if ($realHome === false || $realDoc === false || !str_starts_with($realDoc, $realHome . '/') || is_link($docroot)) {
            throw new KloxoAppsException('The site folder is not usable.', 'bad_target');
        }

        return array(
            'rec' => $rec,
            'deps' => $deps,
            'home' => $realHome,
            'docroot' => $realDoc,
            'subdir' => KloxoAppsPaths::cleanSubdir($subdir),
            'user' => $user,
            'php' => $phpBin,
        );
    }

    /**
     * Copy one install to an empty folder. A new database is created when the app uses one.
     *
     * @param array<string,mixed> $dest domain, docroot, subdir, unix_user, home, scheme, php_bin, owner
     * @param array<string,callable> $deps
     * @param array<string,string>|null $live
     * @return array{ok:bool,id:string,url:string}
     */
    public static function cloneInstall(string $id, array $dest, array $deps = array(), ?array $live = null): array
    {
        $ctx = self::manageContext($id, $deps, $live);
        $m = self::manifest((string) ($ctx['rec']['app'] ?? ''));
        if (!is_array($m['clone'])) {
            throw new KloxoAppsException('This app cannot be cloned.', 'bad_manifest');
        }
        $destUser = (string) ($dest['unix_user'] ?? '');
        $destHome = (string) ($dest['home'] ?? '');
        $destDoc = (string) ($dest['docroot'] ?? '');
        $destDomain = strtolower((string) ($dest['domain'] ?? ''));
        $destSub = KloxoAppsPaths::cleanSubdir((string) ($dest['subdir'] ?? ''));
        $scheme = (string) ($dest['scheme'] ?? 'https');
        if ($destUser !== $ctx['user'] || !KloxoAppsPaths::absoluteOk($destHome) || !KloxoAppsPaths::absoluteOk($destDoc)
            || preg_match('/^[a-z0-9.-]{1,253}$/', $destDomain) !== 1 || !in_array($scheme, array('http', 'https'), true)) {
            throw new KloxoAppsException('The clone destination is not valid.', 'bad_target');
        }
        if (($m['web_root'] ?? '') !== '' && $destSub !== '') {
            throw new KloxoAppsException($m['name'] . ' must stay at the main address.', 'bad_target');
        }
        if (KloxoAppsRegistry::findTarget($destDomain, $destSub) !== null) {
            throw new KloxoAppsException('An app is already installed there.', 'already_installed');
        }
        $realDestHome = realpath($destHome);
        $realDestDoc = realpath($destDoc);
        if ($realDestHome === false || $realDestDoc === false || $realDestHome !== $ctx['home']
            || !str_starts_with($realDestDoc, $realDestHome . '/')) {
            throw new KloxoAppsException('The clone destination is not valid.', 'bad_target');
        }
        $newId = bin2hex(random_bytes(6));
        $destPrivate = !empty($m['private_dir']) ? $ctx['home'] . '/.kloxo-apps/data/' . $newId : '';
        $siteUrl = $scheme . '://' . $destDomain . '/' . ($destSub !== '' ? $destSub . '/' : '');
        $dbName = '';
        $dbUser = '';
        $dbPass = '';
        $dbCreated = false;
        $owner = (string) ($dest['owner'] ?? $ctx['user']);
        $got = array();
        try {
            if (!empty($m['requires']['db'])) {
                list($dbName, $dbUser, $dbPass) = $ctx['deps']['dbNames']($owner, $m['id']);
                $dbCreated = true;
                $ctx['deps']['createDb']($dbName, $dbUser, $dbPass, $owner);
            }
            $scriptFile = self::catalogDir() . '/' . $m['id'] . '/' . $m['clone']['script'];
            $script = is_file($scriptFile) ? file_get_contents($scriptFile) : false;
            if (!is_string($script)) {
                throw new KloxoAppsException('The app is incomplete: missing ' . $m['clone']['script'], 'bad_manifest');
            }
            $got = $ctx['deps']['spawn'](array(
                'action' => 'clone',
                'home' => $ctx['home'],
                'docroot' => $ctx['docroot'],
                'subdir' => $ctx['subdir'],
                'install_id' => $newId,
                'dest_docroot' => $realDestDoc,
                'dest_subdir' => $destSub,
                'private_dir' => (string) ($ctx['rec']['private_dir'] ?? ''),
                'dest_private' => $destPrivate,
                'db_name' => (string) ($ctx['rec']['db_name'] ?? ''),
                'db_user' => (string) ($ctx['rec']['db_user'] ?? ''),
                'creds_file' => (string) ($m['db_creds']['file'] ?? ''),
                'creds_format' => (string) ($m['db_creds']['format'] ?? ''),
                'new_db_name' => $dbName,
                'new_db_user' => $dbUser,
                'new_db_pass' => $dbPass,
                'dump_bin' => self::$dumpBin,
                'mysql_bin' => self::$mysqlBin,
                'php_bin' => $ctx['php'],
                'clone_script' => $script,
                'clone_timeout' => (int) $m['clone']['timeout'],
                'clone_env' => array(
                    'KLOXO_SITE_URL' => $siteUrl,
                    'KLOXO_DB_NAME' => $dbName,
                    'KLOXO_DB_USER' => $dbUser,
                    'KLOXO_DB_PASS' => $dbPass,
                    'KLOXO_DB_HOST' => self::$dbHost,
                    'KLOXO_PRIVATE_DIR' => $destPrivate,
                ),
                'secrets' => $dbPass !== '' ? array($dbPass) : array(),
            ), $ctx['user'], $ctx['php']);
            if (empty($got['ok'])) {
                throw new KloxoAppsException((string) ($got['error'] ?? 'The clone failed.'), (string) ($got['code'] ?? 'clone_failed'));
            }
            if (($m['web_root'] ?? '') !== '') {
                $prev = $ctx['deps']['publishWebRoot']($destDomain, $ctx['home'], (string) ($got['target_dir'] ?? ''), (string) $m['web_root']);
            } else {
                $prev = array();
            }
            $adminPath = (string) $m['admin_path'];
            KloxoAppsRegistry::add(array(
                'id' => $newId,
                'app' => $m['id'],
                'name' => $m['name'],
                'version' => (string) ($ctx['rec']['version'] ?? $m['version']),
                'owner' => $owner,
                'unix_user' => $ctx['user'],
                'domain' => $destDomain,
                'subdir' => $destSub,
                'docroot' => $realDestDoc,
                'target_dir' => (string) ($got['target_dir'] ?? ''),
                'url' => $siteUrl,
                'admin_url' => $siteUrl . $adminPath,
                'db_name' => $dbName,
                'db_user' => $dbUser,
                'private_dir' => $destPrivate,
                'home' => $ctx['home'],
                'php_bin' => $ctx['php'],
                'created' => array_values(array_filter((array) ($got['created'] ?? array()), 'is_string')),
                'web_prev' => is_array($prev) ? $prev : array(),
                'installed_at' => time(),
            ));

            return array('ok' => true, 'id' => $newId, 'url' => $siteUrl);
        } catch (Throwable $e) {
            $created = array_values(array_filter((array) ($got['created'] ?? array()), 'is_string'));
            if ($created !== array() || $destPrivate !== '') {
                try {
                    $ctx['deps']['spawn'](array(
                        'action' => 'undo',
                        'home' => $ctx['home'],
                        'docroot' => $realDestDoc,
                        'subdir' => $destSub,
                        'created' => $created,
                        'private_dir' => $destPrivate,
                    ), $ctx['user'], $ctx['php']);
                } catch (Throwable $e2) {
                    // The worker already removed the copied names on its own failure.
                }
            }
            if ($dbCreated) {
                try {
                    $ctx['deps']['dropDb']($dbName, $dbUser, $owner);
                } catch (Throwable $e2) {
                }
            }
            if ($e instanceof KloxoAppsException) {
                throw $e;
            }
            throw new KloxoAppsException('The clone failed.', 'clone_failed');
        }
    }

    /** True when the folder holds anything besides .well-known and cgi-bin. */
    private static function folderHasOtherContent(string $target): bool
    {
        if (is_link($target) || !is_dir($target)) {
            return false;
        }
        $names = @scandir($target);
        if (!is_array($names)) {
            return true;
        }
        foreach ($names as $n) {
            if ($n !== '.' && $n !== '..' && $n !== '.well-known' && $n !== 'cgi-bin') {
                return true;
            }
        }

        return false;
    }
}

/**
 * Report newer upstream app versions. Manifests stay pinned; this only writes a review file.
 */
final class KloxoAppsUpdates
{
    /** Tests replace the HTTPS fetch. fn(string $url): string */
    public static $fetch = null;

    public static string $reportPath = '';

    public static function reportFile(): string
    {
        if (self::$reportPath !== '') {
            return self::$reportPath;
        }

        return dirname(__DIR__, 3) . '/log/apps-updates.json';
    }

    /**
     * @return list<array{app:string,pinned:string,latest:string,newer:bool,error:string}>
     */
    public static function check(): array
    {
        $errors = array();
        $apps = KloxoApps::catalog($errors);
        $out = array();
        foreach ($apps as $a) {
            $id = (string) $a['id'];
            $m = KloxoApps::manifest($id);
            $row = array(
                'app' => $id,
                'pinned' => (string) $m['version'],
                'latest' => '',
                'newer' => false,
                'error' => '',
            );
            if (!is_array($m['updates'])) {
                $row['error'] = 'no update source';
                $out[] = $row;
                continue;
            }
            try {
                $body = self::fetch((string) $m['updates']['url']);
                if (preg_match(KloxoAppsManifest::regex((string) $m['updates']['pattern']), $body, $mm) !== 1 || !isset($mm[1])) {
                    throw new KloxoAppsException('The update source did not name a version.', 'update_check');
                }
                $latest = (string) $mm[1];
                if (preg_match('/^[0-9][A-Za-z0-9._-]{0,30}$/', $latest) !== 1) {
                    throw new KloxoAppsException('The update source named an unusable version.', 'update_check');
                }
                $row['latest'] = $latest;
                $row['newer'] = self::isNewer($latest, (string) $m['version']);
            } catch (Throwable $e) {
                $row['error'] = $e->getMessage();
            }
            $out[] = $row;
        }
        $file = self::reportFile();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode(array('checked_at' => time(), 'apps' => $out), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            @file_put_contents($file, $json . "\n");
            @chmod($file, 0644);
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function newer(): array
    {
        $raw = @file_get_contents(self::reportFile());
        $j = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($j) || !isset($j['apps']) || !is_array($j['apps'])) {
            return array();
        }
        $out = array();
        foreach ($j['apps'] as $row) {
            if (is_array($row) && !empty($row['newer'])) {
                $out[] = $row;
            }
        }

        return $out;
    }

    private static function isNewer(string $latest, string $pinned): bool
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $latest, $a) === 1
            && preg_match('/^(\d{4}-\d{2}-\d{2})/', $pinned, $b) === 1) {
            return strcmp($latest, $pinned) > 0;
        }

        return version_compare($latest, $pinned, '>');
    }

    private static function fetch(string $url): string
    {
        if (is_callable(self::$fetch)) {
            $body = (self::$fetch)($url);
            if (!is_string($body)) {
                throw new KloxoAppsException('The update source did not answer.', 'update_check');
            }

            return $body;
        }
        for ($hop = 0; $hop < 4; $hop++) {
            if (!str_starts_with($url, 'https://')) {
                throw new KloxoAppsException('The update source must use https.', 'update_check');
            }
            $ctx = stream_context_create(array(
                'http' => array(
                    'method' => 'GET',
                    'timeout' => 20,
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'header' => "User-Agent: KloxoCP-ClickInstall/1\r\n",
                ),
                'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
            ));
            $body = @file_get_contents($url, false, $ctx, 0, 1048576);
            $status = 0;
            $location = '';
            foreach ($http_response_header ?? array() as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $sm) === 1) {
                    $status = (int) $sm[1];
                } elseif (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
            }
            if ($status >= 300 && $status < 400 && $location !== '') {
                if (str_starts_with($location, '/')) {
                    $parts = parse_url($url);
                    $location = 'https://' . (string) ($parts['host'] ?? '') . $location;
                }
                $url = $location;
                continue;
            }
            if ($status !== 200 || !is_string($body) || $body === '') {
                throw new KloxoAppsException('The update source did not answer.', 'update_check');
            }

            return $body;
        }

        throw new KloxoAppsException('The update source redirected too many times.', 'update_check');
    }
}
