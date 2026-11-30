<?php

namespace App\Http\Controllers;

use App\Git\CommitHistory;
use App\Git\RepositoryScanner;
use App\Git\RevisionDiff;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Storage;

final class HistoryController extends Controller
{
    public function workspace(Request $request, RepositoryScanner $scanner, CommitHistory $history): View
    {
        abort_unless(in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && in_array($request->ip(), ['127.0.0.1', '::1'], true), 403);
        $request->validate(['ending' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1970-01-07', 'before_or_equal:today'],
            'page' => ['sometimes', 'integer', 'between:1,1000000']]);
        $today = CarbonImmutable::today('UTC');
        $end = CarbonImmutable::parse($request->query('ending', $today->toDateString()), 'UTC');
        $start = $end->subDays(6);
        $page = $request->integer('page', 1);
        $root = Storage::disk('local')->get('workspace.path');
        $repositories = is_string($root) ? $scanner->workspaceTree($root, true)?->repositories() ?? [] : [];
        $entries = $unavailable = [];
        foreach (array_keys($repositories) as $relative) {
            $relative = (string) $relative;
            $directory = $scanner->repositoryDirectory((string) $root, $relative);
            $name = $relative === '.' ? basename((string) $root) : $relative;
            if ($directory === null) {
                $unavailable[] = $name;

                continue;
            }
            try {
                $tip = $history->revision($directory, 'HEAD');
                if ($tip !== null) {
                    foreach ($history->during($directory, $tip, $start->timestamp, $end->endOfDay()->timestamp) as $entry) {
                        $entries[] = $entry + ['repo' => $relative, 'name' => $name];
                    }
                }
            } catch (ProcessFailedException|ProcessTimedOutException) {
                $unavailable[] = $name;
            }
        }
        usort($entries, static fn (array $a, array $b): int => ($b['timestamp'] <=> $a['timestamp'])
            ?: strcmp($a['repo'], $b['repo']) ?: strcmp($a['oid'], $b['oid']));

        return view('workspace-history', ['entries' => array_slice($entries, ($page - 1) * 30, 30),
            'older' => count($entries) > $page * 30, 'page' => $page, 'root' => $root, 'unavailable' => $unavailable,
            'end' => $end, 'start' => $start, 'today' => $today, 'total' => count($entries)]);
    }

    public function __invoke(Request $request, RepositoryScanner $scanner, CommitHistory $history, RevisionDiff $diff): View
    {
        $directory = $this->directory($request, $scanner);
        $oidRule = 'regex:/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/';
        $request->validate(['tip' => ['sometimes', 'required', $oidRule], 'commit' => ['sometimes', 'required', $oidRule],
            'page' => ['sometimes', 'integer', 'between:1,1000000'], 'path' => ['sometimes', 'string', 'max:4096'],
            'file' => ['sometimes', 'string', 'size:64']]);
        $path = $request->string('path')->toString();
        abort_if($path !== '' && (str_contains($path, "\0") || array_intersect(explode('/', $path), ['', '..', '.', '.git']) !== []), 404);
        $tip = $history->revision($directory, $request->query('tip', 'HEAD'));
        abort_if($request->has('tip') && $tip === null, 404);
        $commit = $request->string('commit')->toString();
        $page = $request->integer('page', 1);
        $detail = null;
        $listing = ['commits' => [], 'older' => false];
        if ($commit !== '') {
            abort_unless($history->revision($directory, $commit) === $commit, 404);
            $detail = $diff->review($directory, $diff->parentTree($directory, $commit), $commit, $request->string('file')->toString());
        } elseif ($tip !== null) {
            $listing = $history->listing($directory, $tip, $path, $page);
        }

        return view('history', $listing + ['relative' => $request->query('repo'), 'name' => basename($directory),
            'path' => $path, 'tip' => $tip, 'page' => $page, 'commit' => $commit, 'detail' => $detail,
            'summary' => $commit === '' ? null : $history->summary($directory, $commit)]);
    }
}
