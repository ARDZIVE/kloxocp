<?php
declare(strict_types=1);

/**
 * Update page: Check / Update now in the hero, Nightly saves on its own, JSON island.
 * php-cli source checks; browser behaviour is checked separately in headless Chrome.
 */

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs/';
$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

$js = (string) file_get_contents($root . 'theme/js/atlas-update.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-update.css');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$ul = (string) file_get_contents($root . 'driver/pserver/lxupdatelib.php');
$msg = (string) file_get_contents($root . 'lang/en-us/messagelib.php');

echo "== assets\n";
check(str_contains($html, 'atlas-update.css') && str_contains($html, 'atlas-update.js'), 'assets are loaded in the Atlas block');
$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($root . 'theme/js/atlas-update.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas-update.js passes node --check');
}
check(!preg_match('/\beval\s*\(|new Function|document\.write/', $js), 'no eval / Function / document.write');
check(str_contains($js, 'data-at-error-up') && str_contains($js, "classList.contains('atlas')"), 'Atlas-only, failures are recorded on <html>');

echo "== island and buttons\n";
check(str_contains($ul, 'id="kloxo-up-board"') && str_contains($ul, 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT'), 'data island is printed and JSON_HEX_* encoded');
check(str_contains($ul, 'function showRawPrint') && str_contains($ul, 'printShowExtra'), 'island is printed from showRawPrint');
check(str_contains($js, "getElementById('kloxo-up-board')") && str_contains($js, 'up-hero-act'), 'JS reads the island and puts actions in the hero');
check(str_contains($js, "name=\"frm_submit\"") && str_contains($js, 'frm_lxupdate_c_installnow'), 'the real Check and Update now buttons are moved, not copied');
check(!str_contains($js, 'cloneNode'), 'no cloned form fields');
check(str_contains($ul, "'label' => 'Update Now'") && str_contains($ul, '__v_extra_buttons') && !str_contains($ul, "'disabled' => !\$st['available']"), 'Update Now is always in the form so live status can show it');
check(str_contains($js, "nowBtn.hidden") && str_contains($js, '/theme/lbin/update-status.php') && str_contains($js, 'POLL_RUNNING'), 'Update now is hidden until live status says a version is waiting; the page polls');
check(str_contains($js, 'Available rollback versions') && str_contains($js, 'frm_lxupdate_c_rollbacknow') && str_contains($js, 'frm_lxupdate_c_rollbackstamp'), 'Update page lists rollback versions and posts the selected stamp');
check(str_contains($js, 'row.created') && str_contains($js, 'Roll the panel back to'), 'each rollback row shows its date and Roll back asks first');
check(str_contains($css, 'up-rb-list') && str_contains($css, 'up-btn-rb'), 'rollback list is styled on the Update page');
check(str_contains($ul, "'label' => 'Roll back'") && str_contains($msg, 'update_rollback_started'), 'Roll back is a real form button with a toast');
check(str_contains($ul, 'is_dir($dir) && is_readable($dir)') && str_contains($ul, "selfUpdateCall('snapshots')") && str_contains($ul, '!is_readable($mf)'), 'an unreadable snapshot directory is listed through the backend');
$ep = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/lbin/update-status.php');
check(str_contains($ep, 'Lxupdate::rollbackSnapshots') && str_contains($ep, 'kloxo_update_status_snapshots') && str_contains($ep, 'lxupdatelib.php'), 'the Update poll uses the same rollback list as the page');
$kcp = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/bin/kloxocp');
check(str_contains($kcp, 'publishSnapshotTree') && str_contains($kcp, "root . '/var/backups'") && str_contains($kcp, 'A custom --snap-dir must not chmod /tmp'), 'upcp opens var/backups and every kept snapshot for the panel user');

echo "== easier behaviour\n";
check(str_contains($ul, "\$__desc_saveauto") && str_contains($ul, "saveauto") && str_contains($ul, "redirectBack('update_autosaved'"), 'Nightly switch can save without checking the repository');
check(str_contains($js, "saveAuto.value = '1'") && str_contains($js, "requestSubmit"), 'toggling Nightly posts saveauto');
check(str_contains($js, 'win.confirm') && str_contains($js, 'Install '), 'Update now asks before it starts');
check(str_contains($msg, "update_autosaved") && str_contains($msg, 'Nightly automatic updates'), 'toast for a Nightly save');
check(str_contains($js, 'if (html != null) { n.innerHTML = html; }') && str_contains($js, 'ui.badge.innerHTML = svg'), 'innerHTML is only the static-markup helper and the badge SVG');
check(substr_count($js, '.innerHTML =') === 2, 'exactly two innerHTML assignments');
check(str_contains($js, 'function paint') && str_contains($js, 'function poll') && str_contains($js, 'cache: \'no-store\''), 'live paint + poll against update-status.php');
check(str_contains($js, 'function applyToken') && str_contains($js, 'function submitFresh') && str_contains($js, 'data-up-go'), 'Check fetches the current token before it posts');
check(str_contains($js, 'input[name="frm_token"]') && str_contains($js, 'applyToken(j)'), 'the poll writes the session token into the open form');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
check(str_contains($core, 'function kloxo_csrf_mismatch_redirect') && str_contains($core, 'kloxo_csrf_mismatch_redirect()') && !str_contains($core, "display_die('Post token not match"), 'a stale token reloads the page instead of a blank error');
check(str_contains($msg, "page_token_expired"), 'toast for a page that was open too long');
check(str_contains($js, "job.state === 'running'") && str_contains($js, 'pageshow'), 'running jobs and bfcache pageshow re-fetch status');
check(str_contains($js, 'reloadWhenSettled') && str_contains($js, 'sawRunning') && str_contains($js, "searchParams.delete('frm_smessage')"), 'the page reloads once the running job has finished, without the leftover Updating toast');
check(str_contains($js, "assetOk('/theme/css/atlas.css')") && str_contains($js, "assetOk('/theme/js/atlas.js')") && str_contains($js, "assetOk('/theme/css/atlas-files.css')") && str_contains($js, "assetOk('/theme/js/atlas-files.js')") && !str_contains($js, 'data.installed === data.to'), 'reload waits until Atlas CSS and JS answer, and does not treat the version file alone as finished');
check(!str_contains($js, 'failN >= 4') && !str_contains($js, 'failN >= 6'), 'dropped polls during the panel restart do not reload the page early');
check(str_contains($ul, 'http-equiv="refresh"') && str_contains($ul, "\$data['running']"), 'a running job also meta-refreshes the show page');
check(str_contains($js, 'ui.h2.textContent = v.title') && str_contains($js, 'ui.p.textContent = v.sub'), 'status text uses textContent');

echo "== CSS\n";
check(preg_match('/^(?=[^\s])(?!body\.atlas|html body\.atlas|@|\}|\/|:root|\*)/m', $css) !== 1, 'rules are scoped to body.atlas');
check(str_contains($css, 'up-hero-act') && str_contains($css, 'justify-content: flex-end'), 'actions sit on the right of the hero');
check(str_contains($css, '@media (max-width: 760px)') && str_contains($css, 'prefers-reduced-motion'), 'phone layout and reduced motion');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
