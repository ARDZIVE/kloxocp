<?php
/**
 * Click Install (kloxo_apps.php, kloxo_apps_worker.php, file/apps/*).
 * php-cli only; no network, no root, no MariaDB (fake createDb/dropDb).
 * The install pipeline test spawns the real worker in a child PHP process
 * (the same code path as production minus the setpriv/runuser switch).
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
function check(string $d, bool $c, string $x = ''): void { $c ? ok($d) : bad($d, $x); }

$root = dirname(__DIR__, 2);
$lib = $root . '/kloxo/httpdocs/lib/php';
require $lib . '/kloxo_apps.php';
KloxoApps::$phpBinPattern = '#^/.*php[0-9.]*$#';

$tmp = realpath(sys_get_temp_dir()) . '/kloxo-apps-test-' . getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(static function () use ($tmp): void {
	if (is_dir($tmp)) {
		KloxoAppsPaths::rmTree($tmp);
	}
});

// ---------------------------------------------------------------- helpers
function expect_exc(callable $fn, string $code): ?KloxoAppsException
{
	try {
		$fn();
	} catch (KloxoAppsException $e) {
		return $e->errorCode === $code ? $e : null;
	} catch (Throwable $e) {
		return null;
	}

	return null;
}

function tar_header(string $name, int $size, string $type = '0', string $link = ''): string
{
	$h = str_pad($name, 100, "\0") . sprintf('%07o', 0644) . "\0" . sprintf('%07o', 0) . "\0" . sprintf('%07o', 0) . "\0"
		. sprintf('%011o', $size) . "\0" . sprintf('%011o', 0) . "\0" . '        ' . $type . str_pad($link, 100, "\0")
		. "ustar\0" . '00' . str_pad('', 32, "\0") . str_pad('', 32, "\0") . str_pad('', 8, "\0") . str_pad('', 8, "\0")
		. str_pad('', 155, "\0");
	$h = str_pad($h, 512, "\0");
	$sum = array_sum(array_map('ord', str_split($h)));

	return substr($h, 0, 148) . sprintf('%06o', $sum) . "\0 " . substr($h, 156);
}

/** @param list<array{0:string,1:string,2?:string,3?:string}> $entries [name, data, type, link] */
function make_tgz(string $path, array $entries): void
{
	$raw = '';
	foreach ($entries as $e) {
		$type = $e[2] ?? '0';
		$data = $type === '5' ? '' : $e[1];
		$raw .= tar_header($e[0], strlen($data), $type, $e[3] ?? '');
		if ($data !== '') {
			$raw .= $data . str_repeat("\0", (512 - strlen($data) % 512) % 512);
		}
	}
	file_put_contents($path, gzencode($raw . str_repeat("\0", 1024)));
}

/** @param list<array{0:string,1:string,2?:int}> $entries [name, data, unix mode attr or 0] */
function make_zip(string $path, array $entries): void
{
	@unlink($path);
	$z = new ZipArchive();
	$z->open($path, ZipArchive::CREATE);
	foreach ($entries as $e) {
		if (str_ends_with($e[0], '/')) {
			$z->addEmptyDir(rtrim($e[0], '/'));
			continue;
		}
		$z->addFromString($e[0], $e[1]);
		if (($e[2] ?? 0) !== 0) {
			$z->setExternalAttributesName($e[0], ZipArchive::OPSYS_UNIX, $e[2] << 16);
		}
	}
	$z->close();
}

function tree_files(string $dir): array
{
	$out = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
	foreach ($it as $f) {
		$out[] = substr($f->getPathname(), strlen($dir) + 1);
	}
	sort($out);

	return $out;
}

// ---------------------------------------------------------------- source invariants
echo "== source\n";
foreach (array('kloxo_apps.php', 'kloxo_apps_worker.php') as $f) {
	$src = (string) file_get_contents($lib . '/' . $f);
	check("$f declares strict_types", str_contains(substr($src, 0, 200), 'declare(strict_types=1);'));
	check("$f runs processes only as argument arrays", preg_match('/\b(shell_exec|passthru|system|popen|exec)\s*\(|`/', $src) !== 1);
	check("$f has no mysql_*/unserialize", preg_match('/\bmysql_\w+\(|\bunserialize\s*\(/', $src) !== 1);
}
$cat = $root . '/kloxo/file/apps';
$ids = array_map('basename', glob($cat . '/*', GLOB_ONLYDIR) ?: array());
check('catalog has wordpress and dokuwiki', in_array('wordpress', $ids, true) && in_array('dokuwiki', $ids, true));
$more = array('phpbb', 'joomla', 'mediawiki', 'nextcloud', 'drupal', 'matomo', 'prestashop', 'moodle', 'grav');
check('catalog has the added apps', array_diff($more, $ids) === array(), implode(',', array_diff($more, $ids)));
/** Real (non-string) uses of argv in a PHP file: a setup script must not read secrets from it. */
$argvUse = static function (string $src): bool {
	$t = token_get_all($src);
	foreach ($t as $i => $tok) {
		if (is_array($tok) && $tok[0] === T_VARIABLE && $tok[1] === '$argv') {
			return true;
		}
		if (is_array($tok) && $tok[0] === T_VARIABLE && $tok[1] === '$_SERVER') {
			for ($j = $i + 1; $j < min($i + 4, count($t)); $j++) {
				if (is_array($t[$j]) && $t[$j][0] === T_CONSTANT_ENCAPSED_STRING && trim($t[$j][1], '\'"') === 'argv') {
					return true;
				}
			}
		}
	}

	return false;
};
foreach ($ids as $id) {
	foreach (glob($cat . '/' . $id . '/*.php') ?: array() as $script) {
		$s = (string) file_get_contents($script);
		check("$id/" . basename($script) . ' takes secrets from the environment, not argv', !$argvUse($s));
		$lint = shell_exec('php -l ' . escapeshellarg($script) . ' 2>&1');
		check("$id/" . basename($script) . ' lints', is_string($lint) && str_contains($lint, 'No syntax errors'));
	}
	foreach (glob($cat . '/' . $id . '/*.tpl') ?: array() as $tpl) {
		check("$id/" . basename($tpl) . ' has no unescaped placeholder', !str_contains((string) file_get_contents($tpl), '|raw}}') || $id === 'none');
	}
}

// ---------------------------------------------------------------- real catalog
echo "== catalog\n";
$errors = array();
$list = KloxoApps::catalog($errors);
check('real catalog loads with no broken manifest', $errors === array(), json_encode($errors) ?: '');
check('catalog lists WordPress and DokuWiki', count(array_filter($list, static fn($a) => in_array($a['id'], array('wordpress', 'dokuwiki'), true))) === 2);
check('WordPress is the first app in the catalog', ($list[0]['id'] ?? '') === 'wordpress');
check('catalog lists Grav', count(array_filter($list, static fn($a) => ($a['id'] ?? '') === 'grav')) === 1);
foreach ($ids as $id) {
	$m = KloxoApps::manifest($id);
	foreach ($m['setup'] as $step) {
		$src = (string) file_get_contents($cat . '/' . $id . '/' . $step['script']);
		preg_match_all('/kl_env\(\'([A-Z0-9_]+)\'\)/', $src, $used);
		$declared = array_map('strtoupper', $step['env']);
		check("$id/{$step['script']}: every kl_env() value is passed by the manifest", array_diff(array_unique($used[1]), $declared) === array(), implode(',', array_diff(array_unique($used[1]), $declared)));
	}
	check("$id: download is https with a pinned sha256", str_starts_with($m['download']['url'], 'https://') && preg_match('/^[a-f0-9]{64}$/', $m['download']['sha256']) === 1);
	check("$id: update source is https and does not change the pin", is_array($m['updates']) && str_starts_with($m['updates']['url'], 'https://') && preg_match('/^[a-f0-9]{64}$/', $m['download']['sha256']) === 1);
	check("$id: every config template and setup script exists", (static function () use ($m, $cat, $id): bool {
		foreach (array_merge(array_column($m['config'], 'template'), array_column($m['setup'], 'script')) as $f) {
			if (!is_file($cat . '/' . $id . '/' . $f)) {
				return false;
			}
		}

		return true;
	})());
}
$wp = KloxoApps::manifest('wordpress');
check('WordPress needs a database, DokuWiki does not', $wp['requires']['db'] === true && KloxoApps::manifest('dokuwiki')['requires']['db'] === false);
check('unknown or traversing app ids are refused', expect_exc(fn() => KloxoApps::manifest('../etc'), 'unknown_app') !== null
	&& expect_exc(fn() => KloxoApps::manifest('nope'), 'unknown_app') !== null);

// rendered WordPress config is valid PHP and the password cannot break out of its string
$vars = array(
	'db_name' => 'u_wordpr_abc123', 'db_user' => 'u_wordpr_abc123', 'db_pass' => "pa'ss\\\"\$x');system('id');//", 'db_host' => 'localhost',
	'table_prefix' => 'wpab12_',
);
foreach ($wp['generate'] as $name => $spec) {
	$vars[$name] = $vars[$name] ?? str_repeat('k', 64);
}
$cfg = KloxoAppsTemplate::render((string) file_get_contents($cat . '/wordpress/wp-config.php.tpl'), $vars);
@mkdir($tmp . '/cfg');
file_put_contents($tmp . '/cfg/wp-config.php', $cfg);
file_put_contents($tmp . '/cfg/wp-settings.php', "<?php echo json_encode([DB_NAME, DB_USER, DB_PASSWORD, DB_HOST, \$table_prefix, AUTH_KEY]);");
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/cfg/wp-config.php') . ' 2>&1');
$got = json_decode((string) $out, true);
check('wp-config.php renders to valid PHP; hostile password stays one string', is_array($got) && $got[2] === $vars['db_pass'] && $got[0] === 'u_wordpr_abc123' && $got[4] === 'wpab12_', (string) $out);

