<?php
declare(strict_types=1);

/**
 * Click Install: the part that runs AS THE CUSTOMER'S UNIX USER.
 *
 * The panel (root, through kloxo-backend) never extracts or writes into a
 * customer's web root itself: a customer who plants a symlink in their own
 * docroot could otherwise make root write anywhere. This file is piped to
 * the site's php CLI on stdin by KloxoApps::spawnWorker (so it does not depend
 * on the user being able to read the panel tree) and runs as that user
 * (setpriv, else runuser).
 *
 * It is standalone: no panel includes, no database. Input is one JSON job
 * file (mode 0400, owned by the user, deleted on read). It extracts a
 * verified archive with its own tar/zip readers (symlinks, hard links,
 * absolute paths and dot-dot segments are refused), places the files, writes the rendered
 * config files, runs the app's setup script and, on any failure, undoes
 * everything it did. An undo job later removes only the names that install
 * created, still as the site user.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

// The worker runs on the site PHP. WordPress allows 7.4, which has none of these.
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);

        return strlen($haystack) >= $len && substr($haystack, -$len) === $needle;
    }
}
if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool
    {
        $i = 0;
        foreach ($array as $k => $_) {
            if ($k !== $i) {
                return false;
            }
            $i++;
        }

        return true;
    }
}

final class KloxoAppsException extends RuntimeException
{
    public string $errorCode;

    /** @var array<string,string> */
    public array $fieldErrors;

    /** @var list<string> */
    public array $reasons = array();

    /** @param array<string,string> $fieldErrors */
    public function __construct(string $message, string $errorCode = 'failed', array $fieldErrors = array())
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->fieldErrors = $fieldErrors;
    }
}

final class KloxoAppsPaths
{
    /** Directory names a customer cannot install into. */
    public const RESERVED_SUBDIRS = array('cgi-bin');

