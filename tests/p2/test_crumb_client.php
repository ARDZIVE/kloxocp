<?php
/**
 * Breadcrumb of a client's Home opened by its parent: client name, not "{Customer Home}".
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$src = (string) file_get_contents($root . '/lib/html/objectactionlib.php');
preg_match('/function kloxo_crumb_client_name\(.*?\n}\n/s', $src, $m);
if (!$m) {
	fwrite(STDERR, "  FAIL helper not found\n");
	exit(1);
}
eval($m[0]);

class FakeObj
{
	public $nname;
	private $client;
	public function __construct(string $n, bool $client) { $this->nname = $n; $this->client = $client; }
	public function isClient() { return $this->client; }
	public function getClName() { return 'client-' . $this->nname; }
	public function getId() { return $this->nname; }
}

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$admin = new FakeObj('admin', true);
$bob = new FakeObj('hitpublish', true);
check(kloxo_crumb_client_name($bob, $admin, 'show') === 'hitpublish', 'admin opening a client shows the client name');
check(kloxo_crumb_client_name($admin, $admin, 'show') === null, 'own Home keeps the legacy label');
check(kloxo_crumb_client_name($bob, $admin, 'list') === null, 'non-show pages keep the legacy label');
check(kloxo_crumb_client_name(new FakeObj('example.com', false), $admin, 'show') === null, 'non-client objects keep the legacy label');
check(kloxo_crumb_client_name(null, $admin, 'show') === null, 'missing object is safe');

$cd = (string) file_get_contents($root . '/theme/coredisplaylib.php');
check(str_contains($cd, 'kloxo_crumb_client_name($ob, $login'), 'coredisplaylib uses the helper');
check(!str_contains($cd, '&nbsp;{<?= $clienttypeEsc'), 'braces no longer hard-coded around the label');

exit($fail === 0 ? 0 : 1);
