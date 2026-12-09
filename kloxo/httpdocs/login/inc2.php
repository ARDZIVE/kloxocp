<?php
	include_once "../lib/redirect.php";

	$page = 'Login';
?>

	<!-- Styling is the Atlas sign-in card only (index.php loads the Atlas stylesheets);
	     the old login skin is deliberately not loaded. -->

	<script src="<?= $loginAsset('/theme/js/kloxo-dialog.js'); ?>"></script>
	<script src="<?= $loginAsset('/theme/js/login.js'); ?>"></script>
	<script src="<?= $loginAsset('/theme/js/preop.js'); ?>"></script>
	<script src="<?= $loginAsset('/theme/js/lxa.js'); ?>"></script>
