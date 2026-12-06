<?php
declare(strict_types=1);

/**
 * Panel bridge to `kloxo/bin/mail/kloxo-mail` (hosted mail + DKIM + DNS hints).
 * Runs as root through kloxo-backend; argument arrays only; passwords via env.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoMail
{
    /** @var list<string> */
    private static array $fakeBin = [];

    /** Tests replace the real tool with a fake argv capture. */
    public static function setFakeBin(array $argv): void
    {
        self::$fakeBin = $argv;
    }

    public static function clearFakeBin(): void
    {
        self::$fakeBin = [];
    }

    public static function rootDir(): string
    {
        $env = getenv('KLOXO_ROOT');
        if (is_string($env) && $env !== '' && $env[0] === '/') {
            return rtrim($env, '/');
        }

        return '/opt/kloxo';
    }

    public static function toolPath(): string
    {
        return self::rootDir() . '/bin/mail/kloxo-mail';
    }

    private static function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    private static function phpBinary(): string
    {
        if (function_exists('kloxo_php_binary')) {
            $p = kloxo_php_binary();
            if (is_string($p) && $p !== '') {
                return $p;
            }
        }
        foreach (['/usr/bin/php8.3', '/usr/bin/php8.4', '/usr/bin/php8.5', '/usr/bin/php'] as $b) {
            if (is_executable($b)) {
                return $b;
            }
        }

        return PHP_BINARY !== '' ? PHP_BINARY : 'php';
    }

    /**
     * @param list<string> $args tool args after the binary (e.g. ['domain:add','x.com'])
     * @return array{ok:bool,code:int,out:string,err:string,data:array<string,mixed>}
     */
    public static function run(array $args, string $stdin = '', string $passEnv = ''): array
    {
        if (!self::isRoot() && self::$fakeBin === [] && function_exists('rl_exec_get')) {
            try {
                $got = rl_exec_get(null, 'localhost', ['KloxoMail', 'run'], [$args, $stdin, $passEnv], false);
            } catch (Throwable $e) {
                return ['ok' => false, 'code' => 1, 'out' => '', 'err' => 'kloxo-backend: ' . $e->getMessage(), 'data' => []];
            }

            return is_array($got) ? $got : ['ok' => false, 'code' => 1, 'out' => '', 'err' => 'kloxo-backend empty', 'data' => []];
        }

        $tool = self::toolPath();
        if (self::$fakeBin !== []) {
            $cmd = array_merge(self::$fakeBin, ['--json'], $args);
        } else {
            if (!is_file($tool)) {
                return ['ok' => false, 'code' => 127, 'out' => '', 'err' => 'kloxo-mail is missing', 'data' => []];
            }
            $cmd = array_merge([self::phpBinary(), $tool, '--json'], $args);
        }
        foreach ($cmd as $a) {
            if (!is_string($a) || str_contains($a, "\0")) {
                return ['ok' => false, 'code' => 2, 'out' => '', 'err' => 'invalid_argument', 'data' => []];
            }
        }
        $env = null;
        if ($passEnv !== '') {
            $env = getenv();
            if (!is_array($env)) {
                $env = [];
            }
            $env['KLOXO_MAIL_PASS'] = $passEnv;
        }
        $pipes = [];
        $proc = @proc_open(
            $cmd,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env
        );
        if (!is_resource($proc)) {
            return ['ok' => false, 'code' => 127, 'out' => '', 'err' => 'could not start kloxo-mail', 'data' => []];
        }
        if ($stdin !== '') {
            fwrite($pipes[0], $stdin);
        }
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $data = [];
        $trim = trim($out);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $decoded = json_decode($trim, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        return [
            'ok' => $code === 0,
            'code' => $code,
            'out' => $out,
            'err' => trim((string) preg_replace('/^error:\s*/i', '', trim($err))),
            'data' => $data,
        ];
    }

    /** Ensure the mail DB knows the domain and has a DKIM key (unless $noDkim). */
    public static function ensureDomain(string $domain, bool $dkim = true): array
    {
        $domain = strtolower(trim($domain));
        $args = ['domain:add', $domain];
        if (!$dkim) {
            $args[] = '--no-dkim';
        }
        $r = self::run($args);
        if ($r['ok']) {
            return $r;
        }
        $err = strtolower($r['err'] . ' ' . $r['out']);
        if (str_contains($err, 'duplicate') || str_contains($err, 'already') || str_contains($err, 'unique')) {
            if ($dkim) {
                $g = self::run(['dkim:generate', $domain]);
                if (!$g['ok'] && (str_contains(strtolower($g['err']), 'exist') || str_contains(strtolower($g['out']), 'exist'))) {
                    return ['ok' => true, 'code' => 0, 'out' => $g['out'], 'err' => '', 'data' => $g['data']];
                }

                return $g['ok'] ? $g : $r;
            }

            return ['ok' => true, 'code' => 0, 'out' => 'domain exists', 'err' => '', 'data' => ['domain' => $domain]];
        }

        return $r;
    }

    public static function ensureMailbox(string $email, string $password, int $quotaMb = 0): array
    {
        $email = strtolower(trim($email));
        if ($password === '' || str_contains($password, "\0")) {
            return ['ok' => false, 'code' => 2, 'out' => '', 'err' => 'password required', 'data' => []];
        }
        $args = ['mailbox:add', $email, '--password-env=KLOXO_MAIL_PASS'];
        if ($quotaMb > 0) {
            $args[] = '--quota=' . $quotaMb;
        }
        $r = self::run($args, '', $password);
        if ($r['ok']) {
            return $r;
        }
        $err = strtolower($r['err'] . ' ' . $r['out']);
        if (str_contains($err, 'duplicate') || str_contains($err, 'already') || str_contains($err, 'unique')) {
            $p = self::run(['mailbox:passwd', $email, '--password-env=KLOXO_MAIL_PASS'], '', $password);

            return $p['ok'] ? $p : $r;
        }

        return $r;
    }

    /**
     * Apply Mail Server Settings first-tab fields that map to mail.ini + apply.
     *
     * @return array{ok:bool,error:string,out:string}
     */
    public static function applyServerSettings(object $main): array
    {
        if (!self::isRoot() && self::$fakeBin === [] && function_exists('rl_exec_get')) {
            try {
                $got = rl_exec_get(null, 'localhost', ['KloxoMail', 'applyServerSettings'], [$main], false);
            } catch (Throwable $e) {
                return ['ok' => false, 'error' => 'kloxo-backend: ' . $e->getMessage(), 'out' => ''];
            }

            return is_array($got) ? $got : ['ok' => false, 'error' => 'kloxo-backend empty', 'out' => ''];
        }
        if (!is_file(self::rootDir() . '/etc/kloxo/mail.ini') && !is_file('/etc/kloxo/mail.ini')) {
            // Hosted mail not initialised yet — SMTP protection still runs separately.
            return ['ok' => true, 'error' => '', 'out' => 'mail.ini missing: skipped hosted-mail apply'];
        }
        $host = trim((string) ($main->myname ?? ''));
        if ($host !== '' && str_contains($host, '.')) {
            $r = self::run(['config:set', 'hostname', strtolower($host)]);
            if (!$r['ok']) {
                return ['ok' => false, 'error' => $r['err'] !== '' ? $r['err'] : 'config:set hostname failed', 'out' => $r['out']];
            }
        }
        $size = trim((string) ($main->max_size ?? ''));
        if ($size !== '' && ctype_digit($size)) {
            $r = self::run(['config:set', 'message_size_limit', $size]);
            if (!$r['ok']) {
                return ['ok' => false, 'error' => $r['err'] !== '' ? $r['err'] : 'config:set message_size_limit failed', 'out' => $r['out']];
            }
        }
        $flag = strtolower((string) ($main->domainkey_flag ?? 'on'));
        if ($flag === 'on' || $flag === 'yes' || $flag === 'true' || $flag === '1') {
            // Maps refresh on next domain ensure / apply.
            self::run(['apply', '--no-reload']);
        }
        $apply = self::run(['apply']);
        if (!$apply['ok']) {
            return ['ok' => false, 'error' => $apply['err'] !== '' ? $apply['err'] : 'kloxo-mail apply failed', 'out' => $apply['out']];
        }

        return ['ok' => true, 'error' => '', 'out' => $apply['out']];
    }

    /**
     * Build panel DNS upserts from kloxo-mail dns:records --json.
     *
     * @return list<array{ttype:string,hostname:string,param:string,priority?:string}>
     */
    public static function dnsUpsertsFromTool(string $domain, string $ipv4 = ''): array
    {
        $args = ['dns:records', $domain];
        if ($ipv4 !== '' && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $args[] = '--ip=' . $ipv4;
        }
        $r = self::run($args);
        if (!$r['ok']) {
            return [];
        }
        $recs = $r['data']['records'] ?? [];
        if (!is_array($recs)) {
            return [];
        }
        $out = [];
        $dom = strtolower($domain);
        foreach ($recs as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = strtolower((string) ($row['type'] ?? ''));
            $name = strtolower((string) ($row['name'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($type === '' || $value === '') {
                continue;
            }
            if ($type === 'mx') {
                if (preg_match('/^(\d+)\s+(\S+)$/', $value, $m) === 1) {
                    $out[] = ['ttype' => 'mx', 'hostname' => $dom, 'priority' => $m[1], 'param' => rtrim($m[2], '.')];
                }
                continue;
            }
            if ($type === 'txt') {
                $host = $name;
                if ($host === $dom || $host === '@') {
                    $host = '__base__';
                } elseif (str_ends_with($host, '.' . $dom)) {
                    $host = substr($host, 0, -strlen($dom) - 1);
                }
                // Drop legacy OpenDKIM-style private._domainkey when publishing real selector.
                $out[] = ['ttype' => 'txt', 'hostname' => $host, 'param' => $value];
                continue;
            }
            if ($type === 'cname') {
                $host = $name;
                if (str_ends_with($host, '.' . $dom)) {
                    $host = substr($host, 0, -strlen($dom) - 1);
                }
                $out[] = ['ttype' => 'cname', 'hostname' => $host, 'param' => rtrim($value, '.')];
            }
        }

        return $out;
    }

    /**
     * Write SPF / DKIM / DMARC (and MX/CNAME from the tool) onto a panel Dns object.
     * Removes legacy private._domainkey / _domainkey policy TXT when publishing real DKIM.
     */
    public static function syncDnsObject(object $dns, string $domain, string $ipv4 = ''): bool
    {
        $rows = self::dnsUpsertsFromTool($domain, $ipv4);
        if ($rows === [] || !method_exists($dns, 'addRec')) {
            return false;
        }
        if (!isset($dns->dns_record_a) || !is_array($dns->dns_record_a)) {
            $dns->dns_record_a = [];
        }
        foreach (array_keys($dns->dns_record_a) as $k) {
            $v = $dns->dns_record_a[$k];
            if (!is_object($v)) {
                continue;
            }
            $tt = (string) ($v->ttype ?? '');
            $hn = (string) ($v->hostname ?? '');
            $param = (string) ($v->param ?? '');
            $isSpf = $hn === '__base__' && str_starts_with($param, 'v=spf1');
            $isDmarc = $hn === '_dmarc';
            $isDkim = $hn === '_domainkey' || $hn === 'private._domainkey' || str_ends_with($hn, '._domainkey');
            if ($tt === 'txt' && ($isSpf || $isDmarc || $isDkim)) {
                unset($dns->dns_record_a[$k]);
            }
        }
        foreach ($rows as $row) {
            $type = $row['ttype'];
            if ($type === 'mx') {
                $prio = (string) ($row['priority'] ?? '10');
                $dns->addRec('mx', $prio, $row['param']);
                continue;
            }
            $dns->addRec($type, $row['hostname'], $row['param']);
        }
        if (method_exists($dns, 'setUpdateSubaction')) {
            $dns->setUpdateSubaction('full_update');
        }

        return true;
    }

    /** Primary IPv4 for SPF ip4: (best effort). */
    public static function primaryIpv4(): string
    {
        if (class_exists('Dnsbase') && is_callable(['Dnsbase', 'getIpaddressList'])) {
            try {
                $ips = Dnsbase::getIpaddressList(null);
                if (is_array($ips)) {
                    foreach ($ips as $ip) {
                        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                            && !str_starts_with($ip, '127.')) {
                            return $ip;
                        }
                    }
                }
            } catch (Throwable $e) {
            }
        }
        $out = [];
        @exec('ip -4 -o addr show scope global 2>/dev/null', $out);
        foreach ($out as $line) {
            if (preg_match('/inet\s+(\d+\.\d+\.\d+\.\d+)/', (string) $line, $m) === 1) {
                return $m[1];
            }
        }

        return '';
    }
}
