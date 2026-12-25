<?php
declare(strict_types=1);

/**
 * Panel self-update: look at the repository for a newer version and, when there is one, run
 * `kloxocp upcp` (snapshot, apply, health check, automatic rollback) in the background.
 *
 * Everything that writes runs as root: kloxo-backend (panel buttons), the kloxo-selfupdate.timer
 * (`bin/kloxo-selfupdate auto`) and the detached job (`bin/kloxo-selfupdate run`, started with
 * systemd-run so it outlives the kloxo-php / kloxo-backend restarts that upcp itself causes).
 * The panel only READS `var/update/state.json` and asks the backend for anything else.
 *
 * State (var/update/state.json, 0644):
 *   installed, latest, available, checked_at, check_error, failed_target,
 *   job: {state: idle|running|done, from, to, trigger, started_at, finished_at,
 *         ok, rolled_back, error, acked}
 *
 * Standalone: no panel includes (usable from the CLI and the panel). No shell strings.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoSelfUpdate
{
    /** @var callable|null fn(list<string> $argv, int $timeout): array{code:int,out:string,err:string} */
    public static $runner = null;
    /** @var string|null program root override (tests) */
    public static ?string $rootOverride = null;
    /** @var string|null source checkout override (tests) */
    public static ?string $srcOverride = null;
    /** @var bool|null force "is root" (tests) */
    public static ?bool $rootUserOverride = null;
    /** @var int|null clock override (tests) */
    public static ?int $now = null;

    private const VERSION_RE = '/^[0-9]+(?:\.[0-9]+)*-[0-9]{4,14}$/';
    private const STALE_RUNNING = 10800; // 3 h: a job with no lock and no news is dead

    public static function root(): string
    {
        if (self::$rootOverride !== null) {
            return rtrim(self::$rootOverride, '/');
        }
        $env = getenv('KLOXO_ROOT');
        if (is_string($env) && $env !== '' && is_dir($env . '/httpdocs')) {
            return rtrim($env, '/');
        }

        return dirname(__DIR__, 3);
    }

    public static function dir(): string
    {
        return self::root() . '/var/update';
    }

    public static function statePath(): string
    {
        return self::dir() . '/state.json';
    }

    public static function configPath(): string
    {
        return self::root() . '/etc/conf/selfupdate.json';
    }

    private static function lockPath(): string
    {
        return self::dir() . '/job.lock';
    }

    private static function now(): int
    {
        return self::$now ?? time();
    }

    private static function isRoot(): bool
    {
        if (self::$rootUserOverride !== null) {
            return self::$rootUserOverride;
        }

        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    /** Version of the code that is installed (bin/kloxoversion). */
    public static function installedVersion(): string
    {
        $f = self::root() . '/bin/kloxoversion';
        clearstatcache(true, $f);
        $v = is_file($f) ? trim((string) @file_get_contents($f)) : '';

        return preg_match(self::VERSION_RE, $v) === 1 ? $v : '';
    }

    /**
     * Is $a newer than $b? (10.1-2026121005 form: dotted release, then the build stamp.)
     */
    public static function isNewer(string $a, string $b): bool
    {
        if (preg_match(self::VERSION_RE, $a) !== 1) {
            return false;
        }
        if (preg_match(self::VERSION_RE, $b) !== 1) {
            return true;
        }
        [$ra, $sa] = explode('-', $a, 2);
        [$rb, $sb] = explode('-', $b, 2);
        $c = version_compare($ra, $rb);
        if ($c !== 0) {
            return $c > 0;
        }

        return strcmp(str_pad($sa, 14, '0'), str_pad($sb, 14, '0')) > 0;
    }

    /**
     * A "major" update changes the dotted release (10.1 -> 10.2 or 11.0). Only the build stamp moving
     * (10.1-2026121005 -> 10.1-2026121101) is a minor update, the kind the nightly job installs by itself.
     */
    public static function isMajorChange(string $from, string $to): bool
    {
        if (preg_match(self::VERSION_RE, $from) !== 1 || preg_match(self::VERSION_RE, $to) !== 1) {
            return false;
        }

        return explode('-', $from, 2)[0] !== explode('-', $to, 2)[0];
    }

    /** @return array{auto:bool} */
    public static function config(): array
    {
        $cfg = ['auto' => true];
        $f = self::configPath();
        clearstatcache(true, $f);
        if (is_file($f)) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d) && array_key_exists('auto', $d)) {
                $cfg['auto'] = (bool) $d['auto'];
            }
        }

        return $cfg;
    }

    /** Root: turn automatic updates on/off. */
    public static function setAuto(bool $on): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'];
        }
        $f = self::configPath();
        $dir = dirname($f);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'cannot create ' . $dir];
        }
        if (!self::writeAtomic($f, json_encode(['auto' => $on], JSON_PRETTY_PRINT) . "\n", 0644)) {
            return ['ok' => false, 'error' => 'cannot write ' . $f];
        }

        return ['ok' => true, 'auto' => $on];
    }

    /** @return array<string,mixed> */
    private static function blankJob(): array
    {
        return ['state' => 'idle', 'from' => '', 'to' => '', 'trigger' => '', 'started_at' => 0, 'finished_at' => 0,
            'ok' => false, 'rolled_back' => false, 'error' => '', 'acked' => true];
    }

    /** @return array<string,mixed> */
    private static function rawState(): array
    {
        $st = ['installed' => '', 'latest' => '', 'available' => false, 'checked_at' => 0, 'check_error' => '',
            'failed_target' => '', 'job' => self::blankJob()];
        $f = self::statePath();
        // Another process (kloxo-backend, systemd-run upcp) writes this file; FPM workers
        // keep a stat cache across requests, so a Check/Update redirect used to re-read the old snapshot.
        clearstatcache(true, $f);
        if (is_file($f)) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d)) {
                foreach ($st as $k => $v) {
                    if ($k === 'job') {
                        if (isset($d['job']) && is_array($d['job'])) {
                            $st['job'] = array_merge(self::blankJob(), $d['job']);
                        }
                    } elseif (array_key_exists($k, $d) && gettype($d[$k]) === gettype($v)) {
                        $st[$k] = $d[$k];
                    }
                }
            }
        }

        return $st;
    }

    /**
     * Whatever the panel needs to draw: the stored state with the live installed version, whether a
     * running job is really alive, and whether an automatic update is switched on. Read-only.
     *
     * @return array<string,mixed>
     */
    public static function status(): array
    {
        $st = self::rawState();
        $st['installed'] = self::installedVersion() ?: (string) $st['installed'];
        $st['available'] = $st['latest'] !== '' && self::isNewer((string) $st['latest'], (string) $st['installed']);
        $job = $st['job'];
        // upcp writes bin/kloxoversion while the job is still running (health check, then the
        // panel restart). The Update page must keep waiting until that job releases its lock:
        // reloading earlier lands on a page whose Atlas files are still being replaced, and the
        // browser then paints the old header. Once the lock is free and the version matches,
        // the job finished even if it could not save "done" across the restart.
        if ($job['state'] === 'running' && ($job['trigger'] ?? '') !== 'rollback' && $job['to'] !== '' && $st['installed'] === $job['to'] && !self::jobAlive($job)) {
            $job['state'] = 'done';
            $job['ok'] = true;
            $job['error'] = '';
            $job['finished_at'] = $job['finished_at'] ?: self::now();
            $job['acked'] = false;
            $st['job'] = $job;
            $st['available'] = $st['latest'] !== '' && self::isNewer((string) $st['latest'], (string) $st['installed']);
        } elseif ($job['state'] === 'running' && !self::jobAlive($job)) {
            $job['state'] = 'done';
            $job['ok'] = false;
            $job['error'] = $job['error'] !== '' ? $job['error'] : 'The update process ended without reporting a result. Check /var/log/kloxo-update.log.';
            $job['finished_at'] = $job['finished_at'] ?: self::now();
            $job['acked'] = false;
            $st['job'] = $job;
        }
        $st['major'] = $st['available'] && self::isMajorChange((string) $st['installed'], (string) $st['latest']);
        $st['auto'] = self::config()['auto'];
        $st['needs_ack'] = $st['job']['state'] === 'done' && !$st['job']['acked'];
        $st['snapshots'] = self::snapshots();

        return $st;
    }

    public static function snapDir(): string
    {
        return self::root() . '/var/backups/kloxocp';
    }

    /**
     * Panel snapshots the Update page may roll back to: last 3 minor + 1 major.
     *
     * @return list<array{stamp:string,version:string,release:string,kind:string,created_at:int,created:string}>
     */
    public static function snapshots(): array
    {
        $dir = self::snapDir();
        clearstatcache(true, $dir);
        if (!is_dir($dir) || !is_readable($dir)) {
            return [];
        }
        $installed = self::installedVersion();
        $current = self::releaseOf($installed !== '' ? $installed : '0');
        $rows = [];
        foreach (scandir($dir) ?: [] as $n) {
            if (preg_match('/^[0-9]{14,17}$/', $n) !== 1 || !is_dir($dir . '/' . $n)) {
                continue;
            }
            $mf = $dir . '/' . $n . '/MANIFEST.json';
            clearstatcache(true, $mf);
            if (!is_file($mf) || !is_readable($mf)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($mf), true);
            if (!is_array($j)) {
                continue;
            }
            $version = is_string($j['version'] ?? null) ? $j['version'] : '';
            if ($version === '' && is_file($dir . '/' . $n . '/bin/kloxoversion')) {
                $version = trim((string) @file_get_contents($dir . '/' . $n . '/bin/kloxoversion'));
            }
            $release = is_string($j['release'] ?? null) && $j['release'] !== '' ? $j['release'] : self::releaseOf($version);
            $createdAt = 0;
            if (is_string($j['created_utc'] ?? null) && $j['created_utc'] !== '') {
                $createdAt = (int) strtotime($j['created_utc']);
            }
            if ($createdAt <= 0 && preg_match('/^([0-9]{14})/', $n, $m) === 1) {
                $createdAt = (int) strtotime(
                    substr($m[1], 0, 4) . '-' . substr($m[1], 4, 2) . '-' . substr($m[1], 6, 2) . ' '
                    . substr($m[1], 8, 2) . ':' . substr($m[1], 10, 2) . ':' . substr($m[1], 12, 2) . ' UTC'
                );
            }
            $rows[] = [
                'stamp' => $n,
                'version' => $version,
                'release' => $release,
                'kind' => $release === $current ? 'minor' : 'major',
                'created_at' => $createdAt,
                'created' => $createdAt > 0 ? date('Y-m-d H:i:s', $createdAt) : '',
            ];
        }
        usort($rows, static fn(array $a, array $b): int => $b['stamp'] <=> $a['stamp']);
        $minor = 0;
        $major = 0;
        $kept = [];
        foreach ($rows as $row) {
            if ($row['kind'] === 'minor') {
                if ($minor < 3) {
                    $kept[] = $row;
                    $minor++;
                }
                continue;
            }
            if ($major < 1) {
                $kept[] = $row;
                $major++;
            }
        }

        return $kept;
    }

    public static function releaseOf(string $ver): string
    {
        if (preg_match('/^([0-9]+(?:\.[0-9]+)*)/', $ver, $m) === 1) {
            return $m[1];
        }

        return $ver;
    }

    /**
     * Start a panel-code rollback to one kept snapshot (root). Hosting content is not restored.
     *
     * @return array<string,mixed>
     */
    public static function startRollback(string $stamp): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'];
        }
        if (preg_match('/^[0-9]{14,17}$/', $stamp) !== 1) {
            return ['ok' => false, 'error' => 'Invalid rollback version.'];
        }
        $now = self::status();
        if ($now['job']['state'] === 'running') {
            return ['ok' => false, 'error' => 'An update or rollback is already running.'];
        }
        $pick = null;
        foreach (self::snapshots() as $row) {
            if ($row['stamp'] === $stamp) {
                $pick = $row;
                break;
            }
        }
        if ($pick === null) {
            return ['ok' => false, 'error' => 'That rollback version is not available.'];
        }
        $st = self::rawState();
        $st['job'] = [
            'state' => 'running',
            'from' => (string) $now['installed'],
            'to' => (string) $pick['version'],
            'trigger' => 'rollback',
            'started_at' => self::now(),
            'finished_at' => 0,
            'ok' => false,
            'rolled_back' => false,
            'error' => '',
            'acked' => false,
            'stamp' => $stamp,
        ];
        if (!self::save($st)) {
            return ['ok' => false, 'error' => 'cannot write ' . self::statePath()];
        }
        $php = self::phpBinary();
        $script = self::root() . '/bin/kloxo-selfupdate';
        $sd = '/usr/bin/systemd-run';
        $argv = [$sd, '--no-block', '--collect', '--unit=kloxocp-rollback-' . self::now(),
            '--description=Kloxo CP panel rollback',
            $php, $script, 'rollback-run', '--root=' . self::root(), '--stamp=' . $stamp];
        $r = self::run($argv, 20);
        if ($r['code'] !== 0) {
            $st['job'] = array_merge($st['job'], ['state' => 'done', 'ok' => false, 'finished_at' => self::now(), 'acked' => false,
                'error' => 'Could not start the rollback job: ' . self::tail($r['err'] !== '' ? $r['err'] : $r['out'])]);
            self::save($st);

            return ['ok' => false, 'error' => $st['job']['error']];
        }

        return ['ok' => true, 'from' => $st['job']['from'], 'to' => $st['job']['to'], 'stamp' => $stamp];
    }

    public static function runRollback(string $stamp): int
    {
        if (!self::isRoot()) {
            return 1;
        }
        if (preg_match('/^[0-9]{14,17}$/', $stamp) !== 1) {
            return 1;
        }
        @mkdir(self::dir(), 0755, true);
        $lock = @fopen(self::lockPath(), 'c');
        if ($lock === false || !@flock($lock, LOCK_EX | LOCK_NB)) {
            return 1;
        }
        $st = self::rawState();
        $job = $st['job'];
        if ($job['state'] !== 'running' || ($job['trigger'] ?? '') !== 'rollback') {
            $pickVer = '';
            foreach (self::snapshots() as $row) {
                if ($row['stamp'] === $stamp) {
                    $pickVer = (string) $row['version'];
                    break;
                }
            }
            $job = array_merge(self::blankJob(), [
                'state' => 'running',
                'from' => self::installedVersion(),
                'to' => $pickVer,
                'trigger' => 'rollback',
                'started_at' => self::now(),
                'acked' => false,
                'stamp' => $stamp,
            ]);
        }
        $st['job'] = $job;
        self::save($st);

        $outFile = self::dir() . '/rollback-last.json';
        $errFile = self::dir() . '/rollback-last.err';
        $argv = [self::phpBinary(), self::root() . '/bin/kloxocp', 'rollback', '--json',
            '--root=' . self::root(), '--stamp=' . $stamp];
        $res = self::runToFiles($argv, $outFile, $errFile);
        $json = json_decode((string) @file_get_contents($outFile), true);
        $json = is_array($json) ? $json : [];
        $ok = $res === 0;
        $error = '';
        if (!$ok) {
            $error = (string) ($json['error'] ?? '');
            if ($error === '') {
                $error = self::tail((string) @file_get_contents($errFile));
            }
            if ($error === '') {
                $error = 'kloxocp rollback exited with code ' . $res;
            }
        }
        $st = self::rawState();
        $installed = self::installedVersion();
        $st['installed'] = $installed;
        $st['job'] = array_merge($job, [
            'state' => 'done',
            'to' => $installed !== '' ? $installed : (string) $job['to'],
            'ok' => $ok,
            'rolled_back' => $ok,
            'error' => $error,
            'finished_at' => self::now(),
            'acked' => false,
        ]);
        self::save($st);
        @flock($lock, LOCK_UN);
        @fclose($lock);

        return $ok ? 0 : 1;
    }

    /** @param array<string,mixed> $job */
    private static function jobAlive(array $job): bool
    {
        $lock = self::lockPath();
        clearstatcache(true, $lock);
        if (is_file($lock)) {
            $h = @fopen($lock, 'c');
            if ($h !== false) {
                $free = @flock($h, LOCK_EX | LOCK_NB);
                if ($free) {
                    @flock($h, LOCK_UN);
                }
                @fclose($h);

                return !$free; // somebody holds it: alive
            }
        }

        return (self::now() - (int) $job['started_at']) < 120; // just spawned, lock not taken yet
    }

    /** @param array<string,mixed> $st */
    private static function save(array $st): bool
    {
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        return self::writeAtomic(self::statePath(), json_encode($st, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 0644);
    }

    private static function writeAtomic(string $path, string $data, int $mode): bool
    {
        $tmp = $path . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $data) === false) {
            return false;
        }
        @chmod($tmp, $mode);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /** The git checkout upcp pulls from (same lookup as kloxocp: /usr/local/src/kloxo-cp, or the clone /opt/kloxo points into). */
    public static function sourceDir(): string
    {
        if (self::$srcOverride !== null) {
            return rtrim(self::$srcOverride, '/');
        }
        $cands = ['/usr/local/src/kloxo-cp'];
        $link = @readlink(self::root());
        if (is_string($link) && $link !== '') {
            array_unshift($cands, dirname($link));
        }
        $cands[] = dirname(self::root());
        foreach ($cands as $d) {
            if (is_dir($d . '/.git') && is_file($d . '/kloxo/bin/kloxocp')) {
                return $d;
            }
        }

        return '';
    }

    /**
     * @param list<string> $argv absolute binary first
     * @return array{code:int,out:string,err:string}
     */
    private static function run(array $argv, int $timeout = 60): array
    {
        if (self::$runner !== null) {
            return (self::$runner)($argv, $timeout);
        }
        if ($argv === [] || $argv[0] === '' || $argv[0][0] !== '/' || !is_executable($argv[0])) {
            return ['code' => 127, 'out' => '', 'err' => 'not executable: ' . ($argv[0] ?? '')];
        }
        $p = @proc_open($argv, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
            ['GIT_TERMINAL_PROMPT' => '0', 'HOME' => '/root', 'PATH' => '/usr/sbin:/usr/bin:/sbin:/bin', 'LC_ALL' => 'C']);
        if (!is_resource($p)) {
            return ['code' => 127, 'out' => '', 'err' => 'cannot start ' . $argv[0]];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $end = microtime(true) + $timeout;
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $s = proc_get_status($p);
            if (!$s['running']) {
                break;
            }
            if (microtime(true) > $end) {
                proc_terminate($p, 9);
                $err .= "\ntimeout after {$timeout}s";
                break;
            }
            usleep(100000);
        }
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($p);

        return ['code' => $s['running'] ? 124 : (int) ($s['exitcode'] >= 0 ? $s['exitcode'] : $code), 'out' => $out, 'err' => $err];
    }

    /**
     * Fetch the repository and note the newest version. Root only (git writes the checkout).
     *
     * @return array<string,mixed> status() after the check, plus ok/error
     */
    public static function check(): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'] + self::status();
        }
        $st = self::rawState();
        $st['installed'] = self::installedVersion();
        $st['checked_at'] = self::now();
        $src = self::sourceDir();
        $err = '';
        if ($src === '') {
            $err = 'No git checkout to update from (expected /usr/local/src/kloxo-cp).';
        } else {
            $git = is_executable('/usr/bin/git') ? '/usr/bin/git' : '/usr/local/bin/git';
            $f = self::run([$git, '-C', $src, 'fetch', '--quiet', '--no-tags', 'origin', 'main'], 90);
            if ($f['code'] !== 0) {
                $err = 'git fetch failed: ' . self::tail($f['err'] !== '' ? $f['err'] : $f['out']);
            } else {
                $v = self::run([$git, '-C', $src, 'show', 'origin/main:kloxo/bin/kloxoversion'], 30);
                $ver = trim($v['out']);
                if ($v['code'] !== 0 || preg_match(self::VERSION_RE, $ver) !== 1) {
                    $err = 'cannot read the version of origin/main';
                } else {
                    $st['latest'] = $ver;
                }
            }
        }
        $st['check_error'] = $err;
        $st['available'] = $err === '' && self::isNewer((string) $st['latest'], (string) $st['installed']);
        self::save($st);

        return ['ok' => $err === '', 'error' => $err] + self::status();
    }

    private static function tail(string $s): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');

        return strlen($s) > 240 ? substr($s, -240) : $s;
    }

    /**
     * Start `kloxocp upcp` in the background (root). $trigger: manual|auto.
     *
     * @return array<string,mixed>
     */
    public static function start(string $trigger = 'manual'): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'];
        }
        $trigger = $trigger === 'auto' ? 'auto' : 'manual';
        $now = self::status();
        if ($now['job']['state'] === 'running') {
            return ['ok' => false, 'error' => 'An update is already running.'];
        }
        $chk = self::check();
        if ($chk['check_error'] !== '') {
            return ['ok' => false, 'error' => $chk['check_error']];
        }
        if (!$chk['available']) {
            return ['ok' => false, 'error' => 'Already up to date (' . $chk['installed'] . ').', 'uptodate' => true];
        }
        $st = self::rawState();
        $st['job'] = ['state' => 'running', 'from' => (string) $chk['installed'], 'to' => (string) $chk['latest'], 'trigger' => $trigger,
            'started_at' => self::now(), 'finished_at' => 0, 'ok' => false, 'rolled_back' => false, 'error' => '', 'acked' => false];
        if (!self::save($st)) {
            return ['ok' => false, 'error' => 'cannot write ' . self::statePath()];
        }
        $php = self::phpBinary();
        $script = self::root() . '/bin/kloxo-selfupdate';
        $sd = '/usr/bin/systemd-run';
        $argv = [$sd, '--no-block', '--collect', '--unit=kloxocp-upcp-' . self::now(), '--description=Kloxo CP update (kloxocp upcp)',
            $php, $script, 'run', '--root=' . self::root()];
        $r = self::run($argv, 20);
        if ($r['code'] !== 0) {
            $st['job'] = array_merge($st['job'], ['state' => 'done', 'ok' => false, 'finished_at' => self::now(), 'acked' => false,
                'error' => 'Could not start the update job: ' . self::tail($r['err'] !== '' ? $r['err'] : $r['out'])]);
            self::save($st);

            return ['ok' => false, 'error' => $st['job']['error']];
        }

        return ['ok' => true, 'from' => $st['job']['from'], 'to' => $st['job']['to']];
    }

    private static function phpBinary(): string
    {
        $pin = self::root() . '/etc/path/php';
        $p = is_file($pin) ? trim((string) @file_get_contents($pin)) : '';
        if ($p !== '' && $p[0] === '/' && is_executable($p)) {
            return $p;
        }

        return '/usr/bin/php';
    }

    /**
     * The detached job: runs inside the systemd-run unit as root. Holds job.lock for its whole life.
     *
     * @return int exit code
     */
    public static function runJob(): int
    {
        if (!self::isRoot()) {
            return 1;
        }
        @mkdir(self::dir(), 0755, true);
        $lock = @fopen(self::lockPath(), 'c');
        if ($lock === false || !@flock($lock, LOCK_EX | LOCK_NB)) {
            return 1; // another job
        }
        $st = self::rawState();
        $job = $st['job'];
        if ($job['state'] !== 'running') { // started by hand: record it
            $job = array_merge(self::blankJob(), ['state' => 'running', 'from' => self::installedVersion(), 'to' => (string) $st['latest'],
                'trigger' => 'manual', 'started_at' => self::now(), 'acked' => false]);
        }
        $st['job'] = $job;
        self::save($st);

        $outFile = self::dir() . '/upcp-last.json';
        $errFile = self::dir() . '/upcp-last.err';
        $argv = [self::phpBinary(), self::root() . '/bin/kloxocp', 'upcp', '--yes', '--json', '--root=' . self::root()];
        $res = self::runToFiles($argv, $outFile, $errFile);

        $json = json_decode((string) @file_get_contents($outFile), true);
        $json = is_array($json) ? $json : [];
        $ok = $res === 0 && (($json['ok'] ?? true) !== false);
        $rolled = !empty($json['rolled_back']);
        $error = '';
        if (!$ok) {
            $error = (string) ($json['error'] ?? '');
            if ($error === '') {
                $error = self::tail((string) @file_get_contents($errFile));
            }
            if ($error === '') {
                $error = 'kloxocp upcp exited with code ' . $res;
            }
        }
        $st = self::rawState();
        $installed = self::installedVersion();
        $st['installed'] = $installed;
        $to = $ok && $installed !== '' ? $installed : (string) ($json['to_version'] ?? $job['to']);
        $st['job'] = array_merge($job, ['state' => 'done', 'to' => $to, 'ok' => $ok, 'rolled_back' => $rolled, 'error' => $error,
            'finished_at' => self::now(), 'acked' => false]);
        $st['failed_target'] = $ok ? '' : (string) $job['to'];
        if ($ok) {
            $st['available'] = false;
        }
        self::save($st);
        @flock($lock, LOCK_UN);
        @fclose($lock);

        return $ok ? 0 : 1;
    }

    /** @param list<string> $argv */
    private static function runToFiles(array $argv, string $out, string $err): int
    {
        if (self::$runner !== null) {
            $r = (self::$runner)($argv, 7200);
            @file_put_contents($out, $r['out']);
            @file_put_contents($err, $r['err']);

            return $r['code'];
        }
        $p = @proc_open($argv, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes);
        if (!is_resource($p)) {
            return 127;
        }

        return proc_close($p);
    }

    /** Root: the admin has read the result. */
    public static function ack(): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'];
        }
        $st = self::rawState();
        $s = self::status();
        if ($s['job']['state'] === 'done') {
            $st['job'] = array_merge($s['job'], ['acked' => true]);
            self::save($st);
        }

        return ['ok' => true] + self::status();
    }

    /**
     * The timer entry point (nightly): check, and start an update when one is available and allowed.
     * Only minor updates (same dotted release) are started here; a major update waits for Update Now.
     *
     * @return array<string,mixed>
     */
    public static function auto(): array
    {
        if (!self::isRoot()) {
            return ['ok' => false, 'error' => 'not root'];
        }
        $cfg = self::config();
        $chk = self::check();
        if (!$cfg['auto']) {
            return ['ok' => true, 'action' => 'check only (automatic updates are off)'] + $chk;
        }
        if ($chk['check_error'] !== '' || !$chk['available']) {
            return ['ok' => true, 'action' => 'nothing to do'] + $chk;
        }
        if ($chk['job']['state'] === 'running') {
            return ['ok' => true, 'action' => 'already running'] + $chk;
        }
        if (!empty($chk['major'])) {
            return ['ok' => true, 'action' => 'skipped: ' . $chk['latest'] . ' is a major update (' . $chk['installed'] . ' -> ' . $chk['latest'] . '); install it with Update Now'] + $chk;
        }
        $st = self::rawState();
        if ($st['failed_target'] !== '' && $st['failed_target'] === $chk['latest']) {
            return ['ok' => true, 'action' => 'skipped: ' . $chk['latest'] . ' already failed (Update Now retries)'] + $chk;
        }
        if ($chk['job']['state'] === 'done' && !$chk['job']['acked'] && !$chk['job']['ok']) {
            return ['ok' => true, 'action' => 'skipped: previous failure not acknowledged'] + $chk;
        }
        $go = self::start('auto');

        return ['action' => 'started'] + $go;
    }
}
