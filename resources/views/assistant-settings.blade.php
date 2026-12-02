<section class="panel settings-panel settings-form ai-panel" id="ai" aria-labelledby="ai-title">
    <h2 id="ai-title">{{ __('AI assistant') }}</h2>
    <p>{{ __('Keys are encrypted on this Mac. Each provider bills its own API usage.') }}</p>
    @if (session('assistantNotice'))<p role="status" class="action-notice">{{ __(session('assistantNotice')) }}</p>@endif
    @foreach (['api_key', 'provider', 'model', 'effort'] as $field)
        @error($field)<p role="alert">{{ $message }}</p>@enderror
    @endforeach
    @foreach (array_keys(\App\AiAssistant::MODELS) as $provider)
        @php($hasKey = \Illuminate\Support\Facades\Storage::disk('local')->exists(\App\AiAssistant::keyFile($provider)))
        <details class="ai-provider">
            <summary><strong>{{ $provider }}</strong><span>{{ $hasKey ? __('Key saved') : __('Add API key') }}</span></summary>
            <form action="{{ route('assistant.key') }}" method="post">
                @csrf
                <input type="hidden" name="provider" value="{{ $provider }}">
                <label>{{ __('API key') }} · {{ $provider }}<input type="password" name="api_key" autocomplete="off" spellcheck="false" maxlength="2048" required></label>
                <div class="actions"><button name="operation" value="save">{{ $hasKey ? __('Replace key') : __('Save key') }}</button>
                @if ($hasKey)<button name="operation" value="remove" formnovalidate>{{ __('Remove key') }}</button>@endif</div>
            </form>
        </details>
    @endforeach
    <form method="post" action="{{ route('assistant.defaults') }}" class="ai-defaults">
        @csrf
        @include('assistant-model')
        <button>{{ __('Save assistant defaults') }}</button>
    </form>
</section>
