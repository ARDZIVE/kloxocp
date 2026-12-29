<?php
$dir = getenv('KLOXO_TARGET_DIR');
$php = PHP_BINARY;
if (!is_file($dir . '/core/scripts/drupal')) { exit(4); }
$p = proc_open(array($php, $dir . '/core/scripts/drupal', 'updatedb', '--no-interaction'), array(0=>array('file','/dev/null','r'),1=>array('pipe','w'),2=>array('pipe','w')), $pipes, $dir);
if (!is_resource($p)) { exit(4); }
fclose($pipes[1]); fclose($pipes[2]);
exit(proc_close($p) === 0 ? 0 : 4);
