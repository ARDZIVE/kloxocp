<?php
$f = getenv('KLOXO_TARGET_DIR') . '/configuration.php';
$s = (string) file_get_contents($f);
$map = array('user'=>'KLOXO_DB_USER','password'=>'KLOXO_DB_PASS','db'=>'KLOXO_DB_NAME','host'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace('/\$' . $k . '\s*=\s*\'[^\']*\'/', '$' . $k . ' = \'' . getenv($e) . '\'', $s, 1);
}
$url = getenv('KLOXO_SITE_URL');
$s = preg_replace('/\$live_site\s*=\s*\'[^\']*\'/', '$live_site = \'' . $url . '\'', $s, 1);
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
