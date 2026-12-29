<?php
$f = getenv('KLOXO_TARGET_DIR') . '/config.php';
$s = (string) file_get_contents($f);
$map = array('dbname'=>'KLOXO_DB_NAME','dbuser'=>'KLOXO_DB_USER','dbpass'=>'KLOXO_DB_PASS','dbhost'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace('/\$CFG->' . $k . '\s*=\s*\'[^\']*\'/', '$CFG->' . $k . ' = \'' . getenv($e) . '\'', $s, 1);
}
$url = rtrim((string) getenv('KLOXO_SITE_URL'), '/');
$s = preg_replace('/\$CFG->wwwroot\s*=\s*\'[^\']*\'/', '$CFG->wwwroot = \'' . $url . '\'', $s, 1);
$dir = getenv('KLOXO_PRIVATE_DIR');
if (is_string($dir) && $dir !== '') {
    $s = preg_replace('/\$CFG->dataroot\s*=\s*\'[^\']*\'/', '$CFG->dataroot = \'' . $dir . '/data\'', $s, 1);
}
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
