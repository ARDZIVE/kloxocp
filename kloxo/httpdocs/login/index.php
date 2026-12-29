<?php
	ini_set("display_errors","0");

	// Asset URL with the file's mtime: Hiawatha serves css/js with a 1 week Expires, so an
	// unversioned link kept the old Atlas login CSS (blue cube icon) in browsers after an update.
	$loginDocroot = dirname(__DIR__);
	$loginAsset = static function (string $url) use ($loginDocroot): string {
		$file = $loginDocroot . $url;
		return $url . (is_file($file) ? '?v=' . (string) filemtime($file) : '');
	};

	require_once dirname(__DIR__) . '/lib/php/kloxo_login_session.php';
	kloxo_login_session_start();

	if (file_exists("./custom-index.php")) {
		include_once "./custom-index.php";
	} elseif (file_exists("./custom.index.php")) {
		include_once "./custom.index.php";
	} else {

		if (file_exists("./custom-inc.php")) {
			$incfile = "./custom-inc.php";
		} elseif (file_exists("./custom.inc.php")) {
			$incfile = "./custom.inc.php";
		} else {
			if (file_exists("./inc.php")) {
				$incfile = "./inc.php";
			}
		}

		if (file_exists("./custom-inc2.php")) {
			$incfile2 = "./custom-inc2.php";
		} elseif (file_exists("./custom.inc2.php")) {
			$incfile = "./custom.inc2.php";
		} else {
			if (file_exists("./inc2.php")) {
				$incfile2 = "./inc2.php";
			}
		}

		if (file_exists("./images/user-logo.png")) {
			$logo_url = "./images/user-logo.png";
		} else {
			$logo_url = "./images/logo.png";
		}
?>
<!DOCTYPE html>
<html>

<head>
	<meta http-equiv="Content-Language" content="en-us" />
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
	<meta name="color-scheme" content="light dark" />
<?php

		if(isset($incfile2)) { include_once $incfile2 ; }

		if (isset($page)) {
			$title = "Vahanak";
		} else {
			$title = "Vahanak";
		}

?>
	<title><?= $title; ?></title>
	<link rel="icon" type="image/svg+xml" href="/favicon.svg" />
	<link rel="alternate icon" href="/favicon.ico" sizes="any" />
	<link rel="apple-touch-icon" href="/apple-touch-icon.png" />

<link rel="stylesheet" type="text/css" href="<?= $loginAsset('/theme/css/kloxo-toast.css'); ?>"/>
<link rel="stylesheet" type="text/css" href="<?= $loginAsset('/theme/fonts/panel-fonts.css'); ?>"/>
<link rel="stylesheet" type="text/css" href="<?= $loginAsset('/theme/css/atlas.css'); ?>"/>
<link rel="stylesheet" type="text/css" href="<?= $loginAsset('/theme/css/atlas-login.css'); ?>"/>
<script src="<?= $loginAsset('/theme/js/kloxo-dialog.js'); ?>"></script>
<script src="<?= $loginAsset('/theme/js/kloxo-busy.js'); ?>"></script>
<script src="<?= $loginAsset('/theme/js/kloxo-toast.js'); ?>"></script>
<script src="<?= $loginAsset('/theme/js/atlas.js'); ?>"></script>

</head>

<body class="atlas atlas-login">

<table class="header">
	<tr>
		<td width="100%"><img style="margin:5px; padding:5px; height:50px" class="logo" src="<?php echo $logo_url; ?>" alt="hosting-logo"></td>
		<td><a href="https://kloxocp.invalid/work/" title="Go to Kloxo CP website"><img style="margin:5px; padding:5px; height:50px" class="logo" src="./images/kloxo.png" alt="Kloxo CP"></a></td>
	</tr>
</table>
<table class="content">
	<tr>
		<td width="50">&nbsp;</td>
		<td valign="middle" width="100%"><?php include_once $incfile; ?></td>
		<td width="50">&nbsp;</td>
	</tr>
</table>
</body>

</html>
<?php
		}
?>
