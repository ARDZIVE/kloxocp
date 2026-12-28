<?php

/*
	REMARK:
	- [%_server_%] - translate to current server (example: localhost)
	- [%_loginas_%] - translate to current user login (example: admin)
	- [%_client_%] - translate to current client of user login (example: tester)
	- [%_mailaccount_%] - translate to current user login (example: admin@domain.com)
	- [%_program_%] - translate kloxo
	- [%_programname_%] - translate Kloxo CP
	- [%_domain_%] - translate to current domain (example: domain.com)
*/

$__emessage['token_not_match'] = 'Login token mismatch. Sign in again.';
//$__emessage['blocked'] = 'Your IP address is blocked.';
$__emessage['blocked'] = 'Your IP address is blocked.';
$__emessage['blocked_remaining'] = 'Wait until';
$__emessage['no_server'] = 'Could not connect to the server.';
$__emessage['set_emailid'] = 'Set a valid email address.';
$__emessage['no_socket_connect_to_server'] = 'Cannot reach server [%s] on port 7779.';
$__emessage['restarting_backend'] = 'Backend restarting. Try again in 30 seconds.';
$__emessage['quota_exceeded'] = 'Quota exceeded for [%s].';
$__emessage['license_no_ipaddress'] = 'License has no entry for IP [%s].';
$__emessage['ssh_root_password_access'] = 'Root SSH password login is still enabled.';
$__emessage['already_exists'] = '[%s] already exists.';
$__emessage['lxguard_not_configured'] = 'LxGuard is not configured on this server.';
$__emessage['root_cannot_extract_to_existing_dir'] = 'Choose a new directory name to extract into.';
$__emessage['no_imagemagick'] = 'ImageMagick is not installed (apt install imagemagick).';
$__emessage['cannot_control_critical_service'] = 'Cannot stop or disable panel service [%s].';
$__emessage['rspamd_switch_program_only'] = 'Change Rspamd only in Switch Program.';
$__emessage['cannot_disable_rspamd_while_mail_enabled'] = 'Turn off POP3/IMAP and SMTP before disabling Rspamd.';
$__emessage['spam_filter_switch_program_only'] = 'Spam filter is controlled in Switch Program only.';
$__emessage['warn_license_limit'] = 'Near license limit for [%s].';
$__emessage['file_already_exists'] = 'File [%s] already exists.';
$__emessage['contact_set_but_not_correct'] = 'Contact email is not a valid address.';
$__emessage['contact_not_set'] = 'Contact email is not set.';
$__emessage['you_have_unread_message'] = 'You have [%s] unread message(s).';
$__emessage['you_have_unread_ticket'] = 'You have [%s] unread ticket(s).';
$__emessage['security_warning'] = 'Change the default admin password now.';
$__emessage['mail_setup_required'] = 'Set admin email and a dotted mail hostname.';
$__emessage['got_error_from_ur_end'] = 'Could not reach the panel backend. Try again.';
$__information['client_updateform_mailsetup_title'] = "Mail Setup";
$__information['client_updateform_mailsetup_pre'] = "<p>These fields are required for panel mail (welcome messages, tickets, watchdog alerts).</p>" .
	"<ul><li><b>Email Address</b> — your real inbox; used as the From address when notifying customers and as the destination for system alerts.</li>" .
	"<li><b>Mail Server Hostname</b> — a dotted FQDN such as <code>mail.example.org</code> or <code>server.yourdomain.com</code> (not an IP and not a short name like <code>srv</code>). It is stored as the server FQDN and written to <code>/etc/mailname</code> when possible.</li></ul>";
$__emessage['ssh_port_not_configured'] = 'SSH port is not set. Change it under SSH Configure.';
$__emessage['system_is_updating_itself'] = 'Update in progress. Changes are locked briefly.';
$__emessage['system_is_locked'] = 'Another change is still running. Wait, then retry.';
$__emessage['system_is_locked_by_u'] = 'Your change is still running. Wait, then retry.';
$__emessage['smtp_server_not_running'] = 'SMTP is not running. Panel mail will not send.';
$__emessage['template_not_owner'] = 'You are not the owner of this template.';
$__emessage['ipaddress_changed_amidst_session'] = 'IP changed during session. Sign in again.';
$__emessage['more_than_one_user'] = 'More than one login is active on this account.';
$__emessage['login_error'] = 'Login failed.';
$__emessage['file_exists'] = 'File(s) [%s] already exist. Not pasted.';
$__emessage['cannot_unzip_in_root'] = 'Unzip into a subdirectory, not the root.';
$__emessage['nouser_email'] = 'Email does not match the user contact address.';
$__emessage['session_expired'] = 'Session expired.';
$__emessage['e_password'] = 'Password incorrect.';
$__emessage['is_demo'] = '[%s] is disabled in the demo.';
$__emessage['user_create'] = 'Could not create user [%s]. Try another name.';
$__emessage['switch_done'] = 'Server switch started. You will get mail when done.';
$__emessage['mis_changed'] = 'Display settings saved.';
$__emessage['password_sent'] = 'Password reset and sent.';
$__emessage['added_successfully'] = '[%s] added.';
$__emessage['updated_successfully'] = '[%s] saved.';
$__emessage['readipaddress_done_successfully'] = 'Re Read IPaddress done successfully.';
$__emessage['traceroute_completed'] = 'Trace to [%s] complete.';
$__emessage['deleted_successfully'] = '[%s] deleted.';
$__emessage['update_failed'] = 'Update failed: [%s]';
$__emessage['enabled_successfully'] = '[%s] enabled.';
$__emessage['disabled_successfully'] = '[%s] disabled.';
$__emessage['restarted_successfully'] = '[%s] restarted.';
$__emessage['file_uploaded'] = 'File uploaded.';
$__emessage['file_zipped'] = 'Saved in __zip: [%s]';
$__emessage['upload_file_too_large'] = 'File over 64 GB. Use scp/SFTP into __backup or Upload (ftp), then Restore From File.';
$__emessage['upload_failed_use_scp'] = 'Upload failed. If the folder is not writable: as root chown -R lxlabs:lxlabs the client __backup. Large/Kloxo-MR archives: scp into __backup, then Restore From File.';
$__emessage['upload_saving_refresh'] = 'Large upload: server is still saving into __backup. Keep this tab open — File Manager opens when done.';
$__emessage['first_add_some_autoresponders'] = 'First add some autoresponders.';
$__emessage['restore_started'] = 'Restore started in the background.';
$__emessage['restore_completed'] = 'Restore completed.';
$__emessage['restore_started'] = 'Restore started. You can leave this page; progress stays on Backup / Restore.';
$__emessage['restore_failed'] = 'Restore failed: [%s]';
$__emessage['ufw_rule_added'] = 'Firewall rule added: [%s]';
$__emessage['ufw_rule_updated'] = 'Firewall rule updated: [%s]';
$__emessage['ufw_rule_updated_suspended'] = 'Suspended rule updated: [%s]';
$__emessage['ufw_rule_suspended'] = 'Firewall rule suspended: [%s]';
$__emessage['ufw_rule_unsuspended'] = 'Firewall rule enabled: [%s]';
$__emessage['ufw_rule_deleted'] = 'Firewall rule deleted: [%s]';
$__emessage['ufw_rules_deleted'] = 'Firewall rules deleted: [%s]';
$__emessage['ufw_enabled'] = 'UFW firewall enabled.';
$__emessage['update_uptodate'] = 'Kloxo CP is up to date ([%s]).';
$__emessage['update_available'] = 'A new version is available: [%s]. Press Update Now to install it.';
$__emessage['update_started'] = 'Updating Kloxo CP from [%s] in the background.';
$__emessage['update_rollback_started'] = 'Rolling the panel back from [%s] in the background. Sites, mail, and accounts stay as they are.';
$__emessage['update_autosaved'] = 'Nightly automatic updates: [%s].';
$__emessage['ufw_disabled'] = 'UFW firewall disabled.';
$__emessage['ufw_defaults_set'] = 'UFW defaults set: [%s]';
$__emessage['f2b_banned'] = 'Banned: [%s]';
$__emessage['f2b_whitelisted'] = 'Whitelisted: [%s]';
$__emessage['f2b_unwhitelisted'] = 'Removed from whitelist: [%s]';
$__emessage['f2b_unbanned'] = 'Unbanned: [%s]';
$__emessage['f2b_unbanned_all'] = 'All Fail2Ban bans cleared.';
$__emessage['f2b_jail_enabled'] = 'Jail enabled: [%s]';
$__emessage['f2b_jail_disabled'] = 'Jail disabled: [%s]';
$__emessage['f2b_jail_updated'] = 'Jail updated: [%s]';
$__emessage['f2b_settings_saved'] = 'Fail2Ban settings saved.';
$__emessage['f2b_reloaded'] = 'Fail2Ban reloaded: [%s]';
$__emessage['log_retention_saved'] = 'Log retention saved.';
$__emessage['log_retention_cleaned'] = 'Log retention saved; old log files deleted now: [%s]';
$__emessage['logwatch_settings_saved'] = 'LogWatch settings saved.';
$__emessage['logwatch_report_emailed'] = 'LogWatch report emailed: [%s]';
$__emessage['logwatch_no_mailto'] = 'Set a To Email in LogWatch settings first.';
$__emessage['logwatch_no_report'] = 'No LogWatch report found yet.';
$__emessage['logwatch_no_sendmail'] = 'sendmail is not available on this server.';
$__emessage['logwatch_mail_failed'] = 'Could not email LogWatch report: [%s]';
$__emessage['logwatch_not_installed'] = 'LogWatch is not installed.';
$__emessage['logwatch_backend_failed'] = 'Could not reach the backend for LogWatch.';
$__emessage['logwatch_failed'] = 'LogWatch failed: [%s]';
$__emessage['backup_has_been_scheduled'] = 'Backup started in the background.';
$__emessage['backup_scheduled'] = 'Backup scheduled. It will run in the background when the server load is low. An email is sent to the account address when it finishes.';
$__emessage['backup_completed'] = 'Backup completed.';
$__emessage['backup_failed'] = 'Backup failed: [%s]';
$__emessage['update_scheduled'] = 'Update started in the background.';
$__emessage['restore_has_been_scheduled'] = 'Restore started in the background.';
$__emessage['same_dns'] = 'Master and slave cannot be the same server.';
$__emessage['user_exists'] = 'User [%s] already exists.';
$__emessage['mysql_error'] = 'Database error: [%s]';
$__emessage['this_domain_does_not_resolve_to_this_ip'] = 'Domain does not resolve to this IP.';
$__emessage['dns_conflict'] = 'DNS conflict: [%s]';
$__emessage['add_without_www'] = 'Add the apex domain only (www is added automatically).';
$__emessage['could_not_connect_to_db'] = 'Could not connect to the database.';
$__emessage['e_no_dbadmin_entries'] = 'No database administrator is configured.';
$__emessage['please_add_one_domain_for_owner_mode'] = 'Add at least one domain first.';
$__emessage['e_no_dbadmin_entries_admin'] = 'Add a database admin under the server first.';
$__emessage['mail_server_name_not_set'] = 'Mail server hostname is not set.';
$__emessage['dns_template_inconsistency'] = 'DNS template does not match the server setup.';
$__emessage['adding_cron_failed'] = 'Cron add failed: [%s]';
$__emessage['se_submit_running_background'] = 'Search submission running in the background.';
$__emessage['err_no_dns_template'] = 'Add a DNS template before adding a domain.';
$__emessage['certificate_key_file_empty'] = 'Certificate and key are empty. Create or upload them first.';
$__emessage['document_root_may_not_contain_spaces'] = 'Document root must not contain spaces.';