    /**
     * Normalise the "install in a folder" input: '' (the domain root) or up to
     * four segments of [A-Za-z0-9._-]. Leading dots, '..' and slashes are refused.
     */
    public static function cleanSubdir(string $s): string
    {
        $s = trim(trim($s), '/');
        if ($s === '') {
            return '';
        }
        $parts = explode('/', $s);
        if (strlen($s) > 200 || count($parts) > 4) {
            throw new KloxoAppsException('The folder is too long or too deep.', 'bad_subdir', array('subdir' => 'Use up to 4 short folder names.'));
        }
        foreach ($parts as $p) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $p) !== 1
                || in_array(strtolower($p), self::RESERVED_SUBDIRS, true)) {
                throw new KloxoAppsException(
                    'The folder name is not allowed.',
                    'bad_subdir',
                    array('subdir' => 'Use letters, numbers, dot, dash and underscore only.')
                );
            }
        }

        return implode('/', $parts);
    }

    /** Relative path of a file inside an app: no leading slash, no '.', no '..', safe characters. */
    public static function relativeOk(string $p): bool
    {
        if ($p === '' || strlen($p) > 200 || $p[0] === '/' || str_ends_with($p, '/')) {
            return false;
        }
        foreach (explode('/', $p) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..'
                || preg_match('/^[A-Za-z0-9._-]+$/', $seg) !== 1) {
                return false;
            }
        }

        return true;
    }

    public static function absoluteOk(string $p): bool
    {
        if ($p === '' || $p[0] !== '/' || str_contains($p, "\0") || strlen($p) > 1000) {
            return false;
        }
        foreach (explode('/', $p) as $seg) {
            if ($seg === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Create $rel (slash separated) below the existing directory $base, one
     * segment at a time, refusing symlinks and files. Returns the directories
     * this call created (for rollback).
     *
     * @return list<string>
     */
    public static function mkdirBelow(string $base, string $rel, int $mode = 0755): array
    {
        if (!is_dir($base) || is_link($base)) {
            throw new KloxoAppsException('Base directory is missing: ' . $base, 'bad_target');
        }
        $created = array();
        $cur = rtrim($base, '/');
        foreach (explode('/', trim($rel, '/')) as $seg) {
            if ($seg === '') {
                continue;
            }
            $cur .= '/' . $seg;
            if (is_link($cur)) {
                throw new KloxoAppsException('A symbolic link is in the way: ' . $seg, 'bad_target');
            }
            if (file_exists($cur) && !is_dir($cur)) {
                throw new KloxoAppsException('A file is in the way: ' . $seg, 'bad_target');
            }
            if (!is_dir($cur)) {
                if (!@mkdir($cur, $mode) && !is_dir($cur)) {
                    throw new KloxoAppsException('Could not create the folder: ' . $seg, 'write_failed');
                }
                @chmod($cur, $mode);
                $created[] = $cur;
            }
        }

        return $created;
    }

    /** Remove a file, link (not followed) or directory tree. Refuses very short paths. */
    public static function rmTree(string $path): void
    {
        $path = rtrim($path, '/');
        if (substr_count($path, '/') < 2) {
            return;
        }
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        if (!is_writable($path)) {
            @chmod($path, 0755);   // some apps (Drupal's sites/default) lock their own folder read-only
        }
        $names = @scandir($path);
        if (is_array($names)) {
            foreach ($names as $n) {
                if ($n !== '.' && $n !== '..') {
                    self::rmTree($path . '/' . $n);
                }
            }
        }
        @rmdir($path);
    }

    /** rename(), else copy + delete (different file systems). Symlinks never reach here. */
    public static function moveTree(string $from, string $to): void
    {
        if (@rename($from, $to)) {
            return;
        }
        self::copyTree($from, $to);
        self::rmTree($from);
    }

    public static function copyTree(string $from, string $to): void
    {
        if (is_link($from)) {
            throw new KloxoAppsException('Refusing to copy a symbolic link.', 'unsafe_archive');
        }
        if (is_dir($from)) {
            if (!is_dir($to) && !@mkdir($to, 0755)) {
                throw new KloxoAppsException('Could not create ' . basename($to), 'write_failed');
            }
            $names = scandir($from);
            foreach (is_array($names) ? $names : array() as $n) {
                if ($n !== '.' && $n !== '..') {
                    self::copyTree($from . '/' . $n, $to . '/' . $n);
                }
            }

            return;
        }
        if (!@copy($from, $to)) {
            throw new KloxoAppsException('Could not copy ' . basename($from), 'write_failed');
        }
        @chmod($to, 0644);
    }
}

/** Safe zip / tar.gz extraction with our own readers (no symlinks, no traversal, size caps). */
final class KloxoAppsArchive
{
    public const MAX_ENTRIES = 80000;

    /**
     * Archive member name -> relative path below the destination with $strip
     * leading segments removed. null = nothing to write (the stripped root).
     */
    public static function memberPath(string $name, int $strip): ?string
    {
        if ($name === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $name) === 1 || $name[0] === '/') {
            throw new KloxoAppsException('The archive contains an unsafe path.', 'unsafe_archive');
        }
        $clean = array();
        foreach (explode('/', $name) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..' || preg_match('/^[A-Za-z]:$/', $seg) === 1) {
                throw new KloxoAppsException('The archive contains an unsafe path.', 'unsafe_archive');
            }
            $clean[] = $seg;
        }
        if (count($clean) <= $strip) {
            return null;
        }

        return implode('/', array_slice($clean, $strip));
    }

    /** @return array{files:int,bytes:int} */
    public static function extract(string $archive, string $format, string $dest, int $strip, int $maxBytes): array
    {
        if (!is_dir($dest)) {
            throw new KloxoAppsException('Extraction folder is missing.', 'write_failed');
        }
        if ($format === 'zip') {
            return self::extractZip($archive, $dest, $strip, $maxBytes);
        }
        if ($format === 'tgz') {
            return self::extractTgz($archive, $dest, $strip, $maxBytes);
        }
        throw new KloxoAppsException('Unknown archive format.', 'bad_manifest');
    }

    private static function prepareDir(string $dest, string $rel): void
    {
        KloxoAppsPaths::mkdirBelow($dest, $rel, 0755);
    }

    /** @param resource $in */
    private static function writeStream($in, string $dest, string $rel, int $size, int &$total, int $maxBytes): void
    {
        $slash = strrpos($rel, '/');
        if ($slash !== false) {
            self::prepareDir($dest, substr($rel, 0, $slash));
        }
        $path = $dest . '/' . $rel;
        if (is_link($path) || is_dir($path)) {
            throw new KloxoAppsException('The archive contains conflicting paths.', 'unsafe_archive');
        }
        $out = @fopen($path, 'wb');
        if ($out === false) {
            throw new KloxoAppsException('Could not write ' . basename($rel), 'write_failed');
        }
        $left = $size;
        while ($left > 0) {
            $chunk = fread($in, min($left, 1048576));
            if ($chunk === false || $chunk === '') {
                fclose($out);
                throw new KloxoAppsException('The archive is truncated.', 'bad_archive');
            }
            $total += strlen($chunk);
            if ($total > $maxBytes) {
                fclose($out);
                throw new KloxoAppsException('The archive unpacks to more than the allowed size.', 'archive_too_big');
            }
            if (fwrite($out, $chunk) !== strlen($chunk)) {
                fclose($out);
                throw new KloxoAppsException('Disk is full or not writable.', 'write_failed');
            }
            $left -= strlen($chunk);
        }
        fclose($out);
        @chmod($path, 0644);
    }

    /** @return array{files:int,bytes:int} */
    private static function extractZip(string $archive, string $dest, int $strip, int $maxBytes): array
    {
        if (!class_exists('ZipArchive')) {
            throw new KloxoAppsException('PHP zip extension is missing.', 'php_missing_extensions');
        }
        $z = new ZipArchive();
        if ($z->open($archive, ZipArchive::RDONLY) !== true) {
            throw new KloxoAppsException('The archive cannot be opened.', 'bad_archive');
        }
        if ($z->numFiles > self::MAX_ENTRIES) {
            $z->close();
            throw new KloxoAppsException('The archive has too many files.', 'archive_too_big');
        }
        $files = 0;
        $total = 0;
        try {
            for ($i = 0; $i < $z->numFiles; $i++) {
                $name = (string) $z->getNameIndex($i, ZipArchive::FL_UNCHANGED);
                $rel = self::memberPath($name, $strip);
                $opsys = 0;
                $attr = 0;
                $z->getExternalAttributesIndex($i, $opsys, $attr);
                if ($opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    throw new KloxoAppsException('The archive contains a symbolic link.', 'unsafe_archive');
                }
                if ($rel === null) {
                    continue;
                }
                if (str_ends_with($name, '/')) {
                    self::prepareDir($dest, $rel);
                    continue;
                }
                $stat = $z->statIndex($i);
                $size = is_array($stat) ? (int) $stat['size'] : 0;
                if ($total + $size > $maxBytes) {
                    throw new KloxoAppsException('The archive unpacks to more than the allowed size.', 'archive_too_big');
                }
                $in = $z->getStreamIndex($i);
                if ($in === false) {
                    throw new KloxoAppsException('The archive is damaged.', 'bad_archive');
                }
                try {
                    self::writeStream($in, $dest, $rel, $size, $total, $maxBytes);
                } finally {
                    fclose($in);
                }
                $files++;
            }
        } finally {
            $z->close();
        }

        return array('files' => $files, 'bytes' => $total);
    }

    /** @param resource $gz */
    private static function readExact($gz, int $n): ?string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $part = gzread($gz, $n - strlen($buf));
            if ($part === false || $part === '') {
                if ($buf === '') {
                    return null;
                }
                throw new KloxoAppsException('The archive is truncated.', 'bad_archive');
            }
            $buf .= $part;
        }

        return $buf;
    }

    /** @param resource $gz */
    private static function skip($gz, int $bytes): void
    {
        while ($bytes > 0) {
            $part = gzread($gz, min($bytes, 1048576));
            if ($part === false || $part === '') {
                throw new KloxoAppsException('The archive is truncated.', 'bad_archive');
            }
            $bytes -= strlen($part);
        }
    }

    private static function octal(string $field): int
    {
        if ($field !== '' && (ord($field[0]) & 0x80) !== 0) {
            throw new KloxoAppsException('The archive uses an unsupported size format.', 'bad_archive');
        }
        $f = trim($field, " \0");
        if ($f === '') {
            return 0;
        }
        if (preg_match('/^[0-7]+$/', $f) !== 1) {
            throw new KloxoAppsException('The archive header is damaged.', 'bad_archive');
        }

        return (int) octdec($f);
    }

    /** @return array<string,string> */
    private static function paxRecords(string $data): array
    {
        $out = array();
        $pos = 0;
        $len = strlen($data);
        while ($pos < $len) {
            $sp = strpos($data, ' ', $pos);
            if ($sp === false) {
                break;
            }
            $n = (int) substr($data, $pos, $sp - $pos);
            if ($n <= 0 || $pos + $n > $len) {
                break;
            }
            $rec = substr($data, $sp + 1, $pos + $n - $sp - 2);
            $eq = strpos($rec, '=');
            if ($eq !== false) {
                $out[substr($rec, 0, $eq)] = substr($rec, $eq + 1);
            }
            $pos += $n;
        }

        return $out;
    }

    /** @return array{files:int,bytes:int} */
    private static function extractTgz(string $archive, string $dest, int $strip, int $maxBytes): array
    {
        if (!function_exists('gzopen')) {
            throw new KloxoAppsException('PHP zlib extension is missing.', 'php_missing_extensions');
        }
        $gz = @gzopen($archive, 'rb');
        if ($gz === false) {
            throw new KloxoAppsException('The archive cannot be opened.', 'bad_archive');
        }
        $files = 0;
        $entries = 0;
        $total = 0;
        $longName = null;
        $nextSize = null;
        try {
            while (true) {
                $hdr = self::readExact($gz, 512);
                if ($hdr === null || trim($hdr, "\0") === '') {
                    break;
                }
                if (++$entries > self::MAX_ENTRIES) {
                    throw new KloxoAppsException('The archive has too many files.', 'archive_too_big');
                }
                $sum = 0;
                for ($i = 0; $i < 512; $i++) {
                    $sum += ($i >= 148 && $i < 156) ? 32 : ord($hdr[$i]);
                }
                if ($sum !== self::octal(substr($hdr, 148, 8))) {
                    throw new KloxoAppsException('The archive header is damaged.', 'bad_archive');
                }
                $type = $hdr[156];
                $size = $nextSize ?? self::octal(substr($hdr, 124, 12));
                $nextSize = null;
                $pad = (512 - ($size % 512)) % 512;
                if ($size > $maxBytes) {
                    throw new KloxoAppsException('The archive unpacks to more than the allowed size.', 'archive_too_big');
                }

                if ($type === 'x' || $type === 'L') {
                    if ($size > 65536) {
                        throw new KloxoAppsException('The archive header is too large.', 'bad_archive');
                    }
                    $data = $size > 0 ? (string) self::readExact($gz, $size) : '';
                    self::skip($gz, $pad);
                    if ($type === 'L') {
                        $longName = rtrim($data, "\0");
                    } else {
                        $rec = self::paxRecords($data);
                        if (isset($rec['path'])) {
                            $longName = $rec['path'];
                        }
                        if (isset($rec['size']) && ctype_digit($rec['size'])) {
                            $nextSize = (int) $rec['size'];
                        }
                    }
                    continue;
                }
                if ($type === 'g' || $type === 'K') {
                    self::skip($gz, $size + $pad);
                    continue;
                }

                $name = rtrim(substr($hdr, 0, 100), "\0");
                if (substr($hdr, 257, 5) === 'ustar') {
                    $prefix = rtrim(substr($hdr, 345, 155), "\0");
                    if ($prefix !== '') {
                        $name = $prefix . '/' . $name;
                    }
                }
                if ($longName !== null) {
                    $name = $longName;
                    $longName = null;
                }

                if ($type !== '0' && $type !== "\0" && $type !== '7' && $type !== '5') {
                    throw new KloxoAppsException('The archive contains a link or special file.', 'unsafe_archive');
                }
                $rel = self::memberPath($name, $strip);
                if ($type === '5') {
                    if ($rel !== null) {
                        self::prepareDir($dest, $rel);
                    }
                    continue;
                }
                if ($rel === null) {
                    self::skip($gz, $size + $pad);
                    continue;
                }
                if ($total + $size > $maxBytes) {
                    throw new KloxoAppsException('The archive unpacks to more than the allowed size.', 'archive_too_big');
                }
                $slash = strrpos($rel, '/');
                if ($slash !== false) {
                    self::prepareDir($dest, substr($rel, 0, $slash));
                }
                $path = $dest . '/' . $rel;
                if (is_link($path) || is_dir($path)) {
                    throw new KloxoAppsException('The archive contains conflicting paths.', 'unsafe_archive');
                }
                $out = @fopen($path, 'wb');
                if ($out === false) {
                    throw new KloxoAppsException('Could not write ' . basename($rel), 'write_failed');
                }
                $left = $size;
                while ($left > 0) {
                    $chunk = self::readExact($gz, min($left, 1048576));
                    if ($chunk === null || fwrite($out, $chunk) !== strlen($chunk)) {
                        fclose($out);
                        throw new KloxoAppsException('Could not write ' . basename($rel), 'write_failed');
                    }
                    $left -= strlen($chunk);
                    $total += strlen($chunk);
                }
                fclose($out);
                @chmod($path, 0644);
                self::skip($gz, $pad);
                $files++;
            }
        } finally {
            gzclose($gz);
        }

        return array('files' => $files, 'bytes' => $total);
    }
}

