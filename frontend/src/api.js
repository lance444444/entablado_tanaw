// One place for all calls to the PHP API. Always relative paths starting with /api/.
// credentials:'include' keeps the login session cookie working locally, on staging and on production.
async function request(path, options = {}) {
    const res = await fetch(`/api/${path}`, {
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        ...options,
    })
    const data = await res.json().catch(() => ({}))
    if (!res.ok) {
        const err = new Error(data.error || `Request failed (${res.status})`)
        err.status = res.status
        err.data = data
        throw err
    }
    return data
}

export const api = {
    get: (path) => request(path),
    post: (path, body) => request(path, { method: 'POST', body: JSON.stringify(body) }),
    put: (path, body) => request(path, { method: 'PUT', body: JSON.stringify(body) }),
    del: (path) => request(path, { method: 'DELETE' }),
}