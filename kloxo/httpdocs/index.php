<?php

include_once "lib/html/displayinclude.php";

include_once "lib/redirect.php";

main_main();

function main_main()
{
	global $gbl, $login, $ghtml;

	initProgram();

	if ($login->getSpecialObject('sp_specialplay')->skin_name !== 'simplicity') {
		set_login_skin_to_simplicity();
	}

	header('Location: /display.php?frm_action=show');
}
