<?php

namespace App\Http\Controllers;

use App\AiAssistant;
use App\Git\FileDiff;
use App\Git\RepositoryScanner;
use App\Git\RepositoryStatus;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class AssistantController
{
    private function local(Request $request): void
    {
        abort_unless(in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && in_array($request->ip(), ['127.0.0.1', '::1'], true), 403);
    }

    /** @return array{model:string,effort:string} */
    private function selection(Request $request): array
    {
        return $request->validate([
            'model' => ['required', 'string', Rule::in(array_merge(...array_values(AiAssistant::MODELS)))],
            'effort' => ['required', 'string', Rule::in(AiAssistant::EFFORT)],
        ]);
    }

    public function panel(Request $request): Response
    {
        $this->local($request);

        return response()->view('assistant')->header('Cache-Control', 'no-store');
    }

    public function defaults(Request $request): RedirectResponse
    {
        $this->local($request);
        $selection = $this->selection($request);
        $saved = Storage::disk('local')->put('assistant/defaults.json', json_encode($selection, JSON_THROW_ON_ERROR));

        return to_route('settings')->withFragment('ai')->with('assistantNotice', $saved ? 'Assistant preferences saved.' : 'Could not save assistant preferences.');
    }

    public function key(Request $request, AiAssistant $assistant): RedirectResponse
    {
        $this->local($request);
        $input = $request->validate([
            'provider' => ['required', 'string', Rule::in(array_keys(AiAssistant::MODELS))],
            'operation' => ['required', 'in:save,remove'],
            'api_key' => ['exclude_unless:operation,save', 'required', 'string', 'max:2048', 'regex:/^[!-~]+$/D'],
        ]);
        $notice = 'API key saved.';
        if ($input['operation'] === 'remove') {
            $notice = Storage::disk('local')->delete(AiAssistant::keyFile($input['provider'])) ? 'API key removed.' : 'Could not remove the API key.';
        } else {
            try {
                $assistant->saveKey($input['provider'], $input['api_key']);
            } catch (DomainException $error) {
                $notice = $error->getMessage();
            }
        }

        return to_route('settings')->withFragment('ai')->with('assistantNotice', $notice);
    }

    public function ask(Request $request, AiAssistant $assistant): JsonResponse
    {
        $this->local($request);
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $selection = $this->selection($request);
        $input = $request->validate(['question' => ['required', 'string', 'max:3000'], 'context' => ['nullable', 'string', 'max:24000']]);
        try {
            $answer = $assistant->answer($selection['model'], $selection['effort'], $input['question'], $input['context'] ?? '');
        } catch (DomainException $error) {
            return response()->json(['message' => __($error->getMessage())], 422);
        }

        return response()->json(['answer' => $answer])->header('Cache-Control', 'no-store');
    }

    private function sensitivePath(?string $path): bool
    {
        return $path !== null && preg_match('~(?:^|/)(?:\.env(?:\..*)?|id_(?:rsa|ed25519|ecdsa|dsa)|[^/]*\.(?:pem|p12|pfx|key)|\.npmrc|\.netrc|credentials(?:\.json)?)$~i', $path) === 1;
    }

    public function overview(Request $request, RepositoryScanner $scanner, FileDiff $diff): JsonResponse
    {
        $this->local($request);
        $root = Storage::disk('local')->get('workspace.path');
        abort_unless(is_string($root) && is_dir($root), 404);
        $relative = $request->query('repo');
        if ($relative === null) {
            $repos = $scanner->workspaceTree($root, true)?->changedRepositories() ?? [];
        } else {
            $directory = is_string($relative) ? $scanner->repositoryDirectory($root, $relative) : null;
            abort_if($directory === null, 404);
            $status = RepositoryStatus::read($directory);
            $repos = $status === null ? [] : [$relative => $status];
        }

        $context = '';
        $included = 0;
        $total = array_sum(array_column($repos, 'changedFiles'));
        foreach ($repos as $path => $repo) {
            $directory = $scanner->repositoryDirectory($root, (string) $path);
            if ($directory === null) {
                continue;
            }
            foreach ($repo->files as $file) {
                if ($this->sensitivePath($file->path) || $this->sensitivePath($file->originalPath)) {
                    continue;
                }
                $context .= ($path === '.' ? basename($root) : $path).' / '.$file->path."\n";
                foreach (array_keys($file->sections) as $section) {
                    $patch = mb_scrub($diff->preview($directory, $file, $section), 'UTF-8');
                    $context .= $section."\n".mb_substr($patch, 0, 2400).(mb_strlen($patch) > 2400 ? "\n[…]" : '')."\n";
                }
                $included++;
                if ($included >= 24 || mb_strlen($context) >= 23990) {
                    break 2;
                }
            }
        }

        return response()->json(['context' => mb_strlen($context) > 24000 ? mb_substr($context, 0, 23990)."\n[…]" : rtrim($context),
            'included' => $included, 'total' => $total])->header('Cache-Control', 'no-store');
    }
}