$__emessage['switch_program_not_set'] = 'Select services in Switch Program.';
$__emessage['phptype_not_set'] = 'Select a PHP type in Webserver Configure.';

$__emessage['phpini_not_set_pserver'] = 'Update PHP Configure for this server.';
$__emessage['phpini_not_set_client'] = 'Update PHP Configure for this client.';


$__emessage['session_timeout'] = 'Session timeout.';
$__emessage['page_token_expired'] = 'This page was open too long. It has been reloaded. Press the button again.';

// ------------------------ //

$__information['ndskshortcut_list__pre'] = "<p>You can add a page in kloxo to the favorites, by clicking on the <b>add to favorites</b>link on <b>that particular page</b>.</p>".
	"<p>Each shortcut has a parameter called <b>Sort Id</b>.</p>".
	"<p>By setting a suitable <b>sort id</b> to each of the link and then sorting the entire list by <b>sort id</b>, you can arrange the list in any manner you want.</p>".
	"<p>The tool bar list on the top will reflect the exact way in which this particular list is sorted.<p>";

$__information['sshauthorizedkey_addform_lxlabs_pre'] = "<p>This will add lxlabs ssh key to your authorized keys, which will allow support personnel ".
	"to login to your server without password.</p>".
	"<p>It is recommended that you do this if you have opted for assistance from your provider.</p>";

$__information['lxguardhitdisplay_list__pre'] = "<p>This is the list of blocked/allowed connections.</p>";

$__information['rawlxguardhit_list__pre'] = "<p>This is the list of raw connections. ".
	"This is primarily useful to trace an IP if you know the user account.</p>".
	"<p>For instance, your own customers trying to login to the server, if they attempt too many times, will get blocked.</p>".
	"<p>This page has an <b>advanced search</b> where you can search the list by the <b>user login</b>, ".
	"and thus you will be able to find out the client's ipaddress, which you can remove from the main connections page.</p>";

$__information['lxguardwhitelist_addform__pre'] = "<p>It is recommended that you use the <b>whitelist</b> button on top of ".
	"the <url:a=list&c=lxguardhitdisplay>Connections Page</url>, to whitelist an Ipaddress.</p>".
	"<p>Manually entering the IP is bound to lead to spelling mistakes, and you will be left confused.</p>".
	"<p>If you are entering your IP here, please double check that it is correct.</p>";

$__information['login_pre'] = "<p> Welcome to <%programname%>  </p>".
	"<p>Use a valid username and password to gain access to the console. </p>";

$__information['tickethistory_addform__pre'] = "<p>You can use &#91quote&#93 &#91/quote &#93 to quote some text, which will shown properly formatted.</p>".
	"<p>You can also use &#91code&#93 &#91/code&#93 for code snippets, and &#91b&#93 &#91/b&#93 for bold.</p>";

$__information['sshconfig_updateform_update_pre'] = "<p>It is recommended that you completely disable password based access to this server, ".
	"and instead use the <url:goback=1&a=list&c=sshauthorizedkey>ssh authorization key manager</url> to allow specific people to access without password.</p>".
	"<p>In any case, make sure you disable password based root access to this server.</p>";

$__information['all_dns_list__pre'] = "<p>This is the list of every dns created by your VPS owners.</p>".
	"<p>Click <url:o=general&a=updateform&sa=reversedns>[here]</url> to configure DNS servers so that all your customers can use it.</p>".
	"<p>Kloxo CP's DNS manager allows a VPS owner to create DNS directly in Kloxo CP itself, and the data will be saved on the VPS vendor's servers.</p>".
	"<p>In other words, it allows you to host your vps customer's DNS on your servers.</p>";

$__information['actionlog_list__pre'] = "<p>Action log records all the actions executed on a client or a vps. ".
	"The important thing you should note is that the auxiliary id of the person logged in is properly recorded here.</p>".
	"<p>So you should never give out the main account to anyone, instead create <url:a=list&c=auxiliary> auxiliary identities </url>for each of your staff.</p>";

$__information['sshauthorizedkey_list__pre'] = "<p>Please note, the ~/.ssh/authorized_keys2 file has been deprecated as of openssh version 3, ".
	"and so only the ~/.ssh/authorized_keys file is managed.</p>".
	"<p>These are the ssh keys from the machines which can login to this server without providing password. Make sure you keep this list trimmed.</p>";

$__information['updateform_forcedeletepserver_pre'] = "<p>Force delete Server just removes the server from Kloxo CP's database.</p>".
	"<p>This is useful if the server has been completely removed is no longer accessible.</p>";

$__information['allowedip_addform__pre'] = "<p>This is only meant for blocking access to the control panel, and will not block access to the actual resource. ".
	"You can add an IP of the form <b>192.168.1.*</b>  denote a range.</p>".
	"<p>That is, instead of providing a number, you can use <b>*</b>  to represent the entire range. ".
	"You can also add individual IPs of the form 192.168.1.2.</p>".
	"<p>Please note that the dotted notation is necessary, and you have to provide all the 4 fields. ".
	"If you want to allow everyone, remove all the allowed IPs, or provide <b>*.*.*.*</b>.</p>".
	"<p>Other IP notations are not supported at this point.</p>";

$__information['blockedip_addform__pre'] = "<p>This is only meant for blocking access to the control panel, and will not block access to the actual resource.".
	"This is the list of blocked IPAddresses.</p>".
	"<p>The IP notation is the same as that of 'Allowed IP'.</p>".
	"<p>You should add blocked ips only if the allowed ip list is empty. ".
	"If allowed ip list is non-empty then, automatically all ips not listed are denied.</p>";

$__information['general_updateform_portconfig_pre'] = "<p>This page is primarily meant to configure the ports of Kloxo CP.</p>".
	"<p>Leave the fields blank to revert to default ports. Need restart panel with <b>sh /script/restart</b> if auto restart failed.</p>".
	"<p>Run '<b>sh /script/defaultport; sh /script/restart</b>' and the ports will be reset to the default.</p>".
	"<p>Choose <b>kloxo.exe</b> if need low memory usage for panel itself.</p>".
	"<p><b>Login Message</b> is the welcome text on the sign-in page; changing only that does not restart the panel.</p>";

$__information['lxbackup_updateform_schedule_conf_pre'] = "<p>Please note that only the scheduled backups, that is, ".
	"backups that start with the name <b>kloxo-scheduled-</b>, will be rotated.</p>".
	"<p>If you create your own backup with your own name, they won't be rotated.</p>".
	"<p>So if you want a manually created backup to be rotated, provide the initial string as <b>kloxo-scheduled-</b>.</p>";

$__information['updateform_ssl_kloxo_pre'] = "<p>This will set the ssl certificate for Kloxo CP as this particular certificate.</p>".
	"<p>Make sure you restart Kloxo CP after you set it here.</p>";

$__information['updateform_ssl_authorized_keys_pre'] = "<p>These are the SSH keys from the machines which are authorized to login to ".
	"your account without supplying the password.</p>".
	"They are kept as 1 per line. You can add the keys to the machines you want to have password-less access to this machine.</p>".
	"<p>You should also keep this file trimmed so as to reduce the chances of unwanted people logging in.</p>";

$__information['general_updateform_selfbackupconfig_pre'] = "<p>This is primarily meant to configure the remote backup of ".
	"the master database and nothing else.</p>".
	"<p>The database dump is taken everyday and is saved in a local folder in this machine. ".
	"If an ftp account is configured here, the file will be uploaded to the machine.</p>".
	"<p>This is mainly useful in large cluster setup where the failure of master can have much larger impacts.</p>";

