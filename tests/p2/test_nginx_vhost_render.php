<?php
declare(strict_types=1);

/**
 * Nginx vhost templates must render, and a dead port 80 must trigger a heal.
 * Does not run nginx or write /etc/nginx.
 */
$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "  ok   $d\n";
	} else {
		$fail++;
		echo "  FAIL $d\n";
		if ($x !== '') {
			echo "       $x\n";
		}
	}
}

$repo = dirname(__DIR__, 2);
if (!function_exists('log_log')) {
	function log_log($a, $b = ''): void
	{
	}
}
require $repo . '/kloxo/httpdocs/lib/html/lib.php';
require $repo . '/kloxo/httpdocs/lib/php/kloxo_web.php';

foreach (array('defaults.conf.tpl', 'domains.conf.tpl') as $name) {
	$tpl = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/' . $name);
	check($tpl !== '', $name . ' is readable');
	check(!preg_match('/\b(exec|preg_replace|include_once)\s*\(/i', $tpl), $name . ' avoids parser-refused calls');
}

$sample = "<?php\n\$out = '';\nforeach (\$certnamelist as \$ip => \$name) {\n\t\$out .= \"{\$name}\";\n}\nif (\$out === '') {\n\treturn;\n}\nforeach (\$listens as &\$listen) {\n\t\$listen = \$listen;\n}\n?>\nlisten 80;\nserver_name <?= \$out ?>;\n";
$rendered = getParseInlinePhp($sample, array(
	'certnamelist' => array('*' => 'example.com'),
	'listens' => array('listen_nonssl'),
));
check(is_string($rendered) && str_contains($rendered, 'listen 80;') && str_contains($rendered, 'example.com'),
	'parser keeps array input and curly string interpolation', (string) $rendered);

$refused = getParseInlinePhp("<?php exec('id'); ?>\n", array());
check($refused === '', 'parser still refuses exec');

$tmp = sys_get_temp_dir() . '/kloxo-nginx-heal-' . getmypid();
@mkdir($tmp . '/sites-enabled', 0755, true);
@mkdir($tmp . '/sites-available', 0755, true);
@mkdir($tmp . '/conf.d', 0755, true);
@mkdir($tmp . '/vhosts', 0755, true);
file_put_contents($tmp . '/sites-available/default', "server {}\n");
file_put_contents($tmp . '/conf.d/zz-kloxo.conf', "include x;\n");
putenv('KLOXO_NGINX_ETC=' . $tmp);
putenv('KLOXO_NGINX_VHOST_DIR=' . $tmp . '/vhosts');
putenv('KLOXO_NGINX_PORT80=0');
check(kloxo_nginx_ubuntu_needs_heal($tmp), 'closed port 80 needs a heal even when the include is present');
check(!kloxo_nginx_vhosts_ready(), 'missing defaults file is not ready');
file_put_contents($tmp . '/vhosts/init.conf', "server { listen 80; }\n");
check(kloxo_nginx_vhosts_ready(), 'defaults file with listen is ready');
kloxo_nginx_restore_distro_default($tmp);
check(is_link($tmp . '/sites-enabled/default'), 'heal can restore the Ubuntu default site');
@unlink($tmp . '/sites-enabled/default');
putenv('KLOXO_NGINX_PORT80=1');
check(!kloxo_nginx_ubuntu_needs_heal($tmp), 'open port 80 with the include in place does not need a heal');

passthru('rm -rf ' . escapeshellarg($tmp));
echo $fail === 0 ? "ok, $pass checks\n" : "FAIL, $fail failed, $pass passed\n";
exit($fail === 0 ? 0 : 1);
