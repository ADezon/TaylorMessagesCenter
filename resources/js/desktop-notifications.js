const controlSelector = '[data-desktop-notifications]';
const supported = window.isSecureContext && typeof window.Notification === 'function';

let activeKey;
let cursor = null;
let polling = false;
let messageChannel;

function preferenceKey(control) {
    return 'whatsapp-desktop-notifications:' + control.dataset.notificationUser;
}

function enabled(control) {
    return supported
        && Notification.permission === 'granted'
        && localStorage.getItem(preferenceKey(control)) === 'on';
}

function renderControl(control) {
    if (!control) return;

    const button = control.querySelector('button');
    const status = control.querySelector('[role="status"]');
    const allowed = enabled(control);

    button.disabled = !supported || Notification.permission === 'denied';
    button.setAttribute('aria-pressed', String(allowed));
    status.textContent = !supported
        ? 'Este navegador no permite avisos aquí.'
        : Notification.permission === 'denied'
            ? 'Permite las notificaciones en los ajustes del navegador.'
            : allowed ? 'Activadas' : 'Desactivadas';
}

async function poll() {
    const control = document.querySelector(controlSelector);
    if (!control || !enabled(control) || polling) return;

    const key = preferenceKey(control);
    if (activeKey !== key) {
        activeKey = key;
        cursor = null;
    }

    const endpoint = new URL(control.dataset.desktopNotifications, window.location.origin);
    if (cursor !== null) endpoint.searchParams.set('after', cursor);

    polling = true;

    try {
        const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) return;

        const result = await response.json();
        const currentControl = document.querySelector(controlSelector);
        if (!currentControl || preferenceKey(currentControl) !== key || activeKey !== key || !enabled(currentControl)) return;

        cursor = result.cursor;

        // A visible tab can still be behind a different desktop application.
        if (document.hasFocus() || !result.messages.length) return;

        const latest = result.messages.at(-1);
        const title = result.messages.length > 1 ? 'Nuevos mensajes de WhatsApp' : 'Nuevo mensaje de WhatsApp';
        const notification = new Notification(title, { tag: key + ':' + latest.id });

        notification.onclick = () => {
            notification.close();
            window.focus();
            window.location.assign(result.messages.length > 1 ? control.dataset.inboxUrl : latest.url);
        };
    } catch {
        // A lost connection is retried on the next poll.
    } finally {
        polling = false;
    }
}

document.addEventListener('click', async (event) => {
    const control = event.target.closest(controlSelector);
    if (!control || !event.target.closest('button') || !supported) return;

    const key = preferenceKey(control);

    try {
        if (enabled(control)) {
            localStorage.removeItem(key);
            activeKey = undefined;
            cursor = null;
        } else if (await Notification.requestPermission() === 'granted') {
            localStorage.setItem(key, 'on');
        }
    } finally {
        renderControl(control);
        void poll();
    }
});

function onIncomingMessage() {
    void poll();
}

function refreshNotifications() {
    const control = document.querySelector(controlSelector);
    renderControl(control);

    const channel = control && window.Echo ? window.Echo.private('conversations') : null;
    if (channel !== messageChannel) {
        messageChannel?.stopListening('NewIncomingMessage', onIncomingMessage);
        messageChannel = channel;
        messageChannel?.listen('NewIncomingMessage', onIncomingMessage);
    }

    void poll();
}

document.addEventListener('livewire:navigated', refreshNotifications);
window.addEventListener('focus', refreshNotifications);
refreshNotifications();
window.setInterval(poll, 8000);