// ---------------------------------------------------------------- manifest validation
echo "== manifest validation\n";
$good = json_decode((string) file_get_contents($cat . '/wordpress/manifest.json'), true);
$mut = static function (callable $f) use ($good): array {
	$m = $good;
	$f($m);

	return $m;
};
$rejects = array(
	'http download url' => static function (array &$m): void { $m['download']['url'] = 'http://downloads.wordpress.org/x.zip'; },
	'url with credentials' => static function (array &$m): void { $m['download']['url'] = 'https://u:p@host.example/x.zip'; },
	'short sha256' => static function (array &$m): void { $m['download']['sha256'] = 'abc'; },
	'uppercase sha256' => static function (array &$m): void { $m['download']['sha256'] = strtoupper($m['download']['sha256']); },
	'unknown format' => static function (array &$m): void { $m['download']['format'] = 'rar'; },
	'unpacked cap below download cap' => static function (array &$m): void { $m['download']['unpacked_max_bytes'] = 10; },
	'bad id' => static function (array &$m): void { $m['id'] = '../x'; },
	'unknown category' => static function (array &$m): void { $m['category'] = 'weapons'; },
	'field named like a system variable' => static function (array &$m): void { $m['fields'][0]['name'] = 'db_pass'; },
	'duplicate field' => static function (array &$m): void { $m['fields'][1]['name'] = 'site_title'; },
	'invalid regex' => static function (array &$m): void { $m['fields'][0]['pattern'] = '(['; },
	'setup env names an unknown variable' => static function (array &$m): void { $m['setup'][0]['env'][] = 'nonsense'; },
	'config target escapes' => static function (array &$m): void { $m['config'][0]['target'] = '../wp-config.php'; },
	'config target absolute' => static function (array &$m): void { $m['config'][0]['target'] = '/etc/passwd'; },
	'remove path escapes' => static function (array &$m): void { $m['remove'][] = 'a/../../b'; },
	'world-writable config mode' => static function (array &$m): void { $m['config'][0]['mode'] = '0666'; },
	'setup timeout absurd' => static function (array &$m): void { $m['setup'][0]['timeout'] = 99999; },
	'generator colliding with a system variable' => static function (array &$m): void { $m['generate']['db_pass'] = 20; },
	'script name with a slash' => static function (array &$m): void { $m['setup'][0]['script'] = '../install.php'; },
);
foreach ($rejects as $why => $f) {
	check("manifest rejected: $why", expect_exc(fn() => KloxoAppsManifest::validate($mut($f)), 'bad_manifest') !== null);
}
check('the unmodified WordPress manifest validates', is_array(KloxoAppsManifest::validate($good)));

// ---------------------------------------------------------------- templates
echo "== templates\n";
$tv = array('a' => "it's \\ \"q\"", 'b' => '<b>&"x\'', 'c' => 'abc-1.2@x', 'd' => "line\nbreak", 'e' => 'has space');
check('php filter quotes and escapes', KloxoAppsTemplate::render('{{a|php}}', $tv) === "'it\\'s \\\\ \"q\"'");
check('json filter', KloxoAppsTemplate::render('{{a|json}}', $tv) === '"it\'s \\\\ \\"q\\""');
check('html filter', KloxoAppsTemplate::render('{{b|html}}', $tv) === '&lt;b&gt;&amp;&quot;x&#039;');
check('raw filter passes safe values', KloxoAppsTemplate::render('{{c|raw}}', $tv) === 'abc-1.2@x');
check('raw filter refuses unsafe values', expect_exc(fn() => KloxoAppsTemplate::render('{{e|raw}}', $tv), 'bad_value') !== null);
check('php filter refuses newlines', expect_exc(fn() => KloxoAppsTemplate::render('{{d|php}}', $tv), 'bad_value') !== null);
check('unknown variable refused', expect_exc(fn() => KloxoAppsTemplate::render('{{zz|php}}', $tv), 'bad_manifest') !== null);
check('placeholder without a filter refused', expect_exc(fn() => KloxoAppsTemplate::render('{{a}}', $tv), 'bad_manifest') !== null);
check('unknown filter refused', expect_exc(fn() => KloxoAppsTemplate::render('{{a|eval}}', $tv), 'bad_manifest') !== null);
check('a value that contains {{ is not re-expanded', KloxoAppsTemplate::render('{{a|php}}', array('a' => '{{b|php}}', 'b' => 'X')) === "'{{b|php}}'");

// ---------------------------------------------------------------- paths
echo "== paths\n";
check('subdir: empty and slashes mean the domain root', KloxoAppsPaths::cleanSubdir(' / ') === '' && KloxoAppsPaths::cleanSubdir('') === '');
check('subdir: blog, /blog/ and shop/en normalise', KloxoAppsPaths::cleanSubdir('/blog/') === 'blog' && KloxoAppsPaths::cleanSubdir('shop/en') === 'shop/en');
foreach (array('..', 'a/../b', '.hidden', 'a b', 'cgi-bin', 'CGI-BIN', 'a/b/c/d/e', 'x;rm', "a\0b", '-rf', 'é') as $s) {
	check('subdir refused: ' . json_encode($s), expect_exc(fn() => KloxoAppsPaths::cleanSubdir($s), 'bad_subdir') !== null);
}
check('memberPath strips the top folder', KloxoAppsArchive::memberPath('wordpress/wp-admin/x.php', 1) === 'wp-admin/x.php'
	&& KloxoAppsArchive::memberPath('./wordpress/a', 1) === 'a' && KloxoAppsArchive::memberPath('wordpress/', 1) === null);
foreach (array('../x', 'a/../../x', '/etc/passwd', 'a\\b', 'C:/x', "a\0b", '') as $n) {
	check('memberPath refuses ' . json_encode($n), expect_exc(fn() => KloxoAppsArchive::memberPath($n, 1), 'unsafe_archive') !== null);
}

// ---------------------------------------------------------------- form fields
echo "== form\n";
$goodFields = array('site_title' => 'My Site', 'admin_user' => 'alice_1', 'admin_pass' => 'a-long-enough-pass', 'admin_email' => 'alice@example.com');
check('valid fields pass', KloxoApps::validateFields($wp, $goodFields)['admin_user'] === 'alice_1');
$e = null;
try {
	KloxoApps::validateFields($wp, array('site_title' => '', 'admin_user' => 'a b', 'admin_pass' => 'short', 'admin_email' => 'nope'));
} catch (KloxoAppsException $x) {
	$e = $x;
}
check('every bad field is reported at once', $e !== null && array_keys($e->fieldErrors) === array('site_title', 'admin_user', 'admin_pass', 'admin_email'), json_encode($e?->fieldErrors));
check('control characters refused', expect_exc(fn() => KloxoApps::validateFields($wp, array('site_title' => "a\nb") + $goodFields), 'invalid_fields') !== null);
check('array input does not slip through', expect_exc(fn() => KloxoApps::validateFields($wp, array('site_title' => array('x')) + $goodFields), 'invalid_fields') !== null);
foreach ($ids as $id) {
	$m = KloxoApps::manifest($id);
	$sug = KloxoApps::suggest($m, array('domain' => 'my-shop.example.com', 'owner' => 'Alice', 'email' => 'alice@example.com'));
	$okSug = true;
	try {
		KloxoApps::validateFields($m, $sug);
	} catch (KloxoAppsException $x) {
		$okSug = false;
	}
	check("$id: the prefilled form passes validation as is (one click)", $okSug, json_encode($sug));
	check("$id: prefilled password is generated and strong", strlen($sug['admin_pass']) >= 16 && $sug['admin_pass'] !== KloxoApps::suggest($m, array())['admin_pass']);
}

// ---------------------------------------------------------------- requirements
echo "== requirements\n";
$have = array('version' => '8.3.6', 'extensions' => array('mysqli', 'core'));
check('ok PHP with missing recommended extensions only warns', count(KloxoApps::checkRequirements($wp, $have)) === count($wp['requires']['recommended']));
check('PHP too old is refused with advice', ($x = expect_exc(fn() => KloxoApps::checkRequirements($wp, array('version' => '7.3.1') + $have), 'php_too_old')) !== null && str_contains($x->getMessage(), '7.4'));
$capped = $wp;
$capped['requires']['php_below'] = '8.3';
check('PHP at or above php_below is refused', expect_exc(fn() => KloxoApps::checkRequirements($capped, $have), 'php_too_new') !== null);
$needs = $wp;
$needs['requires']['extensions'] = array('mysqli', 'dom', 'gd');
$x = expect_exc(fn() => KloxoApps::checkRequirements($needs, array('version' => '8.3.6', 'extensions' => array('core'))), 'php_missing_extensions');
check('missing extensions name the apt packages', $x !== null && str_contains($x->getMessage(), 'php8.3-mysql') && str_contains($x->getMessage(), 'php8.3-xml') && str_contains($x->getMessage(), 'php8.3-gd'), $x?->getMessage() ?? '');

$probeN = 0;
$installedPk = array();
$readyDeps = array(
	'phpInfo' => static function (string $b) use (&$probeN): array {
		$probeN++;
		$ext = $probeN === 1 ? array('mysqli', 'core') : array('mysqli', 'zip', 'core');

		return array('version' => '8.3.6', 'extensions' => $ext);
	},
	'installPackages' => static function (array $pk) use (&$installedPk): array {
		$installedPk = $pk;

		return array('ok' => true, 'error' => '');
	},
	'reloadFpm' => static function (string $series): void {},
);
$warnReady = KloxoApps::ensureComponents($wp, '/usr/bin/php8.3', $readyDeps, true);
check('a missing unpack extension is installed and the install may continue', $installedPk === array('php8.3-zip') && is_array($warnReady), json_encode($installedPk));

$failDeps = $readyDeps;
$failDeps['phpInfo'] = static fn(string $b): array => array('version' => '8.3.6', 'extensions' => array('mysqli', 'core'));
$failDeps['installPackages'] = static fn(array $pk): array => array('ok' => false, 'error' => 'E: Unable to locate package php8.3-zip');
$x = expect_exc(fn() => KloxoApps::ensureComponents($wp, '/usr/bin/php8.3', $failDeps, true), 'missing_components');
check('a package that cannot be installed stops the app and names the reason', $x !== null && in_array('PHP 8.3 is missing: zip. The panel tried to install php8.3-zip and they are still missing. E: Unable to locate package php8.3-zip', $x->reasons, true), $x ? json_encode($x->reasons) : '');

$dbDeps = array(
	'phpInfo' => static fn(string $b): array => array('version' => '8.3.6', 'extensions' => array('mysqli', 'zip')),
	'dbReady' => static fn(): bool => false,
	'dbStart' => static function (): void {},
);
$x = expect_exc(fn() => KloxoApps::ensureComponents($wp, '/usr/bin/php8.3', $dbDeps, true), 'missing_components');
check('MariaDB that stays down stops a database app', $x !== null && str_contains(implode(' ', $x->reasons), 'MariaDB is not answering'), $x ? json_encode($x->reasons) : '');

// ---------------------------------------------------------------- archives
echo "== archives\n";
$A = $tmp . '/arch';
@mkdir($A);
make_zip($A . '/ok.zip', array(array('app/', ''), array('app/index.php', '<?php echo 1;'), array('app/sub/', ''), array('app/sub/a.txt', 'hello')));
@mkdir($A . '/o1');
$r = KloxoAppsArchive::extract($A . '/ok.zip', 'zip', $A . '/o1', 1, 1000000);
check('zip: files extracted with the top folder stripped', $r['files'] === 2 && tree_files($A . '/o1') === array('index.php', 'sub', 'sub/a.txt'));
check('zip: file modes are 0644 (no exec bit from the archive)', (fileperms($A . '/o1/index.php') & 0777) === 0644);

