<?php
declare(strict_types=1);

/**
 * Tiny FTP server for tests/p2/test_ftptest.php (127.0.0.1 only, one client at a time).
 *
 *   php fake-ftp-server.php <port> <mode>
 *
 * Accounts: good / secret. Folders: / and /backups (writable), /ro (read-only), /nolist (listing
 * fails with 425 like a firewall blocking the passive port), /noaccess (CWD denied).
 * Modes: ok | tlsreq (login answers 530 "must use encryption") | busy (login answers 421) | nonftp (greeting is not FTP)
 *        | nodelete (DELE refused in /backups)
 */

$port = (int) ($argv[1] ?? 0);
$mode = (string) ($argv[2] ?? 'ok');
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if ($srv === false) {
    fwrite(STDERR, "listen failed: $errstr\n");
    exit(1);
}
fwrite(STDOUT, "READY\n");

function reply($c, string $s): void { fwrite($c, $s . "\r\n"); }

while (true) {
    $c = @stream_socket_accept($srv, 3600);
    if ($c === false) {
        continue;
    }
    if ($mode === 'nonftp') {
        fwrite($c, "SSH-2.0-OpenSSH_9.6\r\n");
        fclose($c);
        continue;
    }
    reply($c, '220 fake ftp ready');
    $user = '';
    $authed = false;
    $cwd = '/';
    $pasv = null;
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        [$cmd, $arg] = array_pad(explode(' ', $line, 2), 2, '');
        $cmd = strtoupper($cmd);
        switch ($cmd) {
            case 'USER':
                $user = $arg;
                reply($c, '331 password please');
                break;
            case 'PASS':
                if ($mode === 'busy') {
                    reply($c, '421 Too many connections from your address, try again later.');
                } elseif ($mode === 'tlsreq') {
                    reply($c, '530 Non-anonymous sessions must use encryption.');
                } elseif ($user === 'good' && $arg === 'secret') {
                    $authed = true;
                    reply($c, '230 logged in');
                } else {
                    reply($c, '530 Login incorrect.');
                }
                break;
            case 'AUTH':
                reply($c, '502 no TLS here');
                break;
            case 'SYST':
                reply($c, '215 UNIX Type: L8');
                break;
            case 'TYPE':
                reply($c, '200 ok');
                break;
            case 'PWD':
                reply($c, '257 "' . $cwd . '"');
                break;
            case 'CWD':
                $t = $arg[0] === '/' ? $arg : rtrim($cwd, '/') . '/' . $arg;
                if ($t === '/noaccess') {
                    reply($c, '550 Permission denied.');
                } elseif (in_array($t, array('/', '/backups', '/ro', '/nolist'), true)) {
                    $cwd = $t;
                    reply($c, '250 ok');
                } else {
                    reply($c, '550 No such file or directory.');
                }
                break;
            case 'PASV':
                $pasv = stream_socket_server('tcp://127.0.0.1:0');
                $pn = (int) substr(strrchr((string) stream_socket_get_name($pasv, false), ':'), 1);
                reply($c, sprintf('227 Entering Passive Mode (127,0,0,1,%d,%d)', intdiv($pn, 256), $pn % 256));
                break;
            case 'NLST':
            case 'LIST':
                if ($cwd === '/nolist' || $pasv === null) {
                    reply($c, "425 Can't open data connection.");
                    break;
                }
                reply($c, '150 here it comes');
                $d = @stream_socket_accept($pasv, 3);
                if ($d !== false) {
                    fwrite($d, "a.tar.gz\r\nb.tar.gz\r\n");
                    fclose($d);
                }
                fclose($pasv);
                $pasv = null;
                reply($c, '226 done');
                break;
            case 'STOR':
                if ($cwd === '/ro' || $pasv === null) {
                    reply($c, '550 Permission denied.');
                    break;
                }
                reply($c, '150 send it');
                $d = @stream_socket_accept($pasv, 3);
                if ($d !== false) {
                    stream_get_contents($d);
                    fclose($d);
                }
                fclose($pasv);
                $pasv = null;
                reply($c, '226 stored');
                break;
            case 'DELE':
                reply($c, $cwd === '/backups' && $mode === 'nodelete' ? '550 Permission denied.' : '250 deleted');
                break;
            case 'QUIT':
                reply($c, '221 bye');
                break 2;
            default:
                reply($c, '502 not implemented');
        }
    }
    fclose($c);
}
