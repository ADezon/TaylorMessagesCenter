const tabId = Array.from(crypto.getRandomValues(new Uint8Array(16)));
tabId[6] = (tabId[6] & 15) | 64;
tabId[8] = (tabId[8] & 63) | 128;

const hex = tabId.map(byte => byte.toString(16).padStart(2, '0')).join('');
const tab = [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');

let queued = null;
let sending = false;
let lastFocus = null;
let lastEndpoint = null;

async function send() {
    if (sending || queued === null) {
        return;
    }

    const { endpoint, token, focused } = queued;
    queued = null;
    sending = true;

    try {
        await fetch(endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify({ tab, focused }),
            keepalive: true,
        });
    } catch {
        lastFocus = null;
    } finally {
        sending = false;
        if (queued !== null) {
            void send();
        }
    }
}

function report({ heartbeat = false, leaving = false } = {}) {
    const marker = document.querySelector('[data-operator-presence]');
    if (!marker) {
        lastEndpoint = null;
        return;
    }

    const endpoint = marker.dataset.operatorPresence;
    const focused = !leaving && document.visibilityState === 'visible' && document.hasFocus();

    if (endpoint === lastEndpoint && focused === lastFocus && !(heartbeat && focused)) {
        return;
    }

    lastEndpoint = endpoint;
    lastFocus = focused;
    queued = { endpoint, token: marker.dataset.csrf, focused };
    void send();
}

window.addEventListener('focus', () => report());
window.addEventListener('blur', () => report());
window.addEventListener('pagehide', () => report({ leaving: true }));
window.addEventListener('pageshow', () => report());
document.addEventListener('visibilitychange', () => report());
document.addEventListener('livewire:navigated', () => report());
setInterval(() => report({ heartbeat: true }), 20_000);
report();
