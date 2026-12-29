<?php
/**
 * Create a throw-away panel SQLite database for one test.
 * php-cli only. Does not use /var/lib/kloxo or a sandbox copy.
 */
declare(strict_types=1);

/**
 * @return array{root:string,data:string,sqlite:string}
 */
function kloxo_test_make_panel_db(string $repo, string $tmp): array
{
	$root = $tmp . '/panel-root';
	$data = $tmp . '/panel-data';
	@mkdir($root . '/etc', 0700, true);
	@mkdir($root . '/log', 0700, true);
	@mkdir($data, 0700, true);
	foreach (array('file', 'bin', 'httpdocs') as $name) {
		$link = $root . '/' . $name;
		if (!file_exists($link)) {
			symlink($repo . '/kloxo/' . $name, $link);
		}
	}
	$desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
	$p = proc_open(
		array(PHP_BINARY, $repo . '/kloxo/bin/install/init-panel-db', '--root=' . $root, '--sqlite-only', '--data-dir=' . $data),
		$desc,
		$pipes,
		null,
		array('KLOXO_VAR_LIB' => $data, 'PATH' => (string) getenv('PATH'))
	);
	$out = '';
	if (is_resource($p)) {
		fclose($pipes[0]);
		$out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$rc = proc_close($p);
	} else {
		$rc = 1;
	}
	$sqlite = $data . '/panel.sqlite';
	if ($rc !== 0 || !is_file($sqlite)) {
		throw new RuntimeException('init-panel-db failed: ' . trim($out));
	}

	return array('root' => $root, 'data' => $data, 'sqlite' => $sqlite);
}
