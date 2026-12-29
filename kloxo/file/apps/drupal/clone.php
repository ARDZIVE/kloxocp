<?php
$f = getenv('KLOXO_TARGET_DIR') . '/sites/default/settings.php';
$s = (string) file_get_contents($f);
$map = array('database'=>'KLOXO_DB_NAME','username'=>'KLOXO_DB_USER','password'=>'KLOXO_DB_PASS','host'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace("/'" . $k . "'\s*=>\s*'[^']*'/", "'" . $k . "' => '" . getenv($e) . "'", $s, 1);
}
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
exit(0);
