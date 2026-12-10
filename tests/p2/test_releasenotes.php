<?php
/**
 * Release Notes page data (KloxoReleaseNotes, tools/gen-release-notes, .githooks/post-commit):
 * message splitting, grouping of commits per version from a REAL temp git history, escaping in the
 * page rows, loading/validation of file/release-notes.json, the post-commit hook folding the file into
 * the commit, and that the shipped file is current for kloxo/bin/kloxoversion.
 */
declare(strict_types=1);

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_releasenotes.php';

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}
function sh(array $argv, string $cwd): string
{
	$p = proc_open($argv, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, ['PATH' => getenv('PATH'), 'HOME' => sys_get_temp_dir(), 'GIT_CONFIG_NOSYSTEM' => '1']);
	$o = (string) stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	proc_close($p);

	return $o;
}

// ---- message splitting
$m = KloxoReleaseNotes::splitMessage("Fix the thing\n\nFirst paragraph\nsecond line.\n\nSecond paragraph.\n\nCo-authored-by: x <x@y>\n");
check($m['subject'] === 'Fix the thing' && $m['summary'] === 'First paragraph second line.', 'subject + first paragraph, whitespace folded');
$m = KloxoReleaseNotes::splitMessage('Only a subject');
check($m['summary'] === '', 'no body -> empty summary');
$long = KloxoReleaseNotes::splitMessage("S\n\n" . str_repeat('Word word word. ', 100));
check(strlen($long['summary']) <= 620 && str_ends_with($long['summary'], '.'), 'long summary is cut at a sentence');

// ---- rows: escaping, order
$rows = KloxoReleaseNotes::rows([
	['version' => '10.1-2026010102', 'date' => '2026-01-02', 'items' => [['subject' => '<script>alert(1)</script>', 'summary' => 'a & b <i>']]],
	['version' => '10.1-2026010101', 'date' => '2026-01-01', 'items' => [['subject' => 'old', 'summary' => '']]],
]);
check(count($rows) === 2 && $rows[0]['version'] === '10.1-2026010102' && $rows[0]['nname'] > $rows[1]['nname'], 'rows keep newest first with a sortable nname');
check(!str_contains($rows[0]['description'], '<script>') && str_contains($rows[0]['description'], '&lt;script&gt;') && str_contains($rows[0]['description'], 'a &amp; b &lt;i&gt;'), 'commit text is HTML-escaped');
check(str_contains($rows[0]['description'], '2026-01-02'), 'date shown');

// ---- load validation
$tmp = sys_get_temp_dir() . '/kcp-rn-' . getmypid();
@mkdir($tmp . '/file', 0755, true);
check(KloxoReleaseNotes::load($tmp) === [], 'missing file -> empty');
file_put_contents($tmp . '/file/release-notes.json', 'not json');
check(KloxoReleaseNotes::load($tmp) === [], 'garbage file -> empty');
file_put_contents($tmp . '/file/release-notes.json', json_encode([['version' => 'x;rm', 'items' => []], ['version' => '10.1-2026010101', 'items' => [['subject' => 's']]], 'junk']));
$l = KloxoReleaseNotes::load($tmp);
check(count($l) === 1 && $l[0]['version'] === '10.1-2026010101' && $l[0]['items'][0]['summary'] === '', 'bad entries are dropped, good one normalised');

// ---- history -> releases (real git)
$g = $tmp . '/g';
@mkdir($g . '/kloxo/bin', 0755, true);
sh(['git', 'init', '-q', '-b', 'main'], $g);
$c = static function (string $msg) use ($g): void {
	sh(['git', 'add', '-A'], $g);
	sh(['git', '-c', 'user.email=t@t', '-c', 'user.name=t', '-c', 'commit.gpgsign=false', 'commit', '-q', '-m', $msg], $g);
};
file_put_contents($g . '/kloxo/bin/kloxoversion', "10.1-2026010101\n");
$c("one\n\nBody one.");
file_put_contents($g . '/x', '1');
$c('one-b (same version)');
file_put_contents($g . '/kloxo/bin/kloxoversion', "10.1-2026010102\n");
$c('two');
$rel = KloxoReleaseNotes::fromGit($g);
check(count($rel) === 2 && $rel[0]['version'] === '10.1-2026010102' && $rel[1]['version'] === '10.1-2026010101', 'one release per version, newest first');
check(count($rel[1]['items']) === 2 && $rel[1]['items'][0]['summary'] === 'Body one.' && count($rel[0]['items']) === 1, 'commits under one version are grouped');
$rel = KloxoReleaseNotes::fromGit($g, "pending\n\nbody", '10.1-2026010103');
check($rel[0]['version'] === '10.1-2026010103' && $rel[0]['items'][0]['subject'] === 'pending', 'pending commit is added under its own version');
check(KloxoReleaseNotes::fromGit($tmp . '/nope') === [], 'no repository -> empty');

