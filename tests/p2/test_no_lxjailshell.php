<?php
/**
 * Shell Access no longer offers /usr/bin/lxjailshell.
 * The installer does not install that binary. Only the old
 * restricted-command file kloxo/file/lxjailshell/lxrestricted remains.
 * php-cli; no live usermod.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		printf("  ok   %s\n", $d);
		return;
	}
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$repo = dirname(__DIR__, 2);
$doc = $repo . '/kloxo/httpdocs';
$core = (string) file_get_contents($doc . '/lib/client/clientcorelib.php');
$sync = (string) file_get_contents($doc . '/lib/client/client__synclib.php');
$uuser = (string) file_get_contents($doc . '/driver/pserver/uuser__linuxlib.php');
$install = (string) file_get_contents($repo . '/install.sh');

$formStart = strpos($core, 'case "shell_access":');
$formEnd = $formStart === false ? false : strpos($core, 'case "generate_csr":', $formStart);
$formCase = ($formStart !== false && $formEnd !== false)
	? substr($core, $formStart, $formEnd - $formStart) : '';

check($formCase !== '' && !str_contains($formCase, '/usr/bin/lxjailshell'),
	'Shell Access form list does not offer lxjailshell');
check(str_contains($formCase, '/bin/bash'),
	'Shell Access still offers /bin/bash');
check(str_contains($core, 'function updateShell_access'),
	'Saving Shell Access refuses lxjailshell');
check(str_contains($sync, "str_contains(\$shell, 'lxjailshell')")
	&& str_contains($sync, "\$shell = '/bin/bash'"),
	'a leftover lxjailshell account is switched to /bin/bash');
check(str_contains($uuser, "str_contains(\$one, 'lxjailshell')"),
	'the Unix user shell list drops lxjailshell');
check(!str_contains($install, 'lxjailshell'),
	'the Ubuntu installer does not install lxjailshell');
check(is_file($repo . '/kloxo/file/lxjailshell/lxrestricted'),
	'the old restricted-command file is still in the tree');
check(!is_file($repo . '/kloxo/file/lxjailshell/lxjailshell')
	&& !is_file('/usr/bin/lxjailshell'),
	'the lxjailshell binary is not shipped');

$var = sys_get_temp_dir() . '/kloxo-nojail-' . getmypid();
@mkdir($var, 0700, true);
$srcDb = getenv('KLOXO_VAR_LIB');
$panel = '';
if (is_string($srcDb) && is_file(rtrim($srcDb, '/') . '/panel.sqlite')) {
	$panel = rtrim($srcDb, '/') . '/panel.sqlite';
} elseif (is_file('/tmp/kloxo-atlas-sandbox/var/panel.sqlite')) {
	$panel = '/tmp/kloxo-atlas-sandbox/var/panel.sqlite';
} elseif (is_file($repo . '/kloxo/var/lib/kloxo/panel.sqlite')) {
	$panel = $repo . '/kloxo/var/lib/kloxo/panel.sqlite';
}
check($panel !== '', 'a panel SQLite copy is available for the Shell Access form');
if ($panel !== '') {
	copy($panel, $var . '/panel.sqlite');
	putenv('KLOXO_VAR_LIB=' . $var);
}

putenv('KLOXO_ROOT=' . $repo . '/kloxo');
$_SERVER['PHP_SELF'] = '/display.php';
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
include_once $doc . '/lib/html/include.php';

$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$login->cttype = 'admin';
$login->syncserver = 'localhost';
$GLOBALS['login'] = $login;

$cli = new Client(null, 'localhost', 'aklorcom');
$cli->nname = 'aklorcom';
$cli->cttype = 'customer';
$cli->syncserver = 'localhost';
$cli->shell = '/usr/bin/lxjailshell';

$form = null;
$formErr = '';
try {
	$form = $cli->updateform('shell_access', array());
} catch (Throwable $e) {
	$formErr = $e->getMessage();
}
check($formErr === '' && is_array($form),
	'opening Shell Access still returns the form', $formErr);

$choices = array();
if (is_array($form) && isset($form['shell']) && is_array($form['shell'])
	&& isset($form['shell'][1]) && is_array($form['shell'][1])) {
	$choices = $form['shell'][1];
}
check($choices !== array() && !in_array('/usr/bin/lxjailshell', $choices, true),
	'the Shell Access choices have no lxjailshell', implode(',', $choices));
check(in_array('/bin/bash', $choices, true) && in_array('--Disabled--', $choices, true),
	'the Shell Access choices are Disabled and /bin/bash', implode(',', $choices));
check($cli->shell === '/bin/bash',
	'a stored lxjailshell value is shown as /bin/bash');

$refused = '';
try {
	$cli->updateShell_access(array('shell' => '/usr/bin/lxjailshell'));
} catch (Throwable $e) {
	$refused = $e->getMessage();
}
check($refused === 'The lxjailshell shell is not installed.',
	'saving lxjailshell is refused', $refused);

$saved = '';
try {
	$ok = $cli->updateShell_access(array('shell' => '/bin/bash'));
} catch (Throwable $e) {
	$saved = $e->getMessage();
	$ok = null;
}
check($saved === '' && is_array($ok) && ($ok['shell'] ?? '') === '/bin/bash',
	'saving /bin/bash still succeeds', $saved);

@unlink($var . '/panel.sqlite');
@rmdir($var);

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