make_tgz($A . '/ok.tgz', array(array('app/', '', '5'), array('app/index.php', '<?php echo 2;'), array('app/sub/', '', '5'), array('app/sub/a.txt', str_repeat('x', 1500))));
@mkdir($A . '/o2');
$r = KloxoAppsArchive::extract($A . '/ok.tgz', 'tgz', $A . '/o2', 1, 1000000);
check('tgz: files extracted, 1500-byte file crosses a 512 block', $r['files'] === 2 && filesize($A . '/o2/sub/a.txt') === 1500 && file_get_contents($A . '/o2/index.php') === '<?php echo 2;');

$unsafe = array(
	'tgz ../ member' => array('tgz', static function (string $p): void { make_tgz($p, array(array('app/../../escape.txt', 'x'))); }),
	'tgz absolute member' => array('tgz', static function (string $p): void { make_tgz($p, array(array('/tmp/escape-abs.txt', 'x'))); }),
	'tgz symlink' => array('tgz', static function (string $p): void { make_tgz($p, array(array('app/link', '', '2', '/etc/passwd'))); }),
	'tgz hard link' => array('tgz', static function (string $p): void { make_tgz($p, array(array('app/a', 'x'), array('app/b', '', '1', 'app/a'))); }),
	'tgz device node' => array('tgz', static function (string $p): void { make_tgz($p, array(array('app/dev', '', '3'))); }),
	'zip ../ member' => array('zip', static function (string $p): void { make_zip($p, array(array('app/../../escape.txt', 'x'))); }),
	'zip symlink' => array('zip', static function (string $p): void { make_zip($p, array(array('app/', ''), array('app/link', '/etc/passwd', 0120777))); }),
);
foreach ($unsafe as $why => $def) {
	$f = $A . '/u-' . md5($why) . '.' . $def[0];
	$def[1]($f);
	$dest = $A . '/d-' . md5($why);
	@mkdir($dest);
	$e1 = null;
	try {
		KloxoAppsArchive::extract($f, $def[0], $dest, 1, 1000000);
	} catch (KloxoAppsException $x) {
		$e1 = $x;
	}
	check("archive refused: $why", $e1 !== null && in_array($e1->errorCode, array('unsafe_archive', 'bad_archive'), true) && !file_exists($A . '/escape.txt') && !file_exists('/tmp/escape-abs.txt') && !is_link($dest . '/link'), $e1 ? $e1->errorCode . ' ' . $e1->getMessage() : 'no exception');
}
$e1 = expect_exc(function () use ($A): void {
	@mkdir($A . '/big');
	KloxoAppsArchive::extract($A . '/ok.tgz', 'tgz', $A . '/big', 1, 1000);
}, 'archive_too_big');
check('archive over the unpacked-size cap is refused', $e1 !== null);
$bad = file_get_contents($A . '/ok.tgz');
file_put_contents($A . '/trunc.tgz', substr($bad, 0, (int) (strlen($bad) / 2)));
@mkdir($A . '/tr');
$e1 = null;
try {
	KloxoAppsArchive::extract($A . '/trunc.tgz', 'tgz', $A . '/tr', 1, 1000000);
} catch (KloxoAppsException $x) {
	$e1 = $x;
}
check('truncated archive fails cleanly', $e1 !== null && $e1->errorCode === 'bad_archive', $e1 ? $e1->errorCode : 'no exception');
// a real tar tool, long paths (GNU 'L' or pax 'x' header)
if (is_executable('/usr/bin/tar')) {
	$long = 'app/' . str_repeat('d', 60) . '/' . str_repeat('e', 60) . '/file.txt';
	@mkdir($A . '/src/' . dirname($long), 0755, true);
	file_put_contents($A . '/src/' . $long, 'deep');
	file_put_contents($A . '/src/app/small.txt', 'small');
	shell_exec('cd ' . escapeshellarg($A . '/src') . ' && COPYFILE_DISABLE=1 /usr/bin/tar -czf ' . escapeshellarg($A . '/real.tgz') . ' app 2>&1');
	@mkdir($A . '/rl');
	$r = KloxoAppsArchive::extract($A . '/real.tgz', 'tgz', $A . '/rl', 1, 1000000);
	check('tar-tool archive with a >100 character path extracts', $r['files'] === 2 && @file_get_contents($A . '/rl/' . substr($long, 4)) === 'deep');
}

// ---------------------------------------------------------------- process helper
echo "== process\n";
$r = KloxoAppsProc::run(array(PHP_BINARY, '-r', 'echo getenv("X"), "|", stream_get_contents(STDIN);'), array('X' => 'env-ok', 'PATH' => '/usr/bin:/bin'), null, 10, 'stdin-ok');
check('env and stdin reach the child', $r['code'] === 0 && $r['out'] === 'env-ok|stdin-ok', json_encode($r));
$t0 = microtime(true);
$r = KloxoAppsProc::run(array(PHP_BINARY, '-r', 'sleep(30);'), array('PATH' => '/usr/bin:/bin'), null, 1);
check('a hung child is killed at the deadline', $r['timeout'] === true && $r['code'] === 124 && microtime(true) - $t0 < 6);
$big = KloxoAppsProc::run(array(PHP_BINARY, '-r', 'fwrite(STDERR, str_repeat("e", 300000)); echo str_repeat("o", 300000);'), array('PATH' => '/usr/bin:/bin'), null, 20);
check('large output does not deadlock and is capped', $big['code'] === 0 && strlen($big['out']) < 140000 && strlen($big['err']) < 140000);

// ---------------------------------------------------------------- worker
echo "== worker\n";
$W = $tmp . '/worker';
@mkdir($W);
make_zip($W . '/app.zip', array(
	array('app/', ''),
	array('app/index.php', '<?php echo "app";'),
	array('app/readme.html', 'x'),
	array('app/lib/', ''),
	array('app/lib/a.php', '<?php'),
));
$sha = hash_file('sha256', $W . '/app.zip');
$setupOk = '<?php file_put_contents(getenv("KLOXO_TARGET_DIR") . "/setup.txt", getenv("KLOXO_ADMIN_USER") . "|" . (getenv("KLOXO_ADMIN_PASS") !== false ? "pw" : "nopw"));';
$mkJob = static function (string $name, array $over = array()) use ($W, $sha): array {
	$home = $W . '/' . $name . '/home';
	$docroot = $home . '/site';
	@mkdir($docroot, 0755, true);

	return $over + array(
		'job_id' => bin2hex(random_bytes(6)), 'home' => $home, 'docroot' => $docroot, 'subdir' => '',
		'php_bin' => PHP_BINARY, 'archive' => $W . '/app.zip', 'sha256' => $sha, 'format' => 'zip', 'strip' => 1,
		'max_bytes' => 10000000, 'private' => false,
		'configs' => array(array('target' => 'config.php', 'content' => "<?php return 1;\n", 'mode' => 0640)),
		'setup' => array(), 'remove' => array(), 'secrets' => array(),
	);
};

$j = $mkJob('ok', array(
	'setup' => array(array('script' => $setupOk, 'env' => array('KLOXO_TARGET_DIR' => '', 'KLOXO_ADMIN_USER' => 'alice', 'KLOXO_ADMIN_PASS' => 'secret-pass-1'), 'timeout' => 30)),
	'remove' => array('readme.html'),
));
$j['setup'][0]['env']['KLOXO_TARGET_DIR'] = $j['docroot'] . '/blog';
$j['subdir'] = 'blog';
file_put_contents($j['docroot'] . '/index.html', 'default page');
mkdir($j['docroot'] . '/.well-known');
file_put_contents($j['docroot'] . '/.well-known/acme', 'challenge');
$res = KloxoAppsWorker::run($j);
$site = realpath($j['docroot']) . '/blog';
check('worker: install succeeds', ($res['ok'] ?? false) === true, json_encode($res));
check('worker: files placed, readme removed, config written 0640', is_file($site . '/index.php') && is_file($site . '/lib/a.php') && !file_exists($site . '/readme.html')
	&& is_file($site . '/config.php') && (fileperms($site . '/config.php') & 0777) === 0640);
check('worker: setup script saw its environment', @file_get_contents($site . '/setup.txt') === 'alice|pw');
check('worker: ACME folder untouched, default page replaced only inside the folder it was in', is_file($j['docroot'] . '/.well-known/acme') && is_file($j['docroot'] . '/index.html'));
check('worker: staging area is gone', !is_dir($j['home'] . '/.kloxo-apps/' . $j['job_id']));
check('worker: no temp files left beside config', !file_exists($site . '/config.php.kloxo-tmp'));
check('worker: install reports the names it created', is_array($res['created'] ?? null) && in_array('index.php', $res['created'], true)
	&& !in_array('.well-known', $res['created'], true), json_encode($res['created'] ?? null));
$undo = KloxoAppsWorker::run(array(
	'action' => 'undo', 'home' => $j['home'], 'docroot' => $j['docroot'], 'subdir' => 'blog',
	'created' => $res['created'], 'private_dir' => (string) ($res['private_dir'] ?? ''),
));
check('worker: undo removes only the created names and keeps .well-known', ($undo['ok'] ?? false) === true
	&& !is_file($site . '/index.php') && is_file($j['docroot'] . '/.well-known/acme'), json_encode($undo));
check('worker: undo refuses a reserved name', (KloxoAppsWorker::run(array(
	'action' => 'undo', 'home' => $j['home'], 'docroot' => $j['docroot'], 'subdir' => '',
	'created' => array('.well-known'), 'private_dir' => '',
))['code'] ?? '') === 'bad_job' && is_file($j['docroot'] . '/.well-known/acme'));

// root install replaces the default page; failure restores it
$j = $mkJob('fail', array(
	'setup' => array(array('script' => '<?php fwrite(STDERR, "db said: bad password hunter22xyz\n"); exit(3);', 'env' => array(), 'timeout' => 30)),
	'secrets' => array('hunter22xyz'),
));
file_put_contents($j['docroot'] . '/index.html', 'default page');
$before = tree_files($j['docroot']);
$res = KloxoAppsWorker::run($j);
check('worker: failing setup reports setup_failed', ($res['ok'] ?? true) === false && $res['code'] === 'setup_failed', json_encode($res));
check('worker: the secret is scrubbed from the message', !str_contains((string) $res['error'], 'hunter22xyz') && str_contains((string) $res['error'], '***'), (string) $res['error']);
check('worker: rollback restores the folder exactly (default page back, nothing left)', tree_files($j['docroot']) === $before && file_get_contents($j['docroot'] . '/index.html') === 'default page');
check('worker: rollback removes staging and the .kloxo-apps folder it created', !file_exists($j['home'] . '/.kloxo-apps'));

$j = $mkJob('keep', array('setup' => array(array('script' => '<?php file_put_contents("top-level.txt", "made by setup"); exit(1);', 'env' => array(), 'timeout' => 30))));
mkdir($j['docroot'] . '/.well-known');
file_put_contents($j['docroot'] . '/.well-known/acme', 'challenge');
file_put_contents($j['docroot'] . '/index.html', 'default page');
$before = tree_files($j['docroot']);
$res = KloxoAppsWorker::run($j);
check('worker: rollback also removes files the setup script made, and keeps what was there before', ($res['ok'] ?? true) === false && tree_files($j['docroot']) === $before
	&& file_get_contents($j['docroot'] . '/.well-known/acme') === 'challenge' && file_get_contents($j['docroot'] . '/index.html') === 'default page', json_encode(tree_files($j['docroot'])));