/** Run a process with a deadline; capture bounded output; optional stdin. */
final class KloxoAppsProc
{
    /**
     * @param list<string> $argv
     * @param array<string,string> $env
     * @return array{code:int,out:string,err:string,timeout:bool}
     */
    public static function run(array $argv, array $env, ?string $cwd, int $timeout, ?string $stdin = null): array
    {
        $proc = @proc_open(
            $argv,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes,
            $cwd,
            $env
        );
        if (!is_resource($proc)) {
            return array('code' => 127, 'out' => '', 'err' => 'could not start ' . $argv[0], 'timeout' => false);
        }
        foreach ($pipes as $p) {
            stream_set_blocking($p, false);
        }
        $out = '';
        $err = '';
        $pending = $stdin ?? '';
        if ($pending === '') {
            fclose($pipes[0]);
            unset($pipes[0]);
        }
        $deadline = microtime(true) + $timeout;
        $timedOut = false;
        $cap = 65536;
        while (true) {
            $read = array();
            foreach (array(1, 2) as $i) {
                if (isset($pipes[$i])) {
                    $read[] = $pipes[$i];
                }
            }
            $write = isset($pipes[0]) ? array($pipes[0]) : array();
            if ($read === array() && $write === array()) {
                break;
            }
            $except = null;
            $left = $deadline - microtime(true);
            if ($left <= 0) {
                $timedOut = true;
                break;
            }
            $sec = (int) floor($left > 1 ? 1 : $left);
            $usec = (int) ((($left > 1 ? 1 : $left) - $sec) * 1000000);
            if (@stream_select($read, $write, $except, $sec, $usec) === false) {
                break;
            }
            foreach ($write as $w) {
                $n = @fwrite($w, $pending);
                if ($n === false) {
                    $n = strlen($pending);
                }
                $pending = (string) substr($pending, $n);
                if ($pending === '') {
                    fclose($pipes[0]);
                    unset($pipes[0]);
                }
            }
            foreach ($read as $r) {
                $chunk = fread($r, 8192);
                $which = ($r === ($pipes[1] ?? null)) ? 1 : 2;
                if ($chunk === false || ($chunk === '' && feof($r))) {
                    fclose($pipes[$which]);
                    unset($pipes[$which]);
                    continue;
                }
                if ($which === 1) {
                    $out = strlen($out) < $cap ? $out . $chunk : $out;
                } else {
                    $err = strlen($err) < $cap ? $err . $chunk : $err;
                }
            }
        }
        if ($timedOut) {
            @proc_terminate($proc, 9);
        }
        foreach ($pipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        $code = proc_close($proc);

        return array('code' => $timedOut ? 124 : $code, 'out' => $out, 'err' => $err, 'timeout' => $timedOut);
    }
}

final class KloxoAppsWorker
{
    /** Left in place when a folder is installed into (ACME challenges, the CGI folder). */
    private const KEEP = array('.well-known', 'cgi-bin');

    /** Default pages that would shadow index.php; moved aside and restored on failure. */
    private const PLACEHOLDERS = array('index.html', 'index.htm');

    /**
     * @param list<string> $argv
     */
    public static function main(array $argv): int
    {
        $file = (string) ($argv[1] ?? '');
        $raw = ($file !== '' && is_file($file)) ? file_get_contents($file) : false;
        if ($file !== '') {
            @unlink($file);
        }
        $job = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($job)) {
            $res = array('ok' => false, 'code' => 'bad_job', 'error' => 'The install job could not be read.', 'field_errors' => array());
        } else {
            $res = self::run($job);
        }
        echo json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

        return $res['ok'] === true ? 0 : 1;
    }

    /**
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    public static function run(array $job): array
    {
        $state = array('placed' => array(), 'created' => array(), 'moved' => array(), 'private' => '', 'staging' => '', 'target' => '', 'before' => array());
        $secrets = array();
        foreach ((array) ($job['secrets'] ?? array()) as $s) {
            if (is_string($s) && strlen($s) >= 4) {
                $secrets[] = $s;
            }
        }
        try {
            if (($job['action'] ?? '') === 'undo') {
                $result = self::undo($job);

                return array('ok' => true) + $result;
            }
            if (($job['action'] ?? '') === 'backup') {
                $result = self::backup($job);

                return array('ok' => true) + $result;
            }
            if (($job['action'] ?? '') === 'restore') {
                $result = self::restore($job);

                return array('ok' => true) + $result;
            }
            if (($job['action'] ?? '') === 'upgrade') {
                $result = self::upgrade($job);

                return array('ok' => true) + $result;
            }
            if (($job['action'] ?? '') === 'clone') {
                $result = self::cloneInstall($job);

                return array('ok' => true) + $result;
            }
            $j = self::normalise($job);
            $result = self::execute($j, $state);

            return array('ok' => true) + $result;
        } catch (Throwable $e) {
            self::rollback($state);
            $code = $e instanceof KloxoAppsException ? $e->errorCode : 'failed';
            $fields = $e instanceof KloxoAppsException ? $e->fieldErrors : array();

            return array(
                'ok' => false,
                'code' => $code,
                'error' => self::scrub($e->getMessage(), $secrets),
                'field_errors' => $fields,
            );
        }
    }

    /** @param list<string> $secrets */
    private static function scrub(string $text, array $secrets): string
    {
        foreach ($secrets as $s) {
            $text = str_replace($s, '***', $text);
        }
        $text = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', $text) ?? '';

        return strlen($text) > 700 ? substr($text, 0, 700) . '...' : $text;
    }

