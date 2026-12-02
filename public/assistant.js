import { t } from './locale.js';

let pendingPanel;

async function loadPanel() {
    const response = await fetch(document.querySelector('[data-assistant-url]').dataset.assistantUrl, { cache: 'no-store' });
    if (!response.ok) throw new Error();
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const dialog = page.querySelector('#ai-assistant');
    if (!dialog) throw new Error();
    document.body.append(dialog);
    return bindDialog(dialog);
}

document.addEventListener('click', async event => {
    const trigger = event.target.closest('[data-open-assistant], [data-ask-file]');
    if (!trigger || trigger.disabled) return;
    trigger.disabled = true;
    try {
        pendingPanel ??= loadPanel();
        const open = await pendingPanel;
        if (trigger.isConnected && !document.querySelector('#ai-assistant[open]')) open(trigger);
    } catch {
        pendingPanel = null;
        document.querySelector('#navigation-status').textContent = t('The request was interrupted. Try again.');
    } finally {
        trigger.disabled = false;
    }
});

export function initializeAssistant() {
    const header = document.querySelector('header');
    if (!header || header.querySelector('[data-open-assistant]')) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.openAssistant = '';
    button.textContent = t('AI assistant');
    button.setAttribute('aria-haspopup', 'dialog');
    header.append(button);
}

function selectedDiff(panel) {
    const filename = panel?.querySelector('h2.filename')?.textContent;
    const patches = panel?.querySelectorAll('.patch');
    if (!filename || !patches?.length) return '';
    let text = filename + '\n';
    for (const patch of patches) {
        text += patch.getAttribute('aria-label') + '\n';
        for (const code of patch.querySelectorAll('.patch-row > code')) {
            text += [...code.childNodes].filter(node => node.nodeType === Node.TEXT_NODE).map(node => node.textContent).join('') + '\n';
            if (text.length > 24000) return text.slice(0, 23990) + '\n[…]';
        }
    }
    return text.trimEnd();
}

function bindDialog(dialog) {
    const form = dialog.querySelector('form');
    const controls = form.elements;
    const preview = dialog.querySelector('[data-ai-preview]');
    const status = dialog.querySelector('[data-ai-status]');
    const progress = dialog.querySelector('[data-ai-progress]');
    const result = dialog.querySelector('[data-ai-result]');
    const send = dialog.querySelector('.ai-send');
    let overviewRequest;
    let answerRequest;
    let file;
    let overviewReady = false;

    function destination() {
        const selected = controls.model.selectedOptions[0];
        const provider = selected.parentElement.label;
        const connected = selected.parentElement.dataset.connected === '1';
        send.disabled = !connected || !overviewReady || Boolean(answerRequest);
        status.textContent = connected
            ? t('Your question and the context below will be sent to :provider.', { provider })
            : t('Add an API key for :provider in Settings to ask a question.', { provider });
    }

    async function changeScope() {
        overviewRequest?.abort();
        controls.context.value = '';
        overviewReady = false;
        progress.textContent = '';
        result.hidden = true;
        const scope = controls.scope.value;
        dialog.querySelector('[data-ai-suggest]').hidden = scope === 'general';
        dialog.querySelector('[data-ai-suggest]').textContent = scope === 'file' ? t('Explain this diff') : t('Summarize these changes');
        preview.hidden = scope === 'general';
        if (scope === 'overview') {
            const request = new AbortController();
            overviewRequest = request;
            const url = new URL(dialog.dataset.overview);
            const repo = document.querySelector('main')?.dataset.assistantRepo;
            if (repo) url.searchParams.set('repo', repo);
            progress.textContent = t('Preparing a local preview…');
            destination();
            try {
                const response = await fetch(url, { signal: request.signal, cache: 'no-store', headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (request.signal.aborted) return;
                controls.context.value = data.context;
                progress.textContent = t('Diff excerpts from :included of :total changed files.', data);
                overviewReady = Boolean(data.context);
            } catch {
                if (request.signal.aborted) return;
                progress.textContent = t('Could not prepare the changes. Reopen the workspace or ask without context.');
            }
        } else {
            controls.context.value = scope === 'file' ? file : '';
            overviewReady = true;
        }
        destination();
    }



    dialog.querySelector('[data-ai-suggest]').addEventListener('click', event => {
        controls.question.value = event.currentTarget.textContent;
        controls.question.focus();
    });
    controls.scope.addEventListener('change', changeScope);
    controls.model.addEventListener('change', destination);
    dialog.querySelector('[data-ai-close]').addEventListener('click', () => dialog.close());
    dialog.querySelector('a').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        overviewRequest?.abort();
        answerRequest?.abort();
        answerRequest = null;
        form.reset();
        form.querySelectorAll('select, textarea').forEach(field => { field.disabled = false; });
        result.querySelector('div').textContent = '';
        file = '';
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (send.disabled || answerRequest) return;
        const request = new AbortController();
        answerRequest = request;
        result.hidden = true;
        const payload = {
            model: controls.model.value, effort: controls.effort.value, question: controls.question.value,
            context: controls.scope.value === 'general' ? '' : controls.context.value,
        };
        form.querySelectorAll('select, textarea').forEach(field => { field.disabled = true; });
        destination();
        progress.textContent = t('Waiting for the provider…');
        try {
            const response = await fetch(form.action, {
                method: 'POST', signal: request.signal,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': controls._token.value },
                body: JSON.stringify(payload),
            });
            const data = await response.json();
            if (request.signal.aborted) return;
            if (!response.ok) {
                progress.textContent = data.message;
                return;
            }
            progress.textContent = '';
            result.querySelector('div').textContent = data.answer;
            result.hidden = false;
            result.scrollIntoView({ block: 'nearest' });
        } catch {
            if (!request.signal.aborted) progress.textContent = t('The request was interrupted. Try again.');
        } finally {
            if (answerRequest === request) {
                answerRequest = null;
                form.querySelectorAll('select, textarea').forEach(field => { field.disabled = false; });
                destination();
            }
        }
    });

    return function open(trigger) {
        const main = document.querySelector('main');
        const panel = trigger.closest('.review-diff') ?? main.querySelector('.review-diff');
        file = selectedDiff(panel);
        form.reset();
        preview.open = false;
        const overview = controls.scope.querySelector('[value="overview"]');
        overview.disabled = !['/', '/changes', '/repository'].includes(location.pathname) || (location.pathname === '/' && !main.querySelector('.path'));
        overview.textContent = main.hasAttribute('data-assistant-repo') ? t('Repository changes') : t('Workspace changes');
        const fileOption = controls.scope.querySelector('[value="file"]');
        fileOption.disabled = !file;
        fileOption.textContent = file ? t('Selected file diff') + ' · ' + panel.querySelector('h2.filename').textContent : t('Selected file diff');
        controls.scope.value = file ? 'file' : 'general';
        result.hidden = true;
        dialog.showModal();
        changeScope();
        controls.question.focus();
    };
}
