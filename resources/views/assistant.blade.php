<dialog class="ai-dialog" id="ai-assistant" aria-labelledby="assistant-title" data-overview="{{ route('assistant.overview') }}">
    <div class="toolbar"><h2 id="assistant-title">{{ __('AI assistant') }}</h2><button type="button" data-ai-close>{{ __('Close') }}</button></div>
    <form method="post" action="{{ route('assistant.ask') }}" class="ai-body">
        @csrf
        @include('assistant-model')
        <label>{{ __('Context') }}
            <select name="scope">
                <option value="general">{{ __('Just my question') }}</option>
                <option value="overview">{{ __('Workspace changes') }}</option>
                <option value="file">{{ __('Selected file diff') }}</option>
            </select>
        </label>
        <p data-ai-status role="status"></p>
        <details data-ai-preview hidden>
            <summary>{{ __('Review or edit the context') }}</summary>
            <textarea name="context" rows="6" maxlength="24000" spellcheck="false" aria-label="{{ __('Context to send') }}"></textarea>
        </details>
        <button type="button" class="ai-suggest" data-ai-suggest hidden></button>
        <label>{{ __('Question') }}<textarea name="question" required maxlength="3000" rows="2" placeholder="{{ __('What would you like to understand?') }}"></textarea></label>
        <div class="actions"><button class="ai-send">{{ __('Ask assistant') }}</button><a href="{{ route('settings') }}#ai">{{ __('Manage API keys') }}</a></div>
        <p data-ai-progress role="status"></p>
        <section data-ai-result hidden><h3>{{ __('Answer') }}</h3><div></div></section>
    </form>
</dialog>