$j = $mkJob('subfail', array('subdir' => 'a/b', 'setup' => array(array('script' => '<?php exit(1);', 'env' => array(), 'timeout' => 30))));
$res = KloxoAppsWorker::run($j);
check('worker: rollback removes the folders it created for a sub-folder install', ($res['ok'] ?? true) === false && !file_exists($j['docroot'] . '/a'));

$j = $mkJob('notempty');
file_put_contents($j['docroot'] . '/wp-config.php', 'precious');
$res = KloxoAppsWorker::run($j);
check('worker: a folder with files is refused and left alone', ($res['code'] ?? '') === 'target_not_empty' && file_get_contents($j['docroot'] . '/wp-config.php') === 'precious'
	&& tree_files($j['docroot']) === array('wp-config.php') && isset($res['field_errors']['subdir']), json_encode($res));

$j = $mkJob('sum', array('sha256' => str_repeat('0', 64)));
$res = KloxoAppsWorker::run($j);
check('worker: wrong checksum refused, nothing written', ($res['code'] ?? '') === 'checksum' && tree_files($j['docroot']) === array() && !file_exists($j['home'] . '/.kloxo-apps'), json_encode($res));

$j = $mkJob('link');
mkdir($W . '/link/outside');
symlink($W . '/link/outside', $j['docroot'] . '/blog');
$j['subdir'] = 'blog';
$res = KloxoAppsWorker::run($j);
check('worker: a symlink where the folder should be is refused, nothing written through it', ($res['ok'] ?? true) === false && tree_files($W . '/link/outside') === array(), json_encode($res));

$j = $mkJob('evil');
make_tgz($W . '/evil.tgz', array(array('app/ok.txt', 'fine'), array('app/../../../pwned.txt', 'x')));
$j['archive'] = $W . '/evil.tgz';
$j['format'] = 'tgz';
$j['sha256'] = hash_file('sha256', $W . '/evil.tgz');
$res = KloxoAppsWorker::run($j);
check('worker: hostile archive refused, partial extraction cleaned up', ($res['code'] ?? '') === 'unsafe_archive' && tree_files($j['docroot']) === array() && !file_exists($W . '/pwned.txt') && !file_exists($j['home'] . '/.kloxo-apps'), json_encode($res));

$j = $mkJob('private', array('private' => true, 'setup' => array(array('script' => '<?php exit(1);', 'env' => array(), 'timeout' => 30))));
$res = KloxoAppsWorker::run($j);
check('worker: private data folder is removed on failure', ($res['ok'] ?? true) === false && !file_exists($j['home'] . '/.kloxo-apps'));
$j = $mkJob('private-ok', array('private' => true));
$res = KloxoAppsWorker::run($j);
check('worker: private data folder is 0700 under the home, outside the docroot', ($res['ok'] ?? false) === true && is_dir($res['private_dir']) && (fileperms($res['private_dir']) & 0777) === 0700
	&& str_starts_with($res['private_dir'], realpath($j['home']) . '/.kloxo-apps/data/') && !str_starts_with($res['private_dir'], realpath($j['docroot'])));

foreach (array('job_id' => 'x', 'php_bin' => '/bin/sh', 'archive' => 'relative.zip', 'strip' => 9) as $k => $v) {
	$jb = $mkJob('bad-' . $k);
	$jb[$k] = $v;
	$res = KloxoAppsWorker::run($jb);
	check("worker: invalid job value refused ($k)", ($res['ok'] ?? true) === false && in_array($res['code'], array('bad_job'), true), json_encode($res));
}
$jb = $mkJob('bad-config');
$jb['configs'][0]['target'] = '../x';
check('worker: config target outside the app refused', (KloxoAppsWorker::run($jb)['code'] ?? '') === 'bad_job');
$jb = $mkJob('bad-env');
$jb['setup'] = array(array('script' => '<?php', 'env' => array('PATH' => '/x'), 'timeout' => 30));
check('worker: setup may only set KLOXO_* variables', (KloxoAppsWorker::run($jb)['code'] ?? '') === 'bad_job');

// ---------------------------------------------------------------- registry
echo "== registry\n";
KloxoAppsRegistry::$path = $tmp . '/reg/apps.json';
check('registry starts empty', KloxoAppsRegistry::all() === array());
KloxoAppsRegistry::add(array('id' => 'a1', 'owner' => 'alice', 'domain' => 'a.example.com', 'subdir' => ''));
KloxoAppsRegistry::add(array('id' => 'a2', 'owner' => 'alice', 'domain' => 'a.example.com', 'subdir' => 'blog'));
KloxoAppsRegistry::add(array('id' => 'b1', 'owner' => 'bob', 'domain' => 'b.example.com', 'subdir' => ''));
check('registry lists per owner', count(KloxoAppsRegistry::forOwner('alice')) === 2 && count(KloxoAppsRegistry::forOwner('bob')) === 1 && KloxoAppsRegistry::forOwner('eve') === array());
check('registry finds a target', KloxoAppsRegistry::findTarget('a.example.com', 'blog')['id'] === 'a2' && KloxoAppsRegistry::findTarget('a.example.com', 'x') === null);
check('registry refuses a second app at the same place', expect_exc(fn() => KloxoAppsRegistry::add(array('id' => 'a3', 'domain' => 'a.example.com', 'subdir' => '')), 'already_installed') !== null);
KloxoAppsRegistry::remove('a1');
check('registry remove', count(KloxoAppsRegistry::all()) === 2 && KloxoAppsRegistry::findTarget('a.example.com', '') === null);
check('registry file is valid JSON, not writable by others', is_array(json_decode((string) file_get_contents($tmp . '/reg/apps.json'), true)) && (fileperms($tmp . '/reg/apps.json') & 0022) === 0);

// ---------------------------------------------------------------- download rules
echo "== download\n";
foreach (array('http://example.com/a.zip', 'ftp://example.com/a.zip', 'https://user:pw@example.com/a.zip', 'file:///etc/passwd', '//example.com/a.zip') as $u) {
	check('download refuses ' . $u, expect_exc(fn() => KloxoAppsFetch::download($u, $tmp . '/dl.bin', 1000), 'download_failed') !== null);
}
KloxoAppsFetch::$cacheDir = $tmp . '/cache';
@mkdir($tmp . '/cache');
file_put_contents($tmp . '/cache/' . $sha . '.zip', file_get_contents($W . '/app.zip'));
$dl = array('url' => 'https://downloads.invalid/x.zip', 'sha256' => $sha, 'format' => 'zip', 'max_bytes' => 100000);
check('a verified cached archive is reused without any download', KloxoAppsFetch::ensureArchive($dl) === $tmp . '/cache/' . $sha . '.zip');
file_put_contents($tmp . '/cache/' . $sha . '.zip', 'tampered');
check('a tampered cache entry is discarded (and the re-download is attempted, not trusted)', expect_exc(fn() => KloxoAppsFetch::ensureArchive($dl), 'download_failed') !== null && !is_file($tmp . '/cache/' . $sha . '.zip'));

