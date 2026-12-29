<?php
declare(strict_types=1);

/**
 * Click Install jobs: the glue between the panel page and KloxoApps::install.
 *
 *  panel (lxlabs)  --rl_exec_get-->  kloxo-backend (root)  KloxoAppsJobs::start()
 *      start() re-resolves docroot, Unix user and PHP from the panel database
 *      (the browser only ever names the domain, the app, a folder and the form
 *      fields), validates everything, writes a root-only request file, writes a
 *      status file and starts bin/common/run-app-install.php detached
 *      (systemd-run, else lxshell_background).
 *  runner (root)   KloxoAppsJobs::runJob()  -> KloxoApps::install() with a
 *      progress callback that rewrites <root>/log/apps/<id>.json.
 *  panel           KloxoAppsJobs::status()  reads that file (no secrets in it).
 *
 * The request file holds the form values (including the admin password); it is
 * 0600 root, read once and deleted before anything runs. The status file never
 * holds a password, and failure text is scrubbed of every secret the job knew.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

require_once __DIR__ . '/kloxo_apps.php';

final class KloxoAppsJobs
{
    /** Jobs older than this with no progress are reported as stopped. */
    public const STALE_SECONDS = 900;
    /** Finished status files are removed after this long. */
    public const KEEP_SECONDS = 604800;

    /** Directory for request/status files; tests point it elsewhere. */
    public static string $dir = '';
    /** Tests: null = require root; true/false forces the answer. */
    public static ?bool $isRoot = null;
    /** Tests: replace panel database lookup. fn(string $domain): ?array{nname,customer_name,docroot,ttype,php_selected}. */
    public static $webLookup = null;
    /** Tests: replace the process start. fn(string $jobId): bool. */
    public static $starter = null;
    /** Tests: replace the PHP CLI choice. fn(?string $phpId): string. */
    public static $phpResolver = null;
    /** Tests: replace the has-own-certificate check. fn(string $domain): bool. */
    public static $certCheck = null;
    /** Tests: replace the home folder lookup. fn(string $unixUser): string. */
    public static $homeResolver = null;
    /** Tests: replace the client parent lookup. fn(string $clientNname): string parent client nname ('' = none). */
    public static $clientParent = null;
    /** Tests: dependency overrides for KloxoApps::install in runJob. */
    public static array $installDeps = array();

    public static function dir(): string
    {
        return self::$dir !== '' ? self::$dir : dirname(__DIR__, 3) . '/log/apps';
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{12}$/', $id) === 1;
    }

    private static function root(): bool
    {
        if (self::$isRoot !== null) {
            return self::$isRoot;
        }

        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    private static function ensureDir(): string
    {
        $d = self::dir();
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        if (!is_dir($d)) {
            throw new KloxoAppsException('Could not prepare the install folder.', 'failed');
        }

        return $d;
    }

    // ---- access ---------------------------------------------------------

    /**
     * May this panel login manage apps on $domain? The administrator may on any
     * domain; a client only on domains of itself or of its own (sub)clients.
     */
    public static function mayManage(string $loginName, bool $isAdmin, string $domain): bool
    {
        $domain = strtolower(trim($domain));
        $row = self::lookupWeb($domain);
        if ($row === null) {
            return false;
        }
        if ($isAdmin) {
            return true;
        }
        $n = trim((string) ($row['customer_name'] ?? ''));
        for ($depth = 0; $n !== '' && $depth < 8; $depth++) {
            if ($n === $loginName) {
                return true;
            }
            $n = self::parentClient($n);
        }

        return false;
    }

    private static function parentClient(string $nname): string
    {
        if (self::$clientParent !== null) {
            return (string) (self::$clientParent)($nname);
        }
        if (!class_exists('Sqlite')) {
            return '';
        }
        $db = new Sqlite(null, 'client');
        $rows = $db->getRows('nname', $nname, array('parent_clname'));
        $p = is_array($rows) && isset($rows[0]['parent_clname']) ? (string) $rows[0]['parent_clname'] : '';

        return str_starts_with($p, 'client-') ? substr($p, 7) : '';
    }

    // ---- root side: start ------------------------------------------------

    /**
     * Check components without installing packages or downloading the app.
     *
     * @return array{ok:bool,error?:string,code?:string,reasons?:list<string>}
     */
    public static function preflight(string $domain, string $app): array
    {
        if (!self::root()) {
            return array('ok' => false, 'error' => 'The panel back end did not answer (not root).', 'code' => 'no_backend');
        }
        try {
            $domain = strtolower(trim($domain));
            $t = self::resolveTarget($domain);
            $m = KloxoApps::manifest($app);
            $prep = self::$installDeps;
            $prep += array(
                'phpInfo' => array(KloxoApps::class, 'probePhp'),
                'dbReady' => array(KloxoApps::class, 'mariadbReady'),
            );
            KloxoApps::ensureComponents($m, $t['php_bin'], $prep, false);

            return array('ok' => true);
        } catch (KloxoAppsException $e) {
            return array('ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode, 'reasons' => $e->reasons !== array() ? $e->reasons : array($e->getMessage()));
        } catch (Throwable $e) {
            return array('ok' => false, 'error' => 'The install requirements could not be checked.', 'code' => 'failed', 'reasons' => array('The install requirements could not be checked.'));
        }
    }

    /**
     * @param array<string,mixed> $fields form values by field name
     * @return array{ok:bool,job?:string,error?:string,code?:string,field_errors?:array<string,string>,reasons?:list<string>}
     */
    public static function start(string $domain, string $app, string $subdir, array $fields): array
    {
        if (!self::root()) {
            return array('ok' => false, 'error' => 'The panel back end did not answer (not root).', 'code' => 'no_backend');
        }
        try {
            $domain = strtolower(trim($domain));
            $t = self::resolveTarget($domain);
            $m = KloxoApps::manifest($app);
            $req = $t + array('app' => $app, 'subdir' => $subdir, 'fields' => $fields);
            $chk = KloxoApps::checkRequest($req);
            $clean = KloxoApps::validateFields($m, $fields);
            $prep = self::$installDeps;
            $prep += array(
                'phpInfo' => array(KloxoApps::class, 'probePhp'),
                'installPackages' => array(KloxoApps::class, 'installExtensionPackages'),
                'reloadFpm' => array(KloxoApps::class, 'reloadSiteFpm'),
                'dbReady' => array(KloxoApps::class, 'mariadbReady'),
                'dbStart' => array(KloxoApps::class, 'startMariadb'),
            );
            KloxoApps::ensureComponents($m, $chk['php_bin'], $prep, true);
            if (($m['web_root'] ?? '') !== '' && $chk['subdir'] !== '') {
                throw new KloxoAppsException(
                    $m['name'] . ' must be installed at the main address. Leave the folder empty.',
                    'bad_target',
                    array('subdir' => 'Leave the folder empty for ' . $m['name'] . '.')
                );
            }
            if (KloxoAppsRegistry::findTarget($chk['domain'], $chk['subdir']) !== null) {
                throw new KloxoAppsException(
                    'An app is already installed there.',
                    'already_installed',
                    array('subdir' => 'An app is already installed in this location.')
                );
            }
            if (self::activeFor($chk['domain'], $chk['subdir']) !== null) {
                throw new KloxoAppsException('An install is already running for this location.', 'busy');
            }
            if (!is_dir($chk['docroot']) && !self::createDocroot($chk['home'], $chk['docroot'], $chk['unix_user'])) {
                throw new KloxoAppsException(
                    'The site folder ' . $chk['docroot'] . ' does not exist yet and could not be created. '
                    . 'Wait a minute for the domain to finish setting up, then try again.',
                    'bad_target'
                );
            }
            $prefetch = self::$installDeps['prefetch'] ?? array(KloxoAppsFetch::class, 'ensureArchive');
            try {
                $prefetch($m['download']);
            } catch (KloxoAppsException $e) {
                $why = $m['name'] . ' was not installed. The app files could not be downloaded. ' . $e->getMessage();
                $ex = new KloxoAppsException($why, $e->errorCode !== '' ? $e->errorCode : 'download_failed');
                $ex->reasons = array('The app files could not be downloaded. ' . $e->getMessage());
                throw $ex;
            }

            $dir = self::ensureDir();
            self::prune($dir);
            $id = bin2hex(random_bytes(6));
            $now = time();
            $request = $req;
            $request['fields'] = $clean;
            $request['job_id'] = $id;
            $reqFile = $dir . '/' . $id . '.req';
            self::writeFile($reqFile, json_encode($request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}', 0600);
            self::writeStatus($id, array(
                'id' => $id,
                'state' => 'queued',
                'percent' => 0,
                'label' => 'Waiting to start',
                'app' => $m['id'],
                'name' => $m['name'],
                'domain' => $chk['domain'],
                'subdir' => $chk['subdir'],
                'owner' => $chk['unix_user'],
                'created' => $now,
                'updated' => $now,
            ));
            if (!self::launch($id)) {
                @unlink($reqFile);
                self::writeStatus($id, array(
                    'id' => $id, 'state' => 'failed', 'percent' => 0, 'label' => 'Could not start',
                    'error' => 'The installer could not be started. Try again in a moment.',
                    'app' => $m['id'], 'name' => $m['name'], 'domain' => $chk['domain'], 'subdir' => $chk['subdir'],
                    'owner' => $chk['unix_user'], 'created' => $now, 'updated' => time(),
                ));

                return array('ok' => false, 'error' => 'The installer could not be started. Try again in a moment.', 'code' => 'failed');
            }

            return array('ok' => true, 'job' => $id);
        } catch (KloxoAppsException $e) {
            return array('ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode, 'field_errors' => $e->fieldErrors, 'reasons' => $e->reasons);
        } catch (Throwable $e) {
            if (function_exists('log_log')) {
                log_log('error', 'click-install start: ' . $e->getMessage());
            }

            return array('ok' => false, 'error' => 'The install could not be started.', 'code' => 'failed');
        }
    }

    /**
     * Remove one installed app on $domain. Runs as root so the worker can switch to the site user.
     *
     * @return array{ok:bool,error?:string,code?:string}
     */
    public static function remove(string $domain, string $id): array
    {
        if (!self::root()) {
            return array('ok' => false, 'error' => 'The panel back end did not answer (not root).', 'code' => 'no_backend');
        }
        try {
            $domain = strtolower(trim($domain));
            $rec = KloxoAppsRegistry::find($id);
            if ($rec === null || strtolower((string) ($rec['domain'] ?? '')) !== $domain) {
                throw new KloxoAppsException('This app is not installed on this domain.', 'not_found');
            }
            $t = self::resolveTarget($domain);
            if ((string) ($rec['unix_user'] ?? '') !== '' && (string) $rec['unix_user'] !== $t['unix_user']) {
                throw new KloxoAppsException('This install does not belong to the site user.', 'bad_target');
            }
            $deps = self::$installDeps;
            if (!isset($deps['dropDb'])) {
                if (!class_exists('KloxoAppsPanelDb', false)) {
                    require_once __DIR__ . '/kloxo_apps_db.php';
                }
                $deps += KloxoAppsPanelDb::deps();
            }
            KloxoApps::uninstall($id, $deps, array(
                'home' => $t['home'],
                'unix_user' => $t['unix_user'],
                'php_bin' => $t['php_bin'],
            ));

            return array('ok' => true);
        } catch (KloxoAppsException $e) {
            return array('ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode);
        } catch (Throwable $e) {
            if (function_exists('log_log')) {
                log_log('error', 'click-install remove: ' . $e->getMessage());
            }

            return array('ok' => false, 'error' => 'The app could not be removed.', 'code' => 'failed');
        }
    }

    /**
     * Back up one installed app on $domain.
     *
     * @return array{ok:bool,stamp?:string,error?:string,code?:string}
     */
    public static function backup(string $domain, string $id): array
    {
        return self::manage($domain, $id, 'backup');
    }

    /**
     * Restore one installed app on $domain from its last backup.
     *
     * @return array{ok:bool,stamp?:string,error?:string,code?:string}
     */
    public static function restore(string $domain, string $id): array
    {
        return self::manage($domain, $id, 'restore');
    }

    /**
     * Upgrade one installed app on $domain to the catalog version.
     *
     * @return array{ok:bool,stamp?:string,error?:string,code?:string}
     */
    public static function upgrade(string $domain, string $id): array
    {
        return self::manage($domain, $id, 'upgrade');
    }

    /**
     * Clone one install to an empty folder on a domain of the same site user.
     *
     * @return array{ok:bool,id?:string,url?:string,error?:string,code?:string}
     */
    public static function cloneApp(string $domain, string $id, string $destDomain, string $destSubdir): array
    {
        if (!self::root()) {
            return array('ok' => false, 'error' => 'The panel back end did not answer (not root).', 'code' => 'no_backend');
        }
        try {
            $domain = strtolower(trim($domain));
            $destDomain = strtolower(trim($destDomain));
            $rec = KloxoAppsRegistry::find($id);
            if ($rec === null || strtolower((string) ($rec['domain'] ?? '')) !== $domain) {
                throw new KloxoAppsException('This app is not installed on this domain.', 'not_found');
            }
            $src = self::resolveTarget($domain);
            $dst = self::resolveTarget($destDomain);
            if ($src['unix_user'] !== $dst['unix_user']) {
                throw new KloxoAppsException('The clone destination must belong to the same site user.', 'bad_target');
            }
            $deps = self::$installDeps;
            if (!isset($deps['createDb'])) {
                if (!class_exists('KloxoAppsPanelDb', false)) {
                    require_once __DIR__ . '/kloxo_apps_db.php';
                }
                $deps += KloxoAppsPanelDb::deps();
            }
            $got = KloxoApps::cloneInstall($id, array(
                'domain' => $dst['domain'],
                'docroot' => $dst['docroot'],
                'subdir' => $destSubdir,
                'unix_user' => $dst['unix_user'],
                'home' => $dst['home'],
                'scheme' => $dst['scheme'],
                'php_bin' => $dst['php_bin'],
                'owner' => $dst['owner'],
            ), $deps, array(
                'home' => $src['home'],
                'unix_user' => $src['unix_user'],
                'php_bin' => $src['php_bin'],
            ));

            return array('ok' => true, 'id' => (string) $got['id'], 'url' => (string) $got['url']);
        } catch (KloxoAppsException $e) {
            return array('ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode);
        } catch (Throwable $e) {
            if (function_exists('log_log')) {
                log_log('error', 'click-install clone: ' . $e->getMessage());
            }

            return array('ok' => false, 'error' => 'The app could not be cloned.', 'code' => 'failed');
        }
    }

    /**
     * @return array{ok:bool,stamp?:string,error?:string,code?:string}
     */
    private static function manage(string $domain, string $id, string $act): array
    {
        if (!self::root()) {
            return array('ok' => false, 'error' => 'The panel back end did not answer (not root).', 'code' => 'no_backend');
        }
        try {
            $domain = strtolower(trim($domain));
            $rec = KloxoAppsRegistry::find($id);
            if ($rec === null || strtolower((string) ($rec['domain'] ?? '')) !== $domain) {
                throw new KloxoAppsException('This app is not installed on this domain.', 'not_found');
            }
            $t = self::resolveTarget($domain);
            if ((string) ($rec['unix_user'] ?? '') !== '' && (string) $rec['unix_user'] !== $t['unix_user']) {
                throw new KloxoAppsException('This install does not belong to the site user.', 'bad_target');
            }
            $live = array(
                'home' => $t['home'],
                'unix_user' => $t['unix_user'],
                'php_bin' => $t['php_bin'],
            );
            $deps = self::$installDeps;
            if ($act === 'backup') {
                $got = KloxoApps::backup($id, $deps, $live);
            } elseif ($act === 'upgrade') {
                $got = KloxoApps::upgrade($id, $deps, $live);
            } else {
                $got = KloxoApps::restoreBackup($id, '', $deps, $live);
            }

            return array('ok' => true, 'stamp' => (string) ($got['stamp'] ?? ''));
        } catch (KloxoAppsException $e) {
            return array('ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode);
        } catch (Throwable $e) {
            if (function_exists('log_log')) {
                log_log('error', 'click-install ' . $act . ': ' . $e->getMessage());
            }

            return array('ok' => false, 'error' => 'The app could not be ' . ($act === 'backup' ? 'backed up.' : 'restored.'), 'code' => 'failed');
        }
    }

    /**
     * Everything about the site comes from the panel database, never from the browser.
     *
     * @return array{domain:string,docroot:string,unix_user:string,home:string,scheme:string,php_bin:string,owner:string}
     */
    public static function resolveTarget(string $domain): array
    {
        $row = self::lookupWeb($domain);
        if ($row === null) {
            throw new KloxoAppsException('This domain was not found.', 'bad_target');
        }
        if (isset($row['ttype']) && (string) $row['ttype'] !== '' && (string) $row['ttype'] !== 'virtual') {
            throw new KloxoAppsException('This domain only redirects to another address, so there is no site folder to install into.', 'bad_target');
        }
        $user = trim((string) ($row['customer_name'] ?? ''));
        $user = str_replace(' ', '', $user);
        if ($user !== '' && is_numeric($user[0])) {
            $user = 'a' . $user;
        }
        if (preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $user) !== 1 || $user === 'root') {
            throw new KloxoAppsException('The site owner has no Unix account yet.', 'bad_target');
        }
        $home = '';
        if (self::$homeResolver !== null) {
            $home = (string) (self::$homeResolver)($user);
        } else {
            $pw = function_exists('posix_getpwnam') ? posix_getpwnam($user) : false;
            $home = is_array($pw) ? (string) $pw['dir'] : '';
        }
        if ($home === '') {
            throw new KloxoAppsException('The site owner has no Unix account yet. Try again in a minute.', 'bad_target');
        }
        $rel = trim((string) ($row['docroot'] ?? ''), '/');
        if ($rel === '') {
            $rel = (string) $row['nname'];
        }
        if (!KloxoAppsPaths::relativeOk($rel)) {
            throw new KloxoAppsException('The domain folder is not valid.', 'bad_target');
        }
        $docroot = $home . '/' . $rel;
        // A symlinked docroot could point anywhere; the worker runs as the user, but refuse outright.
        if (is_link($docroot)) {
            throw new KloxoAppsException('The domain folder is a link; Click Install needs a real folder.', 'bad_target');
        }

        return array(
            'domain' => (string) $row['nname'],
            'docroot' => $docroot,
            'unix_user' => $user,
            'home' => $home,
            'scheme' => self::hasOwnCert((string) $row['nname']) ? 'https' : 'http',
            'php_bin' => self::phpBinFor((string) ($row['php_selected'] ?? '')),
            'owner' => $user,
        );
    }

    /**
     * The web sync creates the folder, but it runs after Add Domain returns. A plain
     * single-level folder directly under the owner's home is created here the same way
     * (0755, owned by the user). mkdir never follows a final symlink and the owner is set
     * with lchown, so a user cannot turn this into a root write elsewhere; deeper paths
     * must already exist.
     */
    private static function createDocroot(string $home, string $docroot, string $user): bool
    {
        if (!is_dir($home) || is_link($home) || dirname($docroot) !== $home || is_link($docroot)) {
            return false;
        }
        if (!@mkdir($docroot, 0755) && !is_dir($docroot)) {
            return false;
        }
        if (is_link($docroot)) {
            return false;
        }
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @lchown($docroot, $user);
            @lchgrp($docroot, $user);
        }

        return is_dir($docroot) && !is_link($docroot);
    }

    /** @return array<string,mixed>|null */
    private static function lookupWeb(string $domain): ?array
    {
        if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1) {
            return null;
        }
        if (self::$webLookup !== null) {
            $r = (self::$webLookup)($domain);

            return is_array($r) ? $r : null;
        }
        if (!class_exists('Sqlite')) {
            return null;
        }
        $db = new Sqlite(null, 'web');
        $rows = $db->getRows('nname', $domain, array('nname', 'customer_name', 'docroot', 'ttype', 'php_selected'));

        if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) {
            return null;
        }
        $row = $rows[0];
        if (trim((string) ($row['docroot'] ?? ''), '/') === '') {
            // A fresh Add Domain can leave the web row's docroot empty until the sync runs; the domain row has it.
            $drows = (new Sqlite(null, 'domain'))->getRows('nname', $domain, array('docroot'));
            if (is_array($drows) && isset($drows[0]['docroot'])) {
                $row['docroot'] = (string) $drows[0]['docroot'];
            }
        }

        return $row;
    }

    private static function hasOwnCert(string $domain): bool
    {
        if (self::$certCheck !== null) {
            return (bool) (self::$certCheck)($domain);
        }
        if (!class_exists('KloxoSsl')) {
            return false;
        }
        $base = KloxoSsl::sslDir() . '/' . $domain;

        return is_file($base . '.key') && (is_file($base . '.pem') || is_file($base . '.crt'));
    }

    private static function phpBinFor(string $selected): string
    {
        if (self::$phpResolver !== null) {
            return (string) (self::$phpResolver)($selected);
        }
        if (!class_exists('KloxoPhpver')) {
            return '/usr/bin/php';
        }
        $id = $selected;
        if ($id === '' || strtolower($id) === '--default--' || stripos($id, 'php used') !== false) {
            $id = KloxoPhpver::activeId();
        }

        return KloxoPhpver::cliBin($id);
    }

    private static function launch(string $id): bool
    {
        if (self::$starter !== null) {
            return (bool) (self::$starter)($id);
        }
        $root = dirname(__DIR__, 3);
        $runner = $root . '/bin/common/run-app-install.php';
        if (!is_file($runner)) {
            return false;
        }
        $php = function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php';
        $systemd = '/usr/bin/systemd-run';
        if (is_executable($systemd)) {
            $p = @proc_open(
                array($systemd, '--no-block', '--collect', '--unit=kloxo-app-install-' . $id, $php, $runner, '--root=' . $root, '--job=' . $id),
                array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
                $pipes
            );
            if (is_resource($p)) {
                stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                if (proc_close($p) === 0) {
                    return true;
                }
            }
        }
        if (function_exists('lxshell_background')) {
            lxshell_background($php, $runner, '--root=' . $root, '--job=' . $id);

            return true;
        }

        return false;
    }

    // ---- runner side -------------------------------------------------------

    /** Runs one queued job to the end. Returns the process exit code. */
    public static function runJob(string $id): int
    {
        if (!self::validId($id)) {
            return 2;
        }
        $dir = self::dir();
        $reqFile = $dir . '/' . $id . '.req';
        $raw = is_file($reqFile) ? file_get_contents($reqFile) : false;
        @unlink($reqFile);
        $req = is_string($raw) ? json_decode($raw, true) : null;
        $status = self::readStatus($id);
        if (!is_array($req) || $status === null) {
            return 2;
        }
        $base = array(
            'id' => $id,
            'app' => (string) $status['app'],
            'name' => (string) $status['name'],
            'domain' => (string) $status['domain'],
            'subdir' => (string) $status['subdir'],
            'owner' => (string) $status['owner'],
            'created' => (int) $status['created'],
        );
        $secrets = array();
        foreach ((array) ($req['fields'] ?? array()) as $k => $v) {
            if (is_string($v) && $v !== '' && (stripos((string) $k, 'pass') !== false)) {
                $secrets[] = $v;
            }
        }
        $write = static function (array $extra) use ($base, $id): void {
            self::writeStatus($id, $extra + $base + array('updated' => time()));
        };
        $write(array('state' => 'running', 'percent' => 2, 'label' => 'Starting'));
        $deps = self::$installDeps;
        if (!isset($deps['createDb'])) {
            if (!class_exists('KloxoAppsPanelDb', false)) {
                require_once __DIR__ . '/kloxo_apps_db.php';
            }
            // Real runs: the database is a normal panel database of the site owner (Databases list, SQL Manager, quota, backup).
            $deps += KloxoAppsPanelDb::deps();
        }
        $deps['progress'] = static function (int $pct, string $label) use ($write): void {
            $write(array('state' => 'running', 'percent' => max(0, min(99, $pct)), 'label' => $label));
        };
        try {
            $res = KloxoApps::install($req, $deps);
        } catch (KloxoAppsException $e) {
            $write(array(
                'state' => 'failed', 'percent' => 100, 'label' => 'Failed',
                'error' => self::scrub($e->getMessage(), $secrets),
                'code' => $e->errorCode,
            ));

            return 1;
        } catch (Throwable $e) {
            if (function_exists('log_log')) {
                log_log('error', 'click-install ' . $id . ': ' . self::scrub($e->getMessage(), $secrets));
            }
            $write(array(
                'state' => 'failed', 'percent' => 100, 'label' => 'Failed',
                'error' => 'The install failed and was undone. Nothing was left behind.',
                'code' => 'failed',
            ));

            return 1;
        }
        $write(array(
            'state' => 'done', 'percent' => 100, 'label' => 'Done',
            'url' => (string) $res['url'],
            'admin_url' => (string) $res['admin_url'],
            'admin_user' => (string) $res['admin_user'],
            'db_name' => (string) ($res['db_name'] ?? ''),
            'install_id' => (string) $res['id'],
            'warnings' => array_values(array_map('strval', (array) $res['warnings'])),
        ));

        return 0;
    }

    /** @param list<string> $secrets */
    public static function scrub(string $text, array $secrets): string
    {
        foreach ($secrets as $s) {
            if ($s !== '' && strlen($s) >= 4) {
                $text = str_replace($s, '***', $text);
            }
        }

        return mb_substr($text, 0, 600, 'UTF-8');
    }

    // ---- panel side: status -----------------------------------------------

    /**
     * @param string $owner Unix user name the caller may see ('' = any, for the administrator)
     * @return array<string,mixed>|null
     */
    public static function status(string $id, string $owner = ''): ?array
    {
        if (!self::validId($id)) {
            return null;
        }
        $s = self::readStatus($id);
        if ($s === null) {
            return null;
        }
        if ($owner !== '' && (string) $s['owner'] !== $owner) {
            return null;
        }
        if (in_array($s['state'], array('queued', 'running'), true) && time() - (int) $s['updated'] > self::STALE_SECONDS) {
            $s['state'] = 'failed';
            $s['label'] = 'Stopped';
            $s['percent'] = 100;
            $s['error'] = 'The install stopped without finishing. Nothing is installed; you can try again.';
        }

        return $s;
    }

    /** A queued/running job for this location, or null. */
    public static function activeFor(string $domain, string $subdir): ?array
    {
        foreach ((array) glob(self::dir() . '/*.json') as $f) {
            $id = basename((string) $f, '.json');
            $s = self::status($id);
            if ($s !== null && in_array($s['state'], array('queued', 'running'), true)
                && $s['domain'] === $domain && $s['subdir'] === $subdir) {
                return $s;
            }
        }

        return null;
    }

    // ---- files -------------------------------------------------------------

    /** @return array<string,mixed>|null */
    private static function readStatus(string $id): ?array
    {
        $raw = @file_get_contents(self::dir() . '/' . $id . '.json');
        $j = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($j)) {
            return null;
        }
        foreach (array('state', 'app', 'name', 'domain', 'subdir', 'owner') as $k) {
            if (!isset($j[$k]) || !is_string($j[$k])) {
                return null;
            }
        }
        $j['percent'] = (int) ($j['percent'] ?? 0);
        $j['updated'] = (int) ($j['updated'] ?? 0);
        $j['created'] = (int) ($j['created'] ?? 0);
        $j['label'] = (string) ($j['label'] ?? '');

        return $j;
    }

    /** @param array<string,mixed> $s */
    private static function writeStatus(string $id, array $s): void
    {
        self::writeFile(self::dir() . '/' . $id . '.json', json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}', 0644);
    }

    private static function writeFile(string $path, string $body, int $mode): void
    {
        $tmp = $path . '.' . getmypid() . '.tmp';
        $old = umask(0077);
        $ok = @file_put_contents($tmp, $body) !== false;
        umask($old);
        if (!$ok) {
            throw new KloxoAppsException('Could not write the install state.', 'failed');
        }
        @chmod($tmp, $mode);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new KloxoAppsException('Could not write the install state.', 'failed');
        }
    }

    private static function prune(string $dir): void
    {
        $cut = time() - self::KEEP_SECONDS;
        foreach ((array) glob($dir . '/*') as $f) {
            if (is_file((string) $f) && (int) @filemtime((string) $f) < $cut) {
                @unlink((string) $f);
            }
        }
    }
}
