<?php

chdir("..");
include_once "lib/html/displayinclude.php";

$kloxo_mr_version = $sgbl->__ver_full;

init_language();

$cgi_clientname = $ghtml->frm_clientname;
$cgi_class = $ghtml->frm_class;
$cgi_password = $ghtml->frm_password;
$cgi_forgotpwd = $ghtml->frm_forgotpwd;
$cgi_email = $ghtml->frm_email;

$cgi_token = $ghtml->frm_token;

$cgi_classname = 'client';

if ($cgi_class) {
	$cgi_classname = $cgi_classname;
}

$accountlist = array('client' => "Kloxo CP Account", 'domain' => 'Domain Owner', 'mailaccount' => "Mail Account");
$progname = $sgbl->__var_program_name;

if ($sgbl->is_this_slave()) {
	print("Slave Server\n");

	exit;
}

// Welcome text is optional. A missing/unreadable panel.sqlite or missing
// pdo_sqlite used to fatal here with display_errors=0 and leave only the
// header logos (no login form) after a broken fresh install.
$logfo = '';
$dbWarn = '';
try {
	$got = db_get_value("general", "admin", "login_pre");
	if (is_string($got) && $got !== '') {
		$logfo = $got;
	}
} catch (Throwable $e) {
	$dbWarn = $e->getMessage();
	if (function_exists('log_log')) {
		log_log('error', 'login welcome text: ' . $dbWarn);
	}
}
if ($logfo === '') {
	$logfo = class_exists('general', false) && method_exists('general', 'defaultLoginMessage')
		? (string) general::defaultLoginMessage()
		: '<p> Welcome to Vahanak </p><p>Use a valid username and password to gain access to the console. </p>';
}
// Legacy installs may still store <%programname%> in login_pre.
$logfo = str_replace('<%programname%>', 'Vahanak', $logfo);
if ($dbWarn !== '') {
	$logfo .= '<p style="color:#a00"><b>Panel database is not ready.</b> '
		. 'As root run <code>/opt/kloxo/init/php-cli.sh /opt/kloxo/bin/install/init-panel-db --sqlite-only</code> '
		. '(not bare <code>php</code> after PHP Used), then '
		. '<code>systemctl restart kloxo-php kloxo-web</code>.</p>';
}

if (!$cgi_forgotpwd) {
	require_once dirname(__DIR__) . '/lib/php/kloxo_login_session.php';
	kloxo_login_session_start();

	$loginNote = '';
	try {
		$loginNote = (string) $ghtml->print_message();
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', 'login print_message: ' . $e->getMessage());
		}
	}

	$loginToken = kloxo_login_token_ensure(); // security X7: bin2hex(random_bytes(16)), kept while the form stays open
?>
<!--- include start --->

<?php

	if ((isset($_SESSION['last_login_time'])) && (isset($_SESSION['num_login_fail']))) {
		$t = time();
		$s = $_SESSION['last_login_time'];
		$d = $t - $s;
		$n = $_SESSION['num_login_fail'];

		$m = $g_language_mes->__emessage['blocked'];
		$r = $g_language_mes->__emessage['blocked_remaining'];
		$blockedLabelJs = json_encode(
			trim((string) $m . ' ' . (string) $r),
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
		);
		if (!is_string($blockedLabelJs) || $blockedLabelJs === '') {
			$blockedLabelJs = '""';
		}

		if ($n == 5) {
			if (intval($t - $s) < intval(10*60)) {
				$msg = '
<div style="margin: 4px auto; width: 450px; padding: 4px; color: #000; background-color: #fdb; border: 1px solid #ccc">
<div id="countdown" align="center"></div>
<script>
	var countdown = document.getElementById("countdown");
	var blockedLabel = ' . $blockedLabelJs . ';
	//var totalTime = 600;
	var totalTime = ' . intval(600 - $d) . ';
	function pad(n) {
		return n > 9 ? "" + n : "0" + n;
	}
	var original = totalTime;
	function padMinute(n) {
		return original >= 600 && n <= 9 ? "0" + n : "" + n;
	}
	var interval = setInterval(function() {
		updateTime();
		if(totalTime == -1) {
			clearInterval(interval);
		//	return;
		//	self.location = self.location.href;
			self.location = "/login/";
		}
	}, 1000);

	function displayTime() {
		var minutes = Math.floor(totalTime / 60);
		var seconds = totalTime % 60;
		// textContent + json label (security UU4).
		countdown.textContent = blockedLabel + ": " + padMinute(minutes) + ":" + pad(seconds);
	}
	function updateTime() {
		displayTime();
		totalTime--;
	}
	updateTime();
</script>
</div>';
			} else {
				$_SESSION['num_login_fail'] = 0 ;
			}
		} else {
			$_SESSION['last_login_time'] = time();
		}
	} else {
		$msg="";
	}
