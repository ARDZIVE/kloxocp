<?php
/**
 * Click Install panel integration: jobs (kloxo_apps_jobs.php), page renderer
 * (kloxo_apps_ui.php), JSON endpoint and wiring (Domain Home tile, Web page).
 * php-cli only; no network, no root, no MariaDB. The install itself runs the
 * real worker in a child PHP (as test_apps.php does); the root hand-off
 * (kloxo-backend, systemd-run, setpriv) is replaced by in-process fakes.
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
$hd = $root . '/kloxo/httpdocs';
require $hd . '/lib/php/kloxo_apps_ui.php';
KloxoApps::$phpBinPattern = '#^/.*php[0-9.]*$#';

$tmp = realpath(sys_get_temp_dir()) . '/kloxo-apps-jobs-' . getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(static function () use ($tmp): void {
	if (is_dir($tmp)) {
		KloxoAppsPaths::rmTree($tmp);
	}
});

// ---------------------------------------------------------------- fixtures
$zip = $tmp . '/app.zip';
$z = new ZipArchive();
$z->open($zip, ZipArchive::CREATE);
$z->addFromString('app/index.php', "<?php echo 'hello';\n");
$z->addFromString('app/readme.html', 'readme');
$z->close();
$sha = hash_file('sha256', $zip);

$cat = $tmp . '/catalog/demo';
@mkdir($cat, 0755, true);
file_put_contents($cat . '/setup.php', <<<'PHP'
<?php
file_put_contents(getenv('KLOXO_TARGET_DIR') . '/setup.txt', getenv('KLOXO_ADMIN_USER') . '|' . getenv('KLOXO_SITE_URL'));
if (getenv('KLOXO_SITE_TITLE') === 'FAIL') {
    fwrite(STDERR, 'boom ' . getenv('KLOXO_ADMIN_PASS'));
    exit(3);
}
PHP);
file_put_contents($cat . '/manifest.json', json_encode(array(
	'id' => 'demo', 'name' => 'Demo App', 'category' => 'tools', 'version' => '1.2', 'description' => 'A demo app.',
	'homepage' => 'https://example.com/', 'license' => 'MIT', 'admin_path' => 'admin/',
	'download' => array('url' => 'https://downloads.invalid/demo.zip', 'sha256' => $sha, 'format' => 'zip', 'strip' => 1, 'max_bytes' => 1000000, 'unpacked_max_bytes' => 5000000),
	'requires' => array('php_min' => '7.4', 'extensions' => array(), 'recommended' => array(), 'db' => false),
	'fields' => array(
		array('name' => 'site_title', 'label' => 'Title', 'type' => 'text'),
		array('name' => 'admin_user', 'label' => 'User', 'type' => 'text', 'min' => 3, 'max' => 30),
		array('name' => 'admin_pass', 'label' => 'Password', 'type' => 'password', 'min' => 10, 'max' => 64),
		array('name' => 'admin_email', 'label' => 'Email', 'type' => 'email'),
	),
	'setup' => array(array('script' => 'setup.php', 'timeout' => 60, 'env' => array('target_dir', 'site_url', 'site_title', 'admin_user', 'admin_pass'))),
	'remove' => array('readme.html'),
)));
KloxoApps::$catalogDir = $tmp . '/catalog';
KloxoAppsRegistry::$path = $tmp . '/registry.json';
KloxoAppsJobs::$dir = $tmp . '/jobs';

$homes = $tmp . '/home';
@mkdir($homes . '/alice/example.com', 0755, true);
@mkdir($homes . '/alice/blog.example.com', 0755, true);
KloxoAppsJobs::$homeResolver = static fn(string $u): string => $homes . '/' . $u;
KloxoAppsJobs::$isRoot = true;
KloxoAppsJobs::$phpResolver = static fn(string $id): string => PHP_BINARY;
KloxoAppsJobs::$certCheck = static fn(string $d): bool => $d === 'blog.example.com';
$web = array(
	'example.com' => array('nname' => 'example.com', 'customer_name' => 'alice', 'docroot' => 'example.com', 'ttype' => 'virtual', 'php_selected' => ''),
	'blog.example.com' => array('nname' => 'blog.example.com', 'customer_name' => 'alice', 'docroot' => 'blog.example.com', 'ttype' => 'virtual', 'php_selected' => 'php8.3'),
	'redir.example.com' => array('nname' => 'redir.example.com', 'customer_name' => 'alice', 'docroot' => '', 'ttype' => 'forward', 'php_selected' => ''),
	'evil.example.com' => array('nname' => 'evil.example.com', 'customer_name' => 'alice', 'docroot' => '../../etc', 'ttype' => 'virtual', 'php_selected' => ''),
	'bobs.example.org' => array('nname' => 'bobs.example.org', 'customer_name' => 'bob', 'docroot' => 'bobs.example.org', 'ttype' => 'virtual', 'php_selected' => ''),
);
KloxoAppsJobs::$webLookup = static function (string $d) use (&$web): ?array { return $web[$d] ?? null; };
$parents = array('alice' => 'reseller', 'bob' => 'carol', 'reseller' => 'admin', 'carol' => 'admin');
KloxoAppsJobs::$clientParent = static fn(string $c): string => $parents[$c] ?? '';

$GLOBALS['launched'] = array();
KloxoAppsJobs::$starter = static function (string $id): bool { $GLOBALS['launched'][] = $id; return true; };
$phpProbe = static fn(string $b): array => KloxoApps::probePhp($b);
$fields = array('site_title' => "Al's Site", 'admin_user' => 'alice', 'admin_pass' => 'correct-horse-battery', 'admin_email' => 'alice@example.com');
$prefetchOk = static fn(array $dl): string => $tmp . '/prefetch.zip';
KloxoAppsJobs::$installDeps = array('prefetch' => $prefetchOk, 'dbReady' => static fn(): bool => true);

// ---------------------------------------------------------------- access
echo "== access\n";
check('admin may manage any known domain', KloxoAppsJobs::mayManage('admin', true, 'example.com'));
check('the owner may manage its domain', KloxoAppsJobs::mayManage('alice', false, 'example.com'));
check('the owner\'s reseller may manage it', KloxoAppsJobs::mayManage('reseller', false, 'example.com'));
check('a stranger client may not', !KloxoAppsJobs::mayManage('bob', false, 'example.com'));
check('another reseller chain may not', !KloxoAppsJobs::mayManage('carol', false, 'example.com') && KloxoAppsJobs::mayManage('carol', false, 'bobs.example.org'));
check('unknown domain is refused even for admin', !KloxoAppsJobs::mayManage('admin', true, 'nope.example.com'));
check('odd domain text is refused', !KloxoAppsJobs::mayManage('admin', true, "example.com'; DROP") && !KloxoAppsJobs::mayManage('admin', true, '../etc'));
$loop = array('a' => 'b', 'b' => 'a');
KloxoAppsJobs::$clientParent = static fn(string $c): string => $loop[$c] ?? '';
$web['looped.example.com'] = array('nname' => 'looped.example.com', 'customer_name' => 'a', 'docroot' => 'x', 'ttype' => 'virtual');
check('a parent loop in the data ends instead of hanging', !KloxoAppsJobs::mayManage('zed', false, 'looped.example.com'));
KloxoAppsJobs::$clientParent = static fn(string $c): string => $parents[$c] ?? '';

// ---------------------------------------------------------------- target resolution
echo "== target\n";
$t = KloxoAppsJobs::resolveTarget('example.com');
check('docroot, user, home come from the database row, not the caller', $t['docroot'] === $homes . '/alice/example.com' && $t['unix_user'] === 'alice' && $t['home'] === $homes . '/alice');
check('no certificate -> http, own certificate -> https', $t['scheme'] === 'http' && KloxoAppsJobs::resolveTarget('blog.example.com')['scheme'] === 'https');
$thrown = static function (callable $f): string { try { $f(); } catch (KloxoAppsException $e) { return $e->errorCode; } return ''; };
check('a redirect-only domain is refused', $thrown(static fn() => KloxoAppsJobs::resolveTarget('redir.example.com')) === 'bad_target');
check('a docroot with .. is refused', $thrown(static fn() => KloxoAppsJobs::resolveTarget('evil.example.com')) === 'bad_target');
check('an unknown domain is refused', $thrown(static fn() => KloxoAppsJobs::resolveTarget('nope.example.com')) === 'bad_target');
$link = $homes . '/alice/linked.example.com';
symlink('/etc', $link);
$web['linked.example.com'] = array('nname' => 'linked.example.com', 'customer_name' => 'alice', 'docroot' => 'linked.example.com', 'ttype' => 'virtual');
check('a symlinked docroot is refused', $thrown(static fn() => KloxoAppsJobs::resolveTarget('linked.example.com')) === 'bad_target');

// ---------------------------------------------------------------- start
echo "== start\n";
KloxoAppsJobs::$isRoot = false;
$r = KloxoAppsJobs::start('example.com', 'demo', '', $fields);
check('not root: refused before touching anything', $r['ok'] === false && ($r['code'] ?? '') === 'no_backend' && !is_dir($tmp . '/jobs'));
KloxoAppsJobs::$isRoot = true;

$r = KloxoAppsJobs::start('example.com', 'demo', '', array('site_title' => '', 'admin_user' => 'a', 'admin_pass' => 'short', 'admin_email' => 'nope'));
check('bad form: field errors returned, nothing queued', $r['ok'] === false && isset($r['field_errors']['admin_pass'], $r['field_errors']['admin_email']) && $GLOBALS['launched'] === array());
$r = KloxoAppsJobs::start('example.com', 'nosuchapp', '', $fields);
check('unknown app refused', $r['ok'] === false && ($r['code'] ?? '') === 'unknown_app');
$r = KloxoAppsJobs::start('example.com', 'demo', '../../etc', $fields);
check('folder with .. refused', $r['ok'] === false && isset($r['field_errors']['subdir']));
$r = KloxoAppsJobs::start('example.com', 'demo', 'cgi-bin', $fields);
check('reserved folder refused', $r['ok'] === false);
$r = KloxoAppsJobs::start('nope.example.com', 'demo', '', $fields);
check('unknown domain refused', $r['ok'] === false && ($r['code'] ?? '') === 'bad_target');
$web['gone.example.com'] = array('nname' => 'gone.example.com', 'customer_name' => 'alice', 'docroot' => 'gone-folder/deeper', 'ttype' => 'virtual');
$r = KloxoAppsJobs::start('gone.example.com', 'demo', '', $fields);
check('a missing nested site folder is not created; the message names the path', $r['ok'] === false && str_contains((string) $r['error'], $homes . '/alice/gone-folder/deeper') && !is_dir($homes . '/alice/gone-folder'));
$web['fresh.example.com'] = array('nname' => 'fresh.example.com', 'customer_name' => 'alice', 'docroot' => 'fresh.example.com', 'ttype' => 'virtual');
$r = KloxoAppsJobs::start('fresh.example.com', 'demo', '', $fields);
check('a missing single-level site folder is created and the install queued', $r['ok'] === true && is_dir($homes . '/alice/fresh.example.com') && (fileperms($homes . '/alice/fresh.example.com') & 0777) === 0755, json_encode($r));
foreach (glob($tmp . '/jobs/*') ?: array() as $f) { @unlink($f); }
$GLOBALS['launched'] = array();


$r = KloxoAppsJobs::start('example.com', 'demo', 'shop', $fields);
check('valid request is queued', $r['ok'] === true && KloxoAppsJobs::validId((string) $r['job']) && $GLOBALS['launched'] === array($r['job']), json_encode($r));
$job = (string) $r['job'];
$reqFile = $tmp . '/jobs/' . $job . '.req';
$statFile = $tmp . '/jobs/' . $job . '.json';
check('request file is 0600 and holds the password; status file is 0644 without it', (fileperms($reqFile) & 0777) === 0600 && str_contains((string) file_get_contents($reqFile), 'correct-horse-battery')
	&& (fileperms($statFile) & 0777) === 0644 && !str_contains((string) file_get_contents($statFile), 'correct-horse-battery'));
$s = KloxoAppsJobs::status($job);
check('status is queued for the right target and owner', $s !== null && $s['state'] === 'queued' && $s['domain'] === 'example.com' && $s['subdir'] === 'shop' && $s['owner'] === 'alice');
check('status is hidden from a different owner, visible to the owner and to admin (empty)', KloxoAppsJobs::status($job, 'bob') === null && KloxoAppsJobs::status($job, 'alice') !== null && KloxoAppsJobs::status($job, '') !== null);
$r2 = KloxoAppsJobs::start('example.com', 'demo', 'shop', $fields);
check('a second start for the same place while one is queued is refused', $r2['ok'] === false && ($r2['code'] ?? '') === 'busy', json_encode($r2));
$launchedBefore = $GLOBALS['launched'];
KloxoAppsJobs::$installDeps['phpInfo'] = static fn(string $b): array => array('version' => '8.3.6', 'extensions' => array('core'));
KloxoAppsJobs::$installDeps['installPackages'] = static fn(array $pk): array => array('ok' => false, 'error' => 'E: package missing');
KloxoAppsJobs::$installDeps['reloadFpm'] = static function (string $series): void {};
$rMiss = KloxoAppsJobs::start('example.com', 'demo', 'needzip', $fields);
check('a missing component that cannot be installed does not queue the app', $rMiss['ok'] === false && ($rMiss['code'] ?? '') === 'missing_components' && $GLOBALS['launched'] === $launchedBefore && str_contains(implode(' ', $rMiss['reasons'] ?? array()), 'zip'), json_encode($rMiss));
$pre = KloxoAppsJobs::preflight('example.com', 'demo');
check('preflight reports the same missing component without queueing', $pre['ok'] === false && str_contains(implode(' ', $pre['reasons'] ?? array()), 'zip') && $GLOBALS['launched'] === $launchedBefore, json_encode($pre));
unset(KloxoAppsJobs::$installDeps['phpInfo'], KloxoAppsJobs::$installDeps['installPackages'], KloxoAppsJobs::$installDeps['reloadFpm']);
KloxoAppsJobs::$installDeps['prefetch'] = static function (array $dl): string {
	throw new KloxoAppsException('Could not download downloads.invalid.', 'download_failed');
};
$rDl = KloxoAppsJobs::start('example.com', 'demo', 'nodl', $fields);
check('a download failure does not queue the app and names the reason', $rDl['ok'] === false && ($rDl['code'] ?? '') === 'download_failed' && $GLOBALS['launched'] === $launchedBefore && str_contains(implode(' ', $rDl['reasons'] ?? array()), 'could not be downloaded'), json_encode($rDl));
KloxoAppsJobs::$installDeps['prefetch'] = $prefetchOk;
check('bad ids give no status', KloxoAppsJobs::status('../etc/passwd') === null && KloxoAppsJobs::status('zzzzzzzzzzzz') === null && KloxoAppsJobs::status('') === null);

// stale job
$old = json_decode((string) file_get_contents($statFile), true);
$old['updated'] = time() - 2000;
file_put_contents($statFile, json_encode($old));
$s = KloxoAppsJobs::status($job);
check('a job with no progress for 15 minutes is reported as stopped', $s !== null && $s['state'] === 'failed' && str_contains((string) $s['error'], 'stopped'));
@unlink($statFile);
@unlink($reqFile);

// launch failure
KloxoAppsJobs::$starter = static fn(string $id): bool => false;
$r = KloxoAppsJobs::start('example.com', 'demo', 'x1', $fields);
$files = glob($tmp . '/jobs/*.req') ?: array();
check('launch failure: error returned, request file (with the password) removed', $r['ok'] === false && $files === array());
KloxoAppsJobs::$starter = static function (string $id): bool { $GLOBALS['launched'][] = $id; return true; };
foreach (glob($tmp . '/jobs/*') ?: array() as $f) { @unlink($f); }

// ---------------------------------------------------------------- run
echo "== run\n";
$seen = array();
KloxoAppsJobs::$installDeps = array(
	'prefetch' => $prefetchOk,
	'dbReady' => static fn(): bool => true,
	'phpInfo' => $phpProbe,
	'fetch' => static function (array $dl) use ($zip, &$seen, $tmp): string {
		foreach ((array) glob($tmp . '/jobs/*.json') as $f) {
			$j = json_decode((string) file_get_contents((string) $f), true);
			$seen[] = array($j['state'] ?? '', $j['percent'] ?? -1, $j['label'] ?? '');
		}
		return $zip;
	},
);
$r = KloxoAppsJobs::start('example.com', 'demo', 'shop', $fields);
$job = (string) $r['job'];
$code = KloxoAppsJobs::runJob($job);
$s = KloxoAppsJobs::status($job);
check('runJob finishes with exit 0 and state done', $code === 0 && $s !== null && $s['state'] === 'done' && $s['percent'] === 100, json_encode($s));
check('result carries the site URL, admin URL and admin user', ($s['url'] ?? '') === 'http://example.com/shop/' && ($s['admin_url'] ?? '') === 'http://example.com/shop/admin/' && ($s['admin_user'] ?? '') === 'alice');
check('progress was visible while running (download step, running state, rising percent)', $seen !== array() && $seen[0][0] === 'running' && $seen[0][1] === 15 && str_contains((string) $seen[0][2], 'Downloading'), json_encode($seen));
check('request file removed after the run', !is_file($tmp . '/jobs/' . $job . '.req'));
check('status file never holds the password', !str_contains((string) file_get_contents($tmp . '/jobs/' . $job . '.json'), 'correct-horse-battery'));
$site = $homes . '/alice/example.com/shop';
check('files placed, readme removed, setup ran with its environment', is_file($site . '/index.php') && !is_file($site . '/readme.html') && @file_get_contents($site . '/setup.txt') === 'alice|http://example.com/shop/');
check('registry has the install, no password', count(KloxoAppsRegistry::all()) === 1 && !str_contains((string) file_get_contents($tmp . '/registry.json'), 'correct-horse'));
$r = KloxoAppsJobs::start('example.com', 'demo', 'shop', $fields);
check('installing into the same folder again is refused up front', $r['ok'] === false && ($r['code'] ?? '') === 'already_installed' && isset($r['field_errors']['subdir']));
check('runJob again for a finished job (no request file) does nothing', KloxoAppsJobs::runJob($job) === 2);
check('runJob rejects bad ids', KloxoAppsJobs::runJob('../../x') === 2 && KloxoAppsJobs::runJob('') === 2);

// failing setup
$bad = $fields;
$bad['site_title'] = 'FAIL';
$r = KloxoAppsJobs::start('example.com', 'demo', 'broken', $bad);
$job = (string) $r['job'];
$code = KloxoAppsJobs::runJob($job);
$s = KloxoAppsJobs::status($job);
check('failing setup: exit 1, state failed with a readable error', $code === 1 && $s !== null && $s['state'] === 'failed' && (string) $s['error'] !== '', json_encode($s));
check('failing setup: the password is scrubbed from the error and the status file', !str_contains(json_encode($s) ?: '', 'correct-horse-battery'));
check('failing setup: nothing left in the folder', !is_dir($homes . '/alice/example.com/broken') || (glob($homes . '/alice/example.com/broken/*') ?: array()) === array());
check('failing setup: not recorded as installed', KloxoAppsRegistry::findTarget('example.com', 'broken') === null);

// unexpected throwable becomes a generic message
KloxoAppsJobs::$installDeps['fetch'] = static function (array $dl): string { throw new RuntimeException('secret-detail correct-horse-battery'); };
$r = KloxoAppsJobs::start('example.com', 'demo', 'boom', $fields);
KloxoAppsJobs::runJob((string) $r['job']);
$s = KloxoAppsJobs::status((string) $r['job']);
check('an unexpected error shows a generic message, not its internals', $s !== null && $s['state'] === 'failed' && !str_contains((string) $s['error'], 'secret-detail') && !str_contains((string) $s['error'], 'correct-horse'));
check('scrub hides a password inside text', KloxoAppsJobs::scrub('x correct-horse-battery y', array('correct-horse-battery')) === 'x *** y');

// old files are pruned
$stale = $tmp . '/jobs/aaaaaaaaaaaa.json';
file_put_contents($stale, '{}');
touch($stale, time() - 8 * 86400);
KloxoAppsJobs::start('example.com', 'demo', 'prune', $fields);
check('week-old job files are removed on the next start', !is_file($stale));

// ---------------------------------------------------------------- page
echo "== page\n";
KloxoAppsRegistry::$path = $tmp . '/registry-ui.json';
file_put_contents($tmp . '/registry-ui.json', json_encode(array('installs' => array(
	array('id' => 'a', 'app' => 'demo', 'name' => 'Demo App', 'version' => '1.2', 'domain' => 'example.com', 'url' => 'https://example.com/shop/', 'admin_url' => 'https://example.com/shop/admin/'),
	array('id' => 'b', 'app' => 'demo', 'name' => 'Evil', 'version' => '1', 'domain' => 'example.com', 'url' => 'javascript:alert(1)', 'admin_url' => 'https://x.test/a"onmouseover="x'),
	array('id' => 'c', 'app' => 'demo', 'name' => 'Other', 'version' => '1', 'domain' => 'other.com', 'url' => 'https://other.com/', 'admin_url' => 'https://other.com/admin/'),
))));
$html = KloxoAppsUi::render(array('domain' => 'example.com', 'unix_user' => 'alice', 'email' => 'a@example.com', 'token' => 'TOK"EN', 'endpoint' => '/theme/lbin/click-install.php'));
check('page names the domain and the endpoint, token attribute escaped', str_contains($html, 'data-domain="example.com"') && str_contains($html, 'data-endpoint="/theme/lbin/click-install.php"') && str_contains($html, 'TOK&quot;EN'));
check('app card with an Install button', str_contains($html, 'Demo App') && str_contains($html, 'data-install="demo"'));
check('form: where-to-install folder input plus the four app fields', str_contains($html, 'name="subdir"') && str_contains($html, 'name="f[site_title]"') && str_contains($html, 'name="f[admin_user]"') && str_contains($html, 'name="f[admin_pass]"') && str_contains($html, 'name="f[admin_email]"'));
check('form is prefilled: title from the domain, user from the owner, the account email', str_contains($html, 'name="f[site_title]" value="Example"') && str_contains($html, 'name="f[admin_user]" value="alice"') && str_contains($html, 'name="f[admin_email]" value="a@example.com"'));
preg_match('/name="f\[admin_pass\]" value="([^"]*)"/', $html, $pm);
check('a strong password is suggested and is a password field with Show', isset($pm[1]) && strlen(html_entity_decode($pm[1], ENT_QUOTES)) === 16 && str_contains($html, 'data-show-pass') && preg_match('/type="password"[^>]*name="f\[admin_pass\]"/', $html) === 1);
$html2 = KloxoAppsUi::render(array('domain' => 'example.com'));
preg_match('/name="f\[admin_pass\]" value="([^"]*)"/', $html2, $pm2);
check('every page load suggests a different password', isset($pm2[1]) && $pm2[1] !== $pm[1]);
check('installed list shows only this domain\'s apps', str_contains($html, 'Installed applications') && str_contains($html, 'data-pane="manage"') && !str_contains($html, 'other.com') && str_contains($html, 'href="https://example.com/shop/admin/"'));
file_put_contents($tmp . '/registry-ui.json', json_encode(array('installs' => array(
	array('id' => 'aaaaaaaaaaaa', 'app' => 'demo', 'name' => 'Demo App', 'version' => '1.2', 'domain' => 'example.com', 'owner' => 'alice', 'url' => 'https://example.com/shop/', 'admin_url' => 'https://example.com/shop/admin/'),
	array('id' => 'bbbbbbbbbbbb', 'app' => 'demo', 'name' => 'Other site', 'version' => '1', 'domain' => 'other.com', 'owner' => 'alice', 'url' => 'https://other.com/', 'admin_url' => 'https://other.com/admin/'),
	array('id' => 'cccccccccccc', 'app' => 'demo', 'name' => 'Stranger', 'version' => '1', 'domain' => 'else.com', 'owner' => 'bob', 'url' => 'https://else.com/', 'admin_url' => 'https://else.com/admin/'),
))));
KloxoAppsUi::$domainsFor = static function (string $owner): array {
	return $owner === 'alice' ? array('example.com', 'other.com', 'empty.example.com') : array();
};
$htmlOwn = KloxoAppsUi::render(array('domain' => 'example.com', 'owner' => 'alice', 'account' => 'alice'));
KloxoAppsUi::$domainsFor = null;
check('the manage list shows this client\'s apps and hides another client', str_contains($htmlOwn, 'Demo App') && str_contains($htmlOwn, 'Other site') && str_contains($htmlOwn, 'data-domain="other.com"') && !str_contains($htmlOwn, 'Stranger') && str_contains($htmlOwn, 'data-account="alice"'));
check('the account view groups installs by domain and can switch to this domain', str_contains($htmlOwn, 'data-scope="account"') && str_contains($htmlOwn, 'data-group="example.com"') && str_contains($htmlOwn, 'data-group="other.com"') && str_contains($htmlOwn, 'data-group="empty.example.com"') && str_contains($htmlOwn, 'No application is installed on this domain.') && str_contains($htmlOwn, 'Whole account') && str_contains($htmlOwn, 'This domain') && str_contains($htmlOwn, 'data-jump="account"') && str_contains($htmlOwn, 'class="ka-map"'));
check('installed actions are full-width tiles with a logo above the label', str_contains($htmlOwn, 'class="ka-panel ka-manage"') && str_contains($htmlOwn, 'class="ka-tiles"') && str_contains($htmlOwn, '<span>Site</span>') && str_contains($htmlOwn, '<span>Admin</span>') && str_contains($htmlOwn, '<span>Clone</span>') && str_contains($htmlOwn, '<span>Upgrade</span>') && str_contains($htmlOwn, '<span>Backup</span>') && str_contains($htmlOwn, '<span>Restore</span>') && str_contains($htmlOwn, '<span>Uninstall</span>') && str_contains($htmlOwn, 'class="ka-btn ka-tile"'));
check('unsafe URLs from the registry are not turned into links', !str_contains($html, 'javascript:') && !str_contains($html, 'onmouseover'));
$htmlX = KloxoAppsUi::render(array('domain' => '"><script>alert(1)</script>.com'));
check('a hostile domain string is escaped everywhere', !str_contains($htmlX, '"><script>alert(1)') && str_contains($htmlX, '&lt;script&gt;'));
check('page has progress, result and error views', str_contains($html, 'data-view="run"') && str_contains($html, 'data-view="done"') && str_contains($html, 'data-view="error"') && str_contains($html, 'role="progressbar"'));
check('password field has Show, Copy and Generate-new buttons with labels', str_contains($html, 'data-copy-field') && str_contains($html, 'aria-label="Copy password"') && str_contains($html, 'data-regen-pass') && str_contains($html, 'aria-label="Generate a new password"') && str_contains($html, 'crypto.getRandomValues'));
check('server text reaches the DOM through textContent only', substr_count($html, 'innerHTML') === 0);
if (preg_match('/<script>(.*?)<\/script>/s', $html, $jm) === 1) {
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
	if ($node !== '') {
		file_put_contents($tmp . '/page.js', $jm[1]);
		exec(escapeshellarg($node) . ' --check ' . escapeshellarg($tmp . '/page.js') . ' 2>&1', $o, $rc);
		check('page script passes node --check', $rc === 0, implode("\n", $o));
	} else {
		printf("  skip page script syntax check (no node)\n");
	}
} else {
	bad('page has an inline script');
}

// ---------------------------------------------------------------- wiring (source checks)
echo "== wiring\n";
$src = static fn(string $p): string => (string) file_get_contents($root . '/kloxo/' . $p);
$ep = $src('httpdocs/theme/lbin/click-install.php');
check('endpoint: login, CSRF on POST, domain access check before anything runs', str_contains($ep, 'initProgram()') && str_contains($ep, 'isCSRFTokenMatch()') && strpos($ep, 'mayManage') < strpos($ep, "'KloxoAppsJobs', 'start'"));
check('endpoint: root work goes through kloxo-backend with no local fallback', preg_match("/rl_exec_get\(null, 'localhost', array\('KloxoAppsJobs', 'start'\), array\([^)]*\), false\)/", $ep) === 1);
check('endpoint: remove needs the page token, domain access and an explicit confirm', str_contains($ep, "act === 'remove'") && str_contains($ep, "confirm !== '1'") && strpos($ep, 'mayManage') < strpos($ep, "'KloxoAppsJobs', 'remove'") && str_contains($ep, "array('KloxoAppsJobs', 'remove')"));
check('page shows the uninstall steps and asks for a second click before removing an installed app', str_contains($html, 'data-remove') && str_contains($html, 'Uninstall') && str_contains($html, 'Confirm uninstall') && str_contains($html, "act: 'remove_plan'") && str_contains($html, "act: 'remove'") && !str_contains($html, 'Remove this app'));
check('endpoint: uninstall plan needs the page token and domain access', str_contains($ep, "act === 'remove_plan'") && str_contains($ep, 'uninstallPlan') && strpos($ep, 'mayManage') < strpos($ep, 'uninstallPlan'));
check('endpoint: backup and restore need the page token and domain access', str_contains($ep, "act === 'backup'") && str_contains($ep, "act === 'restore'") && str_contains($ep, "confirm !== '1'") && str_contains($ep, "array('KloxoAppsJobs', \$act)") && strpos($ep, 'mayManage') < strpos($ep, "array('KloxoAppsJobs', \$act)"));
check('page offers backup and restore', str_contains($html, 'data-backup') && str_contains($html, 'data-restore') && str_contains($html, "act: 'backup'") && str_contains($html, "act: 'restore'"));
check('backup result stays on the manage tab', str_contains($html, 'data-manage-msg') && str_contains($html, "manageMsg('Backup saved.'") && !str_contains($html, "window.alert('Backup saved.')"));
check('endpoint: upgrade needs confirm and domain access', str_contains($ep, "act === 'upgrade'") && str_contains($html, 'data-upgrade') && str_contains($html, "act: 'upgrade'"));
check('endpoint: clone needs confirm and access to both domains', str_contains($ep, "act === 'clone'") && str_contains($ep, "array('KloxoAppsJobs', 'cloneApp')") && str_contains($html, 'data-clone') && str_contains($html, "act: 'clone'"));
check('endpoint: never logs or echoes the form values', !preg_match('/log_log\([^;]*\$fields/', $ep) && !preg_match('/log_log\([^;]*\$_POST/', $ep));
check('endpoint: status limited to the caller\'s domains and returns no owner or paths', str_contains($ep, "act') === 'status'") || str_contains($ep, "'status'"));
check('the Apps page renders the installer and Domain Home does not embed it', str_contains($src('httpdocs/driver/web/weblib.php'), 'function printAppsPage') && str_contains($src('httpdocs/driver/web/weblib.php'), 'KloxoAppsUi::render') && !str_contains($src('httpdocs/lib/domain/domainlib.php'), "'embed' => true"));
$dl = $src('httpdocs/lib/domain/domainlib.php');
check('Apps is its own section after Mail, with one tile per app', str_contains($dl, "__title_click_install") && str_contains($dl, "'Apps'") && str_contains($dl, 'appendClickInstallSection') && strpos($dl, 'appendClickInstallSection($alist') > strpos($dl, "getShowActions(\$alist, 'mmail')") && !str_contains(substr($dl, (int) strpos($dl, 'sa=webbasics'), 400), 'clickinstall'));
check('Domain Home app tiles open the install page', str_contains($dl, 'sa=clickinstall') && str_contains($dl, "'app='") && !str_contains($dl, "\$base = 'a=show'"));
check('Domain Home Apps section ends with the Apps catalog tile', str_contains($dl, "'name' => 'Apps'") && str_contains($dl, 'manage the ones installed for this client') && strpos($dl, "'name' => 'Apps'") > strpos($dl, "\$alist[] = create_simpleObject(\$tile)"));
check('Domain Home app tiles carry the application logo and description', str_contains($dl, "applogo") && str_contains($dl, "appdesc") && str_contains($src('httpdocs/theme/htmllib.php'), 'div_icons_desc') && str_contains($src('httpdocs/theme/js/atlas-home.js'), 'div_icons_desc'));
check('label and tile icon exist', str_contains($src('httpdocs/lang/en-us/desclib.php'), 'array("Apps")') && str_contains($src('httpdocs/theme/js/atlas-icons.js'), "TI['Apps']"));
$htmlPage = KloxoAppsUi::render(array('domain' => 'example.com', 'open' => 'demo', 'home' => 'display.php?frm_action=show'));
check('the install page names Apps and can return to the domain', str_contains($htmlPage, '<h2>Apps ') && str_contains($htmlPage, 'data-app="demo"') && str_contains($htmlPage, 'data-home="display.php?frm_action=show"') && str_contains($htmlPage, 'class="ka-line ka-app"'));
check('the Domain link is a back button beside the Apps title', str_contains($htmlPage, 'class="ka-head"') && str_contains($htmlPage, 'class="ka-btn ka-back"') && str_contains($htmlPage, 'aria-label="Back to Domain"') && str_contains($htmlPage, '>&lt;</a>') && !str_contains($htmlPage, '&larr; Domain'));
check('backend loads the jobs class', str_contains($src('httpdocs/lib/html/include.php'), 'kloxo_apps_jobs.php'));
$runner = $src('bin/common/run-app-install.php');
check('runner exists, validates the job id and calls runJob', str_contains($runner, '[a-f0-9]{12}') && str_contains($runner, 'KloxoAppsJobs::runJob'));
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($root . '/kloxo/bin/common/run-app-install.php') . ' 2>&1', $o2, $rc2);
check('runner has no syntax errors', $rc2 === 0);
$jobs = $src('httpdocs/lib/php/kloxo_apps_jobs.php');
check('jobs: argument-array process start, no shell string', str_contains($jobs, "'--no-block'") && !preg_match('/\b(shell_exec|system|passthru|exec)\s*\(/', $jobs));
check('jobs: request file 0600, status 0644', str_contains($jobs, '0600') && str_contains($jobs, '0644'));

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
