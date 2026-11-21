import { afterEach, beforeEach, mock, test } from 'node:test';
import assert from 'node:assert/strict';
import { apiFetch, login, logout, register, setAccessToken } from '../../resources/js/api.js';

const json = (body, status = 200) => new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
});

beforeEach(() => {
    globalThis.window = { location: { origin: 'http://localhost' } };
    setAccessToken(null);
});

afterEach(() => {
    mock.restoreAll();
    setAccessToken(null);
    delete globalThis.window;
});

test('login stores the access token and sends credentials as JSON', async () => {
    const fetch = mock.method(globalThis, 'fetch', async (input, options) => {
        if (input === '/api/v1/auth/login') {
            assert.equal(options.method, 'POST');
            assert.equal(options.credentials, 'same-origin');
            assert.deepEqual(JSON.parse(options.body), { email: 'user@example.com', password: 'password' });
            return json({ access_token: 'access-1' });
        }
        assert.equal(input.headers.get('Authorization'), 'Bearer access-1');
        return json({ data: { id: 1 } });
    });

    assert.equal((await login('user@example.com', 'password')).status, 200);
    assert.equal((await apiFetch('/api/v1/auth/me')).status, 200);
    assert.equal(fetch.mock.callCount(), 2);
});

test('registration sends confirmed credentials and authenticates subsequent API requests', async () => {
    const fetch = mock.method(globalThis, 'fetch', async (input, options) => {
        if (input === '/api/v1/auth/register') {
            assert.equal(options.method, 'POST');
            assert.equal(options.credentials, 'same-origin');
            assert.equal(options.headers['Content-Type'], 'application/json');
            assert.deepEqual(JSON.parse(options.body), {
                name: 'New User',
                email: 'new@example.com',
                password: 'new-password',
                password_confirmation: 'new-password',
            });
            return json({ access_token: 'registered-access' }, 201);
        }
        assert.equal(input.headers.get('Authorization'), 'Bearer registered-access');
        return json({ data: { id: 2 } });
    });

    assert.equal((await register('New User', 'new@example.com', 'new-password', 'new-password')).status, 201);
    assert.equal((await apiFetch('/api/v1/auth/me')).status, 200);
    assert.equal(fetch.mock.callCount(), 2);
});

test('registration validation failures leave the existing access token unchanged', async () => {
    setAccessToken('existing-access');
    mock.method(globalThis, 'fetch', async (input) => {
        if (input === '/api/v1/auth/register') return json({ errors: { email: ['Already taken.'] } }, 422);
        assert.equal(input.headers.get('Authorization'), 'Bearer existing-access');
        return json({ data: { id: 1 } });
    });

    assert.equal((await register('New User', 'new@example.com', 'new-password', 'new-password')).status, 422);
    assert.equal((await apiFetch('/api/v1/auth/me')).status, 200);
});

test('an existing refresh cookie restores access after page reload', async () => {
    let refreshCalls = 0;
    mock.method(globalThis, 'fetch', async (input, options) => {
        if (input === '/api/v1/auth/refresh') {
            refreshCalls += 1;
            assert.equal(options.credentials, 'same-origin');
            assert.equal(options.method, 'POST');
            assert.equal(options.body, undefined);
            return json({ access_token: 'restored' });
        }
        assert.equal(input.headers.get('Authorization'), 'Bearer restored');
        return json({ data: { id: 1 } });
    });

    assert.equal((await apiFetch('/api/v1/auth/me')).status, 200);
    assert.equal(refreshCalls, 1);
});

test('concurrent expired requests share one refresh and retry with the new token', async () => {
    setAccessToken('expired');
    let refreshCalls = 0;
    let expiredCalls = 0;
    let newCalls = 0;
    mock.method(globalThis, 'fetch', async (input) => {
        if (input === '/api/v1/auth/refresh') {
            refreshCalls += 1;
            return json({ access_token: 'new-access' });
        }
        if (input.headers.get('Authorization') === 'Bearer expired') {
            expiredCalls += 1;
            return json({ message: 'Unauthenticated.' }, 401);
        }
        assert.equal(input.headers.get('Authorization'), 'Bearer new-access');
        newCalls += 1;
        return json({ data: { id: 1 } });
    });

    const responses = await Promise.all([apiFetch('/api/v1/auth/me'), apiFetch('/api/v1/auth/me')]);
    assert.deepEqual(responses.map((response) => response.status), [200, 200]);
    assert.equal(refreshCalls, 1);
    assert.equal(expiredCalls, 2);
    assert.equal(newCalls, 2);
});

test('retry preserves POST body and application headers', async () => {
    setAccessToken('expired');
    const bodies = [];
    mock.method(globalThis, 'fetch', async (input) => {
        if (input === '/api/v1/auth/refresh') return json({ access_token: 'new-access' });
        assert.equal(input.method, 'POST');
        assert.equal(input.headers.get('X-Request-ID'), 'test-request');
        bodies.push(await input.text());
        return input.headers.get('Authorization') === 'Bearer expired'
            ? json({}, 401) : json({ saved: true });
    });

    const response = await apiFetch('/api/v1/example', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Request-ID': 'test-request' },
        body: JSON.stringify({ title: 'Example' }),
    });
    assert.equal(response.status, 200);
    assert.deepEqual(bodies, ['{"title":"Example"}', '{"title":"Example"}']);
});

test('invalid refresh fails without an infinite retry loop', async () => {
    setAccessToken('expired');
    const fetch = mock.method(globalThis, 'fetch', async () => json({}, 401));

    await assert.rejects(apiFetch('/api/v1/auth/me'), /session has expired/);
    assert.equal(fetch.mock.callCount(), 2);
});

test('a protected request retries only once if the server continues returning 401', async () => {
    setAccessToken('expired');
    const fetch = mock.method(globalThis, 'fetch', async (input) => input === '/api/v1/auth/refresh'
        ? json({ access_token: 'new-access' }) : json({}, 401));

    assert.equal((await apiFetch('/api/v1/auth/me')).status, 401);
    assert.equal(fetch.mock.callCount(), 3);
});

test('permission errors do not trigger a refresh', async () => {
    setAccessToken('valid');
    const fetch = mock.method(globalThis, 'fetch', async () => json({}, 403));

    assert.equal((await apiFetch('/api/v1/private')).status, 403);
    assert.equal(fetch.mock.callCount(), 1);
});

test('access tokens cannot be sent to another origin or a non-API URL', async () => {
    setAccessToken('valid');
    const fetch = mock.method(globalThis, 'fetch', async () => json({}));

    await assert.rejects(apiFetch('https://attacker.example/api/steal'), /current origin/);
    await assert.rejects(apiFetch('/some-page'), /current origin/);
    assert.equal(fetch.mock.callCount(), 0);
});

test('logout clears the in-memory access token', async () => {
    setAccessToken('valid');
    mock.method(globalThis, 'fetch', async (input) => {
        if (input === '/api/v1/auth/refresh') return json({}, 401);
        assert.equal(input.url, 'http://localhost/api/v1/auth/logout');
        assert.equal(input.method, 'POST');
        return json({ message: 'Successfully logged out.' });
    });

    assert.equal((await logout()).status, 200);
    await assert.rejects(apiFetch('/api/v1/auth/me'), /session has expired/);
});
