<?php
declare(strict_types=1);

/**
 * Atlas File Manager: every tab rebuilt over the legacy ffile pages.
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

$js = (string) file_get_contents($root . 'theme/js/atlas-files.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-files.css');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$ff = (string) file_get_contents($root . 'driver/pserver/ffilelib.php');
$busy = (string) file_get_contents($root . 'theme/js/kloxo-busy.js');

echo "== assets\n";
check(str_contains($html, 'atlas-files.css') && str_contains($html, 'atlas-files.js'), 'assets are loaded in the Atlas block');
check(str_contains($html, 'headless-tree.js') && strpos($html, 'headless-tree.js') < strpos($html, 'atlas-files.js'), 'Headless Tree is loaded before the File Manager script');
$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($root . 'theme/js/atlas-files.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas-files.js passes node --check');
}
check(!preg_match('/\beval\s*\(|new Function|document\.write/', $js), 'no eval / Function / document.write');
check(str_contains($js, 'data-at-error-fm') && str_contains($js, "classList.contains('atlas')"), 'Atlas-only, failures are recorded on <html>');

echo "== island and skip\n";
check(str_contains($ff, 'id="kloxo-fm-data"') && str_contains($ff, 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT'), 'data island is printed and JSON_HEX_* encoded');
check(str_contains($ff, 'function isPanelFileManager') && str_contains($ff, 'browsebackup') && str_contains($ff, 'lxbackup'), 'Backup File Manager is not a panel File Manager');
check(str_contains($core, "\$cname === 'ffile'") && str_contains($core, 'Ffile::printListExtra'), 'do_list_class prints the island next to the legacy list');
check(str_contains($core, "Ffile::printBoard(\$object, 'perm')") && str_contains($core, "Ffile::printBoard(\$object, 'own')"), 'Permissions and Ownership print the island');
check(str_contains($js, "getElementById('kloxo-fm-data')") && str_contains($js, 'd0.panel === false') && str_contains($js, 'at-embed'), 'JS skips Backup, Log Manager and the folder picker');
check(str_contains($ff, 'static $printed = false'), 'the island is printed once');

echo "== list, upload, permissions\n";
check(str_contains($js, 'Drop files or a folder here to upload') && str_contains($js, 'DataTransfer') && str_contains($js, 'startUploading') && str_contains($js, 'webkitdirectory') && str_contains($js, 'function openUploadChoice') && !str_contains($js, 'Choose a folder') && str_contains($js, 'file-folder-upload.php'), 'list drop zone opens the Upload modal and can take a folder');
check(str_contains($ff, "array('upload_s' => null)") && str_contains($ff, 'isPanelFileManager()'), 'directory show keeps a hidden local-upload form for the drop zone');
check(str_contains($js, 'Apply permissions') && str_contains($js, 'sendchmod') && str_contains($js, "['755', 'Folders']") && str_contains($js, 'keepInForm'), 'Permissions uses rwx buttons and presets on the real chmod form');
check(str_contains($js, 'Apply ownership') && str_contains($js, 'sendchown'), 'Ownership submits through sendchown');
check(str_contains($js, 'From this computer') && str_contains($js, 'From a URL') && str_contains($js, 'From FTP'), 'Upload keeps the three real forms');
check(str_contains($js, 'function syncUploadTab') && str_contains($js, 'function withFolderPath') && str_contains($js, 'function openListedFolder') && str_contains($js, 'data-fm-upload-base'), 'Upload opens on the folder that is active in the File Manager');
check(str_contains($js, 'function enhanceGatorUpload') && !str_contains($js, 'filegator-panel.js') && !str_contains($js, 'KloxoFileUpload'), 'the Upload tab keeps its file field and does not load the old File Manager overlay');
check(str_contains($js, 'fm-alert') && str_contains($js, '#fdd') && str_contains($css, 'fm-alert') && str_contains($css, 'width: 100% !important'), 'Upload fields fill the card and the overwrite warning uses the Atlas alert');
check(str_contains($js, "['20', 'Tiny']") && str_contains($js, 'New folder') && str_contains($js, 'Rename'), 'Thumbnail, New folder and Rename wrap the real form');
check(str_contains($js, 'fm-zip-ready') && str_contains($js, 'file_zipped') && str_contains($js, 'Zipped files') && str_contains($css, 'fm-zip-dl'), 'after Zip the archive is in __zip with a Download button');
check(!str_contains($js, 'cloneNode'), 'no cloned form fields');
check(preg_match_all('/\.innerHTML\s*=/', $js) === 1 && str_contains($js, 'if (html != null) { n.innerHTML = html; }'), 'a single innerHTML assignment, in the static-markup helper');

echo "== CSS and busy reset\n";
check(preg_match('/^(?!body\.atlas|html body\.atlas|html\.at-js|@|\}|\s|\/|:root|\*)/m', $css) !== 1, 'rules are scoped to body.atlas');
check(str_contains($css, 'prefers-reduced-motion') && str_contains($css, '@media (max-width: 900px)'), 'reduced motion and phone layout');
check(str_contains($css, 'fm-drop') && str_contains($css, 'fm-bit-on') && str_contains($css, 'fm-up'), 'drop zone, permission bits and upload cards have styles');
check(str_contains($css, '.fm-presets') && str_contains($css, 'justify-content: center') && str_contains($js, 'fm-thumb') && str_contains($js, "['20', 'Tiny']"), 'Thumbnail size presets sit in a centred row');
check(str_contains($js, 'function thumbShots') && str_contains($js, 'fm-shots') && str_contains($ff, 'function thumbnailImages') && str_contains($css, '.fm-shot img') && str_contains($css, 'justify-content: center; align-items: stretch'), 'Thumbnail shows a centred preview of each image in the folder');
check(str_contains($js, 'function buildImage') && str_contains($js, "return 'image'") && str_contains($css, '.fm-preview img'), 'opening an image file shows the preview');
check(str_contains($css, 'at-fm-page') && str_contains($css, 'animation: fm-reveal') && str_contains($css, 'visibility: hidden;') && !str_contains($css, 'visibility: hidden !important') && str_contains($core, "\$htmlClass[] = 'at-fm-page'") && str_contains($html, 'revealFileManager') && str_contains($html, 'print_jscript_source($atlasFmJs, true)') && str_contains($html, 'print_css_source($atlasFmCss, true)'), 'legacy File Manager is hidden from the first paint, and the page comes back if the script never mounts');
check(str_contains($js, 'showLegacy') && str_contains($js, "addEventListener('DOMContentLoaded', run)") && !str_contains($js, 'setTimeout(run'), 'rebuild runs at DOMContentLoaded with no extra delay');
check(str_contains($js, 'function isListingPage') && str_contains($js, "v === 'list' || v === 'show'") && str_contains($js, 'no checkboxes'), 'an empty folder listing still mounts the Atlas list (not the old page)');
check(str_contains($js, 'function isSwitchForm') && str_contains($js, 'topjumpselect') && str_contains($js, 'new_name_f'), 'Rename uses the new-name form, not Switch To Another');
check(str_contains($js, 'nodeType === 3') && str_contains($js, 'removeChild') && str_contains($js, "div[align=\"left\"]"), 'Rename removes the leftover text-node caption (New Name) so the field has one label');
check(str_contains($ff, 'function isPanelFileManagerRequest') && str_contains($ff, 'at-fm-page'), 'PHP marks client File Manager pages on <html>');
check(str_contains($busy, "'AtlasFiles'") && str_contains($busy, "'AtlasLimits'") && str_contains($busy, "'AtlasUpdate'"), 'document.write after a fetched icon first forgets AtlasFiles');
check(str_contains($ff, 'function pageSizes') && str_contains($ff, 'return array(20, 40, 60, 80, 100, 120);') && str_contains($ff, 'return 20;') && str_contains($html, 'function listPageSizes'), 'File Manager page sizes are 20, 40, 60 and so on');
check(str_contains($css, 'fm-badge-folder') && str_contains($css, '#f69e00') && str_contains($css, 'aria-label="New folder"') && str_contains($js, 'fm-badge-folder') && str_contains($css, 'fontawesome/svgs/solid/folder.svg'), 'New folder and File Manager folders use the folder orange');
check(str_contains($js, 'function openFmModal') && str_contains($js, 'DOMParser') && str_contains($js, 'importNode') && str_contains($js, 'data-kloxo-nobusy') && str_contains($js, "bindFileModal(rn, 'rename'") && str_contains($js, "bindFileModal(pm, 'perm'") && str_contains($js, "openFmModal(kind, href, label)") && str_contains($js, "ibtn('user', 'Ownership'") && str_contains($js, "openFmModal('own'"), 'rename, permissions and ownership icons open in a modal');
check(str_contains($css, '.fm-modal') && str_contains($js, 'function bindFileModal') && str_contains($js, 'function ensureSendChmod'), 'the modal keeps the real chmod and rename forms');
check(str_contains($css, 'width: min(520px, 100%)') && str_contains($css, 'width: min(400px, calc(100% - 24px))') && str_contains($css, 'max-width: min(640px, calc(100% - 24px))') && str_contains($css, 'min-height: min(42vh, 280px)'), 'File Manager modals stay compact');
check(str_contains($css, 'body.atlas .fm-modal-h') && str_contains($css, 'background: #2b2b2b; color: #fff') && str_contains($css, 'body.atlas .kloxo-upload-head'), 'File Manager fallback modals use the same dark top bar as Upload');
check(str_contains($css, 'body.atlas .kloxo-trash-modal .kloxo-trash-foot button.kloxo-trash-confirm') && str_contains($css, 'background: var(--btn-primary) !important'), 'the Trash Confirm button uses the File Manager primary modal button style');
check(str_contains($js, "tbtn('dot', 'eye', 'Hidden')") && str_contains($js, 'fill="currentColor" stroke="none"') && !str_contains($js, 's4-7 10-7'), 'the Hidden button uses an eye, not the mark that looked like @');
check(str_contains($js, 'function toolBlob') && str_contains($js, "t === 'copy'") && str_contains($js, "t === 'cut'") && str_contains($js, "t === 'paste'") && str_contains($js, 'subaction=copy'), 'Copy, Cut and Paste read the legacy toolbar form action and label');
check(str_contains($js, "el('div', 'fm-tools')") && !str_contains($js, 'fm-selbar') && !str_contains($css, '.fm-selbar') && !str_contains($js, 'fm-picking'), 'File Manager has no selection bar');
check(str_contains($js, "wrap.setAttribute('data-at-tip', label)") && str_contains($js, "b.setAttribute('aria-label', label)") && !str_contains($js, "b.appendChild(txt('span', null, label))") && str_contains($css, 'width: 30px; height: 30px') && str_contains($css, '.fm button.fm-tool .fm-ic { width: 16px; height: 16px; }'), 'toolbar commands are compact icons with a hover name');
check(str_contains($js, "tbtn('refresh', 'fm-refresh', 'Refresh')") && str_contains($js, "name === 'fm-refresh'") && str_contains($js, 'viewBox="0 0 256 256"') && str_contains($js, 'M 115.00 4.00') && str_contains($css, 'svg.fm-ic[viewBox="0 0 256 256"]'), 'the File Manager Refresh toolbar icon is the supplied circular arrow');
check(str_contains($js, "ibtn('edit', 'Edit'") && str_contains($js, "ibtn('fm-rename', 'Rename'") && str_contains($js, "ibtn('fm-trash', 'Trash'") && str_contains($js, "ibtn('fm-delete', 'Delete'") && str_contains($js, "tbtn('newdir', 'folder', 'New folder')") && str_contains($js, "tbtn('newfile', 'file', 'New file')") && str_contains($js, "edit: '<path d=\"M6 3h7l4 4v6\"/>") && str_contains($js, "name === 'fm-rename'") && str_contains($css, 'data-fm-mask="fm-rename"') && str_contains($css, '/theme/img/fm-rename.svg') && str_contains($js, "archive: '<rect x=\"3\" y=\"4\" width=\"18\" height=\"5\" rx=\"1\"/>") && str_contains($js, "tbtn('copy', 'fm-copy', 'Copy')") && str_contains($js, "tbtn('cut', 'fm-cut', 'Cut')") && str_contains($js, "tbtn('paste', 'fm-paste', 'Paste')") && str_contains($js, "tbtn('zip', 'archive', 'Zip')") && str_contains($js, "zip: '<rect x=\"4\" y=\"3\" width=\"16\" height=\"18\" rx=\"2\"/>") && str_contains($js, "x: '<path d=\"M6 6l12 12M18 6 6 18\"/>") && str_contains($js, "trash: '<path d=\"M3 6h18M8 6V4h8v2\"/><path d=\"M6 6l1 14h10l1-14\"/>") && str_contains($js, "folder: '<path d=\"M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z\"/>") && str_contains($js, "file: '<path d=\"M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z\"/><path d=\"M14 3v6h6\"/>"), 'Edit, Rename, Zip, Delete, Trash, New folder and New file use their own toolbar icons');
$atlasJs = (string) file_get_contents($root . 'theme/js/atlas.js');
check(str_contains($atlasJs, "n.closest('.fm-tool-wrap')"), 'the File Manager command icons use the Atlas hover popover');
check(str_contains($js, 'function parentUp') && str_contains($js, "upA.textContent = '..'") && str_contains($js, 'list.insertBefore(upRow, list.firstChild)') && str_contains($css, '.fm-k-up'), 'the first list line goes up when the folder has a parent');
check(str_contains($js, 'A double-click does not rename. A double-click on a folder row opens it. A double-click on a file does not download it.') && !str_contains($js, 'function startAtlasInlineRename') && !str_contains($js, 'fm-inline-rename') && !str_contains($css, '.fm-inline-rename') && str_contains($js, 'function downloadFile') && str_contains($js, 'selectedRows().forEach(function (r) { downloadFile(r); })') && !str_contains($js, "\t\tdownloadFile(r);") && str_contains($js, 'function selectOnlyRow') && str_contains($js, 'function selectRangeRows') && str_contains($js, 'function rangeAnchor') && str_contains($js, 'ev.shiftKey') && str_contains($js, 'function openInfo') && str_contains($js, 'function openItem') && str_contains($js, 'openInfo(one)') && str_contains($js, "id = 'kloxo-info'") && str_contains($js, 'linkKind') && str_contains($js, 'fm-info-open') && str_contains($css, '.fm-info-panel') && str_contains($js, 'function openFolder') && str_contains($js, 'fetchListing') && !str_contains($js, 'cb.checked = want') && !str_contains($js, 'row._infoTimer'), 'a click selects the row, View opens the details, and a double-click opens a folder without downloading a file');
check(str_contains($js, 'function openFolder') && str_contains($js, 'history.pushState') && str_contains($js, "popstate") && str_contains($js, 'submitListingForm') && str_contains($js, 'function listingUrl') && str_contains($js, "u.search.indexOf('frm_o_o')") && str_contains($js, 'function pagerForm'), 'folder navigation loads the listing with AJAX and keeps the page');
check(str_contains($js, 'at ? at.x : box.right - menu.offsetWidth') && str_contains($js, 'at ? at.y : box.top - menu.offsetHeight - 4') && str_contains($js, '{ x: ev.clientX, y: ev.clientY }') && str_contains($js, "row.setAttribute('tabindex', '-1')") && str_contains($js, 'anchor.focus()') && !str_contains($js, 'openRowMenu(row, row, acts, menuItems, null)') && str_contains($css, 'z-index: 120') && str_contains($css, '.fm-row:focus'), 'a right-click opens the actions list at the pointer and Escape returns focus to the row');
check(str_contains($js, "actLabel(ed, 'Edit')") && str_contains($js, "actionHref('updateform', 'edit')") && str_contains($js, "actionHref('update', 'download')") && str_contains($js, 'textEditable') && str_contains($js, 'if (dot < 0) { return true; }') && str_contains($ff, 'function downloadFolder') && str_contains($ff, 'folderInsideRoot') && str_contains($ff, "base . '.zip'"), 'the actions list has Edit for text files and Download for files and folders');
check(str_contains($js, "return 'gz'") && str_contains($js, "gz: { band:") && str_contains($js, "fileIcon(r.kind, r.name)"), 'files ending in .gz use the gzip icon');
check(str_contains($js, 'function typeWord') && !str_contains($js, '/previous|up|back/'), 'the up icon uses the type word, not a path that contains up or back');
check(str_contains($js, "el('a', 'fm-act', svg('download'))") && !str_contains($js, 'fm-dl') && !str_contains($css, 'a.fm-dl'), 'zip and gz rows use the same download icon as other files');
$csrfLib = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/html/lib.php');
check(str_contains($csrfLib, 'kloxo_csrf_allows_get_download') && str_contains($busy, 'frm_subaction=download'), 'File Manager download stays a GET the browser can save');
check(str_contains($js, "dn.setAttribute('download', r.name || '')") && str_contains($js, "za.setAttribute('download', zname)"), 'download links save the file and leave File Manager on screen');
check(str_contains($js, "gz: { band: '#1d4ed8'") && str_contains($js, 'rect x="13.2" y="6" width="5.6" height="3.2"') && str_contains($js, "kind === 'gz'") && !str_contains($js, 'M10 8v.01'), 'the gzip icon is a zipper archive, not a lock');
check(str_contains($js, "php: { band: '#777bb4'") && str_contains($js, "mark: 'PHP'") && str_contains($css, '.fm-type .fm-fic') && str_contains($css, 'width: 18px; height: 22px'), 'PHP uses the PHP mark and type icons stay readable in the shorter rows');
check(str_contains($js, 'function shortStamp') && str_contains($js, "return hit[1] + '-' + pad(month) + '-' + pad(day) + ', ' + pad(hour) + ':' + hit[5]") && str_contains($js, "timeCell.title = r.mtime") && str_contains($css, 'body.atlas .fm-time { font-size: 12px;') && str_contains($css, 'fm-sort[data-sort="time"]') && str_contains($css, '176px 110px 72px'), 'the Modified column shows 2026-12-25, 18:27 and keeps the full stamp');
check(str_contains($js, "permsHead.appendChild(txt('span', 'fm-sort-l', 'Perms'))") && str_contains($js, "if (!key) { return; }") && str_contains($css, 'button.fm-sort:not([data-sort])') && !str_contains($js, "['Owner', 'Perms'].forEach"), 'the Perms column title uses the same header type as the other columns');
check(str_contains($css, 'min-height: 28px') && str_contains($css, '.fm-row.fm-alt') && str_contains($css, 'background: var(--surface-2)') && str_contains($js, 'function stripeRows') && str_contains($js, "classList.toggle('fm-alt'"), 'file rows are shorter and alternate their background');
check(str_contains($js, 'function hasSelection') && str_contains($js, 'function syncSelTools') && str_contains($js, 'b.disabled = !on') && str_contains($js, '[copyBtn, cutBtn, removeBtn, zipBtn, downBtn]') && str_contains($js, 'setTool(trashBtn, true)') && str_contains($js, 'syncSelTools()') && str_contains($js, "ibtn('view', 'View'"), 'toolbar actions stay disabled until a row is selected, and View needs one row');
check(str_contains($js, 'function folderCard') && str_contains($js, "chip('Items'") && str_contains($js, "txt('h2', null, title)") && str_contains($js, 'fm-hero-list') && str_contains($css, '.fm-hero.fm-hero-list') && str_contains($css, '.fm-hero-list .fm-chip') && str_contains($css, '.fm-chip') && !str_contains($js, 'fm-pathbar'), 'the open folder is shown on the folder card with its path and item count');
check(!str_contains($js, "allCb.setAttribute('aria-label', 'Select all')") && str_contains($js, "sortBtn('name', 'Name')") && str_contains($js, "sortBtn('size', 'Size')") && str_contains($js, "sortBtn('time', 'Modified')") && str_contains($js, 'function applySort') && str_contains($js, 'folderish(ra) ? -1 : 1') && str_contains($js, 'Selected: ') && str_contains($js, "addEventListener('contextmenu'") && !str_contains($js, "more.textContent = '⋯'") && str_contains($css, '.fm-menu') && str_contains($css, 'body.atlas .fm-acts { display: none; }') && !str_contains($js, 'fm-selbar') && str_contains($css, 'body.atlas .fm-tick, body.atlas .fm-tick-all { display: none; }') && str_contains($css, 'body.atlas .fm-search::before') && str_contains($css, 'magnifying-glass.svg'), 'the listing follows the FileGator path, sort, right-click row menu and selected count, with no row checkbox');
check(str_contains($js, 'var menuClickGuard = false') && str_contains($js, 'menuClickGuard = true') && str_contains($js, 'if (menuClickGuard || rowMenu)') && str_contains($js, 'data-kloxo-atlas-menu-dismiss') && str_contains($js, "actLabel(viewBtnRow, 'View')"), 'a click hides the row Actions menu, and View is on that menu');
if ($node !== '') {
	$kindJs = <<<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');
const start = src.indexOf('function typeWord');
const end = src.indexOf('function scrapeRows');
if (start < 0 || end < 0) { console.error('missing fileKind'); process.exit(2); }
eval(src.slice(start, end));
const cases = [
  ['previous ->  ..', '..', 'up', ''],
  ['directory ->  dbbackup', 'dbbackup', 'folder', ''],
  ['directory ->  Styles', 'Styles', 'folder', ''],
  ['gz ->  backup_2012-08-16_09-53-15.sql.gz', 'backup_2012-08-16_09-53-15.sql.gz', 'gz', 'GZ'],
  ['file ->  /dbbackup/index.html', 'index.html', 'html', 'HTML'],
  ['file_(html) ->  /dbbackup/index.html', 'index.html', 'html', 'HTML'],
  ['gz ->  dump.sql.gz', 'dump.sql.gz', 'gz', 'GZ'],
  ['zip ->  archive.zip', 'archive.zip', 'zip', 'ZIP'],
  ['trash ->  .trash', '.trash', 'trash', ''],
  ['file_link ->  readme.txt', 'readme.txt', 'link', ''],
  ['file ->  report.pdf', 'report.pdf', 'pdf', 'PDF'],
  ['file ->  notes.docx', 'notes.docx', 'word', 'DOCX'],
  ['file ->  sheet.xlsx', 'sheet.xlsx', 'excel', 'XLSX'],
  ['file ->  readme.txt', 'readme.txt', 'text', 'TXT'],
  ['file ->  index.php', 'index.php', 'php', 'PHP'],
  ['file ->  main.c', 'main.c', 'c', 'C'],
  ['file ->  main.cpp', 'main.cpp', 'cpp', 'C++'],
  ['file ->  dump.sql', 'dump.sql', 'sql', 'SQL'],
  ['file ->  deck.pptx', 'deck.pptx', 'slide', 'PPTX'],
  ['file ->  site.css', 'site.css', 'css', 'CSS'],
  ['file ->  app.js', 'app.js', 'js', 'JS'],
  ['file ->  pack.rar', 'pack.rar', 'rar', 'RAR'],
  ['file ->  site.tar.gz', 'site.tar.gz', 'gz', 'GZ'],
  ['file ->  photo.PNG', 'photo.PNG', 'image', 'PNG'],
  ['file ->  .htaccess', '.htaccess', 'conf', 'CONF'],
  ['file ->  unknown.xyz', 'unknown.xyz', 'file', 'XYZ']
];
let bad = 0;
for (const [title, name, want, label] of cases) {
  const got = fileKind(title, name);
  const gotLab = fileLabel(got, name);
  if (got !== want || gotLab !== label) { console.error(title + ' / ' + name + ' => ' + got + '/' + gotLab + ' want ' + want + '/' + label); bad++; }
}
process.exit(bad ? 1 : 0);
JS;
	$kindFile = sys_get_temp_dir() . '/kloxo-fm-kind.js';
	file_put_contents($kindFile, $kindJs);
	exec(escapeshellarg($node) . ' ' . escapeshellarg($kindFile) . ' ' . escapeshellarg($root . 'theme/js/atlas-files.js') . ' 2>&1', $kindOut, $kindRc);
	@unlink($kindFile);
	check($kindRc === 0, 'dbbackup and backup .gz names keep folder and gzip icons' . ($kindRc === 0 ? '' : ': ' . implode(' ', $kindOut)));
}
check(str_contains($js, 'function fileIcon') && str_contains($js, "word: { band: '#2b579a'") && str_contains($js, "excel: { band: '#217346'") && str_contains($js, "slide: { band: '#c43e1c'") && str_contains($js, "html: { band: '#e34f26'") && str_contains($js, "css: { band: '#1572b6'") && str_contains($js, "js: { band: '#f7df1e'") && str_contains($js, "rar: { band: '#6d28d9'") && str_contains($js, "fileIcon(r.kind, r.name)") && str_contains($css, '.fm-type .fm-fic'), 'File Manager draws a type icon for Word, Excel, PowerPoint, HTML, PHP, CSS, JS, RAR and the other known types');
$repo = dirname(__DIR__, 2);
$ignore = (string) file_get_contents($repo . '/.gitignore');
check(str_contains($ignore, "/kloxo/session/"), 'panel login sessions are ignored');
if (is_dir($repo . '/.git')) {
	$tracked = array();
	$rc = 0;
	exec('git -C ' . escapeshellarg($repo) . ' ls-files -- kloxo/session', $tracked, $rc);
	check($rc === 0 && $tracked === array(), 'no panel session file is tracked');
}

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
