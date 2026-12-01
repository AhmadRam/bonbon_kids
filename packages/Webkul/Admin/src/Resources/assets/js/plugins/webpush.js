const SERVICE_WORKER_URL = '/admin-sw.js';

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding)
        .replace(/-/g, '+')
        .replace(/_/g, '/');

    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);

    for (let i = 0; i < rawData.length; i += 1) {
        outputArray[i] = rawData.charCodeAt(i);
    }

    return outputArray;
}

function isIosDevice() {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return false;
    }

    const ua = navigator.userAgent || '';

    return /iPad|iPhone|iPod/.test(ua)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

function isStandaloneMode() {
    if (typeof window === 'undefined') {
        return false;
    }

    return Boolean(
        window.navigator.standalone
        || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
    );
}

function isPushSupported() {
    return typeof window !== 'undefined'
        && 'serviceWorker' in navigator
        && 'PushManager' in window
        && 'Notification' in window;
}

let registrationPromise = null;

function registerAdminServiceWorker() {
    if (typeof window === 'undefined' || ! ('serviceWorker' in navigator)) {
        return Promise.resolve(null);
    }

    if (! registrationPromise) {
        registrationPromise = navigator.serviceWorker
            .register(SERVICE_WORKER_URL, { scope: '/' })
            .catch((error) => {
                registrationPromise = null;
                console.warn('Admin Service Worker registration failed:', error);

                return null;
            });
    }

    return registrationPromise;
}

async function getCurrentSubscription() {
    if (! isPushSupported()) {
        return null;
    }

    const registration = await registerAdminServiceWorker();

    if (! registration || ! registration.pushManager) {
        return null;
    }

    return registration.pushManager.getSubscription();
}

async function subscribeDevice(vapidPublicKey) {
    if (! isPushSupported()) {
        throw new Error('unsupported');
    }

    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        throw new Error(permission === 'denied' ? 'denied' : 'dismissed');
    }

    const registration = await registerAdminServiceWorker();

    if (! registration || ! registration.pushManager) {
        throw new Error('sw_unavailable');
    }

    let subscription = await registration.pushManager.getSubscription();

    if (! subscription) {
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
        });
    }

    const json = subscription.toJSON();
    const contentEncoding = (PushManager.supportedContentEncodings || ['aes128gcm'])[0] || 'aesgcm';

    return {
        endpoint: json.endpoint,
        keys: json.keys,
        contentEncoding,
    };
}

async function unsubscribeDevice() {
    const subscription = await getCurrentSubscription();

    if (! subscription) {
        return null;
    }

    const endpoint = subscription.endpoint;

    await subscription.unsubscribe();

    return endpoint;
}

export default {
    install(app) {
        const helper = {
            isIosDevice,
            isStandaloneMode,
            isPushSupported,
            registerAdminServiceWorker,
            getCurrentSubscription,
            subscribeDevice,
            unsubscribeDevice,
        };

        app.config.globalProperties.$webPush = helper;

        if (typeof window !== 'undefined') {
            window.adminWebPush = helper;

            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    registerAdminServiceWorker();
                });
            }
        }
    },
};
