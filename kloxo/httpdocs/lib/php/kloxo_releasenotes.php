<?php
declare(strict_types=1);

/**
 * Release notes for the panel's Release Notes page.
 *
 * The notes ship as `file/release-notes.json` (inside the program root, so `kloxocp upcp` updates
 * it with the code). A server's git clone is shallow (depth 1) and has no history, so the file is
 * generated from the full history by `tools/gen-release-notes`, which the `commit-msg` hook runs on
 * every commit (it includes the commit being made). One release per version (`kloxo/bin/kloxoversion`
 * is bumped on every commit); commits made under the same version are listed together.
 *
 * File format: [{"version":"10.1-2026121006","date":"2026-12-10","items":[{"subject":"...","summary":"..."}]}]
 * newest first. Reading needs no git and no root.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoReleaseNotes
{
    private const VERSION_RE = '/^[0-9]+(?:\.[0-9a-z]+)*-[0-9]{4,14}$/';
    private const SUMMARY_MAX = 600;

    /** @var callable|null fn(list<string> $argv, string $cwd): ?string (stdout, null on failure) */
    public static $runner = null;

    public static function path(string $root): string
    {
        return rtrim($root, '/') . '/file/release-notes.json';
    }

    /**
     * Notes as shipped, newest first. Empty when the file is missing or unreadable.
     *
     * @return list<array{version:string,date:string,items:list<array{subject:string,summary:string}>}>
     */
    public static function load(string $root): array
    {
        $f = self::path($root);
        if (!is_file($f)) {
            return [];
        }
        $d = json_decode((string) @file_get_contents($f), true);
        if (!is_array($d)) {
            return [];
        }
        $out = [];
        foreach ($d as $rel) {
            if (!is_array($rel) || !isset($rel['version']) || !is_string($rel['version']) || preg_match(self::VERSION_RE, $rel['version']) !== 1) {
                continue;
            }
            $items = [];
            foreach (is_array($rel['items'] ?? null) ? $rel['items'] : [] as $it) {
                if (is_array($it) && isset($it['subject']) && is_string($it['subject'])) {
                    $items[] = ['subject' => $it['subject'], 'summary' => is_string($it['summary'] ?? null) ? $it['summary'] : ''];
                }
            }
            $out[] = ['version' => $rel['version'], 'date' => is_string($rel['date'] ?? null) ? $rel['date'] : '', 'items' => $items];
        }

        return $out;
    }

    /**
     * One commit message -> subject + a short summary (first paragraph, trailers dropped).
     *
     * @return array{subject:string,summary:string}
     */
    public static function splitMessage(string $msg): array
    {
        $msg = str_replace("\r", '', trim($msg));
        $lines = explode("\n", $msg);
        $subject = trim((string) array_shift($lines));
        $keep = [];
        foreach ($lines as $l) {
            if (preg_match('/^(Co-authored-by|Signed-off-by|Made-with|Change-Id):/i', trim($l)) === 1 || str_starts_with($l, '#')) {
                continue;
            }
            $keep[] = $l;
        }
        $body = trim(implode("\n", $keep));
        $para = $body === '' ? '' : (string) preg_split('/\n\s*\n/', $body)[0];
        $para = trim((string) preg_replace('/\s+/', ' ', $para));
        if (strlen($para) > self::SUMMARY_MAX) {
            $cut = substr($para, 0, self::SUMMARY_MAX);
            $dot = strrpos($cut, '. ');
            $para = ($dot !== false && $dot > 200 ? substr($cut, 0, $dot + 1) : rtrim($cut) . '...');
        }

        return ['subject' => $subject, 'summary' => $para];
    }

    /** @param list<string> $argv */
    private static function git(array $argv, string $cwd): ?string
    {
        if (self::$runner !== null) {
            return (self::$runner)($argv, $cwd);
        }
        $git = is_executable('/usr/bin/git') ? '/usr/bin/git' : (is_executable('/usr/local/bin/git') ? '/usr/local/bin/git' : '/opt/homebrew/bin/git');
        $p = @proc_open(array_merge([$git], $argv), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($p)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($p) === 0 ? $out : null;
    }

    /**
     * Build the notes from the full git history (dev machine / hook only).
     *
     * @param string|null $pendingMessage message of the commit being made (commit-msg hook)
     * @param string|null $pendingVersion version that commit carries (working-tree kloxoversion)
     * @return list<array{version:string,date:string,items:list<array{subject:string,summary:string}>}>
     */
    public static function fromGit(string $repo, ?string $pendingMessage = null, ?string $pendingVersion = null): array
    {
        $vf = 'kloxo/bin/kloxoversion';
        // version in effect per bump commit
        $bumps = [];
        $log = self::git(['log', '--reverse', '--format=C|%H', '-p', '--', $vf], $repo);
        if ($log === null) {
            return [];
        }
        $cur = '';
        foreach (explode("\n", $log) as $line) {
            if (str_starts_with($line, 'C|')) {
                $cur = substr($line, 2);
            } elseif ($cur !== '' && $line !== '' && $line[0] === '+' && preg_match(self::VERSION_RE, substr($line, 1)) === 1) {
                $bumps[$cur] = substr($line, 1);
            }
        }
        $raw = self::git(['log', '--reverse', '--format=%H%x1f%as%x1f%B%x1e'], $repo);
        if ($raw === null) {
            return [];
        }
        $rel = [];
        $version = '';
        foreach (explode("\x1e", $raw) as $rec) {
            $rec = ltrim($rec, "\n");
            if ($rec === '') {
                continue;
            }
            $f = explode("\x1f", $rec, 3);
            if (count($f) < 3) {
                continue;
            }
            [$hash, $date, $msg] = $f;
            if (isset($bumps[$hash])) {
                $version = $bumps[$hash];
            }
            if ($version === '') {
                continue;
            }
            self::add($rel, $version, $date, self::splitMessage($msg));
        }
        if ($pendingMessage !== null && trim($pendingMessage) !== '') {
            $v = $pendingVersion !== null && preg_match(self::VERSION_RE, $pendingVersion) === 1 ? $pendingVersion : $version;
            if ($v !== '') {
                self::add($rel, $v, gmdate('Y-m-d'), self::splitMessage($pendingMessage));
            }
        }

        return array_reverse(array_values($rel));
    }

    /**
     * @param array<string,array{version:string,date:string,items:list<array{subject:string,summary:string}>}> $rel
     * @param array{subject:string,summary:string} $item
     */
    private static function add(array &$rel, string $version, string $date, array $item): void
    {
        if ($item['subject'] === '') {
            return;
        }
        if (!isset($rel[$version])) {
            $rel[$version] = ['version' => $version, 'date' => $date, 'items' => []];
        }
        $rel[$version]['date'] = $date;
        $rel[$version]['items'][] = $item;
    }

    /**
     * Rows for the list page: nname (sortable), version, description (HTML, every part escaped).
     *
     * @param list<array{version:string,date:string,items:list<array{subject:string,summary:string}>}> $releases newest first
     * @return list<array{nname:string,version:string,over_r:string,ttype:string,description:string}>
     */
    public static function rows(array $releases): array
    {
        $rows = [];
        $n = count($releases);
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($releases as $i => $r) {
            $parts = [];
            foreach ($r['items'] as $it) {
                $p = '&bull; <b>' . $h($it['subject']) . '</b>';
                if ($it['summary'] !== '') {
                    $p .= '<br />' . $h($it['summary']);
                }
                $parts[] = $p;
            }
            // The list cell is nowrap + right-aligned for other lists: wrap and left-align the text here.
            $desc = '<div style="white-space:normal;text-align:left;max-width:min(860px,70vw);line-height:1.5">'
                . ($r['date'] !== '' ? '<span style="opacity:.7">' . $h($r['date']) . '</span><br />' : '')
                . implode('<br />', $parts) . '</div>';
            $rows[] = ['nname' => sprintf('%05d', $n - $i), 'version' => $r['version'], 'over_r' => $i === 0 ? 'on' : 'dull',
                'ttype' => 'feature', 'description' => $desc];
        }

        return $rows;
    }
}