// ---- post-commit hook folds the file into the commit
$h = $tmp . '/h';
foreach (['tools', 'kloxo/bin', 'kloxo/httpdocs/lib/php', '.githooks'] as $d) {
	@mkdir($h . '/' . $d, 0755, true);
}
copy($repo . '/tools/gen-release-notes', $h . '/tools/gen-release-notes');
copy($repo . '/kloxo/httpdocs/lib/php/kloxo_releasenotes.php', $h . '/kloxo/httpdocs/lib/php/kloxo_releasenotes.php');
copy($repo . '/.githooks/post-commit', $h . '/.githooks/post-commit');
chmod($h . '/.githooks/post-commit', 0755);
sh(['git', 'init', '-q', '-b', 'main'], $h);
sh(['git', 'config', 'user.email', 't@t'], $h);
sh(['git', 'config', 'user.name', 't'], $h);
sh(['git', 'config', 'commit.gpgsign', 'false'], $h);
file_put_contents($h . '/kloxo/bin/kloxoversion', "10.1-2026010101\n");
file_put_contents($h . '/a', 'a');
sh(['git', 'add', '-A'], $h);
sh(['git', 'commit', '-q', '-m', 'first'], $h);
sh(['git', 'config', 'core.hooksPath', '.githooks'], $h);
file_put_contents($h . '/a', 'b');
file_put_contents($h . '/kloxo/bin/kloxoversion', "10.1-2026010102\n");
sh(['git', 'commit', '-q', '-a', '-m', "Second\n\nDetails here."], $h);
$files = sh(['git', 'show', '--name-only', '--format=', 'HEAD'], $h);
check(str_contains($files, 'kloxo/file/release-notes.json'), 'hook: the notes file is part of the commit itself');
check(substr_count(sh(['git', 'log', '--oneline'], $h), "\n") === 2 && trim(sh(['git', 'status', '--short'], $h)) === '', 'hook: no extra commit, clean tree');
$shown = json_decode(sh(['git', 'show', 'HEAD:kloxo/file/release-notes.json'], $h), true);
check(is_array($shown) && $shown[0]['version'] === '10.1-2026010102' && $shown[0]['items'][0]['subject'] === 'Second' && $shown[0]['items'][0]['summary'] === 'Details here.', 'hook: includes the commit being made');
check(sh(['php', 'tools/gen-release-notes', '--check'], $h) === '' && true, 'hook: generator --check runs');
sh(['rm', '-rf', $tmp], $repo);

// ---- shipped file
$ship = KloxoReleaseNotes::load($repo . '/kloxo');
$ver = trim((string) file_get_contents($repo . '/kloxo/bin/kloxoversion'));
check($ship !== [] && count($ship) > 10, 'file/release-notes.json is shipped with history');
check($ship !== [] && $ship[0]['version'] === $ver, 'newest release in the shipped file is the current kloxoversion (' . $ver . ')');
check(str_contains(file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/releasenotelib.php'), 'KloxoReleaseNotes::load'), 'Release Notes page reads the shipped file');
check(preg_match('/static function perPage\(\) \{ return 20; \}/', file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/releasenotelib.php')) === 1, 'Release Notes list is paged (20 per page)');
$rnl = file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/releasenotelib.php');
check(preg_match('/\\$alist\[\] = "a=show";\s*\\$alist\[\] = "a=list&c=\\$class";/', $rnl) === 1, 'Release Notes list page has the two tabs Update / Release Notes');
check(str_contains(file_get_contents($repo . '/kloxo/httpdocs/lib/html/include.php'), 'kloxo_releasenotes.php'), 'class is included by the panel');

echo $fail === 0 ? "PASS\n" : "FAILED: $fail\n";
exit($fail === 0 ? 0 : 1);