$__information['ufwfirewall_show__pre'] = "<p>Manage <b>UFW</b> port rules on this host (enabled by default at install). Use the toolbar to <b>Refresh</b>, <b>Add Rule</b>, or <b>Delete</b> selected rows. Edit, suspend, or delete a rule from the row icons. Advanced Search filters by action, protocol, port, source, or comment. IPv4 and IPv6 pairs are shown as one row. Deny/reject of panel ports and deleting the last panel-port allow are refused. Changes run as root through kloxo-backend.</p>";
$__information['ufwfirewall_updateform_ufwenable_pre'] = "<p>Enable UFW (install does this by default). Panel ports and common service ports are allowed first.</p>";
$__information['ufwfirewall_updateform_ufwdisable_pre'] = "<p>Disable UFW on this server. Existing rules stay on disk and apply again when you re-enable.</p>";
$__information['ufwfirewall_updateform_ufwdefaults_pre'] = "<p>Set UFW default policies for incoming and outgoing traffic (allow, deny, or reject).</p>";
$__information['ufwfirewall_updateform_addrule_pre'] = "<p>Add an allow, deny, or reject rule. Port is a number, list, or range. From address may be blank (any), an IPv4 address, or IPv4/CIDR.</p>";
$__information['ufwfirewall_updateform_editrule_pre'] = "<p>Edit a numbered UFW rule on this page (replace = delete then add). Port is a single number or range. The last allow for panel ports 7777/7778 may only be edited to another allow that still covers that panel port.</p>";
$__information['ufwfirewall_updateform_deleterule_pre'] = "<p>Delete a numbered UFW rule. The last allow for panel ports 7777/7778 cannot be deleted.</p>";
$__information['fail2ban_show__pre'] = "<p>Jails are the situations Fail2Ban watches. Turn one on or off with play/pause, or edit its limits with the pen. A jail can only run when its program is installed and its log exists. Use the other beige tabs for <b>Banned IPs</b>, <b>Whitelist</b>, and <b>Recent Activity</b>. Changes are checked with <code>fail2ban-client -t</code> and rolled back if Fail2Ban refuses them.</p>";
$__information['fail2ban_show_banned_pre'] = "<p>Addresses currently banned by Fail2Ban (nftables, not the UFW rule list). Unban one row, or Unban All from the toolbar. Use <b>Ban IP</b> to ban an address by hand.</p>";
$__information['fail2ban_show_whitelists_pre'] = "<p>Whitelisted addresses are never banned. Loopback is required and cannot be removed. Use <b>Add</b> to add one address or CIDR, or edit the full list under <b>Settings</b>.</p>";
$__information['fail2ban_show_activity_pre'] = "<p>Recent bans and unbans from the Fail2Ban log on this host.</p>";
$__information['fail2ban_updateform_ban_pre'] = "<p>Ban an address by hand in one of the running jails.</p>";
$__information['fail2ban_updateform_whitelist_pre'] = "<p>Add one IPv4/IPv6 address or CIDR to the Fail2Ban whitelist. Whitelisted addresses are never banned. Your current address is prefilled when the panel can see it. The <b>Whitelist</b> tab lists every entry.</p>";
$__information['fail2ban_updateform_settings_pre'] = "<p>Defaults for all jails: how many failures within the find time cause a ban, and how long the ban lasts. Whitelist IPs (one per line) are never banned — or add a single address from the <b>Whitelist</b> tab.</p>";
$__information['fail2ban_updateform_editjail_pre'] = "<p>Turn a jail on or off and give it its own limits. Empty values use the defaults from Settings.</p>";

// Shown once at the top of Security → LogWatch (forms are embedded on show).
$__information['logwatch_show__pre'] = "<p><b>LogWatch</b> summarises system logs (SSH, mail, web, auth, and more) into a scheduled report.</p>".
	"<p>To <b>activate</b> it, tick <b>Enable LogWatch (starts the scheduled reports)</b> and click <b>Update</b>. ".
	"Until that box is checked, no reports are generated — even if Mail Reports is on.</p>".
	"<p>Fine-tune what each report contains with <b>Detail Level</b> (Low / Med / High) and <b>Report Range</b> ".
	"(Yesterday, Today, All, or Last 7 days). Higher detail and wider ranges make longer reports.</p>".
	"<p>For email delivery, leave <b>Mail Reports</b> checked and set a real <b>To Email</b> (and optional <b>From Email</b>). ".
	"Frequency, hour, format, and retention (further down the form) control when reports run and how long they are kept under <code>/var/log/logwatch/</code>.</p>";

$__information['logwatch_updateform_emaillast_pre'] = "<p>Send the newest saved report under <code>/var/log/logwatch/</code> to the <b>To Email</b> from the settings above. ".
	"Works even when Mail Reports is off. Set a real To Email first if it is still blank or only <code>root</code>.</p>";

$__information['lxguard_updateform_update_pre'] = "<p>Lxguard protects you against brute force attacks by monitoring the ssh and ftp log messages, ".
	"and blocking ipaddresses that have too many failed attempts at logging into the server.</p>".
	"<p>Lxguard is <b>default turned on</b>, and will automatically block hosts, and <b>cannot be turned off</b>.</p>".
	"<p>You can configure Lxguard by specifying the <b>threshold of failed attempts</b> or by adding certain ipaddresses to the whitelist.</p>".
	"<p>If an IP is found in the whitelist, it won't be blocked, even if it has crossed the threshold of failed attempts.</p>".
	"<p>To remove the warnings you get about Lxguard please click on the agreement checkbox below. </p>";

$__information['custombutton_addform__pre'] = "<p>In 'URL', you can use %nname%, which will be substituted with the name of the client.</p>".
	"<p>You can use %default_domain% for the default domain of the client.</p>";

$__information['updateform_download_config_pre'] = "<p>Normally, when downloading files, the master creates a temporary session, ".
	"and then redirects the browser directly to the slave.</p>".
	"<p>This is to save the bandwidth, since otherwise, the files are pointlessly have to go through the master.</p>".
	"<p>If you enable this, Kloxo CP will instead route the file via the master itself.</p>".
	"<p>This is useful if you have given private ips for slaves, and the slaves are not accessible from the outside world.</p>";

$__information['updateform_login_options_pre'] = "<p>These login options apply to <b>every account</b> on this panel, clients included; clients cannot change them.</p><p><b>Note:</b> session timeout cannot be less than 100 and if less, will be automatically set to 100.</p>";

$__information['resourceplan_show__pre'] = "<p><b>Note:</b> ".
	"If you change the values here, every account that uses this plan will be updated with the new values.</p>".
	"<p>Click <url:a=updateForm&sa=description>[here]</url> to see the accounts configured on this plan.</p>";

$__information['resourceplan_addform__pre'] = "<p>You can set 'Resource Plan' here and then create client based on it.</p>".
	"<p>Note: for 'Number Of FastCGI Children', 'Unlimited' equal to '4'</p>";

$__information['lxbackup_show__pre'] = "<p><b>A backup is a copy of this account</b> (for admin: everyone under you). It is not a copy of the whole server. The other machine must already have [%_programname_%] installed.</p>".
	"<p><b>Saved:</b> panel records, website files, mail folders, customer databases, DKIM keys, Let's Encrypt files, and (admin) the mail database. Hostname, IPs, Switch Program and PHP versions are recorded so restore can apply them.</p>".
	"<p><b>Not saved:</b> the panel itself, UFW, Fail2Ban, panel SSL, the recovery password.</p>".
	"<p><b>Before you backup</b> (also on the Schedule Backup form): if you will restore on another server, match Switch Program (web, DNS, mail) and install the same PHP versions there first.</p>".
	"<p><b>After restore</b> (also on Restore From File): web, DNS, mail, DKIM, certificates and DNS IPs are applied automatically. Last Restore Status lists anything still for you.</p>".
	"<p><b>You may still need to:</b></p>".
	"<ol>".
	"<li>Point nameservers at this server at the registrar (when the IP changed).</li>".
	"<li>Set Switch Program to match the backup if it was different, then sites are already rebuilt.</li>".
	"<li>Install a missing PHP version on Webserver Configure and re-apply PHP Selected.</li>".
	"<li>Redo UFW, Fail2Ban, panel SSL and the recovery password if you had customised them.</li>".
	"</ol>".
	"<p>Same server, same IP and programs: restore is enough. A failed backup or restore is reported instead of a half-done archive.</p>";

$__information['lxbackup_updateform_backup_pre'] = $__information['lxbackup_show__pre'];

$__information['lxbackup_updateform_restore_from_file_pre'] = "<p>Pick the archive with the folder icon, then <b>Start Restore Process</b>. Upload the file first (Upload tab, HTTP, or FTP) if it is not already in File Manager. FTP restore is a poor choice for a large archive.</p>".
	$__information['lxbackup_show__pre'];

$__information['lxbackup_updateform_restore_from_ftp_pre'] = $__information['lxbackup_updateform_restore_from_file_pre'];

$__information['phpini_updateform_edit_admin_pre'] = "<p>Installing PHP modules (like xcache/ioncube/zend/suhosin) rpm via yum. Installing these modules depend on php branch and version installed on system.</p>" .
	"<p>If using 'php-branch' in 'php used' and using php53u, install the matching phpX.Y module with apt (Webserver Configure > Multiple PHP) and run 'php -m'.</p>" .
	"<p>Ask to <a href='https://kloxocp.invalid' target='_blank'>forum</a> to know how to install php extension for 'multiple php'. Generally, using 'sh /script/phpm-extension-installer'.</p>" .
	"<p>Click <url:o=serverweb&a=show>[here]</url> to install another php for 'Multiple PHP'.</p>" .
	"<p><b>Note:</b></p>" .
	"<ul>" .
		"<li>for enable 'multiple php' need install php52m, php53m, php53m, php54m, php55m and php56m with 'sh /script/phpm-installer php53m' (example for php53m)</li>" .
		"<li>for shared-hosting, better install all phpXYm series</li>" .
		"<li>Format for 'multiple php ratio' is 'a:b:c:d' where 'a' for php52m, 'b' for php53m, 'c' for php54m and 'd' for php55m</li>" .
	"</ul>" .
	"</p>" .
	"<p>In domain-level, appear 'web selected' and 'php selected' (if enable 'multiple php').</p>" .
	"<p>For web proxy (example: nginx-proxy), select 'front-end' mean execute process in nginx (rewrite rule in .htaccess may not work).</p>";

$__information['client_updateform_wall_pre'] = "<p><b>Note:</b> The Message will only be sent to your direct children (one level, ".
	"including this account) who has a contact email set.</p>";

$__information['ffile_updateform_upload_pre'] = "<p>If you want to upload multiple files/directories, zip them up and upload; ".
	"you can unzip the archives from inside the file manager.</p>";

$__information['dskshortcut_a_list__pre'] = "<p>To add a page to the favorites, click on the <b>add to favorites</b> link that appears on the top right.</p>".
	"<p>You can click on a favorite in the list below and change its name to something more personally recognizable.</p>".
	"<p>You can click on the <b>description</b> header, and the list will be sorted by that field, and then refresh the entire frame.</p>".
	"<p>The actual favorite list on the left panel will exactly reflect the order that's visible here.</p>";

$__information['ticketconfig_updateform_ticketconfig_pre'] = "<p>The <b>HelpDesk URL</b> is a link to your own HelpDesk; when set, the Ticket button opens it instead of the HelpDesk built into the panel.</p>".
	"<p>The mailgate is an account from which Kloxo CP will download mails at particular intervals, ".
	"and will be parsed and added to the helpdesk.</p>".
	"<p>When sending out mails, Kloxo CP will send the mails as originating from the address you configure. ".
	"The address is of the form <b>account@domain.com</b>. Server is the pop server from which to download the mail.<b>server.com</b>.</p>".
	"<p>If you check the <b>use ssl</b> box, then the mail will be downloaded over pop3-ssl, at port 995. ".
	"It is always recommended that you use ssl, but you will need to make sure that the remote mail serer does support pop3-ssl service at port 995.</p>";

