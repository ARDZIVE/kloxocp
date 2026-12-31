<?php
declare(strict_types=1);

/**
 * File Manager edit for a file name with no extension.
 */

$root = dirname(__DIR__, 2);
require $root . '/kloxo/httpdocs/lib/php/kloxo_filegator.php';

$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

echo "== name\n";
check(KloxoFilegator::plainTextName('README'), 'README has no extension');
check(KloxoFilegator::plainTextName('/tmp/Makefile'), 'a nested Makefile has no extension');
check(!KloxoFilegator::plainTextName('notes.txt'), 'a .txt name is not an extensionless file');
check(!KloxoFilegator::plainTextName('.htaccess'), 'a leading-dot name is not treated as extensionless');
check(!KloxoFilegator::plainTextName(''), 'an empty name is rejected');

echo "== read and save\n";
$tmp = sys_get_temp_dir() . '/kloxo-file-edit-' . getmypid();
mkdir($tmp, 0700, true);
file_put_contents($tmp . '/README', "hello\n");
file_put_contents($tmp . '/notes.txt', "keep\n");
file_put_contents($tmp . '/blob', "a\0b");

$read = KloxoFilegator::readPlainText($tmp, '/README');
check(!empty($read['ok']) && ($read['content'] ?? null) === "hello\n", 'an extensionless text file can be read');
$saved = KloxoFilegator::savePlainText($tmp, '/README', "saved\n");
check(!empty($saved['ok']) && file_get_contents($tmp . '/README') === "saved\n", 'an extensionless text file can be saved');
$txt = KloxoFilegator::readPlainText($tmp, '/notes.txt');
check(empty($txt['ok']), 'a file with an extension is refused by the extensionless editor');
$bin = KloxoFilegator::readPlainText($tmp, '/blob');
check(empty($bin['ok']), 'a binary file with no extension is refused');
$dot = KloxoFilegator::readPlainText($tmp, '/../README');
check(empty($dot['ok']), 'dot-dot is rejected');
$missing = KloxoFilegator::savePlainText($tmp, '/MISSING', "x\n");
check(empty($missing['ok']), 'a missing file is not created by save');

@unlink($tmp . '/README');
@unlink($tmp . '/notes.txt');
@unlink($tmp . '/blob');
@rmdir($tmp);

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
