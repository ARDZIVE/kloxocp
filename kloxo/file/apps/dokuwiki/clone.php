<?php
$priv = getenv('KLOXO_PRIVATE_DIR');
$f = getenv('KLOXO_TARGET_DIR') . '/conf/local.php';
if (!is_file($f)) { $f = getenv('KLOXO_TARGET_DIR') . '/conf/local.protected.php'; }
if (is_file($f) && is_string($priv) && $priv !== '') {
    $s = (string) file_get_contents($f);
    $s = preg_replace('/\$conf\[\'savedir\'\]\s*=\s*\'[^\']*\'/', '$conf[\'savedir\'] = \'' . $priv . '/data\'', $s, 1);
    if (!is_string($s) || file_put_contents($f, $s) === false) { exit(4); }
}
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/doku.php') ? 0 : 4);
