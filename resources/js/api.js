let accessToken = null;
let refreshPromise = null;
let authVersion = 0;

export function setAccessToken(token) {
    accessToken = token;
    authVersion += 1;
}

async function refreshAccessToken() {
    if (!refreshPromise) {
        const version = authVersion;

        refreshPromise = (async () => {
            const response = await fetch('/api/v1/auth/refresh', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                if (authVersion === version) setAccessToken(null);
                throw new Error('Your session has expired. Please log in again.');
            }

            const tokens = await response.json();

            if (authVersion !== version) {
                throw new Error('Authentication changed while refreshing the session.');
            }

            setAccessToken(tokens.access_token);
        })().finally(() => {
            refreshPromise = null;
        });
    }

    return refreshPromise;
}

export async function register(name, email, password, passwordConfirmation) {
    const response = await fetch('/api/v1/auth/register', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ name, email, password, password_confirmation: passwordConfirmation }),
    });

    if (response.ok) setAccessToken((await response.clone().json()).access_token);

    return response;
}

export async function login(email, password) {
    const response = await fetch('/api/v1/auth/login', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, password }),
    });

    if (response.ok) setAccessToken((await response.clone().json()).access_token);

    return response;
}

export async function apiFetch(path, options = {}) {
    const url = new URL(path, window.location.origin);

    if (url.origin !== window.location.origin || !url.pathname.startsWith('/api/')) {
        throw new Error('apiFetch only accepts API URLs on the current origin.');
    }

    if (!accessToken) await refreshAccessToken();

    const request = new Request(url, options);
    const send = () => {
        const retry = request.clone();
        const headers = new Headers(retry.headers);
        headers.set('Accept', 'application/json');
        headers.set('Authorization', `Bearer ${accessToken}`);

        return fetch(new Request(retry, { headers, credentials: 'same-origin' }));
    };

    const sentToken = accessToken;
    let response = await send();

    if (response.status === 401) {
        if (accessToken === sentToken) await refreshAccessToken();
        response = await send();
    }

    return response;
}

export async function logout() {
    const response = await apiFetch('/api/v1/auth/logout', { method: 'POST' });

    if (response.ok || response.status === 401) setAccessToken(null);

    return response;
}
