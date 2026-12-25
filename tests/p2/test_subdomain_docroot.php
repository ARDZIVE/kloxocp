<?php
/**
 * Subdomain File Manager must open the folder that already sits inside the
 * parent domain document root when the stored docroot is the default name.
 * php-cli, temp directories. Live Ubuntu UNVERIFIED.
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

$root = dirname(__DIR__, 2);
$src = (string) file_get_contents($root . '/kloxo/httpdocs/driver/web/weblib.php');
check(str_contains($src, 'function subdomainRelatedDocRoot'), 'web resolves a subdomain related folder');
check(str_contains($src, 'chooseSubdomainDocRoot'), 'web chooses the nested folder');
check(str_contains($src, '$this->subdomainRelatedDocRoot($path)'), 'getFullDocRoot uses the related folder');

$var = sys_get_temp_dir() . '/kloxo-subdoc-db-' . getmypid();
@mkdir($var, 0700, true);
$srcDb = getenv('KLOXO_VAR_LIB');
$panel = '';
if (is_string($srcDb) && is_file(rtrim($srcDb, '/') . '/panel.sqlite')) {
	$panel = rtrim($srcDb, '/') . '/panel.sqlite';
} elseif (is_file('/tmp/kloxo-atlas-sandbox/var/panel.sqlite')) {
	$panel = '/tmp/kloxo-atlas-sandbox/var/panel.sqlite';
}
if ($panel !== '') {
	copy($panel, $var . '/panel.sqlite');
	putenv('KLOXO_VAR_LIB=' . $var);
}

$doc = $root . '/kloxo/httpdocs';
$_SERVER['PHP_SELF'] = '/display.php';
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
include_once $doc . '/lib/html/include.php';

$home = sys_get_temp_dir() . '/kloxo-subdoc-' . getmypid();
$cust = $home . '/siteuser';
@mkdir($cust . '/example.com/blog.example.com', 0755, true);
@mkdir($cust . '/example.com/shop', 0755, true);
file_put_contents($cust . '/example.com/blog.example.com/blog.txt', "blog\n");
file_put_contents($cust . '/example.com/shop/shop.txt', "shop\n");
file_put_contents($cust . '/example.com/index.html', "main\n");

$stored = $cust . '/blog.example.com';
$nested = $cust . '/example.com/blog.example.com';
$picked = Web::chooseSubdomainDocRoot($stored, 'blog.example.com', 'blog.example.com', $nested, $cust);
check($picked === $nested, 'default sibling docroot yields the folder inside the parent domain', $picked);

$labelNested = $cust . '/example.com/shop';
$pickedLabel = Web::chooseSubdomainDocRoot($cust . '/shop.example.com', 'shop', 'shop.example.com', $labelNested, $cust);
check($pickedLabel === $labelNested, 'label docroot yields the short folder inside the parent domain', $pickedLabel);

$custom = $cust . '/custom-blog';
@mkdir($custom, 0755, true);
$pickedCustom = Web::chooseSubdomainDocRoot($custom, 'custom-blog', 'blog.example.com', $nested, $cust);
check($pickedCustom === $custom, 'a custom stored docroot stays in use', $pickedCustom);

$missing = Web::chooseSubdomainDocRoot($stored, 'blog.example.com', 'blog.example.com', $cust . '/example.com/missing.example.com', $cust);
check($missing === $stored, 'a missing nested folder leaves the stored path', $missing);

$outside = sys_get_temp_dir() . '/kloxo-subdoc-out-' . getmypid();
@mkdir($outside, 0755, true);
$link = $cust . '/example.com/escape.example.com';
@symlink($outside, $link);
$pickedLink = Web::chooseSubdomainDocRoot($stored, 'escape.example.com', 'escape.example.com', $link, $cust);
check($pickedLink === $stored, 'a nested symlink outside the account is refused', $pickedLink);

global $sgbl;
$prevRoot = is_object($sgbl) ? (string) $sgbl->__path_customer_root : '';
if (is_object($sgbl)) {
	$sgbl->__path_customer_root = $home;
}

if ($panel !== '' && is_file($var . '/panel.sqlite')) {
	$db = new PDO('sqlite:' . $var . '/panel.sqlite');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("INSERT OR REPLACE INTO domain (nname, parent_clname, dtype, subdomain_parent) VALUES ('example.com', 'client-siteuser', 'maindomain', '')");
	$db->exec("INSERT OR REPLACE INTO domain (nname, parent_clname, dtype, subdomain_parent) VALUES ('blog.example.com', 'client-siteuser', 'subdomain', 'example.com')");
	$db->exec("INSERT OR REPLACE INTO web (nname, parent_clname, docroot, customer_name) VALUES ('example.com', 'domain-example.com', 'example.com', 'siteuser')");
	$db->exec("INSERT OR REPLACE INTO web (nname, parent_clname, docroot, customer_name) VALUES ('blog.example.com', 'domain-blog.example.com', 'blog.example.com', 'siteuser')");

	$web = new Web(null, 'localhost', 'blog.example.com');
	$web->nname = 'blog.example.com';
	$web->docroot = 'blog.example.com';
	$web->customer_name = 'siteuser';
	$got = $web->getFullDocRoot();
	check($got === $nested, 'subdomain document root opens the folder listed by the parent domain', $got);

	$main = new Web(null, 'localhost', 'example.com');
	$main->nname = 'example.com';
	$main->docroot = 'example.com';
	$main->customer_name = 'siteuser';
	$mainGot = $main->getFullDocRoot();
	check($mainGot === $cust . '/example.com', 'main domain document root stays the parent folder', $mainGot);

	$rewritten = Web::rewriteClientFilePath('siteuser', 'blog.example.com');
	check($rewritten === 'example.com/blog.example.com', 'client File Manager opens the related subdomain folder', $rewritten);
	$rewrittenChild = Web::rewriteClientFilePath('siteuser', 'blog.example.com/css');
	check($rewrittenChild === 'example.com/blog.example.com/css', 'a path inside the subdomain folder stays inside the related folder', $rewrittenChild);
	$mainPath = Web::rewriteClientFilePath('siteuser', 'example.com');
	check($mainPath === 'example.com', 'the main domain folder is not rewritten', $mainPath);

	$db->exec("UPDATE web SET docroot='custom-blog' WHERE nname='blog.example.com'");
	$customPath = Web::rewriteClientFilePath('siteuser', 'blog.example.com');
	check($customPath === 'blog.example.com', 'a custom subdomain docroot stays the client folder', $customPath);
	$db->exec("UPDATE web SET docroot='blog.example.com' WHERE nname='blog.example.com'");

	$folders = Web::subdomainFoldersForClient('siteuser');
	check(in_array('blog.example.com', $folders, true), 'client File Manager can list the related subdomain folder', implode(',', $folders));
} else {
	check(false, 'panel database available for the subdomain lookup');
}

if (is_object($sgbl) && $prevRoot !== '') {
	$sgbl->__path_customer_root = $prevRoot;
}

$rm = static function (string $dir) use (&$rm): void {
	if (!is_dir($dir) || is_link($dir)) {
		@unlink($dir);
		return;
	}
	foreach (scandir($dir) ?: array() as $n) {
		if ($n === '.' || $n === '..') {
			continue;
		}
		$rm($dir . '/' . $n);
	}
	@rmdir($dir);
};
$rm($home);
$rm($outside);
$rm($var);

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