$__information['updateform_mysqlpasswordreset_pre'] = "<p>This should only be used if you have lost the MySQL database root password.</p>".
	"<p>In normal circumstances, you can change the password by clicking <url:a=list&c=dbadmin>[here]</url> (database admin).</p>".
	"<p>Please be patient as this will take a while to finish. This will reset the mysql root password by running it with the skip-grant-tables option.</p>".
	"<p>If this doesn't work, please login through ssh and run '<b>sh /script/reset-mysql-root-password</b>'.</p>";

$__information['updateform_pserver_s_pre'] = "<p>This is the Server Pool for this reseller.</p>".
	"<p>This shows the list of servers that this reseller can use when creating a client.</p>".
	"<p>That is, when creating a new customer, this reseller will be able to assign the servers in this list to him.</p>";

$__information['general_updateform_disableper_pre'] = "<p>This is the percentage of usage at which the account will be disabled.</p>".
	"<p>The normal value is 110%. You will be given warnings when the quota reaches 90,100,110%.</p>";

$__information['lxbackup_updateform_ftp_conf_pre'] = "<p>If you enable <b>dont keep local copy</b>, the local file be deleted. " .
	"You can use this if you want to save space in your account.</p>" .
	"<p>You can write full format like <b>ftps://1.2.3.4:21001</b> (for example) on 'FTP Server'</p>";

$__information['vv_updateform_skin_logo_pre'] = "<p>To enforce your logo on your children, just disable their 'can Manage logo' in the permission settings.</p>";

$__information['pserver_updateform_information_pre'] = "<p>FQDN is a very important field and it should be set to a domain name ".
	"that will properly resolve to this particular machine.</p>".
	"<p>Once you set the FQDN, Kloxo CP will use that value for all further network communication, ".
	"and if the FQDN set here is wrong, then network communication between the master/slave would fail.</p>".
	"<p>If you leave it blank, Kloxo CP will use the first ipaddress on this server for communication.</p>".
	"<p>Set FQDN to a hostname using which you can access this machine from everywhere.</p>";

$__information['pserver_addform__pre'] = "<p>If you have freshly installed a slave server, the password is admin.</p>".
	"<p>It is strongly recommended that you add servers by their name rather than by their IP.</p>".
	"<p>The Server should be accessible from the master using the particular name you supply here, for instance, server.domain.com.</p>".
	"<p>The verbose-identifier is a string that can be used to describe this server, and will be visible in chooser boxes.</p>";

$__information['sp_specialplay_updateform_upload_logo_pre'] = "<p><b>Note:</b>".
	"<ul>".
		"<li>Leave the fields blank to reset the logos to default images</li>".
		"<li>To enforce your logo on your children, just disable their 'can Manage logo' in the permission settings</li>".
 "<li>Upload logo image (example: appear on top-right cp page) should be in PNG format with optimal height 75 pixels, while width is up to user's choice</li>".	"</ul></p>";

$__information['web_updateform_extra_tag_pre'] = "<p><b><span style='color=red'>Warning!!!!!</span></b>  Whatever you enter here will be directly added to the VirtualHost.</p>".
	"<p>If there is a syntax error in this, it will prevent the webserver from restarting.</p>".
	"<p>This option is available only for the admin user. After Saving here, make sure that the server is running.</p>";

$__information['addondomain_list__pre'] = "<p><b>Note:</b>".
	"<ul>".
		"<li>If you want a parked domain with full DNS and mail management, create a full domain that has the same document root as the destination domain.</li>".
		"<li>If you want a redirected domain with full DNS and mail management, create a full domain, and then redirect its <b>/</b> to the destination domain.</li>".
	"</ul></p>";

$__information['redirect_a_list__pre'] = "<p>This will allow you to redirect a particular url in the domain to another.</p>".
	"<p>Click <url:a=updateform&sa=configure_misc>[here]</url> if you want to forcibly redirect non-www base <b>domain.com</b> to <b>www.domain.com</b>.</p>";

$__information['web_updateform_dirindex_pre'] = "<p>Enabling <b>directory index</b> will allow you to browse the directories of your domain via the webserver.</p>".
	"<p>If directory index is disabled, and if an index.xxx file is not found inside the directory, a forbidden error message will be raised.</p>";

$__information['updateform_editmx_pre'] = "<p>If you want to configure remote mail server, click <url:a=updateform&sa=remotelocalmail>[here]</url>.</p>".
	"<p>You can tell Kloxo CP that the mail server is configured remotely, so that all local generated mails will be sent to that server.</p>".
	"<p>If you don't configure remote mail, then all mails to this domain will delivered locally itself, without doing any DNS lookup.</p>";

$__information['web_updateform_run_stats_pre'] = "<p>This will allow you to forcibly run the stats program, ".
	"so that you can see your latest statistics in the web statistics page.</p>".
	"<p>Use <b>update all</b> to run it on all the domains visible in the top pull down menu.</p>";

$__information['server_alias_a_addform__pre'] = "<p>You can add wildcards (*) as an alias so that all the subdomains are automatically directed to this domain. ".
	"Kloxo CP will also automatically add a DNS entry for the alias.</p>".
	"<p>Once you configure the catchall subdomain with wildcards (*), you can add the proper logic in your script to detect the correct subdomain and do accordingly.</p>".
	"<p>Lighttpd may be confused with selected wildcards (*). Access to defaults (default, cp, disable and 'customize') pages will be lead to the domain page.</p>";

$__information['updateform_sesubmit_pre'] = "<p>Your domain will be submitted to all the searchengines listed below.</p>".
	"<p>The email should be an address that's not used often, since you are very highly likely to get Spammed on the email you enter here.</p>";

$__information['mmail_updateform_authentication_pre'] = "<p>Primary MX server is automatically included in the SPF, and need not add it separately.</p>" .
	"<p>DMARC is optional but recommended to enabled.</p>".
	"<p>Can use <b>update all</b> to impress these values on all the domains visible on the top pull down list.</p>";

$__information['updateform_preview_config_pre'] = "<p>Preview domain is a master domain, to which the site-preview button will be redirected to.</p>".
	"<p>You have to manually add a parked domain called domain.com.previewdomain.com to this domain, and then add the previewdomain.com here.</p>".
	"<p>Then the <b>DNSless preview</b> will be redirected to domain.com.previewdomain.com.</p>".
	"<p>If unsure, please leave this blank.</p>";

$__information['updateform_stats_protect_pre'] = "<p>Stats page protection is the password that's used to protect the statistics page for your domain.</p>".
	"<p>If set to null password, protection will be disabled, and you will be able to access the stats directly.</p>";

$__information['updateform_installatron_pre'] = "<p>You have to logout of your current user, and then specifically login as this user ".
	"to use Installatron for this particular account.</p>".
	"<p>That is, Installatron is only available at present for the account that is directly logged in.</p>";

$__information['ftpuser_admin'] = "<p>Use <b>--direct--</b> to add an ftpuser that does not contain domain name.</p>";

$__information['updateform_default_domain_pre'] = "<p>This will set the domain that's considered as the primary domain for this particular account.</p>".
	"<p>You can access this domain's document root by going to http://IP/~clientname.</p>".
	"<p>To map an ipaddress to a domain, you have to click <url:a=list&c=ipaddress>[here]</url>, go inside an ipaddress and click on 'configure domain' tab there.</p>".
	"<p>If you want to view a domain before the dns is setup, the best way is to create an entry for the domain in your local etc/hosts file.</p>".
	"<p>Just add an entry like this: <b>192.168.1.32 domain.com</b> on a separete line, ".
	"and then you will be able to access the domain by typing it in your browser's url box.</p>";

$__information['web_updateform_blockip_pre'] = "<p>Add one IP per line. If you want to add an IP range use the .*.* notation. For instance, 192.168.*.*.</p>".
	"<p>Please note, this is the only notation supported for ip ranges. The standard ip notation is not supported.</p>";

$__information['web_updateform_statsconfig_pre'] = "<p>Every day, if the log file's size is larger than 50MB, they are moved into the client's home directory.</p>".
	"<p>If you set the remove_processed_logs as true, then instead of moving, they will be deleted. ".
	"Your main statistics calculation will not be affected at all.</p>";

$__information['web_updateform_hotlink_protection_pre'] = "<p>Your domain and subdomains will automatically have access to the images, ".
	"and you don't have to add them specifically.</p>".
	"<p>A *.domain.com is automatically added to the list of allowed domains you supply here.</p>".
	"<p>The <b>redirect to image</b>  has to be a path to the image inside your domain, and NOT a full url. It should be of the form (/img/noaccess.gif).</p>".
	"<p>You have to enter domains as simple names without any wild-characters. For example, domain.com, mydomain.com, mysdomain.com</p>";

$__information['mailqueue_list__pre'] = "<p>It will take a little bit more time for the queue to actually disappear.</p>".
	"<p>So after clicking on delete, the mails will appear in the queue for some more time. Just refresh the page after around a minute to ".
	"verify if the mails are actually deleted or not.</p>";

$__information['mailqueue_updateform_update_pre'] = "<p>To see the log for the mail, please go back to the listing, and flush the mailqueue once, ".
	"since only the log for the past hour is parsed.</p>";

$__information['easyinstaller_addform__pre'] = "<p>To install an application in the document root, please leave the <b>Location</b> blank.</p>".
	"<p>To install the same application for another domain, please use the select box on the top, and change the domain to another, ".
	"and you will be able to get same form with the new domain as the parent.</p>".
	"<p>A message with login and url information will be sent to the contact email address you provide here.</p>";

$__information['mysqldb_updateform_restore_pre'] = "<p>Upload a <b>.sql</b> dump from this panel's <b>Backup Now</b> tab, ".
	"or a Kloxo CP database archive. The dump is imported into this database.</p>".
	"<p>For other tools' dumps you can also use SQL Manager (phpMyAdmin).</p>";

$__information['updateform_search_engine_pre'] = "<p>Some engines may require your e-mail confirmation for submission.</p>".
	"<p>Do not enter your main e-mail address, since you may recieve spam messages.</p>".
	"<p>For a better ranking repeat the operation every 3-4 weeks but not sooner, since you may get banned.</p>";