    /**
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function normalise(array $job): array
    {
        $bad = static function (string $why): KloxoAppsException {
            return new KloxoAppsException('Invalid install job: ' . $why, 'bad_job');
        };
        $str = static function (string $k) use ($job, $bad): string {
            if (!isset($job[$k]) || !is_string($job[$k])) {
                throw $bad($k);
            }

            return $job[$k];
        };
        $j = array();
        $j['job_id'] = $str('job_id');
        if (preg_match('/^[a-f0-9]{12}$/', $j['job_id']) !== 1) {
            throw $bad('job_id');
        }
        foreach (array('home', 'docroot', 'archive', 'php_bin') as $k) {
            $j[$k] = $str($k);
            if (!KloxoAppsPaths::absoluteOk($j[$k])) {
                throw $bad($k);
            }
        }
        if (preg_match('#/php[0-9.]*$#', $j['php_bin']) !== 1 || !is_executable($j['php_bin'])) {
            throw $bad('php_bin');
        }
        $j['subdir'] = KloxoAppsPaths::cleanSubdir($str('subdir'));
        $home = realpath($j['home']);
        $docroot = realpath($j['docroot']);
        if ($home === false || !is_dir($home) || $docroot === false || !is_dir($docroot)) {
            throw new KloxoAppsException('The domain folder does not exist.', 'bad_target');
        }
        $j['home'] = $home;
        $j['docroot'] = $docroot;
        $j['target_dir'] = $j['subdir'] === '' ? $docroot : $docroot . '/' . $j['subdir'];
        $j['sha256'] = $str('sha256');
        if (preg_match('/^[a-f0-9]{64}$/', $j['sha256']) !== 1) {
            throw $bad('sha256');
        }
        $j['format'] = $str('format');
        if (!in_array($j['format'], array('zip', 'tgz'), true)) {
            throw $bad('format');
        }
        $j['strip'] = (int) ($job['strip'] ?? 0);
        $j['max_bytes'] = (int) ($job['max_bytes'] ?? 0);
        if ($j['strip'] < 0 || $j['strip'] > 3 || $j['max_bytes'] < 1024) {
            throw $bad('limits');
        }
        $j['private'] = !empty($job['private']);
        $j['configs'] = array();
        foreach ((array) ($job['configs'] ?? array()) as $c) {
            if (!is_array($c) || !isset($c['target'], $c['content'], $c['mode'])
                || !is_string($c['target']) || !KloxoAppsPaths::relativeOk($c['target'])
                || !is_string($c['content']) || strlen($c['content']) > 1048576
                || !in_array((int) $c['mode'], array(0600, 0640, 0644), true)) {
                throw $bad('configs');
            }
            $j['configs'][] = array('target' => $c['target'], 'content' => $c['content'], 'mode' => (int) $c['mode']);
        }
        $j['setup'] = array();
        foreach ((array) ($job['setup'] ?? array()) as $s) {
            if (!is_array($s) || !isset($s['script']) || !is_string($s['script']) || strlen($s['script']) > 262144) {
                throw $bad('setup');
            }
            $env = array();
            foreach ((array) ($s['env'] ?? array()) as $k => $v) {
                if (!is_string($k) || preg_match('/^KLOXO_[A-Z0-9_]{1,60}$/', $k) !== 1 || !is_string($v)) {
                    throw $bad('setup env');
                }
                $env[$k] = $v;
            }
            $t = (int) ($s['timeout'] ?? 300);
            $j['setup'][] = array('script' => $s['script'], 'env' => $env, 'timeout' => max(10, min(1800, $t)));
        }
        $j['remove'] = array();
        foreach ((array) ($job['remove'] ?? array()) as $r) {
            if (!is_string($r) || !KloxoAppsPaths::relativeOk($r)) {
                throw $bad('remove');
            }
            $j['remove'][] = $r;
        }
        $j['secrets'] = array_values(array_filter((array) ($job['secrets'] ?? array()), 'is_string'));

        return $j;
    }

    /**
     * @param array<string,mixed> $j
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private static function execute(array $j, array &$state): array
    {
        $state['created'] = array_merge($state['created'], KloxoAppsPaths::mkdirBelow($j['home'], '.kloxo-apps', 0700));
        $stagingRel = '.kloxo-apps/' . $j['job_id'];
        $staging = $j['home'] . '/' . $stagingRel;
        if (file_exists($staging)) {
            throw new KloxoAppsException('A previous install job is still there.', 'bad_target');
        }
        KloxoAppsPaths::mkdirBelow($j['home'], $stagingRel, 0700);
        $state['staging'] = $staging;

        // 1. verify, then unpack into staging (never straight into the docroot)
        $hash = @hash_file('sha256', $j['archive']);
        if (!is_string($hash) || !hash_equals($j['sha256'], $hash)) {
            throw new KloxoAppsException('The downloaded file does not match its checksum.', 'checksum');
        }
        mkdir($staging . '/src', 0700);
        $stats = KloxoAppsArchive::extract($j['archive'], $j['format'], $staging . '/src', $j['strip'], $j['max_bytes']);
        $top = array_values(array_diff((array) scandir($staging . '/src'), array('.', '..')));
        if ($top === array() || $stats['files'] < 1) {
            throw new KloxoAppsException('The archive is empty.', 'bad_archive');
        }

        // 2. the target folder: new, or only default pages
        $target = $j['target_dir'];
        $state['created'] = array_merge(
            $state['created'],
            $j['subdir'] === '' ? array() : KloxoAppsPaths::mkdirBelow($j['docroot'], $j['subdir'], 0755)
        );
        if (is_link($target) || !is_dir($target)) {
            throw new KloxoAppsException('The target folder is not usable.', 'bad_target');
        }
        $existing = array_values(array_diff((array) scandir($target), array('.', '..')));
        $blocking = array();
        foreach ($existing as $n) {
            if (!in_array($n, self::KEEP, true) && !in_array($n, self::PLACEHOLDERS, true)) {
                $blocking[] = $n;
            }
        }
        if ($blocking !== array()) {
            throw new KloxoAppsException(
                'The folder is not empty (' . implode(', ', array_slice($blocking, 0, 5)) . '). Choose an empty folder.',
                'target_not_empty',
                array('subdir' => 'This folder already has files. Choose an empty folder.')
            );
        }
        // From here on a failure removes everything in the target that was not there now
        // (files the setup script made included), never anything that was.
        $state['target'] = $target;
        $state['before'] = array_values(array_diff($existing, self::PLACEHOLDERS));
        foreach ($existing as $n) {
            if (in_array($n, self::PLACEHOLDERS, true)) {
                $aside = $staging . '/placeholders';
                if (!is_dir($aside)) {
                    mkdir($aside, 0700);
                }
                if (!@rename($target . '/' . $n, $aside . '/' . $n)) {
                    throw new KloxoAppsException('Could not move the default page aside.', 'write_failed');
                }
                $state['moved'][] = array($aside . '/' . $n, $target . '/' . $n);
            }
        }
        foreach ($top as $n) {
            if (file_exists($target . '/' . $n)) {
                throw new KloxoAppsException('The archive would overwrite ' . $n . '.', 'target_not_empty');
            }
        }

        // 3. private data folder outside the web root (apps with no database)
        if ($j['private']) {
            $privRel = '.kloxo-apps/data/' . $j['job_id'];
            $created = KloxoAppsPaths::mkdirBelow($j['home'], $privRel, 0700);
            $state['private'] = $j['home'] . '/' . $privRel;
            $state['created'] = array_merge($state['created'], $created);
        }

        // 4. place the files
        foreach ($top as $n) {
            KloxoAppsPaths::moveTree($staging . '/src/' . $n, $target . '/' . $n);
            $state['placed'][] = $target . '/' . $n;
        }

        // 5. rendered config files
        foreach ($j['configs'] as $c) {
            $path = $target . '/' . $c['target'];
            $slash = strrpos($c['target'], '/');
            if ($slash !== false) {
                KloxoAppsPaths::mkdirBelow($target, substr($c['target'], 0, $slash), 0755);
            }
            if (is_link($path) || is_dir($path)) {
                throw new KloxoAppsException('Cannot write ' . $c['target'], 'write_failed');
            }
            $tmp = $path . '.kloxo-tmp';
            if (file_put_contents($tmp, $c['content']) === false) {
                throw new KloxoAppsException('Cannot write ' . $c['target'], 'write_failed');
            }
            @chmod($tmp, $c['mode']);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new KloxoAppsException('Cannot write ' . $c['target'], 'write_failed');
            }
            $state['placed'][] = $path;
        }

        // 6. the app's own setup script, as this user, secrets only in the environment
        foreach ($j['setup'] as $i => $s) {
            $script = $staging . '/setup-' . $i . '.php';
            if (file_put_contents($script, $s['script']) === false) {
                throw new KloxoAppsException('Cannot write the setup script.', 'write_failed');
            }
            @chmod($script, 0600);
            $env = $s['env'] + array(
                'PATH' => '/usr/local/bin:/usr/bin:/bin',
                'HOME' => $j['home'],
                'LC_ALL' => 'C',
            );
            $r = KloxoAppsProc::run(
                array($j['php_bin'], '-d', 'memory_limit=512M', '-d', 'max_execution_time=0', '-d', 'display_errors=stderr', $script),
                $env,
                $target,
                $s['timeout']
            );
            if ($r['code'] !== 0) {
                $why = trim($r['err'] !== '' ? $r['err'] : $r['out']);
                $lines = preg_split('/\R/', $why) ?: array();
                $why = implode(' | ', array_slice(array_filter(array_map('trim', $lines)), -3));
                throw new KloxoAppsException(
                    $r['timeout'] ? 'The setup took too long and was stopped.' : 'The app setup failed: ' . ($why !== '' ? $why : 'exit ' . $r['code']),
                    $r['timeout'] ? 'setup_timeout' : 'setup_failed'
                );
            }
        }

        // 7. leftovers the app should not keep (installers, samples)
        foreach ($j['remove'] as $rel) {
            $cur = $target;
            $linked = false;
            foreach (explode('/', $rel) as $seg) {
                $cur .= '/' . $seg;
                if (is_link($cur) && $cur !== $target . '/' . $rel) {
                    $linked = true;
                    break;
                }
            }
            if (!$linked) {
                KloxoAppsPaths::rmTree($target . '/' . $rel);
            }
        }

        // 8. success: drop the staging area (the old default pages go with it)
        $before = (array) $state['before'];
        $after = is_dir($target) && !is_link($target)
            ? array_values(array_diff((array) scandir($target), array('.', '..')))
            : array();
        $created = array_values(array_diff($after, $before));
        KloxoAppsPaths::rmTree($staging);
        $state['staging'] = '';
        $state['moved'] = array();
        $state['placed'] = array();
        $state['created'] = array();
        $state['private'] = '';
        $state['target'] = '';

        return array(
            'files' => $stats['files'],
            'bytes' => $stats['bytes'],
            'target_dir' => $target,
            'private_dir' => $j['private'] ? $j['home'] . '/.kloxo-apps/data/' . $j['job_id'] : '',
            'created' => $created,
        );
    }

    /**
     * Remove only the top-level names an earlier successful place created.
     * Runs as the site user. Never deletes .well-known or cgi-bin.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function undo(array $job): array
    {
        $bad = static function (string $why): KloxoAppsException {
            return new KloxoAppsException('Invalid undo job: ' . $why, 'bad_job');
        };
        $str = static function (string $k) use ($job, $bad): string {
            if (!isset($job[$k]) || !is_string($job[$k])) {
                throw $bad($k);
            }

            return $job[$k];
        };
        $homeRaw = $str('home');
        $docRaw = $str('docroot');
        if (!KloxoAppsPaths::absoluteOk($homeRaw) || !KloxoAppsPaths::absoluteOk($docRaw)) {
            throw $bad('path');
        }
        $subdir = KloxoAppsPaths::cleanSubdir($str('subdir'));
        $home = realpath($homeRaw);
        $docroot = realpath($docRaw);
        if ($home === false || !is_dir($home) || is_link($homeRaw)
            || $docroot === false || !is_dir($docroot) || is_link($docRaw)
            || !str_starts_with($docroot, $home . '/')) {
            throw new KloxoAppsException('The domain folder does not exist.', 'bad_target');
        }
        $target = $subdir === '' ? $docroot : $docroot . '/' . $subdir;
        if (is_link($target) || !is_dir($target)) {
            throw new KloxoAppsException('The target folder is not usable.', 'bad_target');
        }
        $created = $job['created'] ?? array();
        if (!is_array($created) || !array_is_list($created)) {
            throw $bad('created');
        }
        foreach ($created as $n) {
            if (!is_string($n) || $n === '' || $n === '.' || $n === '..'
                || str_contains($n, '/') || str_contains($n, "\0")
                || in_array($n, self::KEEP, true)) {
                throw $bad('created name');
            }
        }
        foreach ($created as $n) {
            $path = $target . '/' . $n;
            if (is_link($path) || file_exists($path)) {
                KloxoAppsPaths::rmTree($path);
            }
        }
        $priv = isset($job['private_dir']) ? $str('private_dir') : '';
        if ($priv !== '') {
            if (!KloxoAppsPaths::absoluteOk($priv)) {
                throw $bad('private_dir');
            }
            $prefix = $home . '/.kloxo-apps/data/';
            if (!str_starts_with($priv, $prefix) || str_contains(substr($priv, strlen($prefix)), '/')
                || substr($priv, strlen($prefix)) === '' || is_link($priv)) {
                throw $bad('private_dir');
            }
            if (file_exists($priv)) {
                KloxoAppsPaths::rmTree($priv);
            }
        }

        return array();
    }

    /**
     * Archive the install target and private folder, and dump the database
     * with the app's own user. Everything stays under home/.kloxo-apps, mode 0600.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function backup(array $job): array
    {
        $ctx = self::siteContext($job);
        $id = self::jobId($job);
        $stamp = gmdate('Ymd-His');
        $base = self::backupRoot($ctx['home'], $ctx['docroot'], $id);
        $dir = $base . '/' . $stamp;
        KloxoAppsPaths::mkdirBelow($ctx['home'], '.kloxo-apps/backups/' . $id . '/' . $stamp, 0700);
        @chmod($base, 0700);
        @chmod($dir, 0700);

        $tar = self::bin(array('/usr/bin/tar', '/bin/tar'));
        $files = $dir . '/files.tgz';
        $r = KloxoAppsProc::run(
            array($tar, '-czf', $files, '-C', $ctx['target'], '.'),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            600
        );
        if ($r['code'] !== 0 || !is_file($files)) {
            KloxoAppsPaths::rmTree($dir);
            throw new KloxoAppsException('The app files could not be archived.', 'backup_failed');
        }
        @chmod($files, 0600);

        $priv = isset($job['private_dir']) && is_string($job['private_dir']) ? $job['private_dir'] : '';
        if ($priv !== '') {
            self::assertPrivate($ctx['home'], $priv);
            if (is_dir($priv) && !is_link($priv)) {
                $pt = $dir . '/private.tgz';
                $r = KloxoAppsProc::run(
                    array($tar, '-czf', $pt, '-C', $priv, '.'),
                    array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
                    '/',
                    600
                );
                if ($r['code'] !== 0 || !is_file($pt)) {
                    KloxoAppsPaths::rmTree($dir);
                    throw new KloxoAppsException('The private app folder could not be archived.', 'backup_failed');
                }
                @chmod($pt, 0600);
            }
        }

        $dbName = isset($job['db_name']) && is_string($job['db_name']) ? $job['db_name'] : '';
        $dbUser = isset($job['db_user']) && is_string($job['db_user']) ? $job['db_user'] : '';
        if ($dbName !== '') {
            $creds = self::readDbCreds($ctx['target'], $job);
            if ($creds['user'] !== $dbUser || $creds['name'] !== $dbName) {
                KloxoAppsPaths::rmTree($dir);
                throw new KloxoAppsException('The app database login does not match this install.', 'backup_failed');
            }
            self::dumpDb($dir, $creds, isset($job['dump_bin']) && is_string($job['dump_bin']) ? $job['dump_bin'] : '');
        }

        $meta = array(
            'id' => $id,
            'stamp' => $stamp,
            'db_name' => $dbName,
            'db_user' => $dbUser,
        );
        $metaFile = $dir . '/meta.json';
        if (file_put_contents($metaFile, json_encode($meta, JSON_UNESCAPED_SLASHES) . "\n") === false) {
            KloxoAppsPaths::rmTree($dir);
            throw new KloxoAppsException('The backup record could not be written.', 'backup_failed');
        }
        @chmod($metaFile, 0600);

        return array('stamp' => $stamp, 'dir' => $dir);
    }

    /**
     * Restore the last (or named) backup into the install target.
     * Archive members that leave the target are refused.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function restore(array $job): array
    {
        $ctx = self::siteContext($job);
        $id = self::jobId($job);
        $stamp = isset($job['stamp']) && is_string($job['stamp']) ? $job['stamp'] : '';
        if (preg_match('/^[0-9]{8}-[0-9]{6}$/', $stamp) !== 1) {
            throw new KloxoAppsException('Invalid restore job: stamp', 'bad_job');
        }
        $dir = self::backupRoot($ctx['home'], $ctx['docroot'], $id) . '/' . $stamp;
        $realDir = realpath($dir);
        $realHome = $ctx['home'];
        if ($realDir === false || !is_dir($realDir) || is_link($dir) || !str_starts_with($realDir, $realHome . '/.kloxo-apps/backups/')) {
            throw new KloxoAppsException('That backup was not found.', 'not_found');
        }
        $files = $realDir . '/files.tgz';
        if (!is_file($files) || is_link($files)) {
            throw new KloxoAppsException('That backup is incomplete.', 'restore_failed');
        }
        self::assertArchiveSafe($files, $ctx['target']);

        $stage = $realHome . '/.kloxo-apps/restore-' . $id;
        if (is_dir($stage) || is_link($stage)) {
            KloxoAppsPaths::rmTree($stage);
        }
        KloxoAppsPaths::mkdirBelow($realHome, '.kloxo-apps/restore-' . $id . '/files', 0700);
        $tar = self::bin(array('/usr/bin/tar', '/bin/tar'));
        $r = KloxoAppsProc::run(
            array($tar, '-xzf', $files, '-C', $stage . '/files'),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            600
        );
        if ($r['code'] !== 0) {
            KloxoAppsPaths::rmTree($stage);
            throw new KloxoAppsException('The backup could not be unpacked.', 'restore_failed');
        }
        self::assertTreeInside($stage . '/files', $stage . '/files');
        self::replaceTree($stage . '/files', $ctx['target']);

        $privTar = $realDir . '/private.tgz';
        $priv = isset($job['private_dir']) && is_string($job['private_dir']) ? $job['private_dir'] : '';
        if ($priv !== '' && is_file($privTar) && !is_link($privTar)) {
            self::assertPrivate($realHome, $priv);
            self::assertArchiveSafe($privTar, $priv);
            KloxoAppsPaths::mkdirBelow($realHome, '.kloxo-apps/restore-' . $id . '/private', 0700);
            $r = KloxoAppsProc::run(
                array($tar, '-xzf', $privTar, '-C', $stage . '/private'),
                array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
                '/',
                600
            );
            if ($r['code'] !== 0) {
                KloxoAppsPaths::rmTree($stage);
                throw new KloxoAppsException('The private backup could not be unpacked.', 'restore_failed');
            }
            self::assertTreeInside($stage . '/private', $stage . '/private');
            if (is_dir($priv) && !is_link($priv)) {
                KloxoAppsPaths::rmTree($priv);
            }
            KloxoAppsPaths::mkdirBelow($realHome, substr($priv, strlen($realHome) + 1), 0700);
            self::replaceTree($stage . '/private', $priv);
        }

        $sql = $realDir . '/db.sql';
        $dbName = isset($job['db_name']) && is_string($job['db_name']) ? $job['db_name'] : '';
        if ($dbName !== '' && is_file($sql) && !is_link($sql)) {
            $creds = self::readDbCreds($ctx['target'], $job);
            $dbUser = isset($job['db_user']) && is_string($job['db_user']) ? $job['db_user'] : '';
            if ($creds['user'] !== $dbUser || $creds['name'] !== $dbName) {
                KloxoAppsPaths::rmTree($stage);
                throw new KloxoAppsException('The app database login does not match this install.', 'restore_failed');
            }
            self::importDb($realDir, $creds, isset($job['mysql_bin']) && is_string($job['mysql_bin']) ? $job['mysql_bin'] : '');
        }
        KloxoAppsPaths::rmTree($stage);

        return array('stamp' => $stamp);
    }

    /**
     * Replace app files with a verified archive, then put the kept paths back.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function upgrade(array $job): array
    {
        $ctx = self::siteContext($job);
        $id = self::jobId($job);
        $archive = isset($job['archive']) && is_string($job['archive']) ? $job['archive'] : '';
        $sha = isset($job['sha256']) && is_string($job['sha256']) ? $job['sha256'] : '';
        $format = isset($job['format']) && is_string($job['format']) ? $job['format'] : '';
        $strip = (int) ($job['strip'] ?? 0);
        $max = (int) ($job['max_bytes'] ?? 0);
        $php = isset($job['php_bin']) && is_string($job['php_bin']) ? $job['php_bin'] : '';
        if (!KloxoAppsPaths::absoluteOk($archive) || !is_file($archive) || preg_match('/^[a-f0-9]{64}$/', $sha) !== 1
            || !in_array($format, array('zip', 'tgz'), true) || $strip < 0 || $strip > 3 || $max < 1024
            || !KloxoAppsPaths::absoluteOk($php) || !is_executable($php)) {
            throw new KloxoAppsException('Invalid upgrade job.', 'bad_job');
        }
        $hash = @hash_file('sha256', $archive);
        if (!is_string($hash) || !hash_equals($sha, $hash)) {
            throw new KloxoAppsException('The downloaded file does not match its checksum.', 'checksum');
        }
        $keep = array();
        foreach ((array) ($job['keep'] ?? array()) as $rel) {
            if (!is_string($rel) || !KloxoAppsPaths::relativeOk($rel)) {
                throw new KloxoAppsException('Invalid upgrade job: keep', 'bad_job');
            }
            $keep[] = $rel;
        }

        $stageRel = '.kloxo-apps/upgrade-' . $id;
        $stage = $ctx['home'] . '/' . $stageRel;
        if (is_dir($stage) || is_link($stage)) {
            KloxoAppsPaths::rmTree($stage);
        }
        KloxoAppsPaths::mkdirBelow($ctx['home'], $stageRel . '/src', 0700);
        KloxoAppsPaths::mkdirBelow($ctx['home'], $stageRel . '/old', 0700);
        KloxoAppsArchive::extract($archive, $format, $stage . '/src', $strip, $max);

        foreach ((array) scandir($ctx['target']) as $n) {
            if ($n === '.' || $n === '..' || in_array($n, self::KEEP, true)) {
                continue;
            }
            KloxoAppsPaths::moveTree($ctx['target'] . '/' . $n, $stage . '/old/' . $n);
        }
        foreach ((array) scandir($stage . '/src') as $n) {
            if ($n === '.' || $n === '..') {
                continue;
            }
            KloxoAppsPaths::moveTree($stage . '/src/' . $n, $ctx['target'] . '/' . $n);
        }
        foreach ($keep as $rel) {
            $from = $stage . '/old/' . $rel;
            $to = $ctx['target'] . '/' . $rel;
            if (!file_exists($from) && !is_link($from)) {
                continue;
            }
            if (is_link($from)) {
                continue;
            }
            $parent = dirname($rel);
            if ($parent !== '.' && $parent !== '') {
                KloxoAppsPaths::mkdirBelow($ctx['target'], $parent, 0755);
            }
            if (file_exists($to) || is_link($to)) {
                KloxoAppsPaths::rmTree($to);
            }
            KloxoAppsPaths::moveTree($from, $to);
        }

        $script = isset($job['upgrade_script']) && is_string($job['upgrade_script']) ? $job['upgrade_script'] : '';
        if ($script !== '') {
            $timeout = (int) ($job['upgrade_timeout'] ?? 300);
            if ($timeout < 10 || $timeout > 1800 || strlen($script) > 1048576) {
                throw new KloxoAppsException('Invalid upgrade job: script', 'bad_job');
            }
            $r = KloxoAppsProc::run(
                array($php, '-d', 'display_errors=stderr', '--'),
                array(
                    'PATH' => '/usr/bin:/bin',
                    'LC_ALL' => 'C',
                    'HOME' => $ctx['home'],
                    'KLOXO_TARGET_DIR' => $ctx['target'],
                ),
                $ctx['target'],
                $timeout,
                $script
            );
            if ($r['code'] !== 0) {
                throw new KloxoAppsException('The app upgrade script failed.', 'upgrade_failed');
            }
        }
        KloxoAppsPaths::rmTree($stage);

        return array();
    }

    /**
     * Copy an install into an empty target and rewrite its config.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function cloneInstall(array $job): array
    {
        $ctx = self::siteContext($job);
        $id = self::jobId($job);
        $destDocRaw = isset($job['dest_docroot']) && is_string($job['dest_docroot']) ? $job['dest_docroot'] : '';
        $destSub = isset($job['dest_subdir']) && is_string($job['dest_subdir']) ? $job['dest_subdir'] : '';
        if (!KloxoAppsPaths::absoluteOk($destDocRaw)) {
            throw new KloxoAppsException('Invalid clone job: dest_docroot', 'bad_job');
        }
        $destSub = KloxoAppsPaths::cleanSubdir($destSub);
        $destDoc = realpath($destDocRaw);
        if ($destDoc === false || !is_dir($destDoc) || is_link($destDocRaw) || !str_starts_with($destDoc, $ctx['home'] . '/')) {
            throw new KloxoAppsException('The destination folder is not usable.', 'bad_target');
        }
        $dest = $destSub === '' ? $destDoc : $destDoc . '/' . $destSub;
        if ($destSub !== '' && !is_dir($dest)) {
            KloxoAppsPaths::mkdirBelow($destDoc, $destSub, 0755);
        }
        if (is_link($dest) || !is_dir($dest)) {
            throw new KloxoAppsException('The destination folder is not usable.', 'bad_target');
        }
        foreach ((array) scandir($dest) as $n) {
            if ($n !== '.' && $n !== '..' && !in_array($n, self::KEEP, true) && !in_array($n, self::PLACEHOLDERS, true)) {
                throw new KloxoAppsException('The destination folder is not empty.', 'target_not_empty');
            }
        }
        $created = array();
        try {
        foreach ((array) scandir($ctx['target']) as $n) {
            if ($n === '.' || $n === '..' || in_array($n, self::KEEP, true)) {
                continue;
            }
            KloxoAppsPaths::copyTree($ctx['target'] . '/' . $n, $dest . '/' . $n);
            $created[] = $n;
        }
        $srcPriv = isset($job['private_dir']) && is_string($job['private_dir']) ? $job['private_dir'] : '';
        $dstPriv = isset($job['dest_private']) && is_string($job['dest_private']) ? $job['dest_private'] : '';
        if ($srcPriv !== '' && $dstPriv !== '') {
            self::assertPrivate($ctx['home'], $srcPriv);
            self::assertPrivate($ctx['home'], $dstPriv);
            if (is_dir($srcPriv) && !is_link($srcPriv)) {
                KloxoAppsPaths::mkdirBelow($ctx['home'], substr($dstPriv, strlen($ctx['home']) + 1), 0700);
                foreach ((array) scandir($srcPriv) as $n) {
                    if ($n !== '.' && $n !== '..') {
                        KloxoAppsPaths::copyTree($srcPriv . '/' . $n, $dstPriv . '/' . $n);
                    }
                }
            }
        }

        $dbName = isset($job['db_name']) && is_string($job['db_name']) ? $job['db_name'] : '';
        if ($dbName !== '') {
            $srcCreds = self::readDbCreds($ctx['target'], $job);
            $tmp = $ctx['home'] . '/.kloxo-apps/clone-' . $id;
            KloxoAppsPaths::mkdirBelow($ctx['home'], '.kloxo-apps/clone-' . $id, 0700);
            self::dumpDb($tmp, $srcCreds, isset($job['dump_bin']) && is_string($job['dump_bin']) ? $job['dump_bin'] : '');
            $new = array(
                'user' => isset($job['new_db_user']) && is_string($job['new_db_user']) ? $job['new_db_user'] : '',
                'pass' => isset($job['new_db_pass']) && is_string($job['new_db_pass']) ? $job['new_db_pass'] : '',
                'name' => isset($job['new_db_name']) && is_string($job['new_db_name']) ? $job['new_db_name'] : '',
                'host' => '127.0.0.1',
            );
            if (preg_match('/^[A-Za-z0-9_]+$/', $new['user']) !== 1 || preg_match('/^[A-Za-z0-9_]+$/', $new['name']) !== 1) {
                KloxoAppsPaths::rmTree($tmp);
                throw new KloxoAppsException('The clone database login is not valid.', 'bad_job');
            }
            self::importDb($tmp, $new, isset($job['mysql_bin']) && is_string($job['mysql_bin']) ? $job['mysql_bin'] : '');
            KloxoAppsPaths::rmTree($tmp);
        }

        $script = isset($job['clone_script']) && is_string($job['clone_script']) ? $job['clone_script'] : '';
        $php = isset($job['php_bin']) && is_string($job['php_bin']) ? $job['php_bin'] : '';
        if ($script === '' || !is_executable($php)) {
            throw new KloxoAppsException('Invalid clone job: script', 'bad_job');
        }
        $env = array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C', 'HOME' => $ctx['home'], 'KLOXO_TARGET_DIR' => $dest);
        foreach ((array) ($job['clone_env'] ?? array()) as $k => $v) {
            if (is_string($k) && is_string($v) && preg_match('/^KLOXO_[A-Z0-9_]{1,40}$/', $k) === 1) {
                $env[$k] = $v;
            }
        }
        $timeout = (int) ($job['clone_timeout'] ?? 120);
        $r = KloxoAppsProc::run(array($php, '-d', 'display_errors=stderr', '--'), $env, $dest, $timeout, $script);
        if ($r['code'] !== 0) {
            throw new KloxoAppsException('The clone script failed.', 'clone_failed');
        }

        return array('created' => $created, 'target_dir' => $dest, 'private_dir' => $dstPriv);
        } catch (Throwable $e) {
            foreach ($created as $n) {
                if (is_string($n) && $n !== '' && !str_contains($n, '/') && $n !== '.' && $n !== '..') {
                    KloxoAppsPaths::rmTree($dest . '/' . $n);
                }
            }
            if ($dstPriv !== '' && (is_dir($dstPriv) || is_link($dstPriv))) {
                KloxoAppsPaths::rmTree($dstPriv);
            }
            throw $e;
        }
    }

    /**
     * @param array<string,mixed> $job
     * @return array{home:string,docroot:string,target:string}
     */
    private static function siteContext(array $job): array
    {
        $bad = static function (string $why): KloxoAppsException {
            return new KloxoAppsException('Invalid job: ' . $why, 'bad_job');
        };
        $homeRaw = isset($job['home']) && is_string($job['home']) ? $job['home'] : '';
        $docRaw = isset($job['docroot']) && is_string($job['docroot']) ? $job['docroot'] : '';
        $subRaw = isset($job['subdir']) && is_string($job['subdir']) ? $job['subdir'] : '';
        if (!KloxoAppsPaths::absoluteOk($homeRaw) || !KloxoAppsPaths::absoluteOk($docRaw)) {
            throw $bad('path');
        }
        $subdir = KloxoAppsPaths::cleanSubdir($subRaw);
        $home = realpath($homeRaw);
        $docroot = realpath($docRaw);
        if ($home === false || !is_dir($home) || is_link($homeRaw)
            || $docroot === false || !is_dir($docroot) || is_link($docRaw)
            || !str_starts_with($docroot, $home . '/')) {
            throw new KloxoAppsException('The domain folder does not exist.', 'bad_target');
        }
        $target = $subdir === '' ? $docroot : $docroot . '/' . $subdir;
        if (is_link($target) || !is_dir($target)) {
            throw new KloxoAppsException('The target folder is not usable.', 'bad_target');
        }

        return array('home' => $home, 'docroot' => $docroot, 'target' => $target);
    }

