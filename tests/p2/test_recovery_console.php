<?php
/**
 * Administration > Recovery Console: the address and saved password of /recovery/ are hidden until the
 * admin types the admin password again. Covers the root-side reader (KloxoRecovery::revealDetails,
 * consoleUrl) with a temp credential + saved file, and source checks of the panel page.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$tmp = sys_get_temp_dir() . '/kcp-rc-' . getmypid();
@mkdir($tmp . '/etc/conf', 0777, true);
putenv('KLOXO_ROOT=' . $tmp);
define('KLOXO_RECOVERY_SAVED_FILE', $tmp . '/saved');
require_once $root . '/lib/php/kloxo_recovery.php';

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}
function put(string $f, string $c, int $mode): void
{
	@unlink($f);
	file_put_contents($f, $c);
	chmod($f, $mode);
}

$saved = KloxoRecovery::savedPasswordPath();
check($saved === $tmp . '/saved', 'saved file path is the constant override (default /root/kloxo-recovery-password)');

// --- consoleUrl
check(KloxoRecovery::consoleUrl('37.59.173.71:7777', true) === 'https://37.59.173.71:7777/recovery/', 'URL from the host the admin uses');
check(KloxoRecovery::consoleUrl('panel.example.com:7778', false) === 'https://panel.example.com:7777/recovery/', 'plain-http port is not reused for https');
check(KloxoRecovery::consoleUrl('panel.example.com:8443', true) === 'https://panel.example.com:8443/recovery/', 'custom https port is kept');
check(KloxoRecovery::consoleUrl('[2001:db8::1]:7777', true) === 'https://[2001:db8::1]:7777/recovery/', 'IPv6 host');
check(KloxoRecovery::consoleUrl('evil.com/x"><script>', true) === 'https://<server>:7777/recovery/', 'invalid Host header is never echoed');
check(KloxoRecovery::consoleUrl('', true) === 'https://<server>:7777/recovery/', 'empty Host');

// --- revealDetails
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'no_credential' && $r['password'] === '', 'no recovery credential: nothing shown');

KloxoRecovery::writeCredential('V2VWyh6kexasy4hpuiHR');
put($saved, "V2VWyh6kexasy4hpuiHR\n", 0600);
$r = KloxoRecovery::revealDetails();
check($r['ok'] && $r['status'] === 'ok' && $r['password'] === 'V2VWyh6kexasy4hpuiHR' && $r['file'] === $saved, 'matching saved password is returned');

put($saved, "SomethingElse12345\n", 0600);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'stale' && $r['password'] === '', 'saved copy that no longer matches the credential is NOT shown');

@unlink($saved);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'missing' && $r['password'] === '', 'missing file');

put($saved, "V2VWyh6kexasy4hpuiHR\n", 0644);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'unsafe' && $r['password'] === '', 'group/world readable file is refused');

@unlink($saved);
file_put_contents($tmp . '/other', "V2VWyh6kexasy4hpuiHR\n");
chmod($tmp . '/other', 0600);
symlink($tmp . '/other', $saved);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['password'] === '', 'symlink is refused');
@unlink($saved);

put($saved, str_repeat('A', 600), 0600);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'unreadable', 'oversize file is refused');
put($saved, "has space in it\n", 0600);
$r = KloxoRecovery::revealDetails();
check(!$r['ok'] && $r['status'] === 'unreadable', 'non-printable / spaced content is refused');

// --- panel page source checks
$core = (string) file_get_contents($root . '/lib/client/clientcorelib.php');
$cl = (string) file_get_contents($root . '/lib/client/clientlib.php');
$rec = (string) file_get_contents($root . '/lib/php/kloxo_recovery.php');
$disp = (string) file_get_contents($root . '/theme/coredisplaylib.php');
$html = (string) file_get_contents($root . '/theme/htmllib.php');
$icons = (string) file_get_contents($root . '/theme/js/atlas-icons.js');

$pw = strpos($cl, '$alist[\'__v_dialog_pass\']');
$rc = strpos($cl, '$alist[\'__v_dialog_recovery\']');
check($pw !== false && $rc !== false && $rc > $pw, 'Recovery Console tile comes after the Password tile in Administration');
check(str_contains($cl, 'if ($this->isAdmin() && $this->isLogin()') && str_contains($cl, 'isAuxiliary'), 'tile only for the admin signed in as itself (not Login As, not auxiliary)');
check(str_contains($core, 'function recoveryConsoleGuard()') && substr_count($core, 'recoveryConsoleGuard()') >= 3, 'form and update both enforce the admin guard');
check(str_contains($core, 'check_password($typed, (string) $this->password)'), 're-entered password is checked against the admin hash');
check(str_contains($core, "KloxoAuthLog::failed('kloxo-panel', 'admin'") && str_contains($core, 'RECOVERY_MAX_FAILS'), 'wrong tries are logged for Fail2Ban and rate limited');
check(str_contains($core, "setSessionV('__recovery_reveal', 0)"), 'the grant is consumed on first display');
check(str_contains($core, "no-store") && !preg_match('/__this_redirect\s*=[^;]*password/i', $core), 'no-store header; no secret in the redirect');
check(str_contains($core, "viaBackend('revealDetails'") && str_contains($rec, "'revealDetails'], true)"), 'root file is read through kloxo-backend only');
check(str_contains($disp, '$k === "reveal_password_f"'), 'the password box is a masked password input');
check(str_contains($html, "'_nolink_f'"), 'the address is shown as text, not turned into a Click Here link');
$copyJs = (string) file_get_contents($root . '/theme/js/kloxo-copyfield.js');
check(str_contains($html, 'kloxo-copyfield-btn') && str_contains($html, 'recovery_url_nolink_f')
	&& str_contains($html, 'recovery_pass_f') && str_contains($html, 'kloxo-copyfield.js'),
	'Address and Password fields get a copy button');
check(str_contains($copyJs, 'navigator.clipboard') && str_contains($copyJs, 'kloxo-copyfield-text')
	&& !str_contains($copyJs, 'recovery password'),
	'copy script reads the field text and does not hard-code the password');
check(str_contains($cl, "frm_subaction === 'recoveryconsole'") && str_contains($cl, '"a=updateform&sa=recoveryconsole";'), 'page declares a single tab (no Home/Domains/Subdomains/Mail Accounts strip)');
check(str_contains($icons, '"Recovery Console":'), 'Atlas has a Recovery Console icon');

echo $fail === 0 ? "\nall passed\n" : "\n$fail failed\n";
exec('rm -rf ' . escapeshellarg($tmp));
exit($fail === 0 ? 0 : 1);
