const controlSelector = '[data-desktop-notifications]';
const supported = window.isSecureContext && typeof window.Notification === 'function';

let activeKey;
let cursor = null;
let polling = false;
let messageChannel;
let pendingAlert;
const titlePrefix = '● WhatsApp · ';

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

    control.querySelector('[data-test-notification]').hidden = !allowed;
    button.disabled = !supported || Notification.permission === 'denied';
    button.setAttribute('aria-pressed', String(allowed));
    status.textContent = !supported
        ? 'Este navegador no permite avisos aquí.'
        : Notification.permission === 'denied'
            ? 'Permite las notificaciones en los ajustes del navegador.'
            : allowed ? 'Activadas' : 'Desactivadas';
}

function inForeground() {
    return document.visibilityState === 'visible' && document.hasFocus();
}

function showInApp({ title, url }) {
    window.Flux.toast(title, {
        duration: 8000,
        link: { label: 'Abrir', href: url, navigate: true },
    });
}

function clearPendingAlert() {
    pendingAlert = null;
    if (document.title.startsWith(titlePrefix)) document.title = document.title.slice(titlePrefix.length);
}

function showDesktop(control, title, tag, url = null) {
    const key = preferenceKey(control);
    const testing = url === null;
    const report = (text) => {
        const current = document.querySelector(controlSelector);
        if (current && preferenceKey(current) === key && enabled(current)) {
            current.querySelector('[role="status"]').textContent = text;
        }
    };
    const failed = () => report('El navegador no pudo mostrar el aviso. Revisa los permisos de notificaciones.');

    try {
        const notification = new Notification(title, { tag: key + ':' + tag });
        notification.onerror = failed;
        if (testing) {
            report('Prueba solicitada al navegador…');
            notification.onshow = () => report('Prueba aceptada por el navegador. Si no aparece, revisa las notificaciones del sistema.');
        }
        notification.onclick = () => {
            notification.close();
            const current = document.querySelector(controlSelector);
            if (!current || preferenceKey(current) !== key || !enabled(current)) return;

            clearPendingAlert();
            window.focus();
            if (url) window.location.assign(url);
        };
    } catch {
        failed();
    }
}

function notify(control, messages) {
    const latest = messages.at(-1);
    const multiple = messages.length > 1;
    const title = multiple ? 'Nuevos mensajes de WhatsApp' : 'Nuevo mensaje de WhatsApp';
    const url = multiple ? control.dataset.inboxUrl : latest.url;
    if (inForeground()) {
        showInApp({ title, url });
        return;
    }

    // Keep a visible fallback even when the OS silently suppresses a desktop banner.
    pendingAlert = pendingAlert
        ? { title: 'Nuevos mensajes de WhatsApp', url: control.dataset.inboxUrl }
        : { title, url };
    if (!document.title.startsWith(titlePrefix)) document.title = titlePrefix + document.title;
    showDesktop(control, title, latest.id, url);
}

async function poll() {
    const control = document.querySelector(controlSelector);
    if (!control || !enabled(control) || polling) return;

    const key = preferenceKey(control);
    if (activeKey !== key) {
        clearPendingAlert();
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

        if (result.messages.length) notify(currentControl, result.messages);
    } catch {
        // A lost connection is retried on the next poll.
    } finally {
        polling = false;
    }
}

document.addEventListener('click', async (event) => {
    const control = event.target.closest(controlSelector);
    if (!control || !event.target.closest('button') || !supported) return;

    if (event.target.closest('[data-test-notification]')) {
        if (enabled(control)) showDesktop(control, 'Prueba de notificaciones de WhatsApp', 'test');
        return;
    }

    const key = preferenceKey(control);

    try {
        if (enabled(control)) {
            clearPendingAlert();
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

    if (!control || !enabled(control) || activeKey !== preferenceKey(control)) {
        clearPendingAlert();
    } else if (pendingAlert && inForeground()) {
        showInApp(pendingAlert);
        clearPendingAlert();
    }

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
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') refreshNotifications();
});
refreshNotifications();
window.setInterval(poll, 8000);