    /** @param array<string,mixed> $job */
    private static function jobId(array $job): string
    {
        $id = isset($job['install_id']) && is_string($job['install_id']) ? $job['install_id'] : '';
        if (preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
            throw new KloxoAppsException('Invalid job: install_id', 'bad_job');
        }

        return $id;
    }

    private static function backupRoot(string $home, string $docroot, string $id): string
    {
        $root = $home . '/.kloxo-apps/backups/' . $id;
        if (str_starts_with($root, $docroot . '/') || $root === $docroot) {
            throw new KloxoAppsException('Backups cannot be stored inside the site folder.', 'bad_target');
        }

        return $root;
    }

    private static function assertPrivate(string $home, string $priv): void
    {
        $prefix = $home . '/.kloxo-apps/data/';
        if (!KloxoAppsPaths::absoluteOk($priv) || !str_starts_with($priv, $prefix)
            || str_contains(substr($priv, strlen($prefix)), '/') || substr($priv, strlen($prefix)) === ''
            || is_link($priv)) {
            throw new KloxoAppsException('Invalid job: private_dir', 'bad_job');
        }
    }

    /** @param list<string> $cands */
    private static function bin(array $cands): string
    {
        foreach ($cands as $p) {
            if (is_executable($p)) {
                return $p;
            }
        }
        throw new KloxoAppsException('A required program is missing.', 'failed');
    }

