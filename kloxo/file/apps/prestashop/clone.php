<?php
$f = getenv('KLOXO_TARGET_DIR') . '/app/config/parameters.php';
$s = (string) file_get_contents($f);
$map = array('database_name'=>'KLOXO_DB_NAME','database_user'=>'KLOXO_DB_USER','database_password'=>'KLOXO_DB_PASS','database_host'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace("/'" . $k . "'\s*=>\s*'[^']*'/", "'" . $k . "' => '" . getenv($e) . "'", $s, 1);
}
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
