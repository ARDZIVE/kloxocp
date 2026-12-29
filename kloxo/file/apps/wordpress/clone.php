<?php
$f = getenv('KLOXO_TARGET_DIR') . '/wp-config.php';
$s = (string) file_get_contents($f);
foreach (array('DB_NAME'=>'KLOXO_DB_NAME','DB_USER'=>'KLOXO_DB_USER','DB_PASSWORD'=>'KLOXO_DB_PASS','DB_HOST'=>'KLOXO_DB_HOST') as $c => $e) {
    $s = preg_replace("/define\(\s*'" . $c . "'\s*,\s*'[^']*'\s*\)/", "define( '" . $c . "', '" . getenv($e) . "' )", $s, 1);
}
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
