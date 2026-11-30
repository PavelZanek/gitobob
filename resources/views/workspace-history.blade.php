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
<main class="timeline">
    <section class="heading"><div><h1>{{ __('Workspace history') }}</h1><p class="path">{{ $root }}</p></div></section>
    <section class="panel" aria-label="{{ __('Commits') }}">
        <div class="toolbar">
            <nav class="layout-picker workspace-tabs" aria-label="{{ __('Workspace view') }}">
                <a href="{{ route('workspace', ['snapshot' => 1]) }}">@include('ui-icon', ['icon' => 'folder']){{ __('Repositories') }}</a>
                <a href="{{ route('changes', ['snapshot' => 1]) }}">@include('ui-icon', ['icon' => 'changes']){{ __('All changes') }}</a>
                <a aria-current="page" href="{{ route('workspace.history') }}">@include('ui-icon', ['icon' => 'history']){{ __('History') }}</a>
            </nav>
            <nav class="period-control" aria-label="{{ __('Date range') }}">
                @if ($end->subWeek()->toDateString() >= '1970-01-07')
                    <a class="period-arrow" href="{{ route('workspace.history', ['ending' => $end->subWeek()->toDateString()]) }}" aria-label="{{ __('Previous week') }}" title="{{ __('Previous week') }}">@include('ui-icon', ['icon' => 'left'])</a>
                @endif
                <button class="period-trigger" popovertarget="period-picker" aria-label="{{ __('Choose date range') }} · {{ $start->toDateString() }} – {{ $end->toDateString() }}">
                    @include('ui-icon', ['icon' => 'calendar'])
                    {{ $start->locale(app()->getLocale())->isoFormat('ll') }} – {{ $end->locale(app()->getLocale())->isoFormat('ll') }}
                </button>
                @if ($end < $today)
                    <a class="period-arrow" href="{{ route('workspace.history', ['ending' => $end->addWeek()->min($today)->toDateString()]) }}" aria-label="{{ __('Next week') }}" title="{{ __('Next week') }}">@include('ui-icon', ['icon' => 'right'])</a>
                @else
                    <button class="period-arrow" disabled aria-label="{{ __('Next week') }}">@include('ui-icon', ['icon' => 'right'])</button>
                @endif
            </nav>
            <div id="period-picker" popover aria-labelledby="period-title">
                <h2 id="period-title">{{ __('Choose date range') }}</h2>
                <div class="period-presets">
                    <a href="{{ route('workspace.history') }}">{{ __('Last 7 days') }}</a>
                    <a href="{{ route('workspace.history', ['ending' => $today->subWeek()->toDateString()]) }}">{{ __('Previous 7 days') }}</a>
                </div>
                <form method="get" action="{{ route('workspace.history') }}">
                    <label for="history-ending">{{ __('Week ending') }}</label>
                    <div><input id="history-ending" type="date" name="ending" required min="1970-01-07" max="{{ $today->toDateString() }}" value="{{ $end->toDateString() }}">
                    <button>{{ __('Apply') }}</button></div>
                </form>
            </div>
        </div>
        <div class="timeline-summary"><h2>{{ __('Commits') }} <span>{{ $total }}</span></h2>
            <span>{{ __('Current local branches') }} · UTC</span>
        </div>
        @if ($unavailable)<p class="action-notice" role="status">{{ __('History unavailable for') }} {{ implode(', ', $unavailable) }}</p>@endif
        <ul class="files history-list workspace-commits">
            @forelse ($entries as $entry)
                @php($day = gmdate('Y-m-d', $entry['timestamp']))
                @if ($loop->first || $day !== gmdate('Y-m-d', $entries[$loop->index - 1]['timestamp']))
                    <li class="timeline-day"><h3>{{ \Carbon\CarbonImmutable::parse($day, 'UTC')->locale(app()->getLocale())->isoFormat('dddd, LL') }}</h3></li>
                @endif
                <li><a data-prefetch href="{{ route('repository.history', ['repo' => $entry['repo'], 'commit' => $entry['oid'], 'workspace_ending' => $end->toDateString(), 'workspace_page' => $page]) }}">
                    <time class="commit-time" datetime="{{ gmdate('c', $entry['timestamp']) }}">{{ gmdate('H:i', $entry['timestamp']) }}</time>
                    <span class="file-label"><strong title="{{ $entry['subject'] }}">{{ $entry['subject'] ?: __('(No subject)') }}</strong>
                        <span class="file-dir"><b>{{ $entry['name'] }}</b> · {{ $entry['author'] }}</span></span>
                    <code class="commit-id">@include('ui-icon', ['icon' => 'commit']){{ $entry['short'] }}</code>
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