    private static function assertArchiveSafe(string $archive, string $destRoot): void
    {
        $tar = self::bin(array('/usr/bin/tar', '/bin/tar'));
        $r = KloxoAppsProc::run(
            array($tar, '-tzf', $archive),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            120
        );
        if ($r['code'] !== 0) {
            throw new KloxoAppsException('The backup archive could not be read.', 'restore_failed');
        }
        $destRoot = rtrim($destRoot, '/');
        foreach (preg_split('/\R/', $r['out']) ?: array() as $member) {
            $member = str_replace('\\', '/', (string) $member);
            if ($member === '' || $member === '.' || $member === './') {
                continue;
            }
            if ($member[0] === '/' || str_contains($member, "\0")) {
                throw new KloxoAppsException('The backup contains a path outside the site folder.', 'restore_refused');
            }
            foreach (explode('/', $member) as $seg) {
                if ($seg === '..') {
                    throw new KloxoAppsException('The backup contains a path outside the site folder.', 'restore_refused');
                }
            }
            $joined = $destRoot . '/' . ltrim($member, './');
            if (!str_starts_with($joined, $destRoot . '/') && $joined !== $destRoot) {
                throw new KloxoAppsException('The backup contains a path outside the site folder.', 'restore_refused');
            }
        }
        $v = KloxoAppsProc::run(
            array($tar, '-tvzf', $archive),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            120
        );
        if ($v['code'] === 0) {
            foreach (preg_split('/\R/', $v['out']) ?: array() as $line) {
                $line = (string) $line;
                if ($line !== '' && ($line[0] === 'l' || $line[0] === 'h')) {
                    throw new KloxoAppsException('The backup contains a link.', 'restore_refused');
                }
            }
        }
    }

