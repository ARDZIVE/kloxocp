<?php

declare(strict_types=1);

/**
 * Log retention: delete old log files automatically (Log Manager > Log Retention).
 *
 * The admin chooses, per group of logs, how long to keep them (days / weeks / months).
 * A daily root job (`bin/storage/kloxo-logclean`, cron.d/kloxo-storage) and the "Run cleanup
 * now" option call KloxoLogRetention::run().
 *
 * Rules that keep this safe:
 *  - only files that match a fixed pattern of the catalog below are touched; the config can only
 *    change the number of days, never a path;
 *  - the ACTIVE log (the file a service is writing) is never deleted: only rotated copies
 *    (access.log.1, syslog.2.gz, error.log-20261209.gz, ...) and dated reports (logwatch-*);
 *  - symlinks and non-regular files are skipped;
 *  - panel logs under <root>/log are not rotated by logrotate, so a managed group rotates them
 *    itself (copy to <file>-YYYYMMDD.gz, then truncate: copytruncate) weekly, or at 100 MB;
 *  - the systemd journal is trimmed with `journalctl --vacuum-time`.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoLogRetention
{
    /** Unit => days. */
    public const UNITS = ['days' => 1, 'weeks' => 7, 'months' => 30];
    /** Longest period that can be set (about ten years). */
    public const MAX_DAYS = 3650;
    /** Panel logs are rotated at this size even before the weekly date. */
    public const ROTATE_BYTES = 104857600;
    public const ROTATE_DAYS = 7;

    /**
     * Groups, in the order they are processed (a path belongs to the first group that lists it).
     * `{LOG}` is /var/log, `{ROOT}` the program root. A leading `+` marks a pattern whose every
     * match is a dated report (no active file to spare).
     *
     * @return array<string,array{label:string,hint:string,patterns:list<string>,default:int}>
     */
    public static function groups(): array
    {
        return [
            'domains' => [
                'label' => 'Website logs',
                'hint' => 'Access and error logs of every domain (/var/log/kloxo/domains).',
                'patterns' => ['{LOG}/kloxo/domains/*/*.log*'],
                'default' => 14,
            ],
            'webserver' => [
                'label' => 'Web server logs',
                'hint' => 'Nginx, Apache, web cache and web proxy.',
                'patterns' => [
                    '{LOG}/nginx/*.log*', '{LOG}/apache2/*.log*',
                    '{LOG}/kloxo/webcache.*log*', '{LOG}/kloxo/webproxy.*log*',
                ],
                'default' => 0,
            ],
            'mail' => [
                'label' => 'Mail logs',
                'hint' => 'Exim, Postfix, Dovecot and Rspamd.',
                'patterns' => [
                    '{LOG}/exim4/*log*', '{LOG}/mail.log*', '{LOG}/mail.err*', '{LOG}/mail.warn*', '{LOG}/mail.info*',
                    '{LOG}/dovecot*.log*', '{LOG}/rspamd/*.log*',
                ],
                'default' => 0,
            ],
            'panel' => [
                'label' => 'Panel logs',
                'hint' => 'Kloxo CP itself: PHP errors, watchdog, panel web server, cleanup log. Rotated weekly here.',
                'patterns' => ['{ROOT}/log/*.log*', '{ROOT}/log/*.err*', '{LOG}/kloxo/*.log*'],
                'default' => 30,
            ],
            'system' => [
                'label' => 'System and other service logs',
                'hint' => 'Syslog, auth, kernel, packages, Fail2Ban, firewall, MariaDB, DNS, FTP, Redis, '
                    . "PHP-FPM, Let's Encrypt and LogWatch reports.",
                'patterns' => [
                    '{LOG}/syslog*', '{LOG}/auth.log*', '{LOG}/kern.log*', '{LOG}/daemon.log*', '{LOG}/messages*',
                    '{LOG}/dpkg.log*', '{LOG}/alternatives.log*', '{LOG}/apt/*.log*', '{LOG}/fail2ban.log*', '{LOG}/ufw.log*',
                    '{LOG}/mysql/*.log*', '{LOG}/mariadb/*.log*', '{LOG}/redis/*.log*', '{LOG}/pureftpd.log*',
                    '{LOG}/named/*.log*', '{LOG}/knot/*.log*', '{LOG}/php*-fpm.log*', '{LOG}/php/*.log*',
                    '{LOG}/letsencrypt/*.log*', '+{LOG}/logwatch/logwatch-*',
                ],
                'default' => 0,
            ],
            'journal' => [
                'label' => 'systemd journal',
                'hint' => 'The binary system journal (journalctl). Trimmed with journalctl --vacuum-time.',
                'patterns' => [],
                'default' => 0,
            ],
        ];
    }

    /** @return array{log:string,root:string,journalctl:string} */
    public static function paths(?array $over = null): array
    {
        $log = getenv('KLOXO_LOGDIR');
        $root = getenv('KLOXO_ROOT');
        $p = [
            'log' => is_string($log) && $log !== '' ? rtrim($log, '/') : '/var/log',
            'root' => is_string($root) && $root !== '' ? rtrim($root, '/') : dirname(__DIR__, 3),
            'journalctl' => '/usr/bin/journalctl',
        ];

        return is_array($over) ? array_merge($p, array_intersect_key($over, $p)) : $p;
    }

    public static function configPath(?array $paths = null): string
    {
        return self::paths($paths)['root'] . '/etc/conf/logretention.json';
    }

    public static function statusPath(?array $paths = null): string
    {
        return self::paths($paths)['root'] . '/etc/conf/logretention.status.json';
    }

    /** @return array{enabled:bool,groups:array<string,array{value:int,unit:string}>} */
    public static function defaults(): array
    {
        $g = [];
        foreach (self::groups() as $id => $meta) {
            $g[$id] = ['value' => (int) $meta['default'], 'unit' => 'days'];
        }

        return ['enabled' => true, 'groups' => $g];
    }

    /**
     * Check admin input. Blank or 0 = not managed (the system's own logrotate decides).
     *
     * @param array<string,mixed> $in enabled (bool|'on'), and <group>_value / <group>_unit
     * @return array{ok:bool,config:array,errors:list<string>}
     */
    public static function validate(array $in): array
    {
        $cfg = self::defaults();
        $errors = [];
        $en = $in['enabled'] ?? true;
        $cfg['enabled'] = $en === true || $en === 1 || $en === '1' || $en === 'on';
        foreach (self::groups() as $id => $meta) {
            $rawV = $in[$id . '_value'] ?? '';
            $unit = strtolower(trim((string) ($in[$id . '_unit'] ?? 'days')));
            $rawV = is_scalar($rawV) ? trim((string) $rawV) : '';
            if ($rawV === '') {
                $cfg['groups'][$id] = ['value' => 0, 'unit' => isset(self::UNITS[$unit]) ? $unit : 'days'];
                continue;
            }
            if (!isset(self::UNITS[$unit])) {
                $errors[] = $meta['label'] . ': the unit must be days, weeks or months.';
                continue;
            }
            if (preg_match('/^\d{1,5}$/', $rawV) !== 1) {
                $errors[] = $meta['label'] . ': enter a whole number (or leave it empty to keep the system default).';
                continue;
            }
            $n = (int) $rawV;
            if ($n > 0 && $n * self::UNITS[$unit] > self::MAX_DAYS) {
                $errors[] = $meta['label'] . ': at most ' . self::MAX_DAYS . ' days (10 years).';
                continue;
            }
            $cfg['groups'][$id] = ['value' => $n, 'unit' => $unit];
        }

        return ['ok' => $errors === [], 'config' => $cfg, 'errors' => $errors];
    }

    /** Stored config; anything missing or invalid falls back to the defaults. */
    public static function loadConfig(?array $paths = null): array
    {
        $cfg = self::defaults();
        $raw = @file_get_contents(self::configPath($paths));
        $d = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($d)) {
            return $cfg;
        }
        if (isset($d['enabled'])) {
            $cfg['enabled'] = (bool) $d['enabled'];
        }
        foreach (self::groups() as $id => $meta) {
            $g = $d['groups'][$id] ?? null;
            if (!is_array($g)) {
                continue;
            }
            $v = $g['value'] ?? null;
            $u = is_string($g['unit'] ?? null) ? $g['unit'] : 'days';
            if (is_int($v) && $v >= 0 && isset(self::UNITS[$u]) && $v * self::UNITS[$u] <= self::MAX_DAYS) {
                $cfg['groups'][$id] = ['value' => $v, 'unit' => $u];
            }
        }

        return $cfg;
    }

    /** @return array{ok:bool,error:string} */
    public static function saveConfig(array $cfg, ?array $paths = null): array
    {
        $file = self::configPath($paths);
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'could_not_save_file'];
        }
        $tmp = $dir . '/.logretention.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || @file_put_contents($tmp, $json . "\n") === false) {
            @unlink($tmp);

            return ['ok' => false, 'error' => 'could_not_save_file'];
        }
        @chmod($tmp, 0644);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);

            return ['ok' => false, 'error' => 'could_not_save_file'];
        }

        return ['ok' => true, 'error' => ''];
    }

    /** Days to keep for one group, or 0 when it is not managed. */
    public static function keepDays(array $cfg, string $group): int
    {
        $g = $cfg['groups'][$group] ?? null;
        if (!is_array($g)) {
            return 0;
        }
        $v = (int) ($g['value'] ?? 0);
        $u = self::UNITS[(string) ($g['unit'] ?? 'days')] ?? 1;

        return $v > 0 ? $v * $u : 0;
    }

    /** One-line text for the UI, for example "2 weeks (14 days)". */
    public static function describe(array $cfg, string $group): string
    {
        $g = $cfg['groups'][$group] ?? ['value' => 0, 'unit' => 'days'];
        $v = (int) $g['value'];
        if ($v <= 0) {
            return 'system default (not managed)';
        }
        $u = (string) $g['unit'];
        $label = $v === 1 ? rtrim($u, 's') : $u;

        return $v . ' ' . $label . ($u === 'days' ? '' : ' (' . ($v * self::UNITS[$u]) . ' days)');
    }

    /** True when the name is a rotated copy, not the file a service is writing. */
    public static function isRotatedName(string $name): bool
    {
        return preg_match(
            '/(\.\d+(\.(gz|xz|bz2|zst))?|\.(gz|xz|bz2|zst)|[-.]\d{8}(\d{2,6})?(\.(gz|xz|bz2|zst))?|\.\d{4}-\d{2}-\d{2}(\.\w+)?|\.old)$/',
            $name
        ) === 1;
    }

    /**
     * Scan the groups and (unless $dry) delete expired rotated files and rotate panel logs.
     *
     * @return array{ok:bool,dry:bool,enabled:bool,time:int,groups:array<string,array<string,mixed>>,errors:list<string>}
     */
    public static function run(?array $cfg = null, bool $dry = false, ?int $now = null, ?array $paths = null): array
    {
        $p = self::paths($paths);
        $cfg ??= self::loadConfig($paths);
        $now ??= time();
        $out = ['ok' => true, 'dry' => $dry, 'enabled' => (bool) $cfg['enabled'], 'time' => $now, 'groups' => [], 'errors' => []];
        $seen = [];

        foreach (self::groups() as $id => $meta) {
            $keep = (bool) $cfg['enabled'] ? self::keepDays($cfg, $id) : 0;
            $row = [
                'label' => $meta['label'], 'keep_days' => $keep, 'files' => 0, 'bytes' => 0,
                'expired' => 0, 'expired_bytes' => 0, 'deleted' => 0, 'freed' => 0, 'rotated' => 0, 'errors' => [],
            ];

            if ($id === 'panel' && $keep > 0) {
                $row['rotated'] = self::rotatePanelLogs($p, $now, $dry, $row['errors']);
            }

            foreach ($meta['patterns'] as $pat) {
                $report = $pat[0] === '+';
                $glob = str_replace(['{LOG}', '{ROOT}'], [$p['log'], $p['root']], ltrim($pat, '+'));
                foreach (glob($glob) ?: [] as $f) {
                    if (!is_string($f) || isset($seen[$f]) || str_contains($f, '..')) {
                        continue;
                    }
                    $seen[$f] = true;
                    $st = @lstat($f);
                    if ($st === false || ($st['mode'] & 0170000) !== 0100000) {
                        continue; // not a regular file (symlink, directory, socket)
                    }
                    if (!$report && !self::isRotatedName(basename($f))) {
                        continue; // the active log
                    }
                    $row['files']++;
                    $row['bytes'] += (int) $st['size'];
                    if ($dry) {
                        // File count and bytes per whole day of age: the Log Retention page uses this to
                        // show what any limit would delete before it is saved.
                        $d = (string) max(0, intdiv($now - (int) $st['mtime'], 86400));
                        $row['ages'][$d][0] = ($row['ages'][$d][0] ?? 0) + 1;
                        $row['ages'][$d][1] = ($row['ages'][$d][1] ?? 0) + (int) $st['size'];
                    }
                    if ($keep > 0 && (int) $st['mtime'] < $now - $keep * 86400) {
                        $row['expired']++;
                        $row['expired_bytes'] += (int) $st['size'];
                        if (!$dry) {
                            if (@unlink($f)) {
                                $row['deleted']++;
                                $row['freed'] += (int) $st['size'];
                            } else {
                                $row['errors'][] = 'could not delete ' . $f;
                            }
                        }
                    }
                }
            }

            if ($id === 'journal') {
                $row['journal'] = self::trimJournal($p, $keep, $dry, $row['errors']);
            }

            if ($row['errors'] !== []) {
                $out['ok'] = false;
                foreach ($row['errors'] as $e) {
                    $out['errors'][] = $e;
                }
            }
            $out['groups'][$id] = $row;
        }

        if (!$dry) {
            self::writeStatus($out, $paths);
            self::appendLog($out, $p);
        }

        return $out;
    }

    /** Root entry for the panel: what the next run would do (no changes). */
    public static function summary(): array
    {
        return self::run(null, true);
    }

    /** Root entry for the panel: run the cleanup now. */
    public static function runNow(): array
    {
        return self::run(null, false);
    }

    /** @return array<string,mixed>|null last real run */
    public static function lastRun(?array $paths = null): ?array
    {
        $raw = @file_get_contents(self::statusPath($paths));
        $d = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($d) ? $d : null;
    }

    /**
     * Copy-truncate every active panel log weekly (or at 100 MB): <file>-YYYYMMDD.gz.
     *
     * @param list<string> $errors
     */
    private static function rotatePanelLogs(array $p, int $now, bool $dry, array &$errors): int
    {
        $n = 0;
        $files = array_merge(glob($p['root'] . '/log/*.log') ?: [], glob($p['root'] . '/log/*.err') ?: []);
        foreach ($files as $f) {
            $st = @lstat($f);
            if ($st === false || ($st['mode'] & 0170000) !== 0100000 || (int) $st['size'] === 0
                || self::isRotatedName(basename($f))) {
                continue;
            }
            $last = 0;
            foreach (glob($f . '-*') ?: [] as $r) {
                if (preg_match('/-(\d{4})(\d{2})(\d{2})(\.gz)?$/', $r, $m) === 1) {
                    $t = @mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
                    $last = max($last, is_int($t) ? $t : 0);
                }
            }
            $due = $last === 0 || $now - $last >= self::ROTATE_DAYS * 86400 || (int) $st['size'] >= self::ROTATE_BYTES;
            if (!$due) {
                continue;
            }
            $dest = $f . '-' . date('Ymd', $now) . '.gz';
            if (is_file($dest)) {
                continue; // already rotated today
            }
            $n++;
            if ($dry) {
                continue;
            }
            if (!self::copyGzip($f, $dest)) {
                $errors[] = 'could not rotate ' . $f;
                @unlink($dest);

                continue;
            }
            @touch($dest, $now);
            $fh = @fopen($f, 'cb');
            if ($fh === false || !@ftruncate($fh, 0)) {
                $errors[] = 'could not truncate ' . $f;
            }
            if (is_resource($fh)) {
                fclose($fh);
            }
        }

        return $n;
    }

    private static function copyGzip(string $src, string $dest): bool
    {
        $in = @fopen($src, 'rb');
        $gz = $in === false ? false : @gzopen($dest, 'wb6');
        if ($in === false || $gz === false) {
            if (is_resource($in)) {
                fclose($in);
            }

            return false;
        }
        $ok = true;
        while (!feof($in)) {
            $buf = fread($in, 1048576);
            if ($buf === false || ($buf !== '' && gzwrite($gz, $buf) === false)) {
                $ok = false;
                break;
            }
        }
        fclose($in);
        gzclose($gz);
        @chmod($dest, 0640);

        return $ok;
    }

    /**
     * @param list<string> $errors
     * @return array{ran:bool,detail:string}
     */
    private static function trimJournal(array $p, int $keep, bool $dry, array &$errors): array
    {
        if ($keep <= 0) {
            return ['ran' => false, 'detail' => 'not managed'];
        }
        if (!is_file($p['journalctl']) || !is_executable($p['journalctl'])) {
            return ['ran' => false, 'detail' => 'journalctl not found'];
        }
        if ($dry) {
            return ['ran' => false, 'detail' => 'would keep ' . $keep . 'd'];
        }
        $proc = @proc_open([$p['journalctl'], '--vacuum-time=' . $keep . 'd'], [
            0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($proc)) {
            $errors[] = 'could not run journalctl';

            return ['ran' => false, 'detail' => 'could not run'];
        }
        $so = stream_get_contents($pipes[1]);
        $se = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            $errors[] = 'journalctl failed: ' . trim((string) $se);

            return ['ran' => true, 'detail' => 'failed'];
        }

        return ['ran' => true, 'detail' => trim((string) $so . ' ' . (string) $se)];
    }

    private static function writeStatus(array $out, ?array $paths): void
    {
        $file = self::statusPath($paths);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            return;
        }
        $slim = ['time' => $out['time'], 'ok' => $out['ok'], 'enabled' => $out['enabled'], 'groups' => []];
        foreach ($out['groups'] as $id => $r) {
            $slim['groups'][$id] = [
                'deleted' => $r['deleted'], 'freed' => $r['freed'], 'rotated' => $r['rotated'], 'errors' => count($r['errors']),
            ];
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($slim, JSON_UNESCAPED_SLASHES)) !== false) {
            @chmod($tmp, 0644);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
            }
        }
    }

    private static function appendLog(array $out, array $p): void
    {
        $dir = $p['root'] . '/log';
        if (!is_dir($dir)) {
            return;
        }
        $del = 0;
        $freed = 0;
        $rot = 0;
        foreach ($out['groups'] as $r) {
            $del += (int) $r['deleted'];
            $freed += (int) $r['freed'];
            $rot += (int) $r['rotated'];
        }
        $line = date('Y-m-d H:i:s', (int) $out['time']) . ' logclean: ' . ($out['enabled'] ? '' : 'disabled; ')
            . 'deleted ' . $del . ' file(s), freed ' . $freed . ' bytes, rotated ' . $rot . ' panel log(s)'
            . ($out['errors'] !== [] ? '; errors: ' . implode(' | ', array_slice($out['errors'], 0, 5)) : '') . "\n";
        @file_put_contents($dir . '/logclean.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** Human size for the UI. */
    public static function bytes(int $n): string
    {
        $u = ['B', 'KB', 'MB', 'GB'];
        $f = (float) max(0, $n);
        $i = 0;
        while ($f >= 1024 && $i < 3) {
            $f /= 1024;
            $i++;
        }

        return $i === 0 ? ((int) $f) . ' B' : number_format($f, 1) . ' ' . $u[$i];
    }
}