$__information['updateform_domainpserver_pre'] = "<p>These are the servers on which the domains under this client will be configured on.</p>".
	"<p>If you change the values here, automatically all the domains will be moved to the proper servers. ".
	"That is, if you change the <b>mail server</b> and update, then <b>all</b> the mailaccounts for the domains under this client ".
	"will be migrated from the old server to the new server.</p>".
	"<p>The <b>dnstemplate</b>  is the new dnstemplate that the dns of the all the domains will be switched to. ".
	"So you have to make sure that you first create a dnstemplate that reflects the new configuration, then provide that to kloxo here.</p>".
	"<p>See bottom for more help on server move. You can make mass DNS change later by going to <b>dns manager -> rebuild</b> and clicking <b>update all</b>, ".
	"which will impress the new dnstemplate on all the domains in the account.</p>";

$__information['updateform_exclusive_pre'] = "<p>IP address can be assigned to certain client exclusively.</p>";

$__information['domainipaddress_updateform_update_pre'] = "<p>This will allow you to map a particular ipaddress to a domain.</p>".
	"<p>That is, if someone accesses http://ip, then the document root of the domain configured here will be shown.</p>" .
	"<p><b>WARNING</b>:" .
	"<ul>" .
		"<li>Please always select '--Disabled--' if you ONLY have 1 IP</li>".
		"<li>Need 1 IP as shared-IP (no assign to domain) if you have more than 1 IPs and other IP able to assign to domain</li>".
	"</ul>" .
	"</p>";

$__information['sslipaddress_updateform_update_pre'] = "<p>To setup an ssl for an ipaddress, first upload/add an ssl certificate ".
	"from <url:goback=2&a=list&c=sslcert>[here]</url>.</p>";

$__information['sslcert_updateform_update_pre'] = "<p>Two option for SSL certificate:</p>" .
		"<ul>" .
			"<li><b>IP Address based</b>: must assign to certain IP address and possible access domain via IP address" .
				"<p>To assign IP address, click <url:goback=2&a=list&c=ipaddress>[here]</url> and then go into an IP address, ".
				"and click on <b>ssl certificate</b> tab and select an IP address.</p>" .
				"<p>The admin will need to have assigned you an exclusive ipaddress for you to access this feature.</p></li>" .
			"<li><b>Domain based</b>: possible every domains heve their owned ssl certifate without assign to IP address</li>" .
		"</ul>";
	/*
		"<p><b>Note</b>:" .
		"<ul>" .
			"<li><b>Common Name</b>: Set wildcards (*) domain (ex: *.domain.com)</li>" .
			"<li><b>Subject Alt Name</b>: Set primary domain (ex: domain.com) and other domains (separated by comma; including their wildcards if needed)</li>" .
		"</ul>";
	*/
$__information['domain_not_customer'] = "<p>To add a domain, create a customer first, and you can add domains under him.</p>".
	"<p>To add a customer, click <url:a=addform&c=client&dta[var]=cttype&dta[val]=customer>[here]</url>.</p>";

$__information['ipaddress_addform__pre'] = "<p>IP must assigned to detectable 'Device Name'.</p>";

$__information['ipaddress_updateform_update_pre'] = "<p>Exclusive IP will allow you to have dedicated control of a particular ipaddress. ".
	"This is useful for setting up SSL and also for setting up an ip for a domain.</p>".
	"<p>That is, if you want a particular IP to resolve to a domain.</p>".
	"<p>For you to have an exclusive IPaddress, the administrator will have to set the exclusive client of a particular ipaddress.</p>".
	"<p>To setup ssl or to map an IP to a domain, click on an IPaddress, and then click on <b>configure ssl</b> or <b>configure domain</b>.</p>";

$__information['clientmail_list__pre'] = "<p>This will list the number of mails sent out by your clients via ".
	"the webserver or smtp auth relay in the last 2 days.</p>".
	"<p>If it is a full mailaccount like <b>user@domain.com</b>, then it represents mail sent via relay.</p>".
	"<p>If it is a simple username, then it represents mail sent via a form in the web server.</p>";

$__information['servermail_updateform_update_pre'] = "<p><b>My Name</b> must be the mail hostname FQDN (same as reverse DNS / PTR at your VPS). ".
	"<b>Max Mail Attachment Size</b> and Domainkey feed <code>kloxo-mail</code> (hostname, message size, DKIM). ".
	"New mailboxes get SPF, DKIM and DMARC into Manage DNS automatically; rebuild/publish the zone. ".
	"mail-tester.com also needs PTR matching My Name and a real TLS cert — the panel cannot set PTR.</p>".
	"<p>Set 'My Name' with a dotted domain name from the server hostname when possible.</p>".
	"<p>The max smtp instances specifies the maximum number of smtp processes that are allowed. You should set it to some number, " .
	"say 10, if you are getting spammed heavily.</p>".
	"<p>If you leave it blank, it will be set to UNLIMITED, which is the default.</p>" .
	"<p>You can choose port 25, 465 or 587 for SMTP.</p>" .
	"<p>Set <b>SMTP Relay</b> to use outside SMTP server instead internal." .
	"<ul>" .
		"<li>Full format (all domains): <b>:smtpserveraddress:port username password</b><br>" . 
		"- Example: <b>:mail.domain.com:25 admin@domain.com pass123</b></li>" .
		"<li>Open-relay format (example for certain domain): <b>domain2.com:smtpserveraddress</b><br>" . 
		"- Example: <b>domain2.com:mail.domain.com</b></li>" .
	"</ul></p>";


$__information['updateform_switchprogram_pre'] = "<p>Switching Programs will take a while, since it needs to remove the old program from the system, ". 
	"and install the new one using yum.</p>".
	"<p>The log for this will be available in the 'shell_exec' file. All your information will be transparently migrated.</p>".
	"<p>You will need to wait one minute before the new service properly restarts.</p>".
	"<p>Add '<b>&lt;?php header(\"X-Hiawatha-Cache: 10\"); ?&gt;</b>' in top of index.php to boosting Hiawatha performance. ".
	"Only Nginx and Hiawatha able to use 'microcache' at this moment.</p>".
	"<p>All web servers already installed and it's make faster switch between them. If select/unselect 'Use Apache 2.4' better choose other webserver (other than Apache or Proxy) and then select back to previous.</p>";

$__information['updateform_permalink_pre'] = "<p>Kloxo CP comes with default permalink configuration for many apps.</p>".
	"<p>Please select the application and the directory where you have installed it, ".
	"and kloxo will add the corresponding rewrite rule into the lighty configuration.</p>".
	"<p>Please note that for some applications, permalinks are achieved via setting the 404 error handler, for instance wordpress.</p>";

$__information['weblastvisit_list__pre'] = "<p>This is the list of last 50 visitors or the number of visitors in ".
	"the last 20 hours, whichever is smaller.</p>".
	"<p>Realtime represents the time in unix time stamp, and is there so that you can sort accurately by time.</p>".
	"<p>The longer strings are truncated to fit the screen, and you can see their full values by moving the mouse over them.</p>";

$__information['subweb_a_addform__pre'] = "<p>This is a simple subdomain. A simple subdomain only has a web component, ".
	"and you cannot add mail or manage DNS for it.</p>".
	"<p>If you want a full subdomain, please use the <b>subdomain button</b> on the main <b>domains</b> page.</p>".
	"<p>The simple subdomain's path is /home/clientname/domain/domain.com/subdomains/subdomainname.</p>";

$__information['updateform_lighty_rewrite_pre'] = "<p>This is the custom lighttpd rewrite rule that will directly appended to the configuration file ".
	"without any change. It will be of the form <b>url.rewrite = ( ...</b>.</p>";

$__information['updateform_custom_error_pre'] = "<p><b>Note:</b></p>".
	"<p>The values you have to provide are the virtual paths to the files that will be shown in case of these errors.</p>".
	"<p>Example: /error_files/404.html.</p>";

$__information['domain_updateform_ipaddress_pre'] = "<p><b>Note:</b></p>".
	"<p>Make sure that you make the requisite changes to nameserver configuration too.</p>";

$__information['client_updateform_ipaddress_pre'] = "<p><b>Note:</b></p>".
	"<p>The available ip pool is selected from the machines in the web server pool.</p>";

$__information['domaintemplate_addform__pre'] = "<p><b>Note:</b></p>".
	"<p>The Max Value on the right shows your current quota limit.</p>".
	"<p>You can create a Template with values more than your quota, but you won't be able to use them to create Domains/Clients.</p>";

$__information['spam_updateform_update_pre'] = "<p>The 'score'--which can be 1-10--is the value at which a mail is marked as SPAM.</p>".
	"<p>So if you set it to lower values, more mail will be marked as spam.</p>".
	"<p>Too low values might lead to genuine mails getting classified as spam. ".
	"Too high values will lead to high amount of spam getting through the filter.</p>";

$__information['web_updateform_enable_frontpage_flag_pre'] = "<p>The front page password will be the same as that of the system user (main ftp user).</p>";

$__information['easyinstallersnapshot_list__pre'] = "<p>Snapshots are the exact copy of the database and the files of your application at a particular time.</p>".
	"<p>You can restore your application to a particular snapshot by clicking on the <b>restore</b> button.</p>";

$__information['sshclient_updateform_disabled_pre'] = "<p>Your admin hasn't enabled shell access for you.</p>".
	"Please open a support ticket if you need ssh access.</p>";

$__information['sshclient_updateform_warning_pre'] = "<p>Please note that all your activity is logged and any attempt at accessing files ".
	"not belonging to you will lead to termination of your hosting account.</p>".
	"<p>So please act responsibly.</p>";

$__information['ffile_show___lx_error_log_pre'] = "<p>This is the error log for your domain.</p>".
	"<p>The contents of this will help you trouble shoot if you are having any problems regarding the domain.</p>";

$__information['ffile_show___lx_access_log_pre'] = "<p>This is the access log for your domain.</p>".
	"<p>You can download this by clicking on the <b>download</b> tab at the right. ".
	"This file contains information about every single hit that is made to your website.</p>";

$__information['updateform_dnstemplatelist_pre'] = "<p>Allocate only a single dns template to your customer.</p>".
	"<p>This would mean that kloxo will not show the dns template select box while adding a domain, ".
	"which will make it less confusing to your customer.</p>";

$__information['forward_a_addform__pre'] = "<p>The forward addresses are a list of email addresses to which the mail is forwarded to. ".
	"One copy of the mail gets saved to the actual mailaccount too.</p>".
	"<p>You can disable local storage by click <url:a=updateform&sa=configuration>[here]</url>.</p>";