    private static function assertTreeInside(string $root, string $dir): void
    {
        $realRoot = realpath($root);
        if ($realRoot === false) {
            throw new KloxoAppsException('The unpacked backup is missing.', 'restore_failed');
        }
        $names = @scandir($dir);
        if (!is_array($names)) {
            return;
        }
        foreach ($names as $n) {
            if ($n === '.' || $n === '..') {
                continue;
            }
            $path = $dir . '/' . $n;
            if (is_link($path)) {
                throw new KloxoAppsException('The backup contains a link.', 'restore_refused');
            }
            $real = realpath($path);
            if ($real === false || (!str_starts_with($real, $realRoot . '/') && $real !== $realRoot)) {
                throw new KloxoAppsException('The backup contains a path outside the site folder.', 'restore_refused');
            }
            if (is_dir($path)) {
                self::assertTreeInside($realRoot, $path);
            }
        }
    }

    private static function replaceTree(string $from, string $to): void
    {
        if (!is_dir($to) || is_link($to)) {
            throw new KloxoAppsException('The site folder is not usable.', 'bad_target');
        }
        $names = @scandir($from);
        if (!is_array($names)) {
            throw new KloxoAppsException('The unpacked backup is missing.', 'restore_failed');
        }
        foreach ($names as $n) {
            if ($n === '.' || $n === '..') {
                continue;
            }
            $src = $from . '/' . $n;
            $dst = $to . '/' . $n;
            if (is_link($src)) {
                throw new KloxoAppsException('The backup contains a link.', 'restore_refused');
            }
            if (file_exists($dst) || is_link($dst)) {
                KloxoAppsPaths::rmTree($dst);
            }
            KloxoAppsPaths::moveTree($src, $dst);
        }
    }

    /**
     * @param array<string,mixed> $job
     * @return array{user:string,pass:string,name:string,host:string}
     */
    private static function readDbCreds(string $target, array $job): array
    {
        $file = isset($job['creds_file']) && is_string($job['creds_file']) ? $job['creds_file'] : '';
        $fmt = isset($job['creds_format']) && is_string($job['creds_format']) ? $job['creds_format'] : '';
        if (!KloxoAppsPaths::relativeOk($file) || $fmt === '') {
            throw new KloxoAppsException('This app has no database login file.', 'backup_failed');
        }
        $path = $target . '/' . $file;
        $real = realpath($path);
        $realTarget = realpath($target);
        if ($real === false || $realTarget === false || is_link($path) || !is_file($real)
            || !str_starts_with($real, $realTarget . '/')) {
            throw new KloxoAppsException('The app database login file is missing.', 'backup_failed');
        }
        $raw = (string) file_get_contents($real);
        $got = self::parseDbCreds($raw, $fmt);
        if ($got['user'] === '' || $got['name'] === '' || preg_match('/^[A-Za-z0-9_]+$/', $got['user']) !== 1
            || preg_match('/^[A-Za-z0-9_]+$/', $got['name']) !== 1) {
            throw new KloxoAppsException('The app database login could not be read.', 'backup_failed');
        }

        return $got;
    }

