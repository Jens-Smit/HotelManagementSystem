/**
 * Zentrale HTTP-Helfer für die REST-API.
 * Alle Controller nutzen diese Funktionen, damit Fehlerbehandlung
 * und Header an einer Stelle gepflegt werden.
 */

export async function apiFetch(path, options = {}) {
    const res = await fetch(path, {
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        ...options,
    });

    let data = null;
    try {
        data = await res.json();
    } catch {
        data = null;
    }

    return { status: res.status, ok: res.ok, data };
}

export async function apiGet(path) {
    return apiFetch(path);
}

export async function apiPost(path, payload) {
    return apiFetch(path, { method: 'POST', body: JSON.stringify(payload) });
}

export async function apiPatch(path, payload) {
    return apiFetch(path, { method: 'PATCH', body: JSON.stringify(payload) });
}

export async function apiPut(path, payload) {
    return apiFetch(path, { method: 'PUT', body: JSON.stringify(payload) });
}

export async function apiDelete(path, payload) {
    return apiFetch(path, { method: 'DELETE', body: payload ? JSON.stringify(payload) : null });
}

export async function apiUpload(path, formData) {
    const res = await fetch(path, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
    });

    let data = null;
    try {
        data = await res.json();
    } catch {
        data = null;
    }

    return { status: res.status, ok: res.ok, data };
}

export async function fetchRooms() {
    const { ok, data } = await apiGet('/api/rooms?is_active=true&limit=50');
    if (!ok || !data) {
        return [];
    }
    return data.data || [];
}

export async function checkAvailability(checkIn, checkOut, capacity) {
    const params = new URLSearchParams({ checkIn, checkOut, capacity: String(capacity) });
    const { ok, data } = await apiGet(`/api/rooms/available?${params}`);
    if (!ok || !data) {
        return { success: false, rooms: [], error: 'NETWORK_ERROR' };
    }
    return data;
}

export async function createBooking(payload) {
    return apiPost('/api/bookings', payload);
}

export async function fetchCurrentUser() {
    const { ok, status, data } = await apiGet('/api/me');
    if (!ok || status === 401 || !data?.user) {
        return null;
    }
    return data.user;
}

export async function logout() {
    return apiPost('/api/logout', {});
}
