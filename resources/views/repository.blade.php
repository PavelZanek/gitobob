<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ $preferences->theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script type="module" src="{{ asset('navigation.js') }}"></script>
    <title>{{ $name }} · GitoBob</title>
    <link rel="stylesheet" href="{{ asset('workspace.css') }}">
</head>
<body class="review-page">
    <header><strong>GitoBob</strong><a href="{{ route('workspace', ['snapshot' => 1, 'changed' => $onlyChanged ?: null]) }}">{{ __('Workspace') }}</a>@include('modes', ['local' => $allChanges ? null : $relative])
        @include('fetch-results-link')
        <a class="settings-link" href="{{ route('settings') }}">{{ __('Settings') }}</a></header>
    @php($reviewRoute = $allChanges ? 'changes' : 'repository')
    @php($snapshot = $allChanges ? ['snapshot' => 1] : [])
    @php($query = ['repo' => $relative === '' ? null : $relative, 'changed' => $onlyChanged ?: null])
    @php($selection = $query + ['file' => $fileId, 'diff' => $showDiff ? null : 'hidden'])
    <main class="repository-review" @unless($allChanges)
        data-assistant-repo="{{ $relative }}" data-project="{{ $relative }}" data-workspace="{{ $workspaceKey }}" data-refresh-url="{{ route($reviewRoute, $selection + ['slot' => $slot ?: null]) }}"
        data-revision="{{ $revision }}" data-file="{{ $fileId }}" @endunless>
        <section class="heading">
            <div>
                <h1>{{ $name }}</h1>
                <p class="repository-meta">
                    @if ($allChanges)
                        {{ trans_choice('counts.repositories', count($repositories)) }} ·
                    @else
                        <a class="button-link branch-picker" href="{{ route('repository.branches', $query) }}" title="{{ __('Switch or create a branch') }}">{{ $repositories[$relative]->branch }} ▾</a>
                    @endif
                    {{ trans_choice('counts.changed_files', $total) }}
                </p>
            </div>
            <a class="button-link" href="{{ route($reviewRoute, $selection) }}">{{ __('Refresh') }}</a>
        </section>
        @if (session('notice'))<p class="action-notice branch-message" role="status">{{ __(session('notice')) }}
            @if (session('committed'))<a href="{{ route('repository.history', $query + ['commit' => session('committed')]) }}">{{ __('View commit') }}</a> · <a href="{{ route('repository.push.preview', $query) }}">{{ __('Sync…') }}</a>@endif
        </p>@endif
        @unless ($allChanges)
            @include('branch-workflow', ['status' => $repositories[$relative]])
        @endunless
        <section class="panel" aria-label="{{ __('Changed files') }}">
            <div class="toolbar">
                @if ($allChanges)
                    <nav class="layout-picker workspace-tabs" aria-label="{{ __('Workspace view') }}">
                        <a href="{{ route('workspace', ['snapshot' => 1, 'changed' => $onlyChanged ?: null]) }}">@include('ui-icon', ['icon' => 'folder']){{ __('Repositories') }}</a>
                        <a aria-current="page" href="{{ route('changes', ['snapshot' => 1, 'changed' => $onlyChanged ?: null]) }}">@include('ui-icon', ['icon' => 'changes']){{ __('All changes') }}</a>
                        <a href="{{ route('workspace.history') }}">@include('ui-icon', ['icon' => 'history']){{ __('History') }}</a>
                    </nav>
                @else
                    <h2>{{ __('Changes') }}</h2>
                @endif
                <div class="review-actions">
                    @unless ($allChanges)<a class="button-link" href="{{ route('repository.compare', $query) }}">{{ __('Compare') }}</a>
                    <a class="button-link" href="{{ route('repository.history', $query) }}">{{ __('History') }}</a>
                    <a class="button-link" href="{{ route('repository.stashes', $query) }}">{{ __('Stashes') }}</a>@endunless
                    @if (! $allChanges && ! session('committed'))
                        <a class="button-link" href="{{ route('repository.push.preview', $query) }}">{{ __('Sync…') }}</a>
                    @endif
                    @if ($allChanges && isset($repositories[$relative]) && collect($repositories[$relative]->files)->contains(fn ($file) => isset($file->sections['Staged'])))
                        <a class="button-link" href="{{ route('repository.commit.preview', ['repo' => $relative]) }}">{{ __('Commit staged…') }}@if ($allChanges) · {{ $relative === '.' ? $rootName : $relative }}@endif</a>
                    @endif
                    @if ($total > 0)
                        <a class="button-link" href="{{ route($reviewRoute, $snapshot + $query + ['file' => $selected ? $fileId : null, 'diff' => $showDiff ? 'hidden' : null]) }}">{{ $showDiff ? __('Hide diff') : __('Show diff') }}</a>
                    @endif
                    <nav class="layout-picker" aria-label="{{ __('File list layout') }}">
                        @foreach (['all' => 'All files', 'grouped' => 'Group by status'] as $layout => $label)
                            <a href="{{ route($reviewRoute, $snapshot + $selection + ['layout' => $layout]) }}"
                               @if ($grouped === ($layout === 'grouped')) aria-current="true" @endif>{{ __($label) }}</a>
                        @endforeach
                    </nav>
                </div>
            </div>
            <div @class(['review-columns' => $showDiff && $selected])>
                <div class="review-files">
                    @if ($total > 0)
                        <div class="file-filter" hidden>
                            <input type="search" placeholder="{{ __('Filter files…') }}" aria-label="{{ __('Filter files by name or path') }}">
                        </div>
                        <p class="no-matches" role="status" hidden>{{ __('No matching files.') }}</p>
                    @endif
                    @if ($total === 0)
                        <p class="clean-workspace">{{ $allChanges ? __('All repositories are clean.') : __('This repository is clean.') }}</p>
                    @endif
                    @foreach ($groups as $repoPath => $sections)
                        <div class="repository-files">
                            @if ($allChanges)
                                <h3 class="repo-title"><span>{{ $repoPath === '.' ? $rootName : $repoPath }}</span><small title="{{ __('Current branch') }}">{{ $repositories[$repoPath]->branch }}</small></h3>
                            @endif
                            @foreach ($sections as $section => $files)
                                @if ($grouped)<h3 class="section-title">{{ __($section) }}</h3>@endif
                                <ul class="files">
                                    @foreach ($files as $id => $file)
                                        <li>
                                            <a href="{{ route($reviewRoute, $snapshot + ['repo' => $repoPath, 'file' => $id, 'changed' => $onlyChanged ?: null]) }}#diff{{ $grouped ? '-'.strtolower($section) : '' }}"
                                               @if ((string) $repoPath === $relative && $id === $fileId) aria-current="true" @endif>
                                                <span class="file-label">
                                                    <span class="filename">{{ basename($file->path) }}</span>
                                                    @if (dirname($file->path) !== '.')<span class="file-dir">{{ dirname($file->path) }}</span>@endif
                                                    @if ($file->originalPath !== null)<span class="file-origin">{{ __('From') }} {{ $file->originalPath }}</span>@endif
                                                </span>
                                                <span class="file-states">{{ $grouped ? __($file->description($section)) : implode(' · ', array_map('__', array_keys($file->sections))) }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                @if ($showDiff && $fileId !== null)
                    <section id="diff" class="review-diff" aria-label="{{ __('File diff') }}">
                        @if ($selected)
                            <div class="toolbar">
                                <div>@if ($allChanges)<span class="diff-repository">{{ $relative === '.' ? $rootName : $relative }}</span>@endif<h2 class="filename">{{ $selected->path }}</h2></div>
                                <a class="button-link" href="{{ route('repository.history', $query + ['path' => $selected->originalPath ?? $selected->path]) }}">{{ __('File history') }}</a>
                                <button type="button" data-ask-file>{{ __('Ask about diff') }}</button><label class="wrap-control"><input type="checkbox" role="switch" id="wrap-lines">{{ __('Wrap lines') }}</label>
                            </div>
                            <div class="pull-controls" data-local-navigation hidden>
                                <nav aria-label="{{ __('Navigate changed files') }}">
                                    <a class="button-link" role="link" data-step="k" aria-label="{{ __('Previous file') }}" title="{{ __('Previous file (K)') }}" aria-keyshortcuts="k">←</a>
                                    <span data-file-position aria-live="polite"></span>
                                    <a class="button-link" role="link" data-step="j" aria-label="{{ __('Next file') }}" title="{{ __('Next file (J)') }}" aria-keyshortcuts="j">→</a>
                                </nav>
                                @include('hunk-navigation')
                            </div>
                            @foreach ($previews as $section => $patch)
                                @php($lineAction = $version && \App\Git\SelectedLines::available($patch, $selected->sections[$section]))
                                <div id="diff-{{ strtolower($section) }}" class="section-title index-actions">
                                    <h3>{{ __($section) }}</h3>
                                    @if ($version)
                                        <form data-index-form id="index-{{ $section }}" method="post" action="{{ route('repository.index', $query + ['all' => $allChanges ?: null]) }}">
                                            @if ($allChanges)<span>{{ $relative === '.' ? $rootName : $relative }}</span>@endif
                                            <input type="hidden" name="filter" value="{{ request()->query('filter') }}">
                                            <input type="hidden" name="patch_version" value="{{ hash('sha256', $patch) }}">
                                            @csrf
                                            <input type="hidden" name="file" value="{{ $fileId }}">
                                            <input type="hidden" name="version" value="{{ $version }}">
                                            <input type="hidden" name="section" value="{{ $section }}">
                                            <button>{{ $section === 'Staged' ? __('Unstage file') : __('Stage file') }}</button>
                                            @if ($lineAction)
                                                <input type="hidden" name="lines" disabled>
                                                <button name="intent" value="lines" data-apply-lines disabled>{{ $section === 'Staged' ? __('Unstage') : __('Stage') }} {{ __('selected lines') }}</button>
                                            @endif
                                        </form>
                                    @endif
                                </div>
                                @include('patch', ['hunkAction' => $version && $selected->sections[$section] === 'M' && ! str_contains($patch, "\n… Preview limited to 256 KiB.")])
                            @endforeach
                        @else
                            <p class="clean-workspace">{{ __('This file is no longer in the change list.') }}</p>
                        @endif
                    </section>
                @endif
            </div>
        </section>
    </main>
    @include('loading')
</body>
</html>
