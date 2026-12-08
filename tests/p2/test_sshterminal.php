<?php
/**
 * SSH Terminal (driver/pserver/sshclientlib.php): `cd` sticks between commands, exit/stderr/clear,
 * small session history, no silent run as the panel user when kloxo-backend does not answer.
 * Runs the real class in-process (php-cli path); the kloxo-backend round trip needs a live panel
 * and is covered by source checks only.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}
function check(bool $c, string $d, string $x = ''): void { $c ? ok($d) : bad($d, $x); }

$root = dirname(__DIR__, 2) . '/kloxo';
$doc = $root . '/httpdocs';
putenv('KLOXO_ROOT=' . $root);
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
include_once $doc . '/lib/html/include.php';

$src = (string) file_get_contents($doc . '/driver/pserver/sshclientlib.php');
$tmp = sys_get_temp_dir() . '/kloxo-ssh-test-' . getmypid();
mkdir($tmp . '/sub dir', 0755, true);
$real = realpath($tmp) ?: $tmp;

$r1 = sshclient::runTerminal('cd "sub dir" && pwd', $real);
check(trim($r1['out']) === $real . '/sub dir' && $r1['cwd'] === $real . '/sub dir', 'cd is remembered: the command reports the new directory', json_encode($r1));
$r2 = sshclient::runTerminal('pwd; ls -d .', $r1['cwd']);
check(str_starts_with($r2['out'], $real . '/sub dir') && $r2['cwd'] === $real . '/sub dir', 'the next command starts where the last one ended', json_encode($r2));
$r3 = sshclient::runTerminal('cd ..; cd /nonexistent-dir-xyz', $r2['cwd']);
check($r3['cwd'] === $real && str_contains($r3['out'], 'nonexistent'), 'a failed cd keeps the last good directory and shows the error', json_encode($r3));
$r4 = sshclient::runTerminal('echo out; echo err >&2; (exit 3); echo "rc=$?"', $real);
check(str_contains($r4['out'], 'out') && str_contains($r4['out'], 'err') && str_contains($r4['out'], 'rc=3'), 'stdout, stderr and $? behave like a shell', json_encode($r4));
$r5 = sshclient::runTerminal('echo $KLOXO_TERM_CMD >/dev/null; echo kept', 'relative/not/absolute');
check(str_contains($r5['out'], 'kept') && $r5['cwd'] !== '' && $r5['cwd'][0] === '/', 'a bad remembered directory falls back to home, not an error', json_encode($r5));
$r6 = sshclient::runTerminal("echo a; exit 4", $real);
check(str_contains($r6['out'], 'a') && $r6['cwd'] === $real, '`exit` in a command does not wipe the remembered directory', json_encode($r6));
$r7 = sshclient::runTerminal('  ', $real);
check($r7['out'] === '' && $r7['cwd'] === $real, 'an empty command does nothing and keeps the directory');
$r8 = sshclient::runTerminal("echo 'it works' | tr a-z A-Z; echo \"\$(printf 'x%.0s' 1 2 3)\"", $real);
check(str_contains($r8['out'], 'IT WORKS') && str_contains($r8['out'], 'xxx'), 'pipes, quotes and substitution work');
check(sshclient::runAdminCommand('echo kloxo-ssh-ok') === "kloxo-ssh-ok\n", 'runAdminCommand still returns just the output');

check(sshclient::cleanCwd('/etc') === '/etc' && sshclient::cleanCwd('etc') === '' && sshclient::cleanCwd("/a\nb") === '' && sshclient::cleanCwd("/a\0b") === '' && sshclient::cleanCwd(str_repeat('/a', 600)) === '' && sshclient::cleanCwd(null) === '',
	'cleanCwd accepts only a plain absolute path');
check(sshclient::promptPath('') === '~' && sshclient::promptPath('/root') === '~' && sshclient::promptPath('/etc/nginx') === '/etc/nginx'
	&& sshclient::promptSuffix('root') === '#' && sshclient::promptSuffix('bob') === '$', 'prompt shows ~ for root home, the path elsewhere, # only for root');

// history stays small
$big = array();
for ($i = 0; $i < 60; $i++) {
	$big[] = array('cmd' => "c$i", 'out' => str_repeat('x', 65536), 'cwd' => '/', 'user' => 'root');
}
$trim = sshclient::trimHistory($big);
$bytes = strlen((string) json_encode($trim));
check(count($trim) >= 1 && count($trim) <= 30 && $bytes <= 140000 && ($trim[count($trim) - 1]['cmd'] ?? '') === 'c59',
	'history is capped (entries and bytes) and keeps the newest command', count($trim) . ' entries, ' . $bytes . ' bytes');
check(sshclient::trimHistory('junk') === array(), 'a damaged history becomes empty');

// source invariants: root only via the backend, never as lxlabs
check(str_contains($src, "array('sshclient', 'runTerminal')") && str_contains($src, 'array($command, $cwd, $host, true), false)')
	&& str_contains($src, 'did not answer') && str_contains($src, 'nothing was run')
	&& !preg_match('/catch \(Throwable \$e\) \{\s*\}\s*\}\s*\n\s*\$home/', $src),
	'backend failure is reported and the command is NOT run as the panel user (no local fallback)');
check(str_contains($src, 'only_admin_can_access') && !str_contains($src, 'unserialize') && !str_contains($src, 'NOPASSWD'), 'still admin-only, no unserialize/sudoers');

// page: renders the prompt with the directory and clears on `clear`
global $login, $ghtml;
$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$login->cttype = 'admin';
$ghtml = new HtmlLib();
$p = new Pserver(null, 'localhost', 'localhost');
$p->nname = 'localhost';
$s = sshclient::initThisObject($p, 'sshclient');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['frm_sshclient_command'] = 'cd ' . escapeshellarg($real) . ' && echo first';
ob_start();
$s->showRawPrint();
$h1 = (string) ob_get_clean();
$_POST['frm_sshclient_command'] = 'pwd';
ob_start();
$s->showRawPrint();
$h2 = (string) ob_get_clean();
check(str_contains($h1, 'first') && str_contains(strip_tags($h2), $real . "\n") && str_contains($h2, htmlspecialchars($real)),
	'the page remembers the directory between two posts', substr(strip_tags($h2), 0, 400));
$_POST['frm_sshclient_command'] = 'clear';
ob_start();
$s->showRawPrint();
$h3 = (string) ob_get_clean();
check(!str_contains($h3, 'first') && str_contains($h3, 'kloxo-ssh-cmd'), '`clear` empties the screen and keeps the input');

exec('rm -rf ' . escapeshellarg($tmp));
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
