function fieldcheck(form)
{
	err=0;
	m1="Enter the Username.";
	m2="Enter the Password.";
	m3="Enter the Username & Password.";

	if(form.frm_clientname.value == "") { msg=m1; err=1; }

	if(form.frm_password.value == "") { msg=m2; err=1; }

	if(form.frm_clientname.value == "" && form.frm_password.value == "") { msg=m3; err=1; }

	if (err == 1) { 
		alert(msg); return false;
	} else {
		return true;
	}
}

function forgotfield(form)
{
	m1="Enter the Username.";
	m2="Enter the Email Id.";
	m3="Enter the Username & Email Id.";
	m4="Invalid Email Id.";

	if(form.frm_clientname.value == "") { msg=m1; err=1; }

	if(form.frm_email.value == "") { 
		msg=m2; err=1;
	} else {
		emailchk = emailcheck(form.frm_email.value);
	}

	if(form.frm_clientname.value == "" && form.frm_email.value == "") { msg=m3; err=1; }

	if (err == 1) { 
		alert(msg); return false;
	} else {
		return true;
	}
}

function ctrim(value) {
	return value.replace(/^\s+|\s+$/g,"");
}

(function () {
	var form = document.forms && document.forms.loginform;
	if (!form || !window.fetch) {
		return;
	}
	var busy = false;
	function ping() {
		if (busy || document.hidden) {
			return;
		}
		busy = true;
		fetch('/login/keep.php', { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j || j.ok !== true) {
					if (String(location.search).indexOf('login_form_expired') === -1) {
						location.replace('/login/?frm_emessage=login_form_expired');
					}
				}
			})
			.catch(function () {})
			.then(function () { busy = false; });
	}
	setInterval(ping, 4 * 60 * 1000);
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			ping();
		}
	});
	window.addEventListener('focus', ping);
})();

