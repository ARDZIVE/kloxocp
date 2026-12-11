<?php
/**
 * Secondary/Slave DNS Configures: the Syncserver drop-down is never empty. Runs DnsSlave::getServerList()
 * (method text cut from the source) against fake login objects. The add round trip as a customer was run in
 * a sandbox panel in headless Chrome.
 */
declare(strict_types=1);

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/dnsslavelib.php');
$start = strpos($src, 'static function getServerList()');
$body = substr($src, (int) $start, strrpos($src, '}') - (int) $start);
eval('final class SlaveProbe { ' . $body . ' }');

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

final class FakeLogin
{
	/** @param list<string> $pservers @param mixed $pool */
	public function __construct(private bool $admin, private array $pservers, private $pool, private bool $boom = false) {}
	public function isAdmin(): bool { return $this->admin; }
	public function getList(string $c): array
	{
		return array_map(static fn($n) => (object) ['nname' => $n], $this->pservers);
	}
	public function getServerList(string $c)
	{
		if ($this->boom) {
			throw new RuntimeException('no pool');
		}
		return $this->pool;
	}
}

$GLOBALS['login'] = new FakeLogin(true, ['localhost', 'web2'], null);
check(SlaveProbe::getServerList() === ['localhost', 'web2'], 'admin sees every server');
$GLOBALS['login'] = new FakeLogin(true, [], null);
check(SlaveProbe::getServerList() === ['localhost'], 'admin with an empty server list still gets localhost');
$GLOBALS['login'] = new FakeLogin(false, [], ['dns1', 'dns1', 'dns2']);
check(SlaveProbe::getServerList() === ['dns1', 'dns2'], 'a customer sees the DNS servers of the pool, de-duplicated');
$GLOBALS['login'] = new FakeLogin(false, [], '');
check(SlaveProbe::getServerList() === ['localhost'], 'a customer with a blank pool (empty string) falls back to localhost');
$GLOBALS['login'] = new FakeLogin(false, [], []);
check(SlaveProbe::getServerList() === ['localhost'], 'a customer with an empty pool falls back to localhost');
$GLOBALS['login'] = new FakeLogin(false, [], null, true);
check(SlaveProbe::getServerList() === ['localhost'], 'a failing pool lookup falls back to localhost');

echo $fail === 0 ? "\nall passed\n" : "\n$fail failed\n";
exit($fail === 0 ? 0 : 1);
