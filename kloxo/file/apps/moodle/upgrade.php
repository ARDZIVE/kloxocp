<?php
$dir = getenv('KLOXO_TARGET_DIR');
if (!is_file($dir . '/admin/cli/upgrade.php')) { exit(4); }
$p = proc_open(array(PHP_BINARY, $dir . '/admin/cli/upgrade.php', '--non-interactive'), array(0=>array('file','/dev/null','r'),1=>array('pipe','w'),2=>array('pipe','w')), $pipes, $dir);
if (!is_resource($p)) { exit(4); }
fclose($pipes[1]); fclose($pipes[2]);
exit(proc_close($p) === 0 ? 0 : 4);
