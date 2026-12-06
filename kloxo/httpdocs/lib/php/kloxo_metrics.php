<?php
declare(strict_types=1);

/**
 * Raw server counters for the Atlas Home dashboard (status ribbon + CPU / memory / disk /
 * network cards). Read-only, no shell, no root: /proc and statvfs only.
 *
 * Counters are returned as they are (jiffies, bytes, a timestamp); the browser turns two
 * samples into percentages and rates. Nothing is stored on the server, so the endpoint is
 * stateless and cheap enough to poll every few seconds.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoMetrics
{
    /**
     * @param string $procRoot  directory that looks like /proc (tests pass a fixture)
     * @param string $diskPath  mount point whose usage is reported
     * @param string $backupDir folder scanned for the newest backup archive ('' = none)
     * @return array<string,mixed>
     */
    public static function collect(string $procRoot = '/proc', string $diskPath = '/', string $backupDir = ''): array
    {
        $procRoot = rtrim($procRoot, '/');
        $out = [
            'ok' => true,
            'ts' => round(microtime(true), 3),
            'uptime' => self::uptime($procRoot),
            'load' => self::load($procRoot),
            'cores' => self::cores($procRoot),
            'cpu' => self::cpu($procRoot),
            'mem' => self::mem($procRoot),
            'disk' => self::disk($diskPath),
            'net' => self::net($procRoot),
            'backup' => $backupDir !== '' ? self::lastBackup($backupDir) : null,
        ];
        $out['boot'] = $out['uptime'] !== null ? (int) round($out['ts'] - $out['uptime']) : null;

        return $out;
    }

    private static function read(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $s = @file_get_contents($path);

        return is_string($s) ? $s : null;
    }

    private static function uptime(string $root): ?float
    {
        $s = self::read($root . '/uptime');
        if ($s === null || !preg_match('/^\s*(\d+(?:\.\d+)?)/', $s, $m)) {
            return null;
        }

        return (float) $m[1];
    }

    /** @return array{0:float,1:float,2:float}|null */
    private static function load(string $root): ?array
    {
        $s = self::read($root . '/loadavg');
        if ($s === null || !preg_match('/^\s*(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)/', $s, $m)) {
            return null;
        }

        return [(float) $m[1], (float) $m[2], (float) $m[3]];
    }

    private static function cores(string $root): ?int
    {
        $s = self::read($root . '/cpuinfo');
        if ($s === null) {
            return null;
        }
        $n = preg_match_all('/^processor\s*:/m', $s);

        return $n > 0 ? $n : null;
    }

    /** @return array{busy:int,total:int}|null */
    private static function cpu(string $root): ?array
    {
        $s = self::read($root . '/stat');
        if ($s === null || !preg_match('/^cpu\s+([\d\s]+)$/m', $s, $m)) {
            return null;
        }
        $f = array_map('intval', preg_split('/\s+/', trim($m[1])) ?: []);
        if (count($f) < 4) {
            return null;
        }
        // user nice system idle iowait irq softirq steal ...
        $idle = $f[3] + ($f[4] ?? 0);
        $total = array_sum(array_slice($f, 0, 8));

        return ['busy' => max(0, $total - $idle), 'total' => $total];
    }

    /** @return array{total:int,avail:int,swap_total:int,swap_free:int}|null */
    private static function mem(string $root): ?array
    {
        $s = self::read($root . '/meminfo');
        if ($s === null) {
            return null;
        }
        $kb = [];
        foreach (['MemTotal', 'MemAvailable', 'MemFree', 'SwapTotal', 'SwapFree'] as $k) {
            if (preg_match('/^' . $k . ':\s+(\d+)\s*kB/m', $s, $m)) {
                $kb[$k] = (int) $m[1] * 1024;
            }
        }
        if (!isset($kb['MemTotal'])) {
            return null;
        }

        return [
            'total' => $kb['MemTotal'],
            'avail' => $kb['MemAvailable'] ?? ($kb['MemFree'] ?? 0),
            'swap_total' => $kb['SwapTotal'] ?? 0,
            'swap_free' => $kb['SwapFree'] ?? 0,
        ];
    }

    /** @return array{total:int,free:int}|null */
    private static function disk(string $path): ?array
    {
        $t = @disk_total_space($path);
        $f = @disk_free_space($path);
        if (!is_float($t) || !is_float($f) || $t <= 0) {
            return null;
        }

        return ['total' => (int) $t, 'free' => (int) $f];
    }

    /** @return array{rx:int,tx:int}|null  bytes since boot over every interface except lo */
    private static function net(string $root): ?array
    {
        $s = self::read($root . '/net/dev');
        if ($s === null) {
            return null;
        }
        $rx = 0;
        $tx = 0;
        $seen = false;
        foreach (preg_split('/\R/', $s) ?: [] as $line) {
            if (!preg_match('/^\s*([^:\s]+):\s*(.*)$/', $line, $m)) {
                continue;
            }
            $iface = $m[1];
            if ($iface === 'lo' || preg_match('/^(docker|veth|br-|virbr)/', $iface)) {
                continue;
            }
            $c = preg_split('/\s+/', trim($m[2])) ?: [];
            if (count($c) < 9) {
                continue;
            }
            $rx += (int) $c[0];
            $tx += (int) $c[8];
            $seen = true;
        }

        return $seen ? ['rx' => $rx, 'tx' => $tx] : null;
    }

    /** @return array{ts:int,name:string}|null  newest regular file in the backup folder */
    public static function lastBackup(string $dir): ?array
    {
        if ($dir === '' || !is_dir($dir) || !is_readable($dir)) {
            return null;
        }
        $best = null;
        foreach (@scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..' || $f[0] === '.') {
                continue;
            }
            $p = $dir . '/' . $f;
            if (!is_file($p)) {
                continue;
            }
            $m = @filemtime($p);
            if ($m === false) {
                continue;
            }
            if ($best === null || $m > $best['ts']) {
                $best = ['ts' => (int) $m, 'name' => $f];
            }
        }

        return $best;
    }
}