    /** @return array{user:string,pass:string,name:string,host:string} */
    private static function parseDbCreds(string $raw, string $fmt): array
    {
        $q = static function (string $raw, string $pat): string {
            return preg_match($pat, $raw, $m) === 1 ? stripcslashes($m[1]) : '';
        };
        $out = array('user' => '', 'pass' => '', 'name' => '', 'host' => '127.0.0.1');
        if ($fmt === 'php-return') {
            $out['name'] = $q($raw, "/'db'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['user'] = $q($raw, "/'user'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['pass'] = $q($raw, "/'pass'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $h = $q($raw, "/'host'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'define') {
            $out['name'] = $q($raw, "/define\\(\\s*'DB_NAME'\\s*,\\s*'((?:\\\\'|[^'])*)'/");
            $out['user'] = $q($raw, "/define\\(\\s*'DB_USER'\\s*,\\s*'((?:\\\\'|[^'])*)'/");
            $out['pass'] = $q($raw, "/define\\(\\s*'DB_PASSWORD'\\s*,\\s*'((?:\\\\'|[^'])*)'/");
            $h = $q($raw, "/define\\(\\s*'DB_HOST'\\s*,\\s*'((?:\\\\'|[^'])*)'/");
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'nextcloud') {
            $out['name'] = $q($raw, "/'dbname'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['user'] = $q($raw, "/'dbuser'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['pass'] = $q($raw, "/'dbpassword'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $h = $q($raw, "/'dbhost'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'joomla') {
            $out['user'] = $q($raw, '/\\$user\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['pass'] = $q($raw, '/\\$password\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['name'] = $q($raw, '/\\$db\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $h = $q($raw, '/\\$host\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'drupal') {
            $out['name'] = $q($raw, "/'database'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['user'] = $q($raw, "/'username'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['pass'] = $q($raw, "/'password'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $h = $q($raw, "/'host'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'mediawiki') {
            $out['user'] = $q($raw, '/\\$wgDBuser\\s*=\\s*[\'"]((?:\\\\.|[^\'"])*)[\'"]/');
            $out['pass'] = $q($raw, '/\\$wgDBpassword\\s*=\\s*[\'"]((?:\\\\.|[^\'"])*)[\'"]/');
            $out['name'] = $q($raw, '/\\$wgDBname\\s*=\\s*[\'"]((?:\\\\.|[^\'"])*)[\'"]/');
            $h = $q($raw, '/\\$wgDBserver\\s*=\\s*[\'"]((?:\\\\.|[^\'"])*)[\'"]/');
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'phpbb') {
            $out['user'] = $q($raw, '/\\$dbuser\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['pass'] = $q($raw, '/\\$dbpasswd\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['name'] = $q($raw, '/\\$dbname\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $h = $q($raw, '/\\$dbhost\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'moodle') {
            $out['user'] = $q($raw, '/\\$CFG->dbuser\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['pass'] = $q($raw, '/\\$CFG->dbpass\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['name'] = $q($raw, '/\\$CFG->dbname\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $h = $q($raw, '/\\$CFG->dbhost\\s*=\\s*\'((?:\\\\\'|[^\'])*)\'/');
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'matomo') {
            $out['user'] = $q($raw, '/^username\\s*=\\s*"((?:\\\\"|[^"])*)"/m');
            $out['pass'] = $q($raw, '/^password\\s*=\\s*"((?:\\\\"|[^"])*)"/m');
            $out['name'] = $q($raw, '/^dbname\\s*=\\s*"((?:\\\\"|[^"])*)"/m');
            $h = $q($raw, '/^host\\s*=\\s*"((?:\\\\"|[^"])*)"/m');
            $out['host'] = $h !== '' ? $h : $out['host'];
        } elseif ($fmt === 'prestashop') {
            $out['user'] = $q($raw, "/'database_user'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['pass'] = $q($raw, "/'database_password'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['name'] = $q($raw, "/'database_name'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $h = $q($raw, "/'database_host'\\s*=>\\s*'((?:\\\\'|[^'])*)'/");
            $out['host'] = $h !== '' ? $h : $out['host'];
        }

        return $out;
    }

    /** @param array{user:string,pass:string,name:string,host:string} $creds */
    private static function dumpDb(string $dir, array $creds, string $bin): void
    {
        $dump = self::dbBin($bin, 'mysqldump');
        $cnf = $dir . '/client.cnf';
        self::writeClientCnf($cnf, $creds);
        $sql = $dir . '/db.sql';
        $r = KloxoAppsProc::run(
            array($dump, '--defaults-extra-file=' . $cnf, '--single-transaction', '--skip-comments', '--result-file=' . $sql, $creds['name']),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            600
        );
        @unlink($cnf);
        if ($r['code'] !== 0 || !is_file($sql)) {
            throw new KloxoAppsException('The database could not be dumped.', 'backup_failed');
        }
        @chmod($sql, 0600);
    }

    /** @param array{user:string,pass:string,name:string,host:string} $creds */
    private static function importDb(string $dir, array $creds, string $bin): void
    {
        $mysql = self::dbBin($bin, 'mysql');
        $cnf = $dir . '/client.cnf';
        self::writeClientCnf($cnf, $creds);
        $sql = $dir . '/db.sql';
        $r = KloxoAppsProc::run(
            array($mysql, '--defaults-extra-file=' . $cnf, $creds['name']),
            array('PATH' => '/usr/bin:/bin', 'LC_ALL' => 'C'),
            '/',
            600,
            (string) file_get_contents($sql)
        );
        @unlink($cnf);
        if ($r['code'] !== 0) {
            throw new KloxoAppsException('The database could not be restored.', 'restore_failed');
        }
    }

    private static function dbBin(string $given, string $base): string
    {
        if ($given !== '') {
            if (!KloxoAppsPaths::absoluteOk($given) || basename($given) !== $base || !is_executable($given)) {
                throw new KloxoAppsException('The database tool path is not valid.', 'failed');
            }

            return $given;
        }

        return self::bin(array('/usr/bin/' . $base, '/usr/local/bin/' . $base, '/usr/local/mysql/bin/' . $base));
    }

    /** @param array{user:string,pass:string,name:string,host:string} $creds */
    private static function writeClientCnf(string $file, array $creds): void
    {
        $host = $creds['host'];
        if ($host === 'localhost' || $host === '') {
            $host = '127.0.0.1';
        }
        $pass = str_replace(array('\\', '"'), array('\\\\', '\\"'), $creds['pass']);
        $body = "[client]\nuser=" . $creds['user'] . "\npassword=\"" . $pass . "\"\nhost=" . $host . "\n";
        if (file_put_contents($file, $body) === false) {
            throw new KloxoAppsException('The database login file could not be written.', 'failed');
        }
        @chmod($file, 0600);
    }

    /** @param array<string,mixed> $state */
    private static function rollback(array $state): void
    {
        foreach (array_reverse((array) ($state['placed'] ?? array())) as $p) {
            KloxoAppsPaths::rmTree((string) $p);
        }
        $target = (string) ($state['target'] ?? '');
        if ($target !== '' && is_dir($target) && !is_link($target)) {
            $keep = (array) ($state['before'] ?? array());
            foreach ((array) scandir($target) as $n) {
                if ($n !== '.' && $n !== '..' && !in_array($n, $keep, true)) {
                    KloxoAppsPaths::rmTree($target . '/' . $n);
                }
            }
        }
        foreach ((array) ($state['moved'] ?? array()) as $pair) {
            if (is_array($pair) && file_exists((string) $pair[0]) && !file_exists((string) $pair[1])) {
                @rename((string) $pair[0], (string) $pair[1]);
            }
        }
        if (!empty($state['private'])) {
            KloxoAppsPaths::rmTree((string) $state['private']);
        }
        if (!empty($state['staging'])) {
            KloxoAppsPaths::rmTree((string) $state['staging']);
        }
        $dirs = (array) ($state['created'] ?? array());
        usort($dirs, static fn($a, $b): int => strlen((string) $b) <=> strlen((string) $a));
        foreach ($dirs as $d) {
            if (is_dir((string) $d) && !is_link((string) $d)) {
                @rmdir((string) $d);
            }
        }
    }
}