?>

<div align="center">
	<div class="login">
		<div class="login-form">
		 	 <div align="center"><font size="5" color="red"><b> Login </b></font></div>
		 	 <br/>
<?php if ($loginNote !== '') { ?>
			<p class="login-note" role="alert"><?php echo htmlspecialchars($loginNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
<?php } ?>

		 	 <form name="loginform" action="/lib/php/" onsubmit="ctrim(this.frm_clientname.value) ; ctrim(this.frm_password.value) ; encode_url(loginform) ; return fieldcheck(this)" method="post">
		 		 <div class="form-block">
 		 		<div class="inputlabel">Username</div>
 		 		<input name="frm_clientname" type="text" class="inputbox" size="30"/>

 		 		<div class="inputlabel">Password</div>
	 		 		<input name="frm_password" type="password" class="passbox" size="30"/>
 			 		<br/>
	 		 		<input type="hidden" name="frm_token" value="<?php echo htmlspecialchars($loginToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"/>
	 		 		<div align="left"><input type="submit" class="button" name="login" value="Login"/></div>
				</div>
		 	 </form>
		</div>
		<div class="login-text">
			<div class="ctr"><img src="/theme/login/icon.gif" width="64" height="64" alt="security"/></div>
			<?=$logfo?>
			<a class="forgotpwd" href="javascript:document.forgotpassword.submit()"><font color="black"><u>Forgot Password?</u></a>
			<form name="forgotpassword" method="post" action="/login/">
			<input type="hidden" name="frm_forgotpwd" value="1"/>
			</form>

			<script>
				document.loginform.frm_clientname.focus();
			</script>
		</div>
		<div class="clr"></div>
	</div>
	<div style="margin: 4px auto; width: 200px; padding: 4px; color: #fff; background-color: #000">Kloxo CP <?php echo $kloxo_mr_version ?></div>
<?php echo $msg;?>

</div>

<div id="break"></div>

<?php
	if (if_demo()) {
		print("<div align='center'>");
		include_once "lib/demologins.php";
		print("</div>");
	}
} elseif ($cgi_forgotpwd == 1) {
?>

<div align="center">
	<div class="login">
		<div class="login-form">
			<div align="center"><font name=Verdana size=5 color=red><b> Forgot Password </b></font></div>
			<br/>

			<form name="sendmail" action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post">
				<div class="form-block">
				<div class="inputlabel">Username</div>
 		 		<input name="frm_clientname" type="text" class="inputbox" size="30"/>

 		 		<div class="inputlabel">Email</div>
	 		 		<input name="frm_email" type="text" class="passbox" size="30"/>
 			 		<br/>
 			 		<input type="hidden" name="frm_forgotpwd" value="2"/>
	 		 		<div align="left"><input type="submit" class="button" name="forgot" value="Send"/></div>
				</div>
			</form>
		</div>
		<div class="login-text">
		<div class="ctr"><img src="/theme/login/icon1.gif" width="64" height="64" alt="security"/></div>
			<p>Welcome to Vahanak</p>
			<p>Use a valid username and email to get password.</p>
			<br/>
			<a class=forgotpwd href="javascript:history.go(-1);"><font color="black"><u>Back to login</u></a>
		</div>

		<script>
			document.sendmail.frm_clientname.focus();
		</script>

		<div class="clr"></div>
	</div>
	<div style="margin: 4px auto; width: 200px; padding: 4px; color: #fff; background-color: #000">Kloxo CP <?php echo $kloxo_mr_version ?></div>
</div>

<div id="break"></div>

<?php
} elseif ($cgi_forgotpwd == 2) {
	$progname = $sgbl->__var_program_name;
	$cprogname = ucfirst($progname);

	$cgi_clientname = $ghtml->frm_clientname;
	$cgi_email = $ghtml->frm_email;


	htmllib::checkForScript($cgi_clientname);
	$classname = $ghtml->frm_class;

	if (!$classname) {
		$classname = getClassFromName($cgi_clientname);
	}

	if ($cgi_clientname != "" && $cgi_email != "") {
		// Rate-limit forgot-password by client IP (security N17).
		$ip = isset($_SERVER['REMOTE_ADDR']) ? preg_replace('/[^0-9a-fA-F.:]/', '', (string) $_SERVER['REMOTE_ADDR']) : '';
		$rlDir = (isset($sgbl->__path_program_root) ? rtrim((string) $sgbl->__path_program_root, '/') : '/opt/kloxo')
			. '/log/pwreset';
		if ($ip !== '' && !is_dir($rlDir)) {
			@mkdir($rlDir, 0750, true);
		}
		$rlFile = ($ip !== '' && is_dir($rlDir)) ? ($rlDir . '/' . hash('sha256', $ip) . '.rl') : '';
		if ($rlFile !== '' && is_file($rlFile)) {
			$last = (int) @file_get_contents($rlFile);
			if ($last > 0 && (time() - $last) < 300) {
				$ghtml->print_redirect("/login/?frm_emessage=nouser_email");
				return;
			}
		}
		if ($rlFile !== '') {
			@file_put_contents($rlFile, (string) time());
		}

		// Whitelist table name (class) and bind nname via getRows — no string SQL.
		$tablename = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $classname);
		$cgi_clientname = (string) $cgi_clientname;
		$cgi_email = (string) $cgi_email;
		if ($tablename === '' || $cgi_clientname === '' || !preg_match('/^[A-Za-z0-9._@-]{1,64}$/', $cgi_clientname)) {
			$ghtml->print_redirect("/login/?frm_emessage=nouser_email");
		} else {
			$rawdb = new Sqlite(null, $tablename);
			$email = $rawdb->getRows('nname', $cgi_clientname);

			if ($email && isset($email[0]['contactemail'])
				&& hash_equals((string) $email[0]['contactemail'], $cgi_email)) {
				$rndstring = randomString(8);
				if (!function_exists('kloxo_password_hash')) {
					$ghtml->print_redirect("/login/?frm_emessage=nouser_email");
					return;
				}
				$pass = kloxo_password_hash($rndstring);
				if (!is_string($pass) || $pass === '') {
					$ghtml->print_redirect("/login/?frm_emessage=nouser_email");
					return;
				}

				// Bound update via setRow (security Y8) — nname already regex-validated;
				// password is a generated Argon2id hash, not user input.
				$rawdb->setRow('nname', $cgi_clientname, array(
					'nname' => $cgi_clientname,
					'password' => $pass,
				));
				$mailto = $email[0]['contactemail'];
				$name = "$cprogname";
				$email = "Admin";

				$cc = "";
				$subject = "$cprogname Password Reset Request";
				$message = "\n\n\nYour password has been reset to the one below for your $cprogname login.\n";
				$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
				$message .= "The Client IP address which requested the Reset: {$ip}\n";
				$message .= 'Username: ' . $cgi_clientname . "\n";
				$message .= 'New Password: ' . $rndstring . '';

				lx_mail(null, $mailto, $subject, $message);

				$ghtml->print_redirect("/login/?frm_smessage=password_sent");

			} else {
				$ghtml->print_redirect("/login/?frm_emessage=nouser_email");
			}
		}
	}
}
?><!--- include end --->
