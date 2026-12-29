<?php
$dir = getenv('KLOXO_TARGET_DIR');
$upd = is_file($dir . '/maintenance/run.php') ? array(PHP_BINARY, $dir . '/maintenance/run.php', 'update', '--quick') : array(PHP_BINARY, $dir . '/maintenance/update.php', '--quick');
if (!is_file($upd[1])) { exit(4); }
$p = proc_open($upd, array(0=>array('file','/dev/null','r'),1=>array('pipe','w'),2=>array('pipe','w')), $pipes, $dir);
if (!is_resource($p)) { exit(4); }
fclose($pipes[1]); fclose($pipes[2]);
exit(proc_close($p) === 0 ? 0 : 4);
