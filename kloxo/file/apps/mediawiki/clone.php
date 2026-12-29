<?php
$f = getenv('KLOXO_TARGET_DIR') . '/LocalSettings.php';
$s = (string) file_get_contents($f);
$map = array('wgDBname'=>'KLOXO_DB_NAME','wgDBuser'=>'KLOXO_DB_USER','wgDBpassword'=>'KLOXO_DB_PASS','wgDBserver'=>'KLOXO_DB_HOST');
foreach ($map as $k => $e) {
    $s = preg_replace('/\$' . $k . '\s*=\s*"[^"]*"/', '$' . $k . ' = "' . getenv($e) . '"', $s, 1);
    $s = preg_replace('/\$' . $k . '\s*=\s*\'[^\']*\'/', '$' . $k . ' = \'' . getenv($e) . '\'', $s, 1);
}
$url = rtrim((string) getenv('KLOXO_SITE_URL'), '/');
$s = preg_replace('/\$wgServer\s*=\s*"[^"]*"/', '$wgServer = "' . $url . '"', $s, 1);
if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
@chmod($f, 0640);
exit(0);
