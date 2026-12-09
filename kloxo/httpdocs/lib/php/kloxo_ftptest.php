<?php
declare(strict_types=1);

/**
 * FTP connection test for the panel's FTP forms (Backup FTP Configuration, Self Backup Configure,
 * File Manager Upload (ftp), Restore From FTP). Runs the same steps a backup upload would
 * (connect, log in, change directory, list, optional write) and reports which step failed and
 * why, in plain words. The password is never echoed back or logged.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoFtpTest
{
    public const TIMEOUT = 10;

    /** Error types a caller (and the UI) can rely on. */
    public const TYPES = array(
        'ok', 'ok_directory_missing',
        'invalid_input', 'invalid_server', 'ftp_extension_missing', 'rate_limited', 'not_configured',
        'dns', 'blocked_host',
        'connect_refused', 'connect_timeout', 'network_unreachable', 'connect_failed', 'tls_failed',
        'tls_required', 'login_failed', 'server_busy',
        'directory_denied', 'listing_failed', 'write_denied',
    );

    /**
     * @return array{scheme:string,host:string,port:int}|array{error:string,type:string}
     */
    public static function parseServer(string $server): array
    {
        $server = trim($server);
        if ($server === '') {
            return array('type' => 'invalid_server', 'error' => 'The FTP server is empty. Enter a host name or IP address, for example ftp.example.com or ftps://ftp.example.com:21.');
        }
        if (strlen($server) > 255 || preg_match('/[\x00-\x20\x7f]/', $server)) {
            return array('type' => 'invalid_server', 'error' => 'The FTP server contains spaces or control characters.');
        }
        if (!str_contains($server, '://')) {
            $server = 'ftp://' . $server;
        }
        $p = parse_url($server);
        if (!is_array($p) || !isset($p['host']) || $p['host'] === '') {
            return array('type' => 'invalid_server', 'error' => 'The FTP server is not a valid host name or address.');
        }
        $scheme = strtolower((string) ($p['scheme'] ?? 'ftp'));
        if (!in_array($scheme, array('ftp', 'ftps', 'ftpes'), true)) {
            return array('type' => 'invalid_server', 'error' => "Unsupported scheme '" . $scheme . "'. Use ftp:// or ftps://.");
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return array('type' => 'invalid_server', 'error' => 'Do not put the user name or password in the server address. Use the Username and Password fields.');
        }
        if (isset($p['path']) && $p['path'] !== '' && $p['path'] !== '/') {
            return array('type' => 'invalid_server', 'error' => 'Do not put a folder in the server address. Use the Directory field.');
        }
        $host = (string) $p['host'];
        $isV6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (!$isV6 && !preg_match('/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/', $host)) {
            return array('type' => 'invalid_server', 'error' => "'" . self::clean($host, 80) . "' is not a valid host name.");
        }
        $port = isset($p['port']) ? (int) $p['port'] : 21;
        if ($port < 1 || $port > 65535) {
            return array('type' => 'invalid_server', 'error' => 'The port must be between 1 and 65535.');
        }

        return array('scheme' => $scheme, 'host' => $host, 'port' => $port);
    }

    /** True when the address is a public one (no loopback, private, link-local or reserved range). */
    public static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** One line, printable, bounded: safe to show in the page. */
    public static function clean(string $s, int $max = 300): string
    {
        $s = preg_replace('/\bftp(_ssl)?_[a-z]+\(\): /', '', $s) ?? '';
        $s = preg_replace('/[\x00-\x1f\x7f]+/', ' ', $s) ?? '';
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');

        return strlen($s) > $max ? substr($s, 0, $max - 1) . '…' : $s;
    }

    /**
     * Map the text PHP/the server gave on a failed connect to a type + sentence.
     *
     * @return array{type:string,message:string}
     */
    public static function classifyConnect(string $raw, bool $tls, string $target): array
    {
        $r = strtolower($raw);
        if ($tls && preg_match('/ssl|tls|certificate|handshake|encrypt/', $r)) {
            return array('type' => 'tls_failed', 'message' => "Connected to $target but the TLS (ftps) handshake failed. The server may not offer TLS on this port, or uses an unsupported TLS version. Try ftp:// if the server has no TLS. Server said: " . self::clean($raw, 160));
        }
        if (str_contains($r, 'refused')) {
            return array('type' => 'connect_refused', 'message' => "Connection refused by $target: nothing is listening on that port. Check the port number and that the FTP service is running.");
        }
        if (preg_match('/timed out|timeout/', $r)) {
            return array('type' => 'connect_timeout', 'message' => "No answer from $target within " . self::TIMEOUT . " seconds. A firewall is probably dropping the connection, or the host or port is wrong.");
        }
        if (preg_match('/unreachable|no route/', $r)) {
            return array('type' => 'network_unreachable', 'message' => "No network route to $target (network or host unreachable). Check the address and this server's network.");
        }

        return array('type' => 'connect_failed', 'message' => "Could not open an FTP connection to $target. " . ($raw !== '' ? 'Detail: ' . self::clean($raw, 200) : 'The server did not answer like an FTP server (is this really the FTP port?).'));
    }

    /**
     * Map a failed login reply.
     *
     * @return array{type:string,message:string}
     */
    public static function classifyLogin(string $raw, bool $tls = false): array
    {
        $r = strtolower($raw);
        $said = $raw !== '' ? ' Server said: ' . self::clean($raw, 160) : '';
        if ($tls && preg_match('/\b(auth|tls|ssl)\b|\b50[24]\b|\b534\b|not (supported|implemented|understood)/', $r)) {
            return array('type' => 'tls_failed', 'message' => 'Connected, but the server refused to switch to TLS (AUTH TLS), so it probably does not offer FTP over TLS on this port. Use ftp:// if the server has no TLS.' . $said);
        }
        if (preg_match('/must use encryption|requires? (ssl|tls)|ssl\/tls|secure connection|use (ssl|tls)|encrypt/', $r)) {
            return array('type' => 'tls_required', 'message' => 'The server only accepts logins over TLS. Put ftps:// in front of the server address.' . $said);
        }
        if (preg_match('/too many|maximum|max(imum)? number|busy|try again|421|service not available/', $r)) {
            return array('type' => 'server_busy', 'message' => 'The server is busy or limits connections (too many sessions for this user or address). Try again later.' . $said);
        }

        return array('type' => 'login_failed', 'message' => 'The server rejected the user name or password.' . $said);
    }

    /**
     * Run the test.
     *
     * @param array{server?:string,username?:string,password?:string,directory?:string,write?:bool,timeout?:int} $in
     * @return array{ok:bool,level:string,type:string,title:string,message:string,steps:list<array{step:string,ok:bool,detail:string}>,notes:list<string>}
     */
    public static function run(array $in, bool $allowPrivate = false): array
    {
        $steps = array();
        $notes = array();
        $fail = static function (string $type, string $message, string $title = 'Connection test failed') use (&$steps, &$notes): array {
            return array('ok' => false, 'level' => 'error', 'type' => $type, 'title' => $title,
                'message' => self::clean($message, 600), 'steps' => $steps, 'notes' => $notes);
        };

        $user = (string) ($in['username'] ?? '');
        $pass = (string) ($in['password'] ?? '');
        $dir = trim((string) ($in['directory'] ?? ''));
        $write = !empty($in['write']);
        $timeout = max(1, min(30, (int) ($in['timeout'] ?? self::TIMEOUT)));

        if (!function_exists('ftp_connect')) {
            return $fail('ftp_extension_missing', 'The PHP ftp extension is not installed on this server (install php-ftp / phpX.Y-common).');
        }
        $p = self::parseServer((string) ($in['server'] ?? ''));
        if (isset($p['error'])) {
            return $fail($p['type'], $p['error']);
        }
        if ($user === '') {
            return $fail('invalid_input', 'The user name is empty.');
        }
        foreach (array('user name' => $user, 'password' => $pass, 'directory' => $dir) as $what => $v) {
            if (preg_match('/[\x00-\x1f\x7f]/', $v) || strlen($v) > 512) {
                return $fail('invalid_input', "The $what contains control characters or is too long.");
            }
        }

        $tls = $p['scheme'] !== 'ftp';
        $target = $p['host'] . ':' . $p['port'];
        $steps[] = array('step' => 'Address', 'ok' => true, 'detail' => ($tls ? 'FTP over TLS' : 'plain FTP') . ' to ' . $target);

        // 1. DNS and address policy
        $connectHost = $p['host'];
        if (str_starts_with($p['host'], '[')) {
            $ips = array(substr($p['host'], 1, -1));
        } elseif (filter_var($p['host'], FILTER_VALIDATE_IP)) {
            $ips = array($p['host']);
        } else {
            $ips = @gethostbynamel($p['host']);
            if (!is_array($ips) || $ips === array()) {
                $steps[] = array('step' => 'DNS', 'ok' => false, 'detail' => 'no address for ' . $p['host']);

                return $fail('dns', "The host name '" . $p['host'] . "' could not be resolved. Check the spelling and that this server's DNS works.");
            }
        }
        $steps[] = array('step' => 'DNS', 'ok' => true, 'detail' => implode(', ', $ips));
        if (!$allowPrivate) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) {
                    $steps[] = array('step' => 'Address check', 'ok' => false, 'detail' => $ip . ' is a private or local address');

                    return $fail('blocked_host', 'Only the administrator can test connections to private, local or reserved addresses (' . $ip . ').');
                }
            }
            // Connect to the address that was checked, not to a second DNS answer.
            $connectHost = $ips[0];
        }

        // 2. Connect
        $errors = array();
        set_error_handler(static function (int $no, string $str) use (&$errors): bool {
            $errors[] = $str;

            return true;
        });
        try {
            // PHP's ftp_connect() gives no reason when it fails, so probe the TCP port first: that
            // tells "refused", "timed out" and "unreachable" apart.
            $probeHost = str_contains($connectHost, ':') && !str_starts_with($connectHost, '[') ? '[' . $connectHost . ']' : $connectHost;
            $errno = 0;
            $errstr = '';
            $probe = @stream_socket_client('tcp://' . $probeHost . ':' . $p['port'], $errno, $errstr, (float) $timeout);
            if ($probe === false) {
                $raw = $errstr !== '' ? $errstr : implode(' ', $errors);
                if ($errno === 111 || $errno === 61 || $errno === 10061) {
                    $raw .= ' refused';
                } elseif ($errno === 110 || $errno === 60 || $errno === 10060) {
                    $raw .= ' timed out';
                } elseif (in_array($errno, array(101, 113, 51, 65, 10051, 10065), true)) {
                    $raw .= ' unreachable';
                } elseif ($errno === 0 && $errstr === '') {
                    $raw .= ' timed out';
                }
                $c = self::classifyConnect($raw, false, $target);
                $steps[] = array('step' => 'Connect', 'ok' => false, 'detail' => $c['type']);

                return $fail($c['type'], $c['message']);
            }
            fclose($probe);

            $conn = $tls ? ftp_ssl_connect($connectHost, $p['port'], $timeout) : ftp_connect($connectHost, $p['port'], $timeout);
            if ($conn === false) {
                $c = self::classifyConnect(implode(' ', $errors), $tls, $target);
                $steps[] = array('step' => 'Connect', 'ok' => false, 'detail' => $c['type']);

                return $fail($c['type'], $c['message']);
            }
            $steps[] = array('step' => 'Connect', 'ok' => true, 'detail' => 'connected to ' . $connectHost . ':' . $p['port']);
            @ftp_set_option($conn, FTP_TIMEOUT_SEC, $timeout);

            // 3. Log in
            $errors = array();
            $logged = ftp_login($conn, $user, $pass);
            if (!$logged) {
                $c = self::classifyLogin(implode(' ', $errors), $tls);
                $steps[] = array('step' => 'Login', 'ok' => false, 'detail' => $c['type']);
                @ftp_close($conn);

                return $fail($c['type'], $c['message']);
            }
            $steps[] = array('step' => 'Login', 'ok' => true, 'detail' => 'logged in as ' . self::clean($user, 60));
            if (!$tls) {
                $notes[] = 'This is plain FTP: the password crosses the network unencrypted. Use ftps:// if the server supports TLS.';
            }
            @ftp_pasv($conn, true);

            // 4. Directory
            $dirMissing = false;
            if ($dir !== '' && $dir !== '/') {
                $errors = array();
                if (!@ftp_chdir($conn, $dir)) {
                    $e = strtolower(implode(' ', $errors));
                    if (preg_match('/permission|denied|not allowed|forbidden/', $e)) {
                        $steps[] = array('step' => 'Directory', 'ok' => false, 'detail' => 'access denied');
                        @ftp_close($conn);

                        return $fail('directory_denied', "Logged in, but this account may not enter the directory '" . self::clean($dir, 80) . "'. " . ($errors !== array() ? 'Server said: ' . self::clean(implode(' ', $errors), 160) : ''));
                    }
                    $dirMissing = true;
                    $steps[] = array('step' => 'Directory', 'ok' => true, 'detail' => "'" . self::clean($dir, 80) . "' does not exist yet");
                    $notes[] = "The directory '" . self::clean($dir, 80) . "' does not exist; the first backup upload will try to create it.";
                } else {
                    $steps[] = array('step' => 'Directory', 'ok' => true, 'detail' => "entered '" . self::clean($dir, 80) . "'");
                }
            } else {
                $steps[] = array('step' => 'Directory', 'ok' => true, 'detail' => 'login directory (no folder set)');
            }

            // 5. List (needs a data connection: the usual failure behind a working login)
            $entries = null;
            if (!$dirMissing) {
                $errors = array();
                $list = @ftp_nlist($conn, '.');
                if ($list === false) {
                    $e = implode(' ', $errors);
                    if (preg_match('/no files found|empty|no such file/i', $e)) {
                        $entries = 0;
                        $steps[] = array('step' => 'List', 'ok' => true, 'detail' => 'directory is empty');
                    } else {
                        $steps[] = array('step' => 'List', 'ok' => false, 'detail' => 'data connection failed');
                        @ftp_close($conn);

                        return $fail('listing_failed', 'Logged in, but the data connection (passive mode) failed, so files cannot be listed, uploaded or downloaded. The usual cause is a firewall or NAT on the FTP server that does not open its passive port range, or a wrong external address in the server\'s passive settings.' . ($e !== '' ? ' Detail: ' . self::clean($e, 160) : ''));
                    }
                } else {
                    $entries = count($list);
                    $steps[] = array('step' => 'List', 'ok' => true, 'detail' => $entries . ' entr' . ($entries === 1 ? 'y' : 'ies'));
                }
            }

            // 6. Write (optional: upload a 16-byte marker file, then delete it)
            if ($write && !$dirMissing) {
                $name = '.kloxo-test-' . bin2hex(random_bytes(4));
                $fp = fopen('php://temp', 'w+');
                if ($fp === false) {
                    $steps[] = array('step' => 'Write', 'ok' => false, 'detail' => 'local temp file failed');
                } else {
                    fwrite($fp, "kloxo ftp test\n");
                    rewind($fp);
                    $errors = array();
                    $put = @ftp_fput($conn, $name, $fp, FTP_BINARY);
                    fclose($fp);
                    if (!$put) {
                        $steps[] = array('step' => 'Write', 'ok' => false, 'detail' => 'upload refused');
                        @ftp_close($conn);

                        return $fail('write_denied', 'Logged in and able to read, but the server refused a test upload. The account has no write permission here, the disk or quota is full, or the folder is read-only.' . ($errors !== array() ? ' Server said: ' . self::clean(implode(' ', $errors), 160) : ''));
                    }
                    if (@ftp_delete($conn, $name)) {
                        $steps[] = array('step' => 'Write', 'ok' => true, 'detail' => 'test file uploaded and removed');
                    } else {
                        $steps[] = array('step' => 'Write', 'ok' => true, 'detail' => 'test file uploaded');
                        $notes[] = "The test file '" . $name . "' was uploaded but could not be deleted (no delete permission). You can remove it by hand.";
                    }
                }
            }
            @ftp_close($conn);
        } finally {
            restore_error_handler();
        }

        $msg = 'Connected to ' . $target . ($tls ? ' over TLS' : '') . ' and logged in as ' . self::clean($user, 60) . '.';
        if ($dirMissing) {
            return array('ok' => true, 'level' => 'warning', 'type' => 'ok_directory_missing', 'title' => 'Connection works, directory missing',
                'message' => $msg . " The directory '" . self::clean($dir, 80) . "' does not exist yet.", 'steps' => $steps, 'notes' => $notes);
        }
        if ($dir !== '' && $dir !== '/') {
            $msg .= " Directory '" . self::clean($dir, 80) . "' is present" . ($entries !== null ? ' (' . $entries . ' entr' . ($entries === 1 ? 'y' : 'ies') . ')' : '') . '.';
        }
        if ($write) {
            $msg .= ' Write test passed.';
        }

        return array('ok' => true, 'level' => 'success', 'type' => 'ok', 'title' => 'Connection successful',
            'message' => $msg, 'steps' => $steps, 'notes' => $notes);
    }
}