$__information['webserver_config'] = 
	"<p><b>PHP Used</b>".
	"<ul>".
		"<li>The purpose for 'PHP Used' is using a different PHP for 'Single PHP' System. To enable 'Multiple PHP, click <url:o=phpini&a=show>[here]</url></li>".
      		"<li>You can choose 'standard php' (install with 'PHP Branch') or 'Multiple PHP' (install with 'Multiple PHP Install')</li>".
	"</ul></p>".
	"<p><b>PHP Branch</b>".
	"<ul>".
		"<li>Branch-based PHP version</li>".
		"<li>Php-fpm for 'php52' may not work; ".
		"test result with 'php -v' via ssh to find out error (usually incompatible modules)</li>".
		"<li>Better reboot after change, especially if using Lighttpd, Nginx or Apache with 'php-fpm' as 'php-type'</li>".
	"</ul></p>".
	"<p><b>Multiple PHP Install</b>".
	"<ul>".
		"<li>PHP for 'Multiple PHP' already installed will show in 'Multiple PHP Already Installed'</li>".
		"<li>List of 'Available' meaning all available for 'Multiple PHP'</li>".
		"<li>Check for new PHP versions lists stable series that are not in Available yet; add the ones you want, then install them later</li>".
		"<li>List of 'Selected' meaning PHP that want to install</li>".
		"<li>Choose the same name with 'Multiple PHP Already Installed' for need reinstall</li>".
		"<li><b>Note</b>:".
			"<ul>".
				"<li>Select for 'php53m' as the same way for running 'sh /script/set-php-fpm php53m' in ssh command-line</li>".
				"<li>Only work and optimize for php-fpm</li>".
				"<li>Install process running in background and don't install other(s) until current PHP installed appear in 'Multiple PHP Already Installed'</li>".
			"</ul>".
		"</li>".
	"</ul></p>".
	"<p><b>PHP Type</b>".
	"<ul>".
		"<li>Follows Switch Program <b>Web</b>: Apache or Nginx</li>".
		"<li><b>Apache</b>: choose MPM (event/worker) with PHP-FPM via proxy_fcgi</li>".
		"<li><b>Nginx</b>: sites always use PHP-FPM; use this section for Multiple PHP as secondary</li>".
	"</ul></p>".
	"<p><b>Webserver Memory Optimize</b>".
	"<ul>".
		"<li>Applies to the selected web server (Apache or Nginx)</li>".
		"<li>Most situations enough select 'default' or 'low'. Select 'medium' or 'high' if having many websites and or clients</li>".
		"<li><b>Apache</b>: MPM StartServers / MaxRequestWorkers in kloxo-optimize.conf</li>".
		"<li><b>Nginx</b>: worker_processes and worker_connections in nginx.conf</li>".
	"</ul></p>".
	"<p><b>MariaDB Convert</b>".
	"<ul>".
		"<li>MyISAM (less memory usage; save about 100-200 MB)<br/>".
	       	"<b>Note:</b> adding 'skip-innodb' may cause trouble accessing the panel)</li>".
		"<li>InnoDB (higher performance)</li>".
		"<li>Aria (MariaDB alternative to MyISAM)</li>".
	"</ul></p>".
	"<p><b>Fix 'Ownership' And 'Permissions'</b>".
	"<ul>".
		"<li>Prevent '500 Internal server error' on secure environment</li>".
	"</ul></p>".
	"<p><b>Notes:</b>".
	"<ul>".
		"<li>Add in .htaccess for using php 5.2 (change php52 to php53 if want using php 5.3 and so on):<br/><br/>".
		"<b>&nbsp;&nbsp;&nbsp;&nbsp;&lt;FilesMatch \.php$&gt;<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;SetHandler x-httpd-php52<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;&lt;/FileMatch&gt;</b><br/><br/>".
		"-OR-<br/><br/>".
		"<b>&nbsp;&nbsp;&nbsp;&nbsp;Options +ExecCGI<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;&lt;FilesMatch \.php$&gt;<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;SetHandler fcgid-script<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;&lt;/FileMatch&gt;<br/>".
		"&nbsp;&nbsp;&nbsp;&nbsp;FCGIWrapper /home/kloxo/client/php52.fcgi .php</b><br/><br/>".
		"<li>If select <b>suphp/suphp_worker/suphp_event</b> and then select 'fix-ALL' to prevent '500 Internal server error'</li>".
	"</ul></p>";

// $__information['client_show__pre'] = "<p>No information...</p>";
// $__information['domain_show__pre'] = "<p>No information...</p>";
// $__information['pserver_show__pre'] = "<p>No information...</p>";

$__information['mailaccount_show__pre'] = "<p>Login in Kloxo CP panel with <b>[%_mailaccount_%]</b> will be going to this page directly.</p>";

$__information['smessage_addform__pre'] = "<p>You can send a message your client.</p>";

$__information['ticket_addform__pre'] = "<p>You can make a ticket here. Previous tickets will be listing here.</p>";

$__information['helpdeskcategory_a_addform__pre'] = "<p>You can add/delete 'HelpDesk' category here.</p>";

// $__information['all_domain_list__pre'] = "<p>No information...</p>";
// $__information['all_addondomain_list__pre'] = "<p>No information...</p>";
// $__information['all_mailaccount_list__pre'] = "<p>No information...</p>";
// $__information['all_mailforward_list__pre'] = "<p>No information...</p>";
// $__information['all_mysqldb_list__pre'] = "<p>No information...</p>";
// $__information['all_cron_list__pre'] = "<p>No information...</p>";
// $__information['all_ftpuser_list__pre'] = "<p>No information...</p>";
// $__information['all_mailinglist_list__pre'] = "<p>No information...</p>";

$__information['reversedns_addform__pre'] = "<p>Reverse dns only work for Class C (256 ips) or more.</p>";

$__information['general_updateform_reversedns_pre'] = "<p>Setting up basic Reverse/Forward DNS here.</p>";

// $__information['all_reversedns_list__pre'] = "<p>No information...</p>";

$__information['vv_dns_blank_message'] = "<p>DNS Manager</p>";

$__information['dnstemplate_addform__pre'] = "<p><b>Primary and Secondary DNS</b></p>".
	"<p>If selecting 'default' in 'DNS Template Name', 'default.dnst' is 'symbolic' domain name.</p>".
	"<p><b>Example</b> - 'ns1.default.dnst' (on 'Primary DNS') will be converted to 'ns1.domain.com' for 'domain.com'.</p>";

$__information['dns_show__pre'] = "<p>Here you can manage DNS zone entries.</p>";

$__information['dns_updateform_rebuild_pre'] = "<p>Here you can rebuild your domain zone from a DNS Template.</p>";

$__information['dns_record_a_addform_ns_pre'] = "<p>Here you can manage the 'NS record'.</p>";

$__information['dns_record_a_addform_a_pre'] = "<p>Here you can manage the 'A record'.</p>".
	"<p>Enter '__base__', if you want to get the base domain.</p>";

$__information['dns_record_a_addform_cname_pre'] = "<p>Here you can manage the 'CNAME record'.</p>";

$__information['dns_record_a_addform_fcname_pre'] = "<p>Here you can manage the 'FCNAME record'. <b>FCNAME</b> stands for full CNAME and ".
	"will allow you to point a subdomain to an external domain.</p>";

$__information['dns_record_a_addform_mx_pre'] = "<p>Here you can manage the 'MX record'.</p>".
	"<p>Enter '__base__', if you want to get the base domain.</p>";

$__information['dns_record_a_addform_aaaa_pre'] = "<p>Here you can manage the 'AAAA record' (the same as 'A record' but for IPv6).</p>".
	"<p>Enter '__base__', if you want to get the base domain.</p>";

$__information['dns_record_a_addform_txt_pre'] = "<p>Use &lt;%domain%&gt; if you want the domain name inside a TXT record. ".
	"For instance, 'v=spf1 include: &lt;%domain%&gt;'.</p>".
	"<p>Automatically create 'SRV record' with the same contents.</p>";

$__information['dns_updateform_parameter_pre'] = "<p>Here you can manage the 'SOA record'.</p>";

// $__information['dns_record_a_updateform_edit_pre'] = "<p>No information...</p>";

$__information['domain_addform__pre'] = "<p>Better use lowercase for 'Domain Name' and 'Document Root' to minimize compatiblity issue.</p>".
	"<p>Subdomain like 'subdom.domain.com' consider as domain.</p>".
	"<p>Leave the document root blank and Kloxo CP will automatically use domain from 'Domain Name' as the docroot.</p>".
	"<p>The document root may not contain any space at the end or before the slash. Please check and submit again.</p>";

$__information['subdomain_addform__pre'] = "<p>Better use lowercase for 'Domain Name' and 'Document Root' to minimize compatiblity issue.</p>".
	"<p>Leave the document root blank and Kloxo CP will automatically use domain from 'Subdomain Name' + selected domain as the docroot.</p>".
	"<p>The document root may not contain any space at the end or before the slash. Please check and submit again.</p>";

$__information['mailaccount_addform__pre'] = "<p>Kloxo CP automatically add <b>postmaster</b> account if you add domain/subdomain.</p>".
	"<p>You can add another mail accounts if you need them.</p>";

$__information['sp_specialplay_updateform_skin_pre'] = "<p>Base 'Appearance' is 'Skin'. Different skin have different features.</p>".
	"<p><b>Example:</b> 'Feather' skin doesn't have 'background image' feature.</p>".
	"<p><b>Note:</b> Simplicity skin may not work in old browser version. Found 'menu' problem in IE 8 or less version.</p>";

$__information['lxupdate_updateform_lxupdateinfo_pre'] = "<p><b>Check for updates</b> looks at the repository. <b>Update now</b> installs a waiting version in the background (snapshot and automatic rollback). Nightly automatic updates install <b>minor</b> versions around 03:30; a major version always waits for Update now. <b>Roll back</b> restores a saved panel version. Sites, mail, domains, and accounts are not changed.</p>";

$__information['releasenote_list__pre'] = "<p>Information about Kloxo CP release since first release.</p>";

$__information['client_updateform_password_pre'] = "<p>Update password for <b>[%_client_%]</b>.</p>".
	"<p>Better use 8 character or more with a combination of uppercase, lowercase and numbers.</p>".
	"<p>Click 'Generate Password' if you want Kloxo CP to generate password for you.</p>";

$__information['auxiliary_addform__pre'] = "<p>You can add/delete 'auxiliary login' (always with '.aux' postfix) as alternative id to login.</p>".
	"<p>Don't give main account to anyone, instead 'auxiliary login'.</p>";

