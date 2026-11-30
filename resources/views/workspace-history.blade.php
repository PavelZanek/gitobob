<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ $preferences->theme }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <script type="module" src="{{ asset('navigation.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('workspace.css') }}">
    <title>{{ __('Workspace history') }} · GitoBob</title>
</head>
<body>
<header><strong>GitoBob</strong><span>{{ __('Local repositories') }}</span>@include('modes')<a class="settings-link" href="{{ route('settings') }}">{{ __('Settings') }}</a></header>
<main>
    <section class="heading"><div><h1>{{ __('Workspace history') }}</h1><p class="path">{{ $root }}</p></div></section>
    <section class="panel" aria-label="{{ __('Commits') }}">
        <div class="toolbar">
            <nav class="layout-picker" aria-label="{{ __('Workspace view') }}">
                <a href="{{ route('workspace', ['snapshot' => 1]) }}">{{ __('Repositories') }}</a>
                <a href="{{ route('changes', ['snapshot' => 1]) }}">{{ __('All changes') }}</a>
                <a aria-current="page" href="{{ route('workspace.history') }}">{{ __('History') }}</a>
            </nav>
            <form method="get" action="{{ route('workspace.history') }}">
                <label>{{ __('Week ending') }} <input type="date" name="ending" required min="1970-01-07" max="{{ $today->toDateString() }}" value="{{ $end->toDateString() }}"></label>
                <button>{{ __('Show') }}</button>
            </form>
        </div>
        <div class="toolbar"><div><h2>{{ __('Commits') }} ({{ $total }})</h2>
            <span class="repository-meta">{{ $start->toDateString() }} – {{ $end->toDateString() }} UTC · {{ __('Current local branches') }}</span></div>
            <nav class="actions" aria-label="{{ __('Date range') }}">
                @if ($end->subWeek()->toDateString() >= '1970-01-07')<a class="button-link" href="{{ route('workspace.history', ['ending' => $end->subWeek()->toDateString()]) }}">{{ __('Previous week') }}</a>@endif
                @if ($end < $today)<a class="button-link" href="{{ route('workspace.history', ['ending' => $end->addWeek()->min($today)->toDateString()]) }}">{{ __('Next week') }}</a>@endif
            </nav>
        </div>
        @if ($unavailable)<p class="action-notice" role="status">{{ __('History unavailable for') }} {{ implode(', ', $unavailable) }}</p>@endif
        <ul class="files history-list workspace-commits">
            @forelse ($entries as $entry)
                <li><a data-prefetch href="{{ route('repository.history', ['repo' => $entry['repo'], 'commit' => $entry['oid'], 'workspace_ending' => $end->toDateString(), 'workspace_page' => $page]) }}">
                    <span class="file-label"><strong title="{{ $entry['subject'] }}">{{ $entry['subject'] ?: __('(No subject)') }}</strong>
                        <span class="file-dir">{{ $entry['name'] }} · {{ $entry['author'] }} · {{ gmdate('Y-m-d H:i', $entry['timestamp']) }}</span></span>
                    <code>{{ $entry['short'] }}</code>
                </a></li>
            @empty
                <li class="clean-workspace">{{ $page > 1 ? __('No commits on this page.') : __('No commits in this period.') }}</li>
            @endforelse
        </ul>
        @if ($page > 1 || $older)<nav class="toolbar" aria-label="{{ __('History pages') }}">
            @if ($page > 1)<a class="button-link" href="{{ route('workspace.history', ['ending' => $end->toDateString(), 'page' => $page - 1]) }}">{{ __('Newer commits') }}</a>@endif
            @if ($older)<a class="button-link" href="{{ route('workspace.history', ['ending' => $end->toDateString(), 'page' => $page + 1]) }}">{{ __('Load older commits') }}</a>@endif
        </nav>@endif
    </section>
</main>
@include('loading')
</body>
</html>
