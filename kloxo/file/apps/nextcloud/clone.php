<?php
$f = getenv('KLOXO_TARGET_DIR') . '/config/config.php';
$s = (string) file_get_contents($f);
$map = array('dbname'=>'KLOXO_DB_NAME','dbuser'=>'KLOXO_DB_USER','dbpassword'=>'KLOXO_DB_PASS','dbhost'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace("/'" . $k . "'\s*=>\s*'[^']*'/", "'" . $k . "' => '" . getenv($e) . "'", $s, 1);
}
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