// ---------------------------------------------------------------- full pipeline (real child process)
echo "== install pipeline\n";
$appsEuid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 1;
if ($appsEuid === 0) {
	printf("  skip install pipeline (needs a non-root user to spawn the site worker)\n");
} else {

$C = $tmp . '/catalog/testapp';
@mkdir($C, 0755, true);
KloxoApps::$catalogDir = $tmp . '/catalog';
file_put_contents($C . '/config.tpl', "<?php return array('db' => {{db_name|php}}, 'user' => {{db_user|php}}, 'pass' => {{db_pass|php}}, 'host' => {{db_host|php}}, 'secret' => {{secret|php}}, 'title' => {{site_title|php}});\n");
file_put_contents($C . '/setup.php', <<<'PHP'
<?php
$d = getenv('KLOXO_TARGET_DIR');
file_put_contents($d . '/setup.txt', getenv('KLOXO_ADMIN_USER') . '|' . getenv('KLOXO_DB_NAME') . '|' . (getenv('KLOXO_ADMIN_PASS') === false ? 'nopw' : 'pw') . '|' . getenv('KLOXO_SITE_URL'));
if (getenv('KLOXO_SITE_TITLE') === 'FAIL') {
    fwrite(STDERR, 'boom ' . getenv('KLOXO_ADMIN_PASS') . ' ' . getenv('KLOXO_DB_PASS'));
    exit(3);
}
PHP);
$manifest = array(
	'id' => 'testapp', 'name' => 'Test App', 'category' => 'tools', 'version' => '1.0', 'description' => 'A test app.',
	'homepage' => 'https://example.com/', 'license' => 'MIT', 'admin_path' => 'admin/',
	'download' => array('url' => 'https://downloads.invalid/testapp.zip', 'sha256' => $sha, 'format' => 'zip', 'strip' => 1, 'max_bytes' => 1000000, 'unpacked_max_bytes' => 5000000),
	'requires' => array('php_min' => '7.4', 'extensions' => array(), 'recommended' => array('nonexistentext'), 'db' => true),
	'fields' => array(
		array('name' => 'site_title', 'label' => 'Title', 'type' => 'text'),
		array('name' => 'admin_user', 'label' => 'User', 'type' => 'text', 'min' => 3, 'max' => 30),
		array('name' => 'admin_pass', 'label' => 'Password', 'type' => 'password'),
		array('name' => 'admin_email', 'label' => 'Email', 'type' => 'email'),
	),
	'generate' => array('secret' => 32),
	'config' => array(array('template' => 'config.tpl', 'target' => 'config.php', 'mode' => '0640')),
	'setup' => array(array('script' => 'setup.php', 'timeout' => 60, 'env' => array('target_dir', 'site_url', 'site_title', 'admin_user', 'admin_pass', 'db_name'))),
	'remove' => array('readme.html'),
	'db_creds' => array('file' => 'config.php', 'format' => 'php-return'),
	'keep' => array('config.php'),
	'upgrade' => array('script' => 'upgrade.php', 'timeout' => 60),
	'clone' => array('script' => 'clone.php', 'timeout' => 60),
);
file_put_contents($C . '/upgrade.php', "<?php file_put_contents(getenv('KLOXO_TARGET_DIR') . '/upgraded.txt', 'yes');\n");
file_put_contents($C . '/clone.php', <<<'PHP'
<?php
$d = getenv('KLOXO_TARGET_DIR');
$cfg = include $d . '/config.php';
$cfg['db'] = getenv('KLOXO_DB_NAME');
$cfg['user'] = getenv('KLOXO_DB_USER');
$cfg['pass'] = getenv('KLOXO_DB_PASS');
file_put_contents($d . '/config.php', '<?php return ' . var_export($cfg, true) . ';');
file_put_contents($d . '/cloned-url.txt', (string) getenv('KLOXO_SITE_URL'));
PHP);
file_put_contents($C . '/manifest.json', json_encode($manifest));
KloxoAppsRegistry::$path = $tmp . '/pipeline-registry.json';

$calls = array();
$deps = array(
	'fetch' => static function (array $dlb) use ($W, &$calls): string { $calls[] = array('fetch', $dlb['url']); return $W . '/app.zip'; },
	'createDb' => static function (string $db, string $user, string $pass) use (&$calls): void { $calls[] = array('createDb', $db, $user, $pass); },
	'dropDb' => static function (string $db, string $user) use (&$calls): void { $calls[] = array('dropDb', $db, $user); },
);
$mkReq = static function (string $name, array $over = array()) use ($tmp): array {
	$home = $tmp . '/p-' . $name . '/home';
	@mkdir($home . '/example.com', 0755, true);

	return $over + array(
		'app' => 'testapp', 'owner' => 'Alice', 'domain' => 'Example.COM', 'docroot' => $home . '/example.com', 'subdir' => $name === 'ok' ? '/shop/' : '/' . $name . '/',
		'unix_user' => 'alice', 'home' => $home, 'scheme' => 'https', 'php_bin' => PHP_BINARY,
		'fields' => array('site_title' => "Al's Shop", 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com'),
	);
};

$req = $mkReq('ok');
$res = KloxoApps::install($req, $deps);
$site = realpath($req['docroot']) . '/shop';
check('pipeline: install succeeds and reports where to go', ($res['ok'] ?? false) === true && $res['url'] === 'https://example.com/shop/' && $res['admin_url'] === 'https://example.com/shop/admin/'
	&& $res['admin_user'] === 'alice', json_encode($res));
check('pipeline: recommended-extension warning is returned, not fatal', count($res['warnings']) === 1 && str_contains($res['warnings'][0], 'nonexistentext'));
$created = array_values(array_filter($calls, static fn($c) => $c[0] === 'createDb'));
check('pipeline: one database created, valid name, name == user, 24-char password', count($created) === 1 && preg_match('/^[a-z0-9_]{1,63}[a-z0-9]$/', $created[0][1]) === 1
	&& $created[0][1] === $created[0][2] && strlen($created[0][3]) === 24 && strlen($created[0][1]) <= 32 && str_starts_with($created[0][1], 'alice_testap_'), json_encode($created));
check('pipeline: archive fetched before the database was created', $calls[0][0] === 'fetch' && $calls[1][0] === 'createDb');
$cfgFile = $site . '/config.php';
$conf = is_file($cfgFile) ? (include $cfgFile) : array();
check('pipeline: config rendered with the db values and a generated secret, apostrophe in the title safe', ($conf['db'] ?? '') === $created[0][1] && ($conf['pass'] ?? '') === $created[0][3]
	&& strlen($conf['secret'] ?? '') === 32 && ($conf['title'] ?? '') === "Al's Shop" && ($conf['host'] ?? '') === 'localhost');
check('pipeline: config is 0640', (fileperms($cfgFile) & 0777) === 0640);
check('pipeline: setup ran in the child with its environment (user, db, url, password present)', @file_get_contents($site . '/setup.txt') === 'alice|' . $created[0][1] . '|pw|https://example.com/shop/');
$ownerSeen = null;
$regKeep = KloxoAppsRegistry::$path;
KloxoAppsRegistry::$path = $tmp . '/pipeline-registry-names.json';
$req2 = $mkReq('panelnames', array('subdir' => '/pn/'));
$res2 = KloxoApps::install($req2, array(
	'dbNames' => static fn(string $owner, string $appId): array => array('alice_tt_abcdef', 'alice_tt_abcde', 'P4ssw0rdP4ssw0rdP4ssw0rd'),
	'createDb' => static function (string $db, string $user, string $pass, string $owner = '') use (&$calls, &$ownerSeen): void { $ownerSeen = array($db, $user, $owner); },
) + $deps);
$conf2 = (include realpath($req2['docroot']) . '/pn/config.php');
check('pipeline: dbNames dep sets a user that differs from the name, createDb gets the owner', ($res2['db_name'] ?? '') === 'alice_tt_abcdef' && ($conf2['db'] ?? '') === 'alice_tt_abcdef'
	&& ($conf2['user'] ?? '') === 'alice_tt_abcde' && $ownerSeen === array('alice_tt_abcdef', 'alice_tt_abcde', 'Alice'), json_encode(array($res2, $ownerSeen)));
KloxoAppsRegistry::$path = $regKeep;
$reg = (string) file_get_contents(KloxoAppsRegistry::$path);
check('pipeline: registry records the install but no password', str_contains($reg, '"app": "testapp"') && !str_contains($reg, 'correct-horse') && !str_contains($reg, $created[0][3]));
$regRow = KloxoAppsRegistry::findTarget('example.com', 'shop');
check('pipeline: registry stores created names, private dir and the previous document root',
	is_array($regRow) && isset($regRow['created']) && is_array($regRow['created']) && $regRow['created'] !== array()
	&& array_key_exists('private_dir', $regRow) && array_key_exists('web_prev', $regRow)
	&& ($regRow['home'] ?? '') !== '',
	json_encode($regRow));
check('pipeline: result carries no password', !str_contains(json_encode($res) ?: '', 'correct-horse') && !str_contains(json_encode($res) ?: '', $created[0][3]));
check('pipeline: no job file left in the temp dir', glob(sys_get_temp_dir() . '/kapp-*') === array() || count(glob(sys_get_temp_dir() . '/kapp-*') ?: array()) === 0);

$calls = array();
$res = null;
$e = expect_exc(fn() => KloxoApps::install($req, $deps), 'already_installed');
check('pipeline: a second install in the same place is refused before anything happens', $e !== null && $calls === array() && isset($e->fieldErrors['subdir']));

$calls = array();
$req = $mkReq('fail', array('fields' => array('site_title' => 'FAIL', 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com')));
$x = null;
try {
	KloxoApps::install($req, $deps);
} catch (KloxoAppsException $x) {
}
$made = array_values(array_filter($calls, static fn($c) => $c[0] === 'createDb'));
$dropped = array_values(array_filter($calls, static fn($c) => $c[0] === 'dropDb'));
check('pipeline: failing setup raises setup_failed', $x !== null && $x->errorCode === 'setup_failed', $x ? $x->errorCode . ' ' . $x->getMessage() : 'no exception');
check('pipeline: the error text never contains the admin or database password', $x !== null && !str_contains($x->getMessage(), 'correct-horse') && !str_contains($x->getMessage(), $made[0][3]) && str_contains($x->getMessage(), '***'), $x ? $x->getMessage() : '');
check('pipeline: the database and its user are dropped after the failure', count($dropped) === 1 && $dropped[0][1] === $made[0][1] && $dropped[0][2] === $made[0][2]);
check('pipeline: nothing is left in the domain folder and nothing is registered', tree_files($req['docroot']) === array() && KloxoAppsRegistry::findTarget('example.com', 'fail') === null && count(KloxoAppsRegistry::all()) === 1);

$calls = array();
$req = $mkReq('oldphp');
$e = expect_exc(fn() => KloxoApps::install($req, array('phpInfo' => static fn(string $b): array => array('version' => '7.2.0', 'extensions' => array())) + $deps), 'php_too_old');
check('pipeline: a PHP that is too old stops before download and database', $e !== null && $calls === array());

$calls = array();
$e = expect_exc(fn() => KloxoApps::install($mkReq('badform', array('fields' => array('site_title' => 'x'))), $deps), 'invalid_fields');
check('pipeline: invalid form stops before download and database, with per-field errors', $e !== null && $calls === array() && isset($e->fieldErrors['admin_pass']));

$calls = array();
$req = $mkReq('netfail');
$e = expect_exc(fn() => KloxoApps::install($req, array('fetch' => static function (array $d): string { throw new KloxoAppsException('The download server answered 404.', 'download_failed'); }) + $deps), 'download_failed');
check('pipeline: a failed download creates no database', $e !== null && $calls === array() && tree_files($req['docroot']) === array());

$calls = array();
$thrown = null;
try {
	KloxoApps::install($mkReq('dbfail2'), array('createDb' => static function (string $db, string $u, string $p) use (&$calls): void { $calls[] = array('createDb', $db); throw new RuntimeException('grant failed'); }) + $deps);
} catch (RuntimeException $t) {
	$thrown = $t;
}
check('pipeline: a half-created database is cleaned up when createDb throws', $thrown !== null && count(array_filter($calls, static fn($c) => $c[0] === 'dropDb')) >= 1, json_encode($calls));

$pub = $tmp . '/webroot';
@mkdir($pub . '/catalog/webapp/public', 0755, true);
make_zip($pub . '/app.zip', array(
	array('app/', ''),
	array('app/public/', ''),
	array('app/public/index.php', '<?php echo 1;'),
	array('app/config.php', '<?php'),
));
$pubSha = hash_file('sha256', $pub . '/app.zip');
file_put_contents($pub . '/catalog/webapp/manifest.json', json_encode(array(
	'id' => 'webapp', 'name' => 'Web App', 'category' => 'tools', 'version' => '1.0', 'description' => 'A web-root app.',
	'homepage' => 'https://example.com/', 'license' => 'MIT', 'admin_path' => 'admin/',
	'download' => array('url' => 'https://downloads.invalid/webapp.zip', 'sha256' => $pubSha, 'format' => 'zip', 'strip' => 1, 'max_bytes' => 1000000, 'unpacked_max_bytes' => 5000000),
	'requires' => array('php_min' => '7.4', 'extensions' => array(), 'recommended' => array(), 'db' => true),
	'web_root' => 'public',
	'fields' => array(
		array('name' => 'site_title', 'label' => 'Title', 'type' => 'text'),
		array('name' => 'admin_user', 'label' => 'User', 'type' => 'text', 'min' => 3, 'max' => 30),
		array('name' => 'admin_pass', 'label' => 'Password', 'type' => 'password'),
		array('name' => 'admin_email', 'label' => 'Email', 'type' => 'email'),
	),
)));
$prevCatUndo = KloxoApps::$catalogDir;
KloxoApps::$catalogDir = $pub . '/catalog';
$homeUndo = $tmp . '/undo-home';
@mkdir($homeUndo . '/example.com/.well-known', 0755, true);
file_put_contents($homeUndo . '/example.com/.well-known/x', 'keep-me');
$calls = array();
$threw = null;
try {
	KloxoApps::install(array(
		'app' => 'webapp', 'owner' => 'Alice', 'domain' => 'example.com', 'docroot' => $homeUndo . '/example.com',
		'subdir' => '', 'unix_user' => 'alice', 'home' => $homeUndo, 'scheme' => 'https', 'php_bin' => PHP_BINARY,
		'fields' => array('site_title' => 'Site', 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com'),
	), array(
		'fetch' => static function () use ($pub): string { return $pub . '/app.zip'; },
		'createDb' => static function (string $db, string $user, string $pass) use (&$calls): void { $calls[] = array('createDb', $db, $user); },
		'dropDb' => static function (string $db, string $user) use (&$calls): void { $calls[] = array('dropDb', $db, $user); },
		'publishWebRoot' => static function (): void { throw new KloxoAppsException('publish failed', 'setup_failed'); },
	) + $deps);
} catch (KloxoAppsException $threw) {
}
$left = tree_files($homeUndo . '/example.com');
check('pipeline: a later publish failure keeps .well-known, removes installed files and drops the database',
	$threw !== null && $threw->errorCode === 'setup_failed'
	&& is_file($homeUndo . '/example.com/.well-known/x')
	&& file_get_contents($homeUndo . '/example.com/.well-known/x') === 'keep-me'
	&& !file_exists($homeUndo . '/example.com/public')
	&& !file_exists($homeUndo . '/example.com/config.php')
	&& count(array_filter($calls, static fn($c) => $c[0] === 'dropDb')) === 1
	&& KloxoAppsRegistry::findTarget('example.com', '') === null,
	json_encode(array($threw?->errorCode, $left, $calls)));
KloxoApps::$catalogDir = $prevCatUndo;

$regBefore = KloxoAppsRegistry::$path;
$lockDir = $tmp . '/nowrite-reg';
@mkdir($lockDir, 0755, true);
KloxoAppsRegistry::$path = $lockDir . '/apps.json';
chmod($lockDir, 0555);
$calls = array();
$req = $mkReq('regfail');
$regThrow = null;
try {
	KloxoApps::install($req, $deps);
} catch (Throwable $regThrow) {
}
chmod($lockDir, 0755);
$dropped = array_values(array_filter($calls, static fn($c) => $c[0] === 'dropDb'));
$left = tree_files($req['docroot']);
$appLeft = array_values(array_filter($left, static fn($p) => $p !== 'regfail'));
check('pipeline: a failed registry write leaves no files and no database',
	$regThrow !== null
	&& $appLeft === array()
	&& !is_file($req['docroot'] . '/regfail/index.php')
	&& !is_file($req['docroot'] . '/regfail/config.php')
	&& count($dropped) === 1
	&& KloxoAppsRegistry::all() === array(),
	json_encode(array($regThrow?->getMessage(), $left, $calls)));
KloxoAppsRegistry::$path = $regBefore;

$unHome = $tmp . '/un-home';
@mkdir($unHome . '/example.com/.well-known', 0755, true);
file_put_contents($unHome . '/example.com/.well-known/x', 'keep-me');
$unReq = array(
	'app' => 'testapp', 'owner' => 'Alice', 'domain' => 'example.com', 'docroot' => $unHome . '/example.com',
	'subdir' => '', 'unix_user' => 'alice', 'home' => $unHome, 'scheme' => 'https', 'php_bin' => PHP_BINARY,
	'fields' => array('site_title' => 'Site', 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com'),
);
$calls = array();
$unRes = KloxoApps::install($unReq, $deps);
$unRow = KloxoAppsRegistry::find((string) ($unRes['id'] ?? ''));
file_put_contents($unHome . '/example.com/other.txt', 'leave-me');
$unPlan = KloxoApps::uninstallPlan((string) $unRes['id']);
check('uninstall plan names the files, the database and the database user before anything is deleted',
	($unPlan['ok'] ?? false) === true
	&& is_array($unRow)
	&& in_array('Delete the database ' . ($unRow['db_name'] ?? '') . ' that was created for this install.', $unPlan['steps'] ?? array(), true)
	&& in_array('Delete the database user ' . ($unRow['db_user'] ?? '') . ' that was created for that database.', $unPlan['steps'] ?? array(), true)
	&& KloxoAppsRegistry::find((string) $unRes['id']) !== null
	&& is_file($unHome . '/example.com/index.php'),
	json_encode($unPlan));
$unDrop = null;
KloxoApps::uninstall((string) $unRes['id'], array(
	'dropDb' => static function (string $db, string $user) use (&$unDrop): void { $unDrop = array($db, $user); },
) + $deps);
check('uninstall removes installed files, keeps .well-known and other content, drops the database and clears the registry',
	($unRes['ok'] ?? false) === true && is_array($unRow)
	&& is_file($unHome . '/example.com/.well-known/x')
	&& is_file($unHome . '/example.com/other.txt')
	&& !is_file($unHome . '/example.com/index.php')
	&& !is_file($unHome . '/example.com/config.php')
	&& $unDrop !== null && $unDrop[0] === ($unRow['db_name'] ?? '')
	&& KloxoAppsRegistry::find((string) $unRes['id']) === null,
	json_encode(array($unDrop, tree_files($unHome . '/example.com'), $unRow)));

$oldId = 'aaaaaaaaaaaa';
@mkdir($unHome . '/oldsite', 0755, true);
file_put_contents($unHome . '/oldsite/index.php', 'legacy');
KloxoAppsRegistry::add(array(
	'id' => $oldId, 'app' => 'testapp', 'domain' => 'old.example', 'subdir' => '',
	'docroot' => $unHome . '/oldsite', 'home' => $unHome, 'unix_user' => 'alice', 'php_bin' => PHP_BINARY,
	'db_name' => 'alice_old', 'db_user' => 'alice_old', 'owner' => 'Alice',
));
$oldThrow = null;
try {
	KloxoApps::uninstall($oldId, $deps);
} catch (KloxoAppsException $oldThrow) {
}
check('uninstall of an old record refuses to delete a folder that holds other content',
	$oldThrow !== null && $oldThrow->errorCode === 'refuse_delete'
	&& is_file($unHome . '/oldsite/index.php')
	&& KloxoAppsRegistry::find($oldId) !== null,
	$oldThrow ? $oldThrow->getMessage() : 'no throw');
KloxoAppsRegistry::remove($oldId);

$bkHome = $tmp . '/bk-home';
@mkdir($bkHome . '/backup.example/shop', 0755, true);
$bkReq = array(
	'app' => 'testapp', 'owner' => 'Alice', 'domain' => 'backup.example', 'docroot' => $bkHome . '/backup.example',
	'subdir' => 'shop', 'unix_user' => 'alice', 'home' => $bkHome, 'scheme' => 'https', 'php_bin' => PHP_BINARY,
	'fields' => array('site_title' => 'Site', 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com'),
);
$calls = array();
$bkRes = KloxoApps::install($bkReq, $deps);
$bkRow = KloxoAppsRegistry::find((string) ($bkRes['id'] ?? ''));
$dumpLog = $tmp . '/dump.log';
$fakeDump = $tmp . '/mysqldump';
$fakeMysql = $tmp . '/mysql';
file_put_contents($fakeDump, "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> " . escapeshellarg($dumpLog) . "\nfor a in \"\$@\"; do case \"\$a\" in --defaults-extra-file=*) cnf=\${a#--defaults-extra-file=};; --result-file=*) out=\${a#--result-file=};; esac; done\ngrep '^user=' \"\$cnf\" >> " . escapeshellarg($dumpLog) . "\necho '-- dump' > \"\$out\"\n");
file_put_contents($fakeMysql, "#!/bin/sh\ncat > /dev/null\nexit 0\n");
chmod($fakeDump, 0755);
chmod($fakeMysql, 0755);
KloxoApps::$dumpBin = $fakeDump;
KloxoApps::$mysqlBin = $fakeMysql;
$bk = KloxoApps::backup((string) $bkRes['id'], $deps);
$bkDir = $bkHome . '/.kloxo-apps/backups/' . $bkRes['id'] . '/' . $bk['stamp'];
$dumpText = (string) @file_get_contents($dumpLog);
check('backup stores the archive and dump outside the web root, mode 0600, with the app database user',
	($bk['ok'] ?? false) === true
	&& is_file($bkDir . '/files.tgz') && is_file($bkDir . '/db.sql')
	&& (fileperms($bkDir . '/files.tgz') & 0777) === 0600
	&& (fileperms($bkDir . '/db.sql') & 0777) === 0600
	&& !str_starts_with($bkDir, realpath($bkHome . '/backup.example') . '/')
	&& str_contains($dumpText, 'user=' . (string) ($bkRow['db_user'] ?? ''))
	&& !str_contains($dumpText, 'user=root'),
	json_encode(array($bk, $dumpText, $bkRow)));
file_put_contents($bkHome . '/backup.example/shop/index.php', 'changed');
$rs = KloxoApps::restoreBackup((string) $bkRes['id'], (string) $bk['stamp'], $deps);
check('restore puts the backed-up files back',
	($rs['ok'] ?? false) === true && is_file($bkHome . '/backup.example/shop/config.php')
	&& (string) file_get_contents($bkHome . '/backup.example/shop/index.php') !== 'changed',
	json_encode($rs));

$evilStamp = '20260101-000000';
$evilDir = $bkHome . '/.kloxo-apps/backups/' . $bkRes['id'] . '/' . $evilStamp;
@mkdir($evilDir, 0700, true);
$evilSrc = $tmp . '/evil-src';
@mkdir($evilSrc, 0700, true);
file_put_contents($tmp . '/outside-restore.txt', 'nope');
$tarBin = is_executable('/usr/bin/tar') ? '/usr/bin/tar' : 'tar';
exec(escapeshellarg($tarBin) . ' -czf ' . escapeshellarg($evilDir . '/files.tgz') . ' -C ' . escapeshellarg($evilSrc) . ' ../outside-restore.txt');
$evilThrow = null;
try {
	KloxoApps::restoreBackup((string) $bkRes['id'], $evilStamp, $deps);
} catch (KloxoAppsException $evilThrow) {
}
check('restore refuses a backup path outside the target',
	$evilThrow !== null && $evilThrow->errorCode === 'restore_refused'
	&& !is_file($bkHome . '/outside-restore.txt')
	&& !is_file($bkHome . '/backup.example/outside-restore.txt')
	&& (string) file_get_contents($tmp . '/outside-restore.txt') === 'nope',
	$evilThrow ? $evilThrow->errorCode . ' ' . $evilThrow->getMessage() : 'no throw');
KloxoApps::$dumpBin = '';
KloxoApps::$mysqlBin = '';

$upZip = $W . '/app-11.zip';
make_zip($upZip, array(
	array('app/', ''),
	array('app/index.php', '<?php echo "app11";'),
	array('app/readme.html', 'x'),
	array('app/lib/', ''),
	array('app/lib/a.php', '<?php'),
	array('app/new.php', 'new'),
));
$upSha = hash_file('sha256', $upZip);
$manifest['version'] = '1.1';
$manifest['download']['sha256'] = $upSha;
$manifest['download']['url'] = 'https://downloads.invalid/testapp-11.zip';
file_put_contents($C . '/manifest.json', json_encode($manifest));
KloxoApps::$dumpBin = $fakeDump;
KloxoApps::$mysqlBin = $fakeMysql;
$upDeps = array(
	'fetch' => static function () use ($upZip): string { return $upZip; },
	'health' => static function (): bool { return true; },
) + $deps;
$cfgBefore = (string) file_get_contents($bkHome . '/backup.example/shop/config.php');
file_put_contents($bkHome . '/backup.example/shop/config.php', $cfgBefore . "\n// kept\n");
$up = KloxoApps::upgrade((string) $bkRes['id'], $upDeps);
check('upgrade backs up, installs the new files, keeps config and runs the upgrade script',
	($up['ok'] ?? false) === true && ($up['version'] ?? '') === '1.1'
	&& str_contains((string) file_get_contents($bkHome . '/backup.example/shop/index.php'), 'app11')
	&& is_file($bkHome . '/backup.example/shop/new.php')
	&& str_contains((string) file_get_contents($bkHome . '/backup.example/shop/config.php'), '// kept')
	&& is_file($bkHome . '/backup.example/shop/upgraded.txt')
	&& (KloxoAppsRegistry::find((string) $bkRes['id'])['version'] ?? '') === '1.1',
	json_encode($up));

$manifest['version'] = '1.2';
file_put_contents($C . '/manifest.json', json_encode($manifest));
$failDeps = array(
	'fetch' => static function () use ($upZip): string { return $upZip; },
	'health' => static function (): bool { return false; },
) + $deps;
$upFail = null;
try {
	KloxoApps::upgrade((string) $bkRes['id'], $failDeps);
} catch (KloxoAppsException $upFail) {
}
check('a failed upgrade health check restores the backup',
	$upFail !== null && $upFail->errorCode === 'upgrade_failed'
	&& str_contains((string) file_get_contents($bkHome . '/backup.example/shop/index.php'), 'app11')
	&& (KloxoAppsRegistry::find((string) $bkRes['id'])['version'] ?? '') === '1.1',
	$upFail ? $upFail->getMessage() : 'no throw');
KloxoApps::$dumpBin = '';
KloxoApps::$mysqlBin = '';

@mkdir($bkHome . '/backup.example/staging', 0755, true);
KloxoApps::$dumpBin = $fakeDump;
KloxoApps::$mysqlBin = $fakeMysql;
$cl = KloxoApps::cloneInstall((string) $bkRes['id'], array(
	'domain' => 'backup.example', 'docroot' => $bkHome . '/backup.example', 'subdir' => 'staging',
	'unix_user' => 'alice', 'home' => $bkHome, 'scheme' => 'https', 'php_bin' => PHP_BINARY, 'owner' => 'Alice',
), $deps);
$clCfg = is_file($bkHome . '/backup.example/staging/config.php') ? (include $bkHome . '/backup.example/staging/config.php') : array();
$srcCfg = is_file($bkHome . '/backup.example/shop/config.php') ? (include $bkHome . '/backup.example/shop/config.php') : array();
check('clone copies the app, rewrites the database and site URL, and leaves the source in place',
	($cl['ok'] ?? false) === true
	&& is_file($bkHome . '/backup.example/staging/index.php')
	&& is_file($bkHome . '/backup.example/shop/index.php')
	&& ($clCfg['db'] ?? '') !== '' && ($clCfg['db'] ?? '') !== ($srcCfg['db'] ?? '')
	&& (string) @file_get_contents($bkHome . '/backup.example/staging/cloned-url.txt') === 'https://backup.example/staging/'
	&& KloxoAppsRegistry::find((string) ($cl['id'] ?? '')) !== null,
	json_encode(array($cl, $clCfg, $srcCfg)));
$clAgain = null;
try {
	KloxoApps::cloneInstall((string) $bkRes['id'], array(
		'domain' => 'backup.example', 'docroot' => $bkHome . '/backup.example', 'subdir' => 'staging',
		'unix_user' => 'alice', 'home' => $bkHome, 'scheme' => 'https', 'php_bin' => PHP_BINARY, 'owner' => 'Alice',
	), $deps);
} catch (KloxoAppsException $clAgain) {
}
check('clone refuses a destination that is already used',
	$clAgain !== null && in_array($clAgain->errorCode, array('already_installed', 'target_not_empty'), true),
	$clAgain ? $clAgain->errorCode : 'no throw');
KloxoApps::$dumpBin = '';
KloxoApps::$mysqlBin = '';

foreach (array(
	'domain with a path' => array('domain' => 'example.com/../x'),
	'root as unix user' => array('unix_user' => 'root'),
	'relative docroot' => array('docroot' => 'home/x'),
	'shell in php path' => array('php_bin' => '/usr/bin/php; id'),
	'bad subdir' => array('subdir' => '../etc'),
	'bad scheme' => array('scheme' => 'javascript'),
) as $why => $over) {
	$calls = array();
	$e = null;
	try {
		KloxoApps::install($mkReq('req-' . md5($why), $over), $deps);
	} catch (KloxoAppsException $x) {
		$e = $x;
	}
	check("pipeline: bad request refused ($why)", $e !== null && $e->errorCode !== '' && $calls === array(), $e ? $e->errorCode : 'no exception');
}
}

echo "== added apps\n";
$prevCat = KloxoApps::$catalogDir;
KloxoApps::$catalogDir = $cat;
$ver = static fn(string $id): array => KloxoApps::manifest($id)['requires'];
check('Joomla 6 asks for PHP 8.3 and a 12 character password', $ver('joomla')['php_min'] === '8.3'
	&& (static function (): bool {
		foreach (KloxoApps::manifest('joomla')['fields'] as $f) {
			if ($f['name'] === 'admin_pass') {
				return $f['min'] >= 12;
			}
		}

		return false;
	})());
check('Nextcloud keeps its data folder outside the web root and caps PHP below 8.6', KloxoApps::manifest('nextcloud')['private_dir'] === true && $ver('nextcloud')['php_below'] === '8.6');
foreach (array('phpbb', 'joomla', 'mediawiki', 'nextcloud', 'drupal', 'matomo') as $id) {
	check("$id: needs a database", $ver($id)['db'] === true);
}
check('MediaWiki admin path may carry a colon (Special:UserLogin)', KloxoApps::manifest('mediawiki')['admin_path'] === 'index.php?title=Special:UserLogin');
$mwTitle = KloxoApps::manifest('mediawiki')['fields'][0];
$mwRe = KloxoAppsManifest::regex($mwTitle['pattern']);
check('MediaWiki name refuses a colon, hash and brackets', preg_match($mwRe, 'My wiki') === 1
	&& preg_match($mwRe, 'a:b') !== 1 && preg_match($mwRe, 'a#b') !== 1 && preg_match($mwRe, 'a[b]') !== 1);
$fetchSrc = (string) file_get_contents($lib . '/kloxo_apps.php');
check('downloads say who we are and stay curl-compatible (download.phpbb.com answers 403 otherwise)', str_contains($fetchSrc, "'user_agent' => 'KloxoCP-ClickInstall/1 (+https://github.com/ARDZIVE/kloxocp; curl-compatible)'"));
$mwSrc = (string) file_get_contents($cat . '/mediawiki/install.php');
check('MediaWiki passwords go through 0600 files, not --installdbpass or --pass', !str_contains($mwSrc, "'--installdbpass'") && !str_contains($mwSrc, "'--pass'") && str_contains($mwSrc, "'--passfile'") && str_contains($mwSrc, "'--dbpassfile'"));
$mtSrc = (string) file_get_contents($cat . '/matomo/install.php');
check('Matomo installer server is loopback only and refuses requests without the token', str_contains($mtSrc, "'127.0.0.1:' . \$port") && str_contains($mtSrc, 'HTTP_X_KLOXO_TOKEN') && str_contains($mtSrc, 'http_response_code(403)'));
check('Matomo does not download GeoIP during the install', !str_contains($mtSrc, 'setup_geoip2\' =>') && str_contains($mtSrc, "'anonymise_ip' => '1'"));
$drSrc = (string) file_get_contents($cat . '/drupal/install.php');
check('Drupal limits itself to its own host names', str_contains($drSrc, 'trusted_host_patterns'));
$ps = KloxoApps::manifest('prestashop');
$md = KloxoApps::manifest('moodle');
check('PrestaShop is pinned to the official 9.2.2 zip and accepts PHP through 8.5', $ps['version'] === '9.2.2'
	&& str_contains($ps['download']['url'], 'prestashop-classic/9.2.2-7.0/prestashop.zip')
	&& $ps['requires']['php_min'] === '8.1' && $ps['requires']['php_below'] === '8.6' && $ps['download']['strip'] === 0);
check('Moodle is pinned to 5.3.2, keeps data outside the web root, and serves only public/', $md['version'] === '5.3.2'
	&& $md['private_dir'] === true && $md['web_root'] === 'public'
	&& $md['requires']['php_min'] === '8.3' && $md['requires']['php_below'] === '8.5');
$psSrc = (string) file_get_contents($cat . '/prestashop/install.php');
check('PrestaShop unpacks the inner zip itself and refuses links and dot-dot paths', str_contains($psSrc, 'prestashop.zip')
	&& str_contains($psSrc, '0120000') && str_contains($psSrc, '\\.\\.'));
check('PrestaShop passwords are built into argv in memory, not passed on the command line', str_contains($psSrc, '$_SERVER["argv"]')
	&& str_contains($psSrc, 'getenv("KP_PASS")') && str_contains($psSrc, "'KP_PASS' => kl_env('ADMIN_PASS')")
	&& preg_match('/proc_open\(\s*array\(PHP_BINARY[^)]*\)/s', $psSrc) === 1);
$mdSrc = (string) file_get_contents($cat . '/moodle/install.php');
check('Moodle install uses the CLI installer, a private dataroot, and in-memory argv', str_contains($mdSrc, 'admin/cli/install.php')
	&& str_contains($mdSrc, 'moodledata') && str_contains($mdSrc, '$_SERVER["argv"]') && str_contains($mdSrc, '--non-interactive')
	&& str_contains($mdSrc, '--dbtype=mariadb'));
check('a folder install of Moodle is refused before any download', expect_exc(static function (): void {
	KloxoApps::install(array(
		'app' => 'moodle', 'owner' => 'alice', 'domain' => 'example.com', 'docroot' => '/home/alice/example.com',
		'subdir' => 'school', 'unix_user' => 'alice', 'home' => '/home/alice', 'scheme' => 'https',
		'php_bin' => PHP_BINARY,
		'fields' => array('site_title' => 'School', 'admin_user' => 'alice', 'admin_pass' => 'Correct-Horse1!', 'admin_email' => 'alice@example.com'),
	), array(
		'phpInfo' => static fn(string $b): array => array('version' => '8.3.0', 'extensions' => array('curl', 'gd', 'iconv', 'intl', 'mbstring', 'mysqli', 'sodium', 'xml', 'zip')),
		'fetch' => static function (): string { throw new RuntimeException('download should not run'); },
	));
}, 'bad_target') !== null);
// a locked folder (Drupal makes sites/default read-only) is still removed on rollback
$ro = $tmp . '/rotree/sites/default';
mkdir($ro, 0755, true);
file_put_contents($ro . '/settings.php', 'x');
chmod($ro . '/settings.php', 0444);
chmod($ro, 0555);
KloxoAppsPaths::rmTree($tmp . '/rotree');
check('rmTree removes a read-only folder tree', !file_exists($tmp . '/rotree'));
KloxoApps::$catalogDir = $prevCat;

echo "== screenshots (info dialog)\n";
$prevCatShots = KloxoApps::$catalogDir;
KloxoApps::$catalogDir = $root . '/kloxo/file/apps';
$cat = KloxoApps::catalog($cerr);
check('every app in the catalog loads', $cerr === array(), json_encode($cerr));
foreach ($cat as $a) {
	$n = count($a['screenshots']);
	check($a['id'] . ' has 3 to 5 preview images', $n >= 3 && $n <= 5, 'found ' . $n);
	$sizes = array();
	$bytes = 0;
	foreach ($a['screenshots'] as $s) {
		$sizes[$s['w'] . 'x' . $s['h']] = true;
		$bytes += (int) @filesize($root . '/kloxo/httpdocs' . $s['src']);
		check($a['id'] . ' ' . $s['src'] . ' is a path under /theme/img/apps with a caption', preg_match('#^/theme/img/apps/' . $a['id'] . '/[1-5]\.jpg$#', $s['src']) === 1 && $s['caption'] !== '');
	}
	check($a['id'] . ' images all have the same size 1200x750', array_keys($sizes) === array('1200x750'), json_encode(array_keys($sizes)));
	check($a['id'] . ' images stay small (under 600 KB together)', $bytes > 0 && $bytes < 600 * 1024, (string) $bytes);
	$manifest = KloxoApps::manifest((string) $a['id']);
	check($a['id'] . ' has one caption per image file', count($manifest['screenshots']) === $n);
}
$src = (string) file_get_contents($root . '/kloxo/httpdocs/theme/img/apps/SOURCES.txt');
foreach ($cat as $a) {
	foreach ($a['screenshots'] as $s) {
		$rel = substr($s['src'], strlen('/theme/img/apps/'));
		$credited = str_contains($src, $rel . '  ');
		if ($a['id'] === 'grav') {
			$credited = $credited && str_contains($src, 'screenshot of the installed Grav package');
		} else {
			$credited = $credited && str_contains($src, 'commons.wikimedia.org/wiki/File:');
		}
		check('SOURCES.txt credits ' . $rel, $credited);
	}
}
$base = json_decode((string) file_get_contents($root . '/kloxo/file/apps/wordpress/manifest.json'), true);
foreach (array(array('a', 'b', 'c', 'd', 'e', 'f'), array('<b>x</b>'), array(''), array(1), 'text') as $badShots) {
	$m = $base;
	$m['screenshots'] = $badShots;
	expect_exc(static fn() => KloxoAppsManifest::validate($m), 'bad_manifest');
}
$m = $base;
unset($m['screenshots']);
check('a manifest without screenshots is valid and lists none', KloxoAppsManifest::validate($m)['screenshots'] === array());
$prevShots = KloxoApps::$screenshotsDir;
KloxoApps::$screenshotsDir = $tmp . '/nope';
check('missing image files are left out (no broken images)', KloxoApps::screenshots(KloxoAppsManifest::validate($base)) === array());
KloxoApps::$screenshotsDir = $prevShots;

require_once $lib . '/kloxo_apps_ui.php';
KloxoAppsRegistry::$path = $tmp . '/ui-registry.json';
$html = KloxoAppsUi::render(array('domain' => 'example.com', 'unix_user' => 'u', 'email' => 'a@b.com', 'token' => 't'));
check('every card has an info button', substr_count($html, 'class="ka-info"') === count($cat), (string) substr_count($html, 'class="ka-info"'));
check('every card shows the application logo', substr_count($html, '<div class="ka-ico"><img class="kloxo-app-logo"') === count($cat) && preg_match('#src="/theme/img/apps/wordpress/logo\\.svg"#', $html) === 1);
check('app rows are lines with Install on the right', str_contains($html, 'class="ka-line ka-app"') && str_contains($html, 'data-install="wordpress"') && str_contains($html, 'Installed applications') && str_contains($html, '>Installed <') && str_contains($html, 'data-open=""'));
check('the Apps page has a search box', str_contains($html, 'class="ka-search"') && str_contains($html, 'Search applications') && str_contains($html, 'function filterApps'));
check('a blocked install keeps the reasons on the form', str_contains($html, 'data-block') && str_contains($html, "act: 'preflight'") && str_contains($html, 'was not installed.'));
foreach ($cat as $app) {
	$logo = $root . '/kloxo/httpdocs/theme/img/apps/' . $app['id'] . '/logo.svg';
	check($app['id'] . ' logo is a local SVG', is_file($logo) && str_contains((string) file_get_contents($logo), '<svg') && !preg_match('/<script|onload\\s*=/i', (string) file_get_contents($logo)));
}
$htmlOpen = KloxoAppsUi::render(array('domain' => 'example.com', 'unix_user' => 'u', 'email' => 'a@b.com', 'token' => 't', 'open' => 'wordpress'));
check('a Domain Home app link opens that install form', str_contains($htmlOpen, 'data-open="wordpress"') && str_contains($html, "data-open"));
check('Moodle form installs on the main address only', preg_match('/data-app="moodle".*?is installed on example\\.com itself/s', $html) === 1
	&& preg_match('/data-app="moodle".*?name="subdir"[^>]*type="text"/s', $html) !== 1);
check('WordPress form still offers a folder', preg_match('/data-app="wordpress".*?type a folder name/s', $html) === 1);
$htmlBad = KloxoAppsUi::render(array('domain' => 'example.com', 'open' => '../etc/passwd'));
check('an unknown app id is not opened', str_contains($htmlBad, 'data-open=""'));
check('every app has a dialog with its strip and dots', substr_count($html, 'class="ka-modal"') === count($cat) && substr_count($html, 'class="ka-strip"') === count($cat));
check('dialog images are lazy and carry size and alt text', str_contains($html, 'loading="lazy"') && preg_match('#<img src="/theme/img/apps/wordpress/1\.jpg" width="1200" height="750" alt="[^"]+"#', $html) === 1);
check('dialog is a labelled modal dialog', str_contains($html, 'role="dialog" aria-modal="true" aria-labelledby="ka-m-wordpress"'));
check('script moves the dialog to a body wrapper and handles Esc, arrows and Tab', str_contains($html, "className = 'kloxo-apps ka-portal'") && str_contains($html, "ev.key === 'Escape'") && str_contains($html, "'ArrowLeft'") && str_contains($html, "ev.key === 'Tab'"));
check('the atlas button rules are outranked by the dialog buttons', substr_count($html, 'button.ka-info') >= 2 && str_contains($html, 'button.ka-m-nav'));
check('no markup is injected through captions', !str_contains($html, '<b>x</b>'));
KloxoApps::$catalogDir = $prevCatShots;

echo "== spawn protocol\n";
if ((function_exists('posix_geteuid') ? (int) posix_geteuid() : 1) === 0) {
	printf("  skip worker child spawn (needs a non-root user)\n");
} else {
	$r = KloxoApps::spawnWorker(array('job_id' => 'bad'), 'nobody', PHP_BINARY);
	check('worker child answers with JSON and reports a bad job', ($r['ok'] ?? true) === false && ($r['code'] ?? '') === 'bad_job', json_encode($r));
	$php74 = '';
	foreach (array('/Applications/MAMP/bin/php/php7.4.33/bin/php', '/usr/bin/php7.4') as $cand) {
		if (is_executable($cand)) {
			$php74 = $cand;
			break;
		}
	}
	if ($php74 === '') {
		printf("  skip PHP 7.4 worker check (php7.4 is not installed)\n");
	} else {
		$home74 = $tmp . '/php74-home';
		mkdir($home74 . '/public_html/blog', 0755, true);
		$r74 = KloxoApps::spawnWorker(array(
			'job_id' => 'bbbbbbbbbbbb',
			'action' => 'install',
			'home' => $home74,
			'docroot' => $home74 . '/public_html',
			'archive' => $home74 . '/missing.zip',
			'php_bin' => $php74,
			'subdir' => 'blog',
		), 'nobody', $php74);
		$err74 = (string) ($r74['error'] ?? '');
		check('a PHP 7.4 site worker does not stop on str_contains', ($r74['ok'] ?? true) === false && !str_contains($err74, 'str_contains') && !str_contains($err74, 'array_is_list') && !str_contains($err74, 'undefined function'), json_encode($r74));
	}
}

echo "== update report\n";
$updDir = $tmp . '/updcat/wordpress';
mkdir($updDir, 0755, true);
$updMan = json_decode((string) file_get_contents($root . '/kloxo/file/apps/wordpress/manifest.json'), true);
file_put_contents($updDir . '/manifest.json', json_encode($updMan));
foreach (glob($root . '/kloxo/file/apps/wordpress/*') ?: array() as $src) {
	if (basename($src) !== 'manifest.json') {
		copy($src, $updDir . '/' . basename($src));
	}
}
$prevCatUpd = KloxoApps::$catalogDir;
KloxoApps::$catalogDir = $tmp . '/updcat';
KloxoAppsUpdates::$reportPath = $tmp . '/apps-updates.json';
KloxoAppsUpdates::$fetch = static function (string $url): string {
	return '{"offers":[{"version":"9.9.9"}]}';
};
$updRows = KloxoAppsUpdates::check();
check('update check reports a newer upstream version', ($updRows[0]['newer'] ?? false) === true && ($updRows[0]['latest'] ?? '') === '9.9.9' && ($updRows[0]['pinned'] ?? '') === '7.2');
check('update check leaves the pinned manifest unchanged', (string) json_decode((string) file_get_contents($updDir . '/manifest.json'), true)['version'] === '7.2'
	&& (string) json_decode((string) file_get_contents($updDir . '/manifest.json'), true)['download']['sha256'] === (string) $updMan['download']['sha256']);
check('update report lists the newer version for review', count(KloxoAppsUpdates::newer()) === 1);
KloxoAppsUpdates::$fetch = static function (string $url): string {
	return 'not a version page';
};
$updBad = KloxoAppsUpdates::check();
check('a broken update source is recorded and does not mark an upgrade', ($updBad[0]['newer'] ?? true) === false && ($updBad[0]['error'] ?? '') !== '');
check('cron installs the weekly app update report', str_contains((string) file_get_contents($root . '/kloxo/file/cron/kloxo-app-updates'), 'check-app-updates.php')
	&& str_contains((string) file_get_contents($root . '/install.sh'), 'kloxo-app-updates'));
KloxoApps::$catalogDir = $prevCatUpd;
KloxoAppsUpdates::$fetch = null;
KloxoAppsUpdates::$reportPath = '';

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
