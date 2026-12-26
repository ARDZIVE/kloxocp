<?php 

include_once "lib/html/include.php";
initProgram('admin');

$list = parse_opt($argv);

$server = (isset($list['server'])) ? $list['server'] : 'localhost';
$client = (isset($list['client'])) ? $list['client'] : null;
$domain = (isset($list['domain'])) ? $list['domain'] : null;
$nolog  = (isset($list['nolog'])) ? $list['nolog'] : null;

$target = (isset($list['target'])) ? $list['target'] : 'all';

$login->loadAllObjects('client');
$list = $login->getList('client');

log_cleanup("Fixing Web server config", $nolog);

// MR -- disabled because include inside fixphp
// web__apache::setInstallPhpfpm();

$clist = array();
$slist = array();

$counter = 0;
$kept = array();

foreach($list as $c) {
/*
	$driverapp = $gbl->getSyncClass(null, $c->syncserver, 'web');

	if ($driverapp === 'none') {
		log_cleanup("- No process because using 'NONE' driver for '{$c->syncserver}'", $nolog);

		return;
	}
*/
	if ($client) {
		$ca = explode(",", $client);

		if (!in_array($c->nname, $ca)) { continue; }
	}

	if ($server !== 'all') {
		$sa = explode(",", $server);

		if (!in_array($c->syncserver, $sa)) { continue; }
	}

	$dlist = $c->getList('domaina');

	foreach((array) $dlist as $l) {
		$web = $l->getObject('web');

		if ($domain) {
			$da = explode(",", $domain);
			if (!in_array($web->nname, $da)) { continue; }
		}
		if (!in_array($web->syncserver, $slist)) {
			if (($target === 'all') || ($target === 'defaults')) {
				if ($counter === 0) {
					log_cleanup("- 'defaults' pages at '{$web->syncserver}'", $nolog);
					$web->setUpdateSubaction('static_config_update');
				}
			}

			// Do not delete every domain config before the rewrite. A refused
			// template used to leave the directory empty and nginx with no
			// listener on port 80. Stale files are removed after the writes.

			$slist[] = $web->syncserver;
			array_unique($slist);
		}

		if (($target === 'all') || ($target === 'domains')) {
			log_cleanup("- '{$web->nname}' ('{$c->nname}') at '{$web->syncserver}'", $nolog);
			$kept[(string) $web->nname] = true;
			$web->setUpdateSubaction('full_update');
			// MR -- disabled because include inside fixphp
		//	log_cleanup("- '.htaccess' for '{$web->nname}' ('{$c->nname}') at '{$web->syncserver}'", $nolog);
		//	$web->setUpdateSubaction('htaccess_update');
		}

		$web->was();

		$counter++;
	}
}

if ((($target === 'all') || ($target === 'domains')) && !$domain && !$client
	&& is_array($list) && $list !== array()) {
	foreach (array('nginx', 'apache') as $drv) {
		$dir = "/opt/configs/{$drv}/conf/domains";
		if (!is_dir($dir)) {
			continue;
		}
		foreach (glob($dir . '/*.conf') ?: array() as $file) {
			$base = basename($file, '.conf');
			if ($base === '' || isset($kept[$base])) {
				continue;
			}
			if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $base) !== 1) {
				continue;
			}
			@unlink($file);
		}
	}
}

