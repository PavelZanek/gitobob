@php($defaults = \App\AiAssistant::defaults())
<div class="ai-options">
    <label>{{ __('Model') }}
        <select name="model">
            @foreach (\App\AiAssistant::MODELS as $provider => $models)
                <optgroup label="{{ $provider }}" data-connected="{{ \Illuminate\Support\Facades\Storage::disk('local')->exists(\App\AiAssistant::keyFile($provider)) ? 1 : 0 }}">
                    @foreach ($models as $model)
                        <option value="{{ $model }}" @selected($defaults['model'] === $model)>{{ $model }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </label>
    <label>{{ __('Reasoning') }}
        <select name="effort">
            @foreach (['low' => 'Quick', 'medium' => 'Balanced', 'high' => 'Thorough'] as $value => $label)
                <option value="{{ $value }}" @selected($defaults['effort'] === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
    </label>
</div>
