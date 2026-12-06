<?php
/**
 * KloxoMail bridge: fake kloxo-mail binary, DNS upserts, ServerMail settings argv.
 * php-cli only; no live MariaDB / Exim.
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

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_mail.php';

$tmp = sys_get_temp_dir() . '/kloxo-mail-bridge-' . getmypid();
@mkdir($tmp, 0700, true);
register_shutdown_function(static function () use ($tmp): void {
	KloxoMail::clearFakeBin();
	if (!is_dir($tmp)) {
		return;
	}
	foreach (glob($tmp . '/*') ?: [] as $f) {
		@unlink($f);
	}
	@rmdir($tmp);
});

$fake = $tmp . '/fake-kloxo-mail';
$log = $tmp . '/calls.log';
file_put_contents($fake, <<<'PHP'
#!/usr/bin/env php
<?php
$log = getenv('KLOXO_MAIL_FAKE_LOG') ?: '/tmp/kloxo-mail-fake.log';
$argv = $GLOBALS['argv'];
array_shift($argv); // script
file_put_contents($log, json_encode(['argv' => $argv, 'env_pass' => getenv('KLOXO_MAIL_PASS') !== false && getenv('KLOXO_MAIL_PASS') !== '']) . "\n", FILE_APPEND);
$json = false;
$args = [];
foreach ($argv as $a) {
	if ($a === '--json') { $json = true; continue; }
	$args[] = $a;
}
$cmd = $args[0] ?? '';
if ($cmd === 'domain:add') {
	echo $json ? json_encode(['domain' => $args[1] ?? '', 'dkim_txt' => 'v=DKIM1; k=rsa; p=ABC']) . "\n" : "ok\n";
	exit(0);
}
if ($cmd === 'dkim:generate' || $cmd === 'dkim:show') {
	echo $json ? json_encode(['domain' => $args[1] ?? '', 'selector' => 'kloxo', 'txt' => 'v=DKIM1; k=rsa; p=ABC']) . "\n" : "ok\n";
	exit(0);
}
if ($cmd === 'mailbox:add' || $cmd === 'mailbox:passwd') {
	if (getenv('KLOXO_MAIL_PASS') === false || getenv('KLOXO_MAIL_PASS') === '') {
		fwrite(STDERR, "error: password missing\n");
		exit(2);
	}
	echo $json ? json_encode(['mailbox' => $args[1] ?? '']) . "\n" : "ok\n";
	exit(0);
}
if ($cmd === 'dns:records') {
	$d = $args[1] ?? 'example.com';
	$rec = [
		['name' => $d, 'type' => 'MX', 'value' => '10 mail.example.com.'],
		['name' => $d, 'type' => 'TXT', 'value' => 'v=spf1 mx a ip4:203.0.113.7 -all'],
		['name' => "_dmarc.$d", 'type' => 'TXT', 'value' => "v=DMARC1; p=none; rua=mailto:postmaster@$d"],
		['name' => "kloxo._domainkey.$d", 'type' => 'TXT', 'value' => 'v=DKIM1; k=rsa; p=ABC'],
		['name' => "autoconfig.$d", 'type' => 'CNAME', 'value' => 'mail.example.com.'],
	];
	echo $json ? json_encode(['records' => $rec]) . "\n" : "ok\n";
	exit(0);
}
if ($cmd === 'config:set' || $cmd === 'apply') {
	echo $json ? json_encode(['ok' => true]) . "\n" : "ok\n";
	exit(0);
}
fwrite(STDERR, "error: unknown $cmd\n");
exit(1);
PHP
);
chmod($fake, 0755);
putenv('KLOXO_MAIL_FAKE_LOG=' . $log);
KloxoMail::setFakeBin([$fake]);

$r = KloxoMail::ensureDomain('blog.example.com', true);
check(!empty($r['ok']) && ($r['data']['domain'] ?? '') === 'blog.example.com', 'ensureDomain calls domain:add', json_encode($r));

$r = KloxoMail::ensureMailbox('alice@blog.example.com', 'SecretPass1!', 100);
check(!empty($r['ok']), 'ensureMailbox passes password via env', json_encode($r));

$rows = KloxoMail::dnsUpsertsFromTool('blog.example.com', '203.0.113.7');
$types = array_column($rows, 'ttype');
check(in_array('mx', $types, true) && in_array('txt', $types, true) && in_array('cname', $types, true),
	'dnsUpsertsFromTool returns MX/TXT/CNAME', json_encode($rows));
$hosts = array_column($rows, 'hostname');
check(in_array('kloxo._domainkey', $hosts, true) && in_array('_dmarc', $hosts, true) && in_array('__base__', $hosts, true),
	'dnsUpserts maps DKIM/DMARC/SPF hostnames for panel DNS', json_encode($hosts));

$dns = new stdClass();
$dns->dns_record_a = [];
$dns->nname = 'blog.example.com';
$dns->updates = [];
$dns->addRec = null;
// Minimal stand-in matching Dnsbase::addRec shape used by syncDnsObject.
class FakeDns
{
	public array $dns_record_a = [];
	public string $nname = 'blog.example.com';
	public string $sub = '';
	public function addRec($ttype, $name, $param): void
	{
		$key = $ttype . '_' . $name;
		$o = new stdClass();
		$o->ttype = $ttype;
		$o->hostname = $ttype === 'mx' ? $this->nname : $name;
		$o->param = $param;
		if ($ttype === 'mx') {
			$o->priority = $name;
		}
		$this->dns_record_a[$key] = $o;
	}
	public function setUpdateSubaction($s): void { $this->sub = (string) $s; }
}
$fd = new FakeDns();
// seed legacy junk to clear
$leg = new stdClass();
$leg->ttype = 'txt';
$leg->hostname = 'private._domainkey';
$leg->param = 'v=DKIM1; p=OLD';
$fd->dns_record_a['txt_private._domainkey'] = $leg;
check(KloxoMail::syncDnsObject($fd, 'blog.example.com', '203.0.113.7') === true, 'syncDnsObject succeeds');
check(!isset($fd->dns_record_a['txt_private._domainkey']), 'syncDnsObject drops legacy private._domainkey');
check(isset($fd->dns_record_a['txt_kloxo._domainkey']) || isset($fd->dns_record_a['txt__dmarc']) || count($fd->dns_record_a) >= 3,
	'syncDnsObject writes deliverability records', json_encode(array_keys($fd->dns_record_a)));

$sm = new stdClass();
$sm->myname = 'mail.example.com';
$sm->max_size = '41943040';
$sm->domainkey_flag = 'on';
@unlink($log);
file_put_contents($log, '');
// applyServerSettings needs mail.ini present or skips — create a stub path via KLOXO_ROOT
$root = $tmp . '/root';
@mkdir($root . '/etc/kloxo', 0755, true);
@mkdir($root . '/bin/mail', 0755, true);
file_put_contents($root . '/etc/kloxo/mail.ini', "hostname = \"mail.example.com\"\n");
putenv('KLOXO_ROOT=' . $root);
$as = KloxoMail::applyServerSettings($sm);
check(!empty($as['ok']), 'applyServerSettings ok with fake tool', json_encode($as));
$calls = file($log) ?: [];
$joined = implode('', $calls);
check(str_contains($joined, 'config:set') && str_contains($joined, 'hostname'),
	'applyServerSettings sets hostname', $joined);

check(is_file($repo . '/kloxo/httpdocs/driver/mmail/mmail__eximlib.php')
	&& is_file($repo . '/kloxo/httpdocs/driver/mmail/mailaccount__eximlib.php'),
	'Exim mmail + mailaccount drivers exist');
$dd = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/driver_define.php');
check(str_contains($dd, "mmail__exim") && str_contains($dd, "mailaccount__exim"),
	'driver_define registers mmail__exim and mailaccount__exim');

KloxoMail::clearFakeBin();
putenv('KLOXO_ROOT');
printf("%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
