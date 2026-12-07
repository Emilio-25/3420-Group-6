const key = document.querySelector('#current-riot-key');
const toggle = document.querySelector('#toggle-riot-key');
const message = document.querySelector('#riot-key-error');
const form = document.querySelector('#riot-key-form');
const mask = key.value;
let request = null;

function hideKey() {
    request?.abort();
    request = null;
    key.type = 'password';
    key.value = mask;
    toggle.textContent = 'Reveal';
    toggle.disabled = false;
}

toggle.hidden = false;
toggle.addEventListener('click', async () => {
    if (key.type === 'text') {
        hideKey();
        return;
    }

    const pending = new AbortController();
    request = pending;
    toggle.disabled = true;
    message.hidden = true;

    try {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST',
            cache: 'no-store',
            body: new URLSearchParams({
                action: 'reveal',
                csrf_token: form.elements.csrf_token.value,
            }),
            signal: pending.signal,
        });
        if (!response.headers.get('Content-Type')?.includes('application/json')) {
            throw new Error('Could not reveal the key. Sign in again and retry.');
        }
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.error || 'Could not reveal the key.');
        }
        if (pending.signal.aborted || document.hidden) return;
        key.value = result.key;
        key.type = 'text';
        toggle.textContent = 'Hide';
    } catch (error) {
        if (pending.signal.aborted) return;
        message.textContent = error.message;
        message.hidden = false;
    } finally {
        if (request === pending) {
            request = null;
            toggle.disabled = false;
        }
    }
});

window.addEventListener('pagehide', hideKey);
document.addEventListener('visibilitychange', () => {
    if (document.hidden) hideKey();
});