$__information['all_auxiliary_list__pre'] = "<p>Every auxiliary login you and your customers own; the Parent column shows the owner.</p>";

$__information['ffile_updateform_upload_s_pre'] = "<p>You can upload a backup file from your local PC.</p>".
	"<p>Browser upload maximum is <b>65536&nbsp;MB (64&nbsp;GB)</b>. The file streams into <code>__backup</code>; <b>keep this tab open</b> until File Manager opens (after 100% the server may still be writing). Larger archives — use <b>Upload (ftp)</b>, or scp/SFTP into this account's <code>__backup</code> (admin: <code>/home/kloxo/client/admin/__backup/</code>), then <b>Restore From File</b>.</p>";

$__information['ffile_updateform_download_from_http_pre'] = "<p>You can upload backup file via FTP from other remote server.</p>";

$__information['ffile_updateform_download_from_ftp_pre'] = "<p>Setup for remote ftp server.</p>";

// $__information['ffile_show__pre'] = "<p>No information...</p>";

// MR -- it's for 'processed log'
$__information['domaindefault_updateform_update_pre'] = "<p>Click 'Update' to remove log in <b>'/home/[%_client_%]/__processed_stats/'</b>.</p>";

// $__information['utmp_list__pre'] = "<p>No information...</p>";

// $__information['ftpsession_list__pre'] = "<p>No information...</p>";

$__information['client_updateform_shell_access_pre'] = "<p>You can limiting SSH access for <b>[%_client_%]</b>.</p>";

$__information['general_updateform_scavengetime_pre'] = "<p>The purpose of this feature is 'book keeping jobs' for disk/traffic/etc.</p>";

$__information['general_updateform_maintenance_pre'] = "<p>Send message 'System Under Maintenance' to your client.</p>";

$__information['dirindexlist_a_addform__pre'] = "<p>By default, ".
	"'index.php, index.html, index.shtml, index.htm, default.htm, Default.aspx, Default.asp, index.pl' files are already setup.</p>".
	"<p>You can add other index files here.</p>";

$__information['client_updateform_disable_url_pre'] = "<p>All your children will automatically inherit your Disable url parameters.</p>".
	"<p>To enforce your 'Disable URL' on them, just disable their 'can Set Disable URL' in the permission settings.</p>".
	"<p>This is the url to which a domain will be redirected to when it is disabled.</p>";

$__information['client_updateform_skeleton_pre'] = "<p>This is the archive of the skeleton directory which will be copied to ".
	"your domain home directory when it is created. The archive will be unzipped into a newly created domain's home directory.</p>".
	"<p>You can use <b>&lt;%domainname%&gt; , &lt;%clientname%&gt;</b>  inside the index.html file, ".
	"and the variables will be replaced properly with the correct values.</p>";

$__information['notification_updateform_update_pre'] = "<p>You can configure 'notifications' here.</p>";

$__information['client_updateform_miscinfo_pre'] = "<p>Add 'miscellaneous information' for <b>[%_client_%]</b>.</p>";

$__information['sp_childspecialplay_updateform_skin_pre'] = $__information['sp_specialplay_updateform_skin_pre'];

$__information['psrole_a_addform__pre'] = "<p>No information...</p>";

$__information['pserver_updateform_reboot_pre'] = "<p>Click 'Reboot' to reboot your <b>[%_server_%]</b>.</p>";

$__information['pserver_updateform_poweroff_pre'] = "<p>Click 'Poweroff' to poweroff/shutdown your <b>[%_server_%]</b>.</p>";

$__information['service_list__pre'] = "<p>Click 'SB' for start/stop service when the server is rebooted. Click 'State' to start/stop service now.</p>".
	"<p>Kloxo CP always monitor services with green 'SB' and try to start them periodically in case of red 'State' .</p>";

// $__information['process_list__pre'] = "<p>No information...</p>";

// $__information['component_list__pre'] = "<p>No information...</p>";

// $__information['llog_show__pre'] = "<p>No information...</p>";

// $__information['ffile_updateform_content_pre'] = "<p>No information...</p>";

// $__information['driver_updateform_update_pre'] = "<p>No information...</p>";

$__information['pserver_updateform_timezone_pre'] = "<p>Choose the 'timezone' the panel shows times in for <b>[%_server_%]</b> (dates in lists and the clock in the top bar). The server's own system timezone is not changed. Default is 'UTC'.</p>";

$__information['pserver_updateform_hostname_pre'] = "<p>Set the <b>FQDN Hostname</b> for this server (for example <code>server.yourdomain.com</code> or <code>mail.example.org</code>).</p>" .
	"<p>Use a <b>dotted</b> name you control in DNS — not an IP address and not a short name like <code>srv</code>. The panel stores it as the server FQDN, writes <code>/etc/hostname</code> and <code>/etc/mailname</code>, and updates the system hostname so mail (welcome messages, tickets, watchdog alerts), TLS, and logs use a proper name.</p>" .
	"<p>After you change it, point a DNS <b>A</b> (and optional <b>AAAA</b>) record for that hostname at this server's public IP. You may need to restart mail or re-apply mail settings if Exim/Postfix still advertise the old name.</p>";

$__information['pserver_updateform_commandcenter_pre'] = "<p>You can execute ssh command here. Example: 'sh /script/sysinfo'.</p>";

// SSH Terminal paints its own WebConsole-like box; no extra help paragraph.

$__information['traceroute_list__pre'] = "<p>Enter a host name or IP address and click <b>Trace</b>. ".
	"Available to admin and clients. Results are hops for that run only (nothing is saved).</p>".
	"<p>Needs the <code>traceroute</code> or <code>iputils-tracepath</code> package on the server.</p>";
$__information['traceroute_addform__pre'] = $__information['traceroute_list__pre'];

$__information['phpini_updateform_edit_pre'] = $__information['phpini_updateform_edit_admin_pre'];

$__information['phpini_updateform_extraedit_pre'] = "<p>You can change 'advanced' PHP settings here.</p>";

$__information['mysqldb_addform__pre'] = "<p>Add your MySQL database here. 'User Name' is the same as 'DB Name' and will be cutoff to 16 chars.</p>" .
	"<p>Note:<br>" .
	"1. Database name:<br>" .
	"- Valid character: a-z 0-9 _<br>" .
	"- Minimum 2 chars; maximum: 64 chars; last char NOT _<br>" .
	"2. Password:<br>" .
	"- Valid character: a-z A-Z 0-9<br>" .
	"- Minimum 8 chars; maximum: 64 chars</p>";

$__information['dbadmin_addform__pre'] = "<p>". $__emessage['e_no_dbadmin_entries'] . "</p>";

$__information['sslcert_list__pre'] = "<p>List certificate which you able to use/modificition/delete.</p>";

$__information['sslcert_addform__pre'] = $__information['sslcert_updateform_update_pre'];

$__information['sslcert_addform_uploadfile_pre'] = "<p>You can upload your certificate here.</p>".
	"<p>As alternative, you can use 'Add SSL Text' to copy-paste certificate contents.</p>" .
	"<p><b>Note</b>:" .
		"<ul>" . 
			"<li>You can combine/merge all '(---CERTIFICATE---)' file/text and upload/insert to 'Certificate File'/'Certificate' or" .
			" insert Certificate Authority/Chain/Intermediate file/text to 'Certificate Authority/Intermediate' file/text</li>" .
		"</ul>";

$__information['sslcert_addform_uploadtext_pre'] = "<p>You can copy-paste your certificate contents here.</p>".
	"<p>As alternative, you can use 'Add SSL File' to upload certificate files.</p>" .
	"<p><b>Note</b>:" .
		"<ul>" . 
			"<li>You can combine/merge all '(---CERTIFICATE---)' file/text and upload/insert to 'Certificate File'/'Certificate' or" .
			" insert Certificate Authority/Chain/Intermediate file/text to 'Certificate Authority/Intermediate' file/text</li>" .
		"</ul>";

$__information['sslcert_addform_letsencrypt_pre'] = "<p>You can use <b>Let's Encrypt</b> free SSL here. </p>" . 
	"Subdomain must be part of domain SSL and always create for domain only and add subdomain in SAN entry. " .
	"</p>" .
	"<p><b>Note</b>:" .
		"<ul>" .
			"<li>Expire in 90 days and then need renew (update) before expire</li>" .
			"<li>Use 'Add SSL Link' to parent SSL (domain SSL) for activate subdomain SSL</li>" .
			"<li>Default SAN is domain + www + webmail (a subdomain gets only its own name); add webmail/mail/cp/stats only when those names resolve here</li>" .
			"<li>Possible 100 SANs (Subject Alternative Names) for each domain</li>" .
			"<li>If using 'Remote Mail' for domain, do not add 'webmail.domain.com' to SAN</li>" .
			"<li>Don't use 'redirect' for listing in 'Subject Alternative Name (SAN)' because may trouble to verifying token. Or remove it from listing</li>" .
			"<li>Tokens are written under the site document root; Force HTTPS / www redirects skip <code>/.well-known/acme-challenge/</code> — run Fix Web after updating the panel</li>" .
		"</ul>";

$__information['sslcert_addform_startapi_pre'] = "<p>You can use <b>StartSSL API</b> free SSL here. </p>" . 
	"Subdomain must be part of domain SSL and always create for domain only and add subdomain in SAN entry. " .
	"</p>" .
	"<p><b>Note</b>:" .
		"<ul>" .
			"<li>Expire in 365 days and then need renew (update) before expire</li>" .
			"<li>Max 5 SANs per-domain</li>" .	
			"<li>Need setting Key and token via 'sh /script/startapi.sh-account'</li>" .	
		"</ul>";

$__information['sslcert_addform_link_pre'] = "<p>For wildcards ('*') or 'Let's Encrypt' SSL, SSL for subdomain just link to their parent SSL";

$__information['serverweb_updateform_edit_pre'] = $__information['webserver_config'];

$__information['serverweb_updateform_extrabasedir_pre'] = "<p><b>Extra Basedir</b> adds folders every site's PHP may open besides its own home. Give absolute paths separated by ':' (example: /var/log/:/opt/shared). Leave it blank for none. Saving rebuilds the sites' PHP-FPM pools.</p>";

$__information['ftpuser_addform__pre'] = $__information['ftpuser_admin'];

$__information['servermail_updateform_spamdyke_pre'] = "<p>Applied to Exim or Postfix, whichever is selected in Switch Program. Graylisting uses Postgrey (installed when needed); the greet delay uses the Exim connect delay or Postfix postscreen. Whitelisted IPs skip every rule. One header rule per line: <i>Header-Name: text</i>, where * matches anything.</p>";

