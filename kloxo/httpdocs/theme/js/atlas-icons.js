/*
 * Kloxo CP "Atlas": two-tone tool icons for the Home tiles.
 * Ported from the Atlas design file (duotone: soft fill + accent stroke per category tone).
 * AtlasChrome.icons.svg(label, cls) returns inline SVG or '' when the label has no icon, in
 * which case the legacy font glyph stays.
 */
(function (win) {
	'use strict';
	const TI = {"All": "<rect x=\"3\" y=\"3\" width=\"7\" height=\"7\" rx=\"1\"/><rect x=\"14\" y=\"3\" width=\"7\" height=\"7\" rx=\"1\"/><rect x=\"3\" y=\"14\" width=\"7\" height=\"7\" rx=\"1\"/><rect x=\"14\" y=\"14\" width=\"7\" height=\"7\" rx=\"1\"/>", "Action Logs": "<path d=\"M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z\"/><path d=\"M14 3v5h5\"/><path data-s d=\"M9 13h6M9 17h4\"/>", "Servers": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"6\" rx=\"1.5\"/><rect x=\"3\" y=\"14\" width=\"18\" height=\"6\" rx=\"1.5\"/><path d=\"M7 7h.01M7 17h.01M11 7h6M11 17h6\"/>", "Clients": "<circle cx=\"9\" cy=\"8\" r=\"3.5\"/><path d=\"M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6\"/><path d=\"M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2.2.6 3.5 2.5 3.8 6\"/>", "Resource Plans": "<path d=\"M12 3l9 5-9 5-9-5z\"/><path d=\"M3 13l9 5 9-5\"/>", "HelpDesk": "<path d=\"M4 14v-2a8 8 0 0 1 16 0v2\"/><rect x=\"3\" y=\"14\" width=\"4\" height=\"6\" rx=\"1.5\"/><rect x=\"17\" y=\"14\" width=\"4\" height=\"6\" rx=\"1.5\"/><path d=\"M19 20c0 1.5-2 2-5 2\"/>", "Messages": "<path d=\"M4 5h16v11H9l-5 4z\"/><path d=\"M8 9h8M8 12h5\"/>", "Recovery Console": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><circle cx=\"12\" cy=\"12\" r=\"3.5\"/><path d=\"M5.6 5.6l3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9\"/>", "Password": "<rect x=\"3\" y=\"7\" width=\"18\" height=\"10\" rx=\"2\"/><path d=\"M7 12h.01M12 12h.01M17 12h.01\"/>", "Custom Buttons": "<rect x=\"3\" y=\"7\" width=\"18\" height=\"10\" rx=\"3\"/><path d=\"M12 10v4M10 12h4\"/>", "Information": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><path data-s d=\"M12 11v6M12 7.5h.01\"/>", "Update": "<path data-f d=\"M12 4l6 7h-4v6h-4v-6H6z\"/><path d=\"M5 21h14\"/>", "PHP Configure": "<path d=\"m8 8-4 4 4 4M16 8l4 4-4 4\"/><path data-s d=\"M14 5l-4 14\"/>", "Advanced PHP Configure": "<path d=\"M8 4c-2 0-3 1-3 3v2c0 1.5-1 2.5-2 3 1 .5 2 1.5 2 3v2c0 2 1 3 3 3\"/><path data-s d=\"M16 4c2 0 3 1 3 3v2c0 1.5 1 2.5 2 3-1 .5-2 1.5-2 3v2c0 2-1 3-3 3\"/>", "Auxiliary Logins": "<circle cx=\"10\" cy=\"8\" r=\"3.5\"/><path d=\"M3 20c.5-4 3-6 7-6\"/><path d=\"M17 14v6M14 17h6\"/>", "Login History": "<path d=\"M3 12a9 9 0 1 0 3-6.7L3 8\"/><path d=\"M3 3v5h5\"/><path data-s d=\"M12 8v4l3 2\"/>", "Shell Access": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"16\" rx=\"2\"/><path d=\"m7 9 3 3-3 3M13 15h4\"/>", "DNS Templates": "<circle cx=\"12\" cy=\"5\" r=\"2.5\"/><circle cx=\"5\" cy=\"19\" r=\"2.5\"/><circle cx=\"19\" cy=\"19\" r=\"2.5\"/><path d=\"M12 7.5v4M12 11.5l-7 5M12 11.5l7 5\"/>", "Backup / Restore": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"5\" rx=\"1\"/><path d=\"M5 9v10h14V9M10 13h4\"/>", "IP Addresses": "<path d=\"M12 21s-6-5.5-6-11a6 6 0 0 1 12 0c0 5.5-6 11-6 11z\"/><circle cx=\"12\" cy=\"10\" r=\"2.5\"/>", "SSL Certificates": "<rect x=\"5\" y=\"11\" width=\"14\" height=\"9\" rx=\"2\"/><path d=\"M8 11V8a4 4 0 0 1 8 0v3\"/>", "FTP Users": "<circle cx=\"9\" cy=\"8\" r=\"3.5\"/><path d=\"M2.5 20c.5-4 3-6 6.5-6 1 0 1.9.2 2.7.5\"/><path d=\"M15 15h6M18 12l3 3-3 3\"/>", "MySQL Databases": "<ellipse cx=\"12\" cy=\"5\" rx=\"8\" ry=\"3\"/><path d=\"M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6\"/>", "File Manager": "<path d=\"M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z\"/>", "Default Domain": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18\"/>", "Cron Tasks": "<rect x=\"3\" y=\"5\" width=\"18\" height=\"16\" rx=\"2\"/><path d=\"M3 10h18M8 3v4M16 3v4\"/><path data-s d=\"M9 15l2 2 4-4\"/>", "Traceroute": "<circle cx=\"6\" cy=\"18\" r=\"2.5\"/><circle cx=\"18\" cy=\"6\" r=\"2.5\"/><path d=\"M8.5 18H15a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h6.5\"/>", "Services": "<rect x=\"3\" y=\"5\" width=\"18\" height=\"14\" rx=\"2\"/><path d=\"M10 9.5v5l4.5-2.5z\"/>", "Processes": "<rect x=\"6\" y=\"6\" width=\"12\" height=\"12\" rx=\"2\"/><path d=\"M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4\"/>", "Component Info": "<path d=\"M21 8l-9-5-9 5v8l9 5 9-5z\"/><path d=\"M3 8l9 5 9-5M12 13v8\"/>", "Command Center": "<path d=\"M9 9h6v6H9zM9 9V6a3 3 0 1 0-3 3zM15 9V6a3 3 0 1 1 3 3zM9 15v3a3 3 0 1 1-3-3zM15 15v3a3 3 0 1 0 3-3z\"/>", "Switch Program": "<path d=\"M7 7h12l-3-3\"/><path data-s d=\"M17 17H5l3 3\"/>", "Timezone": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M12 7v5l3 2\"/>", "SSH Terminal": "<path d=\"m5 8 4 4-4 4\"/><path data-s d=\"M12 17h7\"/>", "Log Manager": "<path d=\"M8 6h13M8 12h13M8 18h13\"/><path data-s d=\"M3 6h.01M3 12h.01M3 18h.01\"/>", "Driver Configuration": "<path d=\"M9 2v5M15 2v5\"/><path d=\"M6 7h12v4a6 6 0 0 1-12 0z\"/><path d=\"M12 17v5\"/>", "Reboot": "<path d=\"M21 12a9 9 0 1 1-2.6-6.4\"/><path data-s d=\"M21 4v5h-5\"/>", "Poweroff": "<path d=\"M6.4 6.6a8 8 0 1 0 11.2 0\"/><path data-s d=\"M12 3v9\"/>", "SSH Configure": "<path d=\"M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12\"/><circle cx=\"16\" cy=\"6\" r=\"2\"/><circle cx=\"10\" cy=\"12\" r=\"2\"/><circle cx=\"18\" cy=\"18\" r=\"2\"/>", "Watchdog": "<path d=\"M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z\"/><circle cx=\"12\" cy=\"12\" r=\"3\"/>", "UFW Firewall": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"16\" rx=\"1\"/><path d=\"M3 9.5h18M3 15h18M9 4v5.5M15 9.5V15M9 15v5\"/>", "Fail2Ban": "<circle cx=\"10\" cy=\"8\" r=\"3.5\"/><path d=\"M3 20c.5-4 3-6 7-6\"/><circle cx=\"17.5\" cy=\"17.5\" r=\"4\"/><path d=\"m14.7 20.3 5.6-5.6\"/>", "Blocked IP Addresses": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M5.6 5.6l12.8 12.8\"/>", "SSH Authorized Keys": "<circle cx=\"8\" cy=\"15\" r=\"4\"/><path d=\"m11 12 9-9M16 7l3 3\"/>", "Mail Server Settings": "<rect x=\"3\" y=\"5\" width=\"18\" height=\"14\" rx=\"2\"/><path d=\"m3 7 9 6 9-6\"/>", "Mail Queue": "<rect x=\"4\" y=\"9\" width=\"16\" height=\"11\" rx=\"2\"/><path d=\"m4 11 8 5 8-5M7 5h10M9 2h6\"/>", "Mails Per Client": "<rect x=\"3\" y=\"4\" width=\"14\" height=\"10\" rx=\"2\"/><path d=\"m3 6 7 5 7-5\"/><path data-s d=\"M6 21v-4M11 21v-6M16 21v-3M21 21v-8\"/>", "FTP Sessions": "<path d=\"M8 4v16M4 8l4-4 4 4\"/><path data-s d=\"M16 20V4M12 16l4 4 4-4\"/>", "Webserver Configure": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"16\" rx=\"2\"/><path d=\"M3 9h18\"/><circle cx=\"12\" cy=\"14.5\" r=\"3\"/><path d=\"M9 14.5h6\"/>", "FTP Configure": "<path data-f d=\"M7 18a4 4 0 0 1-.5-8A6 6 0 0 1 18 9a4.5 4.5 0 0 1 .5 9H17z\"/><path data-s d=\"M12 12v8M9 15l3-3 3 3\"/>", "PHP Module Status": "<path d=\"M10 4a2 2 0 1 1 4 0v2h4a1 1 0 0 1 1 1v4h-2a2 2 0 1 0 0 4h2v4a1 1 0 0 1-1 1h-4v-2a2 2 0 1 0-4 0v2H6a1 1 0 0 1-1-1v-4h2a2 2 0 1 0 0-4H5V7a1 1 0 0 1 1-1h4z\"/>", "SQL Manager": "<ellipse cx=\"11\" cy=\"5\" rx=\"7\" ry=\"3\"/><path d=\"M4 5v6c0 1.7 3.1 3 7 3M4 11v6c0 1.7 3.1 3 7 3\"/><path d=\"M14 20l1-3 5-5 2 2-5 5z\"/>", "MySQL Password Reset": "<path d=\"M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4\"/><path data-s d=\"M9 12h.01M12 12h.01M15 12h.01\"/>", "Database Admins": "<ellipse cx=\"10\" cy=\"5\" rx=\"7\" ry=\"3\"/><path d=\"M3 5v6c0 1.7 3.1 3 7 3M3 11v6c0 1.7 3.1 3 7 3\"/><circle cx=\"18\" cy=\"15\" r=\"2.5\"/><path d=\"M13.5 21c.4-2.5 2-3.5 4.5-3.5s4.1 1 4.5 3.5\"/>", "Scavenge Time": "<path d=\"M6 3h12M6 21h12M7 3v3a5 5 0 0 0 2 4l3 2-3 2a5 5 0 0 0-2 4v3M17 3v3a5 5 0 0 1-2 4l-3 2 3 2a5 5 0 0 1 2 4v3\"/><path data-f d=\"M9.5 19l2.5-3 2.5 3z\"/>", "General Settings": "<circle cx=\"12\" cy=\"12\" r=\"3\"/><path d=\"M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z\"/>", "Under Maintenance": "<path d=\"M14.7 6.3a4 4 0 0 0-5.4 5.1L3 17.7 6.3 21l6.3-6.3a4 4 0 0 0 5.1-5.4L15 12l-3-3z\"/>", "Self Backup Configure": "<rect x=\"3\" y=\"3\" width=\"18\" height=\"18\" rx=\"2\"/><path d=\"M7 3v6h8V3M8 21v-7h8v7\"/>", "Upload": "<path data-f d=\"M12 17l-6-7h4V4h4v6h4z\"/><path d=\"M5 21h14\"/>", "Force Delete Server": "<path d=\"M3 6h18M8 6V4h8v2\"/><path data-f d=\"M6 6l1 14h10l1-14z\"/><path data-s d=\"M10 11v5M14 11v5\"/>", "Directory Indexes": "<rect x=\"3\" y=\"3\" width=\"7\" height=\"5\" rx=\"1\"/><rect x=\"14\" y=\"10\" width=\"7\" height=\"5\" rx=\"1\"/><rect x=\"14\" y=\"17\" width=\"7\" height=\"4\" rx=\"1\"/><path d=\"M6.5 8v10.5H14M6.5 12.5H14\"/>", "Miscellaneous Info": "<circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M8 12h.01M12 12h.01M16 12h.01\"/>", "Upload Logo": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"16\" rx=\"2\"/><circle cx=\"9\" cy=\"10\" r=\"1.5\"/><path d=\"m21 16-5-5-8 8\"/>", "Child Appearance": "<path d=\"M12 3a9 9 0 1 0 0 18c1.5 0 2-1 2-2s-.5-1.5-.5-2.5S14.5 15 16 15h2a3 3 0 0 0 3-3c0-5-4-9-9-9z\"/><circle cx=\"7.5\" cy=\"11\" r=\"1\"/><circle cx=\"10\" cy=\"7\" r=\"1\"/><circle cx=\"15\" cy=\"7\" r=\"1\"/>", "Control Panel Configure": "<rect x=\"3\" y=\"3\" width=\"8\" height=\"10\" rx=\"1.5\"/><rect x=\"13\" y=\"3\" width=\"8\" height=\"6\" rx=\"1.5\"/><rect x=\"13\" y=\"11\" width=\"8\" height=\"10\" rx=\"1.5\"/><rect x=\"3\" y=\"15\" width=\"8\" height=\"6\" rx=\"1.5\"/>", "Skeleton And Disable": "<path d=\"M12 3a8 8 0 0 0-5 14v3h10v-3a8 8 0 0 0-5-14z\"/><circle cx=\"9.5\" cy=\"11\" r=\"1.3\"/><circle cx=\"14.5\" cy=\"11\" r=\"1.3\"/><path d=\"M10 20v-2M14 20v-2\"/>", "Blocked Logins": "<circle cx=\"9\" cy=\"8\" r=\"3.5\"/><path d=\"M2.5 20c.5-4 3-6 6.5-6\"/><rect x=\"14\" y=\"14\" width=\"7\" height=\"6\" rx=\"1\"/><path d=\"M15.5 14v-1.5a2 2 0 0 1 4 0V14\"/>", "Notification": "<path data-f d=\"M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8z\"/><path data-s d=\"M10 20a2 2 0 0 0 4 0\"/>", "Disable Policy": "<path d=\"M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z\"/><path d=\"M14 3v5h5\"/><path data-s d=\"M9.5 12.5l5 5M14.5 12.5l-5 5\"/>", "Login Options": "<path d=\"M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4\"/><path data-s d=\"M10 17l5-5-5-5M15 12H3\"/>", "Secondary/Slave DNS Configures": "<rect x=\"8\" y=\"8\" width=\"13\" height=\"13\" rx=\"2\"/><path d=\"M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3\"/>"};
	const ACC = {"All":[3],"Action Logs":[2],"Servers":[2],"Clients":[2],"Resource Plans":[1],"HelpDesk":[3],"Messages":[1],"Recovery Console":[2],"Password":[1],"Custom Buttons":[1],"Information":[1],"Update":[0],"PHP Configure":[1],"Advanced PHP Configure":[1],"Auxiliary Logins":[2],"Login History":[2],"Shell Access":[1],"DNS Templates":[0],"Backup / Restore":[1],"IP Addresses":[1],"SSL Certificates":[1],"FTP Users":[2],"MySQL Databases":[1],"File Manager":[1],"Default Domain":[1],"Cron Tasks":[2],"Traceroute":[1],"Services":[1],"Processes":[1],"Component Info":[1],"Command Center":[1],"Switch Program":[1],"Timezone":[1],"SSH Terminal":[1],"Log Manager":[1],"Driver Configuration":[2],"Reboot":[1],"Poweroff":[1],"SSH Configure":[2],"Watchdog":[1],"UFW Firewall":[1],"Fail2Ban":[2,3],"Blocked IP Addresses":[1],"SSH Authorized Keys":[1],"Mail Server Settings":[1],"Mail Queue":[1],"Mails Per Client":[2],"FTP Sessions":[1],"Webserver Configure":[3],"FTP Configure":[1],"PHP Module Status":[1],"SQL Manager":[2],"MySQL Password Reset":[1],"Database Admins":[2,3],"Scavenge Time":[1],"General Settings":[0],"Under Maintenance":[0],"Self Backup Configure":[1],"Force Delete Server":[2],"Directory Indexes":[3],"Miscellaneous Info":[1],"Upload Logo":[1],"Child Appearance":[1,2,3],"Control Panel Configure":[1],"Skeleton And Disable":[1,2],"Blocked Logins":[2,3],"Notification":[1],"Disable Policy":[2],"Login Options":[1],"Secondary/Slave DNS Configures":[0]};
	/* extra accent details for icons that were a single shape */
	const ADD = {
	  "File Manager": '<path d="M3 10h18"/>',
	  "PHP Module Status": '<circle cx="12" cy="12" r="1.4"/>',
	  "Command Center": '<rect x="10.5" y="10.5" width="3" height="3" rx=".5"/>'
	};
	const NOFILL = new Set(["Command Center", "Under Maintenance", "Advanced PHP Configure"]);
	const FORCEFILL = { "Notification": [0] };
	const duoize = (label, svg) => {
	  svg = svg.replace(/\s+data-[sf]\b/g, '') + (ADD[label] || '');
	  const acc = new Set(ACC[label] || []), force = new Set(FORCEFILL[label] || []);
	  let n = -1;
	  return svg.replace(/<(path|rect|circle|ellipse)\b([^>]*?)\s*\/>/g, (m, tag, a) => {
	    n++;
	    const closed = tag !== 'path' || /d="[^"]*[zZ]"/.test(a) || force.has(n);
	    if (acc.has(n)) return `<${tag}${a} style="stroke:var(--ic-acc);${closed ? 'fill:var(--ic-acc-soft)' : ''}"/>`;
	    if (closed && !NOFILL.has(label)) return `<${tag}${a} style="fill:var(--ic-fill)"/>`;
	    return m;
	  });
	};
	/* Tiles only the admin sees on a client's Home (management actions of the parent): own icons so they match the rest */
	TI['Limit'] = '<path d="M3.3 19a10 10 0 1 1 17.4 0"/><path d="M12 14l4-4"/><circle cx="12" cy="14" r="1.6"/>';
	ACC['Limit'] = [1];
	TI['Change Plan'] = '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>';
	ACC['Change Plan'] = [1];
	TI['Resend Welcome Message'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>';
	ACC['Resend Welcome Message'] = [1];
	TI['Change Owner'] = '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M17 8h5"/><path d="m20 5 3 3-3 3"/>';
	ACC['Change Owner'] = [2];
	TI['Login As'] = '<path d="M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>';
	ACC['Login As'] = [1];
	TI['Click Install'] = '<path d="M12 3v11"/><path d="m7.5 10 4.5 4.5 4.5-4.5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>';
	ACC['Click Install'] = [1];
	TI['Apps'] = '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>';
	ACC['Apps'] = [1, 2, 3];
	TI['Disable It'] = '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>';
	ACC['Disable It'] = [1];
	TI['Enable It'] = '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>';
	ACC['Enable It'] = [1];
	TI['CP Disable'] = '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>';
	ACC['CP Disable'] = [1];
	TI['CP Enable'] = '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>';
	ACC['CP Enable'] = [1];
	/* Mail Account tiles (client Mail Accounts > one account) */
	TI['Mail Forwards'] = '<rect x="3" y="5" width="12" height="10" rx="2"/><path d="m3 7 6 4 6-4"/><path d="M17 14h5"/><path d="m19.5 11.5 2.5 2.5-2.5 2.5"/>';
	ACC['Mail Forwards'] = [2];
	TI['Auto Responders'] = '<path d="M9 7 4 12l5 5"/><path d="M4 12h9a7 7 0 0 1 7 7v1"/>';
	ACC['Auto Responders'] = [1];
	TI['Filter Configure'] = '<path d="M3 5h18l-7 8v6l-4-2v-4z"/>';
	ACC['Filter Configure'] = [0];
	TI['Configure'] = '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>';
	ACC['Configure'] = [0];
	TI['Spam Training'] = '<path d="M3 9l9-5 9 5-9 5z"/><path d="M7 11.5V16c0 1.2 2.2 2.5 5 2.5s5-1.3 5-2.5v-4.5"/><path d="M21 9v6"/>';
	ACC['Spam Training'] = [0];
	TI['Webmail'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>';
	ACC['Webmail'] = [1];
	/* Domain Home tiles: each label gets its own icon, separate from the section mark. */
	TI['Manage DNS'] = '<circle cx="12" cy="5" r="2.5"/><circle cx="5" cy="19" r="2.5"/><circle cx="19" cy="19" r="2.5"/><path d="M12 7.5v3.5M12 11l-5.5 5.5M12 11l5.5 5.5"/>';
	ACC['Manage DNS'] = [0];
	TI['Error Log'] = '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 11v4M12 17h.01"/>';
	ACC['Error Log'] = [2];
	TI['Access Log'] = '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>';
	ACC['Access Log'] = [0];
	TI['PHP Log'] = '<path d="m8 8-4 4 4 4M16 8l4 4-4 4"/><path d="M14 5l-4 14"/>';
	ACC['PHP Log'] = [1];
	TI['Visitor Stats'] = '<path d="M4 19V5M4 19h16"/><rect x="7" y="11" width="3" height="5"/><rect x="12" y="8" width="3" height="8"/><rect x="17" y="6" width="3" height="10"/>';
	ACC['Visitor Stats'] = [2];
	TI['Traffic History'] = '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 8v4l3 2"/>';
	ACC['Traffic History'] = [2];
	TI['Latest Visitors'] = '<circle cx="9" cy="8" r="3"/><path d="M3 19c.6-3.4 2.8-5 6-5s5.4 1.6 6 5"/><circle cx="17" cy="9" r="2.2"/><path d="M16 19c.3-2 1.4-3.2 3.2-3.6"/>';
	ACC['Latest Visitors'] = [0];
	TI['Domain Processed Log'] = '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9 14 2 2 4-4"/>';
	ACC['Domain Processed Log'] = [2];
	TI['Web Basics'] = '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 13h6M7 16h4"/>';
	ACC['Web Basics'] = [2];
	TI['Web Features'] = '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>';
	ACC['Web Features'] = [1];
	TI['Protected Directories'] = '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><rect x="9" y="12" width="6" height="5" rx="1"/><path d="M10.5 12v-1.2a1.5 1.5 0 0 1 3 0V12"/>';
	ACC['Protected Directories'] = [1];
	TI['Block IP'] = '<circle cx="12" cy="12" r="9"/><path d="m7 7 10 10"/><path d="M8 12h8"/>';
	ACC['Block IP'] = [1];
	TI['PHPinfo'] = '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>';
	ACC['PHPinfo'] = [1];
	TI['Image Manager'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-8 8"/>';
	ACC['Image Manager'] = [1];
	TI['Server Aliases'] = '<path d="M10 14a4 4 0 0 0 5.7 0l2.3-2.3a4 4 0 0 0-5.7-5.7L11 7"/><path d="M14 10a4 4 0 0 0-5.7 0L6 12.3a4 4 0 0 0 5.7 5.7L13 17"/>';
	ACC['Server Aliases'] = [0];
	TI['Redirects'] = '<path d="M7 7h9l-2.5-2.5M16 7l-2.5 2.5"/><path d="M17 17H8l2.5 2.5M8 17l2.5-2.5"/>';
	ACC['Redirects'] = [0];
	TI['DNSless Preview'] = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M4 4l16 16"/>';
	ACC['DNSless Preview'] = [1];
	TI['Preview Configure'] = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M19 4v3M19 4h-3"/>';
	ACC['Preview Configure'] = [1];
	TI['Check DNS'] = '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="m8.5 11 1.8 1.8 3.4-3.6"/>';
	ACC['Check DNS'] = [2];
	TI['Mail Forward / Aliases'] = '<rect x="3" y="6" width="12" height="10" rx="2"/><path d="m3 8 6 4 6-4"/><path d="M16 12h5"/><path d="m18.5 9.5 2.5 2.5-2.5 2.5"/>';
	ACC['Mail Forward / Aliases'] = [2];
	TI['Catchall Configure'] = '<path d="M4 8h16v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M4 8 12 3l8 5"/><path d="M9 14h6"/>';
	ACC['Catchall Configure'] = [1];
	TI['Remote Mail'] = '<rect x="3" y="6" width="13" height="11" rx="2"/><path d="m3 8 6.5 4.5L16 8"/><path d="M18 5h3v8"/><path d="m18 9 3-4"/>';
	ACC['Remote Mail'] = [2];
	TI['Edit MX'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/><path d="M16 16h5M18.5 13.5v5"/>';
	ACC['Edit MX'] = [2];
	TI['Email Auth'] = '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/><path d="m9.5 15.5 1.7 1.7 3.3-3.4"/>';
	ACC['Email Auth'] = [2];
	TI['Webmail Application'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/><circle cx="17.5" cy="16.5" r="2.5"/>';
	ACC['Webmail Application'] = [2];
	TI['Mail Accounts'] = '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/><path d="M8 16h8"/>';
	ACC['Mail Accounts'] = [2];
	ACC['Upload'] = [1];
	/* explicit bundled SVG (lucide / tabler / ikonate / fontawesome solid) when a label has no duotone path */
	var PACK = {
		'password': 'lucide:key',
		'information': 'lucide:info',
		'limit': 'lucide:gauge',
		'change plan': 'lucide:layers',
		'login as': 'lucide:log-in',
		'cp disable': 'lucide:lock',
		'cp enable': 'lucide:lock-open',
		'disable it': 'lucide:ban',
		'enable it': 'lucide:circle-check',
		'dns template pool': 'lucide:globe',
		'resend welcome message': 'lucide:mail',
		'action logs': 'lucide:scroll-text',
		'recovery console': 'lucide:life-buoy',
		'custom buttons': 'lucide:square-plus',
		'auxiliary logins': 'lucide:user-plus',
		'login history': 'lucide:history',
		'shell access': 'lucide:terminal',
		'blocked logins': 'lucide:user-x',
		'notification': 'lucide:bell',
		'disable policy': 'lucide:file-x',
		'login options': 'lucide:door-open',
		'skeleton and disable': 'ikonate:danger',
		'miscellaneous info': 'lucide:contact',
		'upload logo': 'lucide:image-up',
		'control panel configure': 'lucide:sliders-horizontal',
		'secondary/slave dns configures': 'lucide:server',
		'add reseller': 'lucide:user-plus',
		'add customer': 'lucide:user-plus',
		'helpdesk configuration': 'ikonate:support',
		'helpdesk categories': 'lucide:tags',
		'allowed logins': 'lucide:shield-check',
		'appearance': 'lucide:palette',
		'hostname': 'lucide:globe',
		'white list': 'lucide:shield',
		'whitelist': 'lucide:shield',
		'logwatch': 'lucide:eye',
		'schedule configuration': 'lucide:calendar-clock',
		'ftp configuration': 'lucide:folder-cog',
		'add simple': 'lucide:clock-plus',
		'add complex': 'lucide:braces',
		'admin': 'lucide:folder',
		'upload': 'lucide:upload'
	};
	/* Home tiles that should not reuse the generic user glyph / weak duotone shapes */
	var PACK_FIRST = {
		'password': 1, 'information': 1, 'limit': 1, 'change plan': 1, 'login as': 1,
		'cp disable': 1, 'cp enable': 1, 'disable it': 1, 'enable it': 1, 'dns template pool': 1
	};
	function packUrl(spec) {
		if (!spec) { return ''; }
		var cut = spec.indexOf(':');
		if (cut < 0) { return '/theme/fontawesome/svgs/solid/' + spec + '.svg'; }
		var set = spec.slice(0, cut);
		var name = spec.slice(cut + 1);
		if (set === 'ikonate') { return '/theme/icons/ikonate/' + name + '.svg'; }
		if (set === 'lucide') { return '/theme/icons/lucide/' + name + '.svg'; }
		if (set === 'tabler') { return '/theme/icons/tabler/' + name + '.svg'; }
		if (set === 'tablerfilled') { return '/theme/icons/tablerfilled/' + name + '.svg'; }
		if (set === 'bootstrap') { return '/theme/icons/bootstrap/' + name + '.svg'; }
		if (set === 'regular') { return '/theme/fontawesome/svgs/regular/' + name + '.svg'; }
		if (set === 'brands') { return '/theme/fontawesome/svgs/brands/' + name + '.svg'; }
		return '/theme/fontawesome/svgs/solid/' + name + '.svg';
	}
	function packSpec(label) {
		var n = norm(label);
		if (PACK[n]) { return PACK[n]; }
		var aliasKey = ALIAS[n];
		if (aliasKey && PACK[norm(aliasKey)]) { return PACK[norm(aliasKey)]; }
		return '';
	}
	function packMarkup(label, cls) {
		var url = packUrl(packSpec(label));
		if (!url) { return ''; }
		return '<span class="tool-pack-icon ' + (cls || '') + '" style="-webkit-mask-image:url(\'' + url + '\');mask-image:url(\'' + url + '\')" aria-hidden="true"></span>';
	}
	function norm(s) { return String(s || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
	var LOOKUP = {};
	Object.keys(TI).forEach(function (k) { LOOKUP[norm(k)] = k; });
	var ALIAS = { 'secondary/slave dns configures': 'Secondary/Slave DNS Configures',
		/* menu entries that have no Home tile of their own borrow the icon of the tool they belong to */
		'dns template pool': 'DNS Templates', 'all clients': 'Clients', 'add reseller': 'Clients', 'add customer': 'Clients',
		'domains': 'Default Domain', 'all domains': 'Default Domain', 'subdomains': 'Default Domain', 'pointer domains': 'Default Domain', 'all pointer domains': 'Default Domain',
		'mail accounts': 'Mail Server Settings', 'all mail accounts': 'Mail Server Settings', 'all mail forwards': 'Mail Server Settings', 'all mailing lists': 'Mail Server Settings',
		'smtp protection': 'Mail Server Settings', 'whitelist ips': 'Mail Server Settings',
		'all databases': 'MySQL Databases', 'all ftp users': 'FTP Users', 'ftp configuration': 'FTP Configure',
		'all cron tasks': 'Cron Tasks', 'add simple': 'Cron Tasks', 'add complex': 'Cron Tasks',
		'all auxiliaries': 'Auxiliary Logins', 'helpdesk configuration': 'HelpDesk', 'helpdesk categories': 'HelpDesk', 'release notes': 'Update',
		'appearance': 'Child Appearance', 'allowed logins': 'Blocked Logins', 'schedule configuration': 'Backup / Restore',
		'white list': 'Fail2Ban', 'whitelist': 'Fail2Ban', 'logwatch': 'Log Manager', 'hostname': 'Timezone', 'admin': 'File Manager' };
	function find(label) { var n = norm(label); return LOOKUP[n] || ALIAS[n] || ''; }
	win.AtlasIcons = {
		has: function (label) { return find(label) !== '' || packSpec(label) !== ''; },
		svg: function (label, cls) {
			if (PACK_FIRST[norm(label)]) {
				var packed = packMarkup(label, cls);
				if (packed) { return packed; }
			}
			var k = find(label);
			if (k) {
				return '<svg class="' + (cls || '') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + duoize(k, TI[k]) + '</svg>';
			}
			return packMarkup(label, cls);
		}
	};
})(window);
