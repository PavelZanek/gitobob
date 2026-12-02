<?php

use App\AiAssistant;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Native\Desktop\Facades\System;

beforeEach(function (): void {
    Storage::fake('local');
    Http::preventStrayRequests();
});

it('keeps independent encrypted provider keys and never flashes the supplied secret', function (): void {
    System::shouldReceive('canEncrypt')->once()->andReturn(true);
    System::shouldReceive('encrypt')->once()->with('sample-value')->andReturn('sealed-value');
    $form = ['provider' => 'OpenAI', 'operation' => 'save', 'api_key' => 'sample-value'];
    $this->post('/settings/assistant/key', $form)->assertSessionHas('assistantNotice', 'API key saved.');
    expect(Storage::disk('local')->get('assistant/openai.key'))->toBe('sealed-value');
    $this->get('/assistant')->assertOk()->assertSee('Selected file diff')->assertSee('label="OpenAI" data-connected="1"', false)->assertDontSee('sealed-value');
    $this->get('/settings')->assertSee('Key saved')->assertDontSee('sample-value')->assertDontSee('sealed-value');
    $this->post('/settings/assistant/key', ['provider' => 'Invalid'] + $form)->assertSessionHasErrors('provider');
    expect(session()->getOldInput())->not->toHaveKey('api_key');
    $this->post('/settings/assistant', ['model' => 'claude-sonnet-4-6', 'effort' => 'medium'])->assertRedirect();
    expect(AiAssistant::defaults())->toBe(['model' => 'claude-sonnet-4-6', 'effort' => 'medium']);
    Storage::disk('local')->put('assistant/google.key', 'other');
    $this->post('/settings/assistant/key', ['operation' => 'remove'] + $form)->assertRedirect();
    Storage::disk('local')->assertMissing('assistant/openai.key')->assertExists('assistant/google.key');
    Http::assertNothingSent();
});

it('only sends the selected context to the requested provider with its own key and effort', function (string $model, string $endpoint, string $header, string $effortPath, array $response): void {
    $provider = AiAssistant::provider($model);
    Storage::disk('local')->put(AiAssistant::keyFile($provider), 'sealed');
    System::shouldReceive('decrypt')->once()->with('sealed')->andReturn('sample');
    Http::fake([$endpoint => Http::response($response)]);
    $this->postJson('/assistant/ask', ['model' => $model, 'effort' => 'high', 'question' => 'Explain', 'context' => '+example'])
        ->assertOk()->assertExactJson(['answer' => 'Explanation']);
    Http::assertSent(fn (Request $r): bool => $r->url() === $endpoint && $r->hasHeader($header, $provider === 'OpenAI' ? 'Bearer sample' : 'sample')
        && strtolower(data_get($r->data(), $effortPath)) === 'high' && str_contains($r->body(), '+example'));
})->with([
    ['gpt-5-mini', 'https://api.openai.com/v1/responses', 'Authorization', 'reasoning.effort', ['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Explanation']]]]]],
    ['claude-sonnet-4-6', 'https://api.anthropic.com/v1/messages', 'x-api-key', 'output_config.effort', ['content' => [['type' => 'thinking', 'thinking' => 'private'], ['type' => 'text', 'text' => 'Explanation']]]],
    ['gemini-3.1-flash-lite', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent', 'x-goog-api-key', 'generationConfig.thinkingConfig.thinkingLevel', ['candidates' => [['content' => ['parts' => [['thought' => true, 'text' => 'private'], ['text' => 'Explanation']]]]]]],
]);

it('rejects inaccessible keys, unknown models and nonlocal requests without a provider call', function (): void {
    $input = ['model' => 'gpt-5-mini', 'effort' => 'low', 'question' => 'Explain'];
    $this->postJson('/assistant/ask', $input)->assertUnprocessable()->assertJsonPath('message', 'Add an API key for this provider in Settings.');
    $this->postJson('/assistant/ask', ['model' => 'arbitrary'] + $input)->assertJsonValidationErrors('model');
    System::shouldReceive('canEncrypt')->andReturn(false);
    $this->post('/settings/assistant/key', ['provider' => 'OpenAI', 'operation' => 'save', 'api_key' => 'test'])->assertSessionHas('assistantNotice', 'Could not securely save the key. Open GitoBob on your Mac and try again.');
    Storage::disk('local')->assertMissing('assistant/openai.key');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9'])->postJson('/assistant/ask', $input)->assertForbidden();
    Http::assertNothingSent();
});

it('previews local workspace patches while skipping credential files and rejecting out of scope paths', function (): void {
    $root = Storage::disk('local')->path('workspace');
    File::ensureDirectoryExists($root);
    Process::run(['git', 'init', $root])->throw();
    Storage::disk('local')->put('workspace.path', $root);
    file_put_contents($root.'/notes.txt', 'visible change');
    file_put_contents($root.'/.env', 'private value');
    foreach (['/assistant/overview', '/assistant/overview?repo=.'] as $url) {
        $this->getJson($url)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('included', 1)->assertSee('visible change')->assertDontSee('private value');
    }
    $this->getJson('/assistant/overview?repo=..')->assertNotFound();
    Http::assertNothingSent();
});

it('reports provider failures without returning their response body', function (int $status, string $message): void {
    Storage::disk('local')->put('assistant/openai.key', 'sealed');
    System::shouldReceive('decrypt')->once()->andReturn('sample');
    Http::fake(['*' => Http::response(['error' => 'private-provider-diagnostic'], $status)]);
    $this->postJson('/assistant/ask', ['model' => 'gpt-5-mini', 'effort' => 'low', 'question' => 'Explain'])
        ->assertUnprocessable()->assertExactJson(['message' => $message]);
})->with([
    [401, 'The provider rejected the API key or model access.'],
    [429, 'The provider reached a rate or billing limit. Check your account and try again.'],
    [500, 'The provider could not complete this request. Try another model or try again later.'],
    [200, 'The provider returned no answer. Try a shorter question or a lower reasoning level.'],
]);