$__information['mail_graylist_wlist_a_addform__pre'] = "<p>No information...</p>";

// $__information['client_list__pre'] = "<p>No information...</p>";

// $__information['all_client_list__pre'] = "<p>No information...</p>";

$__information['client_addform_wholesale_pre'] = "<p>Add 'Wholesale Reseller' if you want your Client able to resell their plan.<p>".
	"<p>Different between 'Wholesale' and 'regualar' Reseller is 'Wholesale' able to resell their plan in master/slave server.</p>";

$__information['client_addform_reseller_pre'] = "<p>Add 'Reseller' if you want your Client able to resell their plan.</p>" .
	"<p>Note:<br>" .
	"1. Username:<br>" .
	"- Valid character: a-z 0-9 _<br>" .
	"- Minimum: 2 chars; maximum: 31 chars; first char must a-z; last char NOT _<br>" .
	"2. Password:<br>" .
	"- Valid character: a-z A-Z 0-9<br>" .
	"- Minimum 8 chars; maximum: 64 chars</p>";

$__information['client_addform_customer_pre'] = "<p>Add 'Customer' if you don't want your Client not able to resell their plan.</p>" .
	"<p>Note:<br>" .
	"1. Username:<br>" .
	"- Valid character: a-z 0-9 _<br>" .
	"- Minimum: 2 chars; maximum: 31 chars; first char must a-z; last char NOT _<br>" .
	"2. Password:<br>" .
	"- Valid character: a-z A-Z 0-9<br>" .
	"- Minimum 8 chars; maximum: 64 chars</p>";
	
$__information['domain_updateform_limit_pre'] = "<p>You can setting up <b>[%_domain_%]</b> limiting here.</p>";

$__information['addondomain_addform_parked_pre'] = "<p>No information...</p>";

$__information['addondomain_addform_redirect_pre'] = "<p>No information...</p>";

$__information['dirprotect_addform__pre'] = "<p>No information...</p>";

$__information['web_updateform_docroot_pre'] = "<p>Default directory structure is '/home/[%_client_%]/[%_domain_%]'.</p>".
	"<p>You can change to other but better using default. Left blank if you want to use default.</p>";

$__information['web_updateform_configure_misc_pre'] = "<p>No information...</p>";

$__information['webhandler_addform__pre'] = "<p>No information...</p>";

$__information['webmimetype_addform__pre'] = "<p>No information...</p>";

$__information['redirect_a_addform_local_pre'] = "<p>No information...</p>";

$__information['redirect_a_addform_remote_pre'] = "<p>No information...</p>";

$__information['web_updateform_custom_error_pre'] = "<p>No information...</p>";

$__information['domain_updateform_changeowner_pre'] = "<p>No information...</p>";

$__information['mailforward_list__pre'] = "<p>No information...</p>";

$__information['mailforward_addform_forward_pre'] = "<p>If want to piping to php, set like '| lxphp.exe /path/to/file.php' to 'Forward To'. By default, to mail address (like account@domain.com)</p>";

$__information['mailforward_addform_alias_pre'] = "<p>No information...</p>";

$__information['mmail_updateform_catchall_pre'] = "<p>No information...</p>";

$__information['mmail_updateform_remotelocalmail_pre'] = "<p>Choose 'remote' if using remote mail server (like GoogleApps). " .
	"Without it, sendmail as 'local'.</p>" .
	"<p>Webmail URL is optional (left 'blank').</p>";

$__information['mailinglist_list__pre'] = "<p>No information...</p>";

$__information['mailinglist_addform__pre'] = "<p>No information...</p>";

$__information['mailinglist_show__pre'] = "<p>No information...</p>";

$__information['mailinglist_updateform_update_pre'] = "<p>No information...</p>";

$__information['mailinglist_mod_a_addform__pre'] = "<p>No information...</p>";

$__information['mailinglist_updateform_editfile_pre'] = "<p>No information...</p>";

$__information['listsubscribe_addform__pre'] = "<p>No information...</p>";

$__information['updateform_cron_mailto_pre'] = "<p>Cron task will reported to 'Mail To'.</p>" .
	"<p><b>Note</b>: Cron Tasks for a client are switched on with <b>Enable Cron Tasks</b> in the client's Resource Plan.</p>";

$__information['cron_addform_simple_pre'] = "<p>Add something like 'sh /script/restart-all' in 'Command'.</p>".
	"<p>You can see cron activity in 'Log Manager'.</p>";

$__information['cron_addform_complex_pre'] = $__information['cron_addform_simple_pre'];

$__information['serverftp_updateform_update_pre'] =  "<p>Basic setting for FTP server.</p>";

$__information['client_updateform_information_pre'] =  "<p>Account type, contact email, and address details (formerly Miscellaneous Info under Advanced). As admin, if you have <url:a=list&c=auxiliary>auxillary login</url> for admin, you can set 'Disable Admin Login' and use auxillary login for login purpose.</p>";
$__information['client_updateform_miscinfo_pre'] = $__information['client_updateform_information_pre'];

$__information['jailed_show__pre'] =  "<p>Enable 'Jailed' make 'chroot' client access and only permit to their document root ('/home/user').</p>";

$__information['general_delete_warning'] =
	"<b class=\"kloxo-del-title\">This deletion is permanent</b>" .
	"<ul>" .
		"<li><b>Client</b>: its domains, databases, mail accounts and FTP users are deleted too.</li>" .
		"<li><b>Domain</b>: its website, mail accounts, FTP users and stats are deleted too.</li>" .
		"<li><b>Database</b> or <b>FTP user</b>: only that item is deleted.</li>" .
	"</ul>" .
	"<p>If several domains share one document folder, its files stay until the last of them is deleted.</p>" .
	"<p>There is no undo. The only way back is to restore from a backup.</p>";

$__information['general_delete_warning_customer'] =
	"<b class=\"kloxo-del-title\">This deletion is permanent</b>" .
	"<ul>" .
		"<li><b>Domain</b>: its website, mail accounts, FTP users and stats are deleted too.</li>" .
		"<li><b>Database</b> or <b>FTP user</b>: only that item is deleted.</li>" .
	"</ul>" .
	"<p>If several domains or subdomains share one document folder, its files stay until the last of them is deleted.</p>" .
	"<p>There is no undo. The only way back is to restore from a backup.</p>";

// What a deletion of one kind of object takes with it (shown instead of the generic list above).
$__information['general_delete_scope'] = array(
	'client' => 'Its domains, databases, mail accounts and FTP users are deleted too.',
	'domain' => 'Its website, mail accounts, FTP users and stats are deleted too.',
	'subdomain' => 'Its website, mail accounts, FTP users and stats are deleted too.',
	'mysqldb' => 'The database and its data are deleted. The database user is removed.',
	'ddatabase' => 'The database and its data are deleted. The database user is removed.',
	'ftpuser' => 'Only the FTP user is deleted. Its files stay on disk.',
	'mailaccount' => 'The mailbox and the messages in it are deleted.',
	'all_mailaccount' => 'The mailbox and the messages in it are deleted.',
	'cron' => 'Only the scheduled task is deleted.',
	'ticket' => 'Only the ticket and its replies are deleted, for everyone who can see it.',
	'smessage' => 'Only the message is deleted, for you and for everyone it was sent to.',
);

$__information['dnsslave_addform__pre'] = "<p>Add 'Slave Domain' for domain want to slaved and add their 'Master IP Address' where domain exists in primary location (must be 'allow-transfer' for this server IP address in their primary DNS server setting).</p>";

$__information['watchdog_addform__pre'] = "<p>Settings:" .
	"<ul>" .
		"<li>Servicename - service identity</li>" .
		"<li>Watchdog activated - enable or disable Watchdog service monitoring</li>" .
		"<li>Port - service port number</li>" .
		"<li>Action - command required to restart service</li>" .
	"</ul></p>" .
	"<p><b>Note</b>: - usually 'Action' to restart service is 'service XXX restart'.</p>";

$__information['updateform_webbasics_pre'] =
	"<p>By default, document root location is '/home/[user]/[domain]'.</p>" .
	"<p>Click 'Enable Directory Index' if want listing directories.</p>" .
	"<p>Attention:" .
		"<ul>" .
			"<li>If using 'authorize' SSL (like Let's Encrypt SSL), browser may redirect to https automatically</li>" .
		"</ul>" .
	"</p>";

$__information['updateform_webfeatures_pre'] =
	"<p>In web proxy (like Nginx-proxy), select 'back-end' in 'Web Selected' mean execute php in back side (Apache) under Nginx-proxy. " .
	"Otherwise, select 'front-end' mean execute php in front side (Nginx) under pure Nginx.</p>" .
	"<p>If enable 'multiple php', possible select php for website under 'Php Selected'. " .
	"Select '--Php Used--' mean use php where declare in 'Php Used' under 'Webserver Configure'.</p>" .
	"<p>Set 'Timeout' (in seconds) to modified 'idle timeout' for php process.</p>" .
	"<p>Set 'Microcache Time' (in seconds) to implement microcache for nginx or hiawatha.</p>" .
	"<p>Use 'General Header' and 'HTTPS Header' default value for securing website in 'medium' level.</p>";

$__information['phpmodule_list__pre'] = "<p>Click 'enable' ('+' sign) to enable module; click 'disable' ('-' sign) to disable module.</p>" .
	"<p><b>Note</b>: need click 'restart' ('*' sign) to restart 'php-fpm' service (all changes impact to 'php-fpm' service).</p>" .
	"<p>By default, certain modules already enabled ('.ini'; example: 'bcmath.ini') and others already disabled ('.nonini'; example: 'dba.nonini').</p>" .
	"<p>Disabled for enable modules will change their config file from '*.ini' to '*_unused.nonini' (example: 'bcmatch.ini' to 'bcmath_unused.nonini').</p>" .
	"<p>Otherwise, enabled for disable module will be change '*.nonini' to '*_used.ini' (example: 'dba.nonini' to 'dba_used.nonini').</p>";

$__information['sendmailban_addform__pre'] = "<p>Add 'Target' directory to ban PHP's sendmail.</p>" .
	"<p>If select '/' that mean ban all sendmails from all domains under this client.</p>" .
	"<p>Under 'admin', enable 'As Absolute Path' if want absolute path. Example: '/home' will be convert to '/home' instead '/home/admin/home'";


