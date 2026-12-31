import { Controller } from '@hotwired/stimulus';
import { apiGet, apiPatch, apiPost, apiPut, apiDelete, apiUpload, logout } from '../lib/api.js';
import { escapeHtml, formatDateDE, formatPrice } from '../lib/format.js';

const STATUS_LABELS = {
    pending: 'Ausstehend',
    confirmed: 'Bestätigt',
    wait_for_pay: 'Wartet auf Zahlung',
    cancelled: 'Storniert',
    blocked: 'Blockiert',
};

const STATUS_BADGE_CLASSES = {
    pending: 'bg-amber-100 text-amber-800 border-amber-200',
    confirmed: 'bg-olive/10 text-olive border-olive/30',
    wait_for_pay: 'bg-amber-100 text-amber-800 border-amber-300',
    cancelled: 'bg-red-50 text-red-700 border-red-200',
    blocked: 'bg-coastal/5 text-coastal border-coastal/20',
};

const PAYMENT_STATUS_LABELS = {
    none: 'Keine Anzahlung',
    wait_for_pay: 'Wartet auf Zahlung',
    deposit_paid: 'Anzahlung erhalten',
    fully_paid: 'Vollständig bezahlt',
};

const CHANNEL_LABELS = {
    booking_com: 'Booking.com',
    homeaway: 'FeWo-direkt / HomeAway',
    google: 'Google Kalender',
};

/**
 * Admin-Dashboard: Buchungsliste, Wohnungs-CRUD mit Galerie,
 * Saisonzeiten, Kanalanbindung, manueller Buchung und Einstellungen.
 */
export default class extends Controller {
    static values = { loginUrl: { type: String, default: '/login' } };

    static targets = [
        'bookingsBody', 'bookingsError', 'roomsCards', 'roomsError', 'loading', 'userInfo',
        'newRoomForm', 'manualBookingForm', 'manualBookingError', 'manualBookingRoom', 'manualBookingGuestCount',
        'bookingComBlockButton', 'bookingComBlockHint',
        'seasonsModal',
        'settingsBody', 'settingsError',
        'paymentsBody', 'paymentsError',
        'invitationsBody', 'invitationsError', 'invitationEmail',
        'servicesBody', 'servicesError', 'newServiceForm',
    ];

    async connect() {
        const me = await apiGet('/api/me');
        if (!me.ok || !me.data?.user) {
            window.location.href = this.loginUrlValue;
            return;
        }
        if (!(me.data.user.roles || []).includes('ROLE_ADMIN')) {
            this.userInfoTarget.textContent = `${me.data.user.email} – kein Admin-Zugriff.`;
            this.loadingTarget.classList.add('hidden');
            return;
        }
        this.userInfoTarget.textContent = `Angemeldet als ${me.data.user.email}`;

        await Promise.all([this.loadBookings(), this.loadRooms(), this.loadSettings(), this.loadPayments(), this.loadInvitations(), this.loadServices()]);
        this.setupManualBookingForm();
        this.loadingTarget.classList.add('hidden');
    }

    async loadBookings() {
        const { ok, data } = await apiGet('/api/admin/bookings?limit=100');
        const tbody = this.bookingsBodyTarget;

        if (!ok || !data?.data) {
            this.bookingsErrorTarget.textContent = data?.message || 'Buchungen konnten nicht geladen werden.';
            this.bookingsErrorTarget.classList.remove('hidden');
            return;
        }

        if (!data.data.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="px-4 py-8 text-center text-coastal-light">Noch keine Buchungen vorhanden.</td></tr>`;
            return;
        }

        tbody.innerHTML = data.data.map((b) => {
            const overdue = b.deposit_overdue;
            const reminderSent = b.deposit_reminder_sent_at !== null && b.status === 'wait_for_pay';
            const rowClass = overdue
                ? (reminderSent ? 'bg-red-50 border-t border-red-200' : 'bg-amber-50 border-t border-amber-200')
                : 'border-t border-sand-warm';
            return `
            <tr class="${rowClass}">
                <td class="px-4 py-3">
                    <span class="font-mono text-xs text-terracotta">${escapeHtml(b.booking_hash)}</span>
                </td>
                <td class="px-4 py-3 font-medium text-coastal">${escapeHtml(b.room?.name || '—')}</td>
                <td class="px-4 py-3 text-coastal-light whitespace-nowrap">${formatDateDE(b.start_date)} – ${formatDateDE(b.end_date)}</td>
                <td class="px-4 py-3 text-coastal-light">${escapeHtml(b.guest_name || '')}<span class="block text-xs">${escapeHtml(b.guest_email || '')}${b.guest_count ? ` · ${b.guest_count} P.` : ''}</span></td>
                <td class="px-4 py-3 text-coastal-light whitespace-nowrap">${formatPrice(b.total_price)} €</td>
                <td class="px-4 py-3">
                    <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium border ${STATUS_BADGE_CLASSES[b.status] || ''}">${escapeHtml(STATUS_LABELS[b.status] || b.status)}</span>
                </td>
                <td class="px-4 py-3 text-xs">${this.renderPaymentCell(b)}</td>
                <td class="px-4 py-3">${this.renderStatusActions(b)}</td>
            </tr>
        `;}).join('');
    }

    renderPaymentCell(b) {
        if (b.payment_status === 'none' || b.payment_status === null) {
            return '<span class="text-coastal-light/60">—</span>';
        }
        if (b.payment_status === 'fully_paid') {
            return '<span class="text-olive font-medium">Vollständig bezahlt</span>';
        }
        if (b.payment_status === 'deposit_paid') {
            return `<div class="flex flex-col gap-1"><span class="text-olive">Anzahlung erhalten ✓</span>
                <button data-action="admin-dashboard#markPaymentReceived" data-admin-dashboard-id-param="${escapeHtml(b.id)}" data-admin-dashboard-type-param="final" class="w-fit text-xs px-2 py-1 rounded-full border border-olive/40 text-olive hover:bg-olive/10">Restzahlung erhalten</button></div>`;
        }
        const overdueHint = b.deposit_overdue
            ? (b.deposit_reminder_sent_at
                ? `<span class="text-red-700 font-semibold">Löschfrist: ${formatDateDE(b.deposit_cancel_date)} – Erinnerung gesendet</span>`
                : '<span class="text-red-700 font-semibold">Zahlungsfrist abgelaufen!</span>')
            : `<span class="text-coastal-light">bis ${formatDateDE(b.deposit_due_date)}</span>`;
        return `<div class="flex flex-col gap-1">
            <span class="font-medium text-coastal">${formatPrice(b.deposit_amount)} € Anzahlung · ${overdueHint}</span>
            <label class="w-fit flex items-center gap-1.5 text-xs text-coastal-light cursor-pointer">
                <input type="checkbox" data-action="admin-dashboard#markPaymentReceived" data-admin-dashboard-id-param="${escapeHtml(b.id)}" data-admin-dashboard-type-param="deposit" class="accent-olive">
                Zahlung erhalten
            </label>
        </div>`;
    }

    async markPaymentReceived(event) {
        const { id, type } = event.params;
        const { ok, data } = await apiPatch(`/api/admin/bookings/${id}/payment`, { type });

        if (!ok) {
            this.bookingsErrorTarget.textContent = data?.message || 'Zahlung konnte nicht vermerkt werden.';
            this.bookingsErrorTarget.classList.remove('hidden');
            return;
        }
        this.bookingsErrorTarget.classList.add('hidden');
        await this.loadBookings();
        await this.loadPayments();
    }

    // ---------------- Zahlungen / Rechnungen ----------------

    async loadPayments() {
        const { ok, data } = await apiGet('/api/admin/payments');
        const tbody = this.paymentsBodyTarget;
        if (!tbody) return;

        if (!ok || !data?.data) {
            this.paymentsErrorTarget.textContent = data?.message || 'Rechnungen konnten nicht geladen werden.';
            this.paymentsErrorTarget.classList.remove('hidden');
            return;
        }
        this.paymentsErrorTarget.classList.add('hidden');

        if (!data.data.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="px-4 py-8 text-center text-coastal-light">Noch keine Rechnungen vorhanden. Rechnungen entstehen automatisch bei Buchungen mit Anzahlung.</td></tr>`;
            return;
        }

        const statusClass = { open: 'text-amber-800 font-medium', paid: 'text-olive font-medium', cancelled: 'text-coastal-light/60' };
        tbody.innerHTML = data.data.map((p) => `
            <tr class="border-t border-sand-warm">
                <td class="px-4 py-3 font-mono text-xs text-terracotta">${escapeHtml(p.invoice_number)}</td>
                <td class="px-4 py-3">${escapeHtml(p.type_label)}</td>
                <td class="px-4 py-3 whitespace-nowrap">${formatPrice(p.amount)} €</td>
                <td class="px-4 py-3 ${statusClass[p.status] || ''}">${p.status === 'open' ? 'Offen' : (p.status === 'paid' ? 'Bezahlt' : 'Storniert')}</td>
                <td class="px-4 py-3 text-coastal-light whitespace-nowrap">${escapeHtml(p.booking?.guest_name || '')}</td>
                <td class="px-4 py-3 text-coastal-light whitespace-nowrap">${formatDateDE(p.booking?.start_date)} – ${formatDateDE(p.booking?.end_date)}</td>
                <td class="px-4 py-3 text-coastal-light whitespace-nowrap">${p.due_date ? `bis ${formatDateDE(p.due_date)}` : '—'}</td>
                <td class="px-4 py-3">
                    <a href="/api/admin/payments/${escapeHtml(p.id)}/invoice" target="_blank" rel="noopener" class="text-xs px-3 py-1.5 rounded-full border border-sand-warm text-coastal hover:bg-sand">Rechnung ansehen</a>
                </td>
            </tr>
        `).join('');
    }

    renderStatusActions(booking) {
        const btn = (id, status, label, cls) => `
            <button data-action="admin-dashboard#setBookingStatus" data-admin-dashboard-id-param="${escapeHtml(id)}" data-admin-dashboard-status-param="${escapeHtml(status)}" class="text-xs px-3 py-1.5 rounded-full ${cls}">${label}</button>`;
        if (booking.status === 'confirmed') {
            return btn(booking.id, 'cancelled', 'Stornieren', 'border border-red-200 text-red-700 hover:bg-red-50');
        }
        if (booking.status === 'pending' || booking.status === 'wait_for_pay') {
            return `${btn(booking.id, 'confirmed', 'Bestätigen', 'bg-olive text-white hover:bg-olive-dark')}${btn(booking.id, 'cancelled', 'Stornieren', 'border border-red-200 text-red-700 hover:bg-red-50')}`;
        }
        if (booking.status === 'cancelled') {
            return btn(booking.id, 'confirmed', 'Reaktivieren', 'bg-olive text-white hover:bg-olive-dark');
        }
        return '<span class="text-xs text-coastal-light/60">—</span>';
    }

    async setBookingStatus(event) {
        const { id, status } = event.params;
        const { ok, data } = await apiPatch(`/api/admin/bookings/${id}/status`, { status });

        if (!ok) {
            this.bookingsErrorTarget.textContent = data?.message || 'Status konnte nicht geändert werden.';
            this.bookingsErrorTarget.classList.remove('hidden');
            return;
        }
        this.bookingsErrorTarget.classList.add('hidden');
        await this.loadBookings();
    }

    // ---------------- Wohnungen (CRUD, Kanäle, Galerie) ----------------

    async loadRooms() {
        const { ok, data } = await apiGet('/api/admin/rooms');
        if (!ok || !data?.data) {
            this.roomsErrorTarget.textContent = data?.message || 'Zimmer konnten nicht geladen werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.rooms = data.data;
        this.roomsCardsTarget.innerHTML = this.rooms.map((r) => this.renderRoomCard(r)).join('');
    }

    renderRoomCard(r) {
        const channels = Object.entries(r.channels || {}).map(([key, c]) => {
            const state = c.last_error
                ? `<span class="text-red-600 text-[10px]" title="${escapeHtml(c.last_error)}">Fehlgeschlagen</span>`
                : (c.last_sync ? `<span class="text-olive text-[10px]">OK</span>` : `<span class="text-coastal-light/60 text-[10px]">Nicht synchronisiert</span>`);
            return `
                <div class="flex items-center gap-2">
                    <label class="w-40 text-xs text-coastal-light">${CHANNEL_LABELS[key]}</label>
                    <input type="url" value="${escapeHtml(c.ical_url || '')}" placeholder="https://…/basic.ics"
                           data-room-id="${escapeHtml(r.id)}" data-channel="${key}"
                           class="flex-1 px-2 py-1.5 rounded-lg bg-sand border border-sand-warm text-xs text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40">
                    <span class="w-24 text-right">${state}</span>
                </div>`;
        }).join('');

        const extranetUrl = r.channels?.booking_com?.extranet_url || '';
        const extranet = `
            <div class="flex items-center gap-2">
                <label class="w-40 text-xs text-coastal-light">Booking.com Extranet-Link</label>
                <input type="url" value="${escapeHtml(extranetUrl)}" placeholder="https://admin.booking.com/hotel/hoteladmin.html?hotel_id=…"
                       data-room-id="${escapeHtml(r.id)}" data-extranet="bookingComExtranetUrl"
                       class="flex-1 px-2 py-1.5 rounded-lg bg-sand border border-sand-warm text-xs text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40">
                <span class="w-24 text-right text-coastal-light/60 text-[10px]">Sperr-Assistent</span>
            </div>`;

        const gallery = (r.images || []).map((url, index) => `
            <div class="relative group">
                <img src="${escapeHtml(url)}" alt="Bild ${index + 1}" class="w-20 h-20 object-cover rounded-lg border ${index === 0 ? 'border-terracotta ring-2 ring-terracotta/40' : 'border-sand-warm'}">
                ${index === 0 ? '<span class="absolute top-1 left-1 bg-terracotta text-white text-[9px] px-1.5 rounded-full">Titel</span>' : ''}
                <div class="absolute inset-0 hidden group-hover:flex items-center justify-center gap-1 bg-coastal/50 rounded-lg">
                    <button type="button" data-action="admin-dashboard#moveImageUp" data-admin-dashboard-room-param="${escapeHtml(r.id)}" data-admin-dashboard-index-param="${index}" class="bg-white/90 rounded px-1 text-xs" title="Nach vorn">↑</button>
                    <button type="button" data-action="admin-dashboard#deleteImage" data-admin-dashboard-room-param="${escapeHtml(r.id)}" data-admin-dashboard-index-param="${index}" class="bg-white/90 rounded px-1 text-xs" title="Löschen">🗑</button>
                </div>
            </div>`).join('');

        return `
        <details data-room-id="${escapeHtml(r.id)}" class="bg-sand/40 rounded-2xl border border-sand-warm overflow-hidden">
            <summary class="px-5 py-4 flex items-center justify-between cursor-pointer list-none">
                <span class="font-medium text-coastal">${escapeHtml(r.name)}
                    <span class="text-xs text-coastal-light ml-2">${escapeHtml(r.slug)} · ${escapeHtml(String(r.capacity))} Pers. · ${formatPrice(r.basePrice)} €/Nacht ${r.isActive ? '' : '· <span class="text-red-600">inaktiv</span>'}</span>
                </span>
                <span class="text-xs text-terracotta">Bearbeiten ▾</span>
            </summary>
            <div class="px-5 pb-5 space-y-5 border-t border-sand-warm">
                <div class="grid sm:grid-cols-2 gap-3 pt-4">
                    ${this.textField('Name', 'name', r.name)}
                    ${this.textField('Kapazität (Personen)', 'capacity', r.capacity, 'number')}
                    ${this.textField('Preis / Nacht (€)', 'basePrice', r.basePrice)}
                    ${this.textField('Endreinigung (€)', 'cleaningFee', r.cleaningFee || '')}
                    ${this.textField('Aufbettungen (Anzahl)', 'extraBeds', r.extra_beds ?? '', 'number')}
                    ${this.textField('Aufbettung / Person / Nacht (€)', 'extraBedPrice', r.extra_bed_price || '')}
                    ${this.textField('Wohnfläche (m²)', 'sizeSqm', r.sizeSqm ?? '', 'number')}
                    ${this.textField('Etage / Lage', 'floor', r.floor || '')}
                </div>
                ${this.textField('Kurzbeschreibung', 'shortDescription', r.shortDescription || '')}
                <label class="block">
                    <span class="text-xs text-coastal-light">Beschreibung</span>
                    <textarea rows="3" data-room-id="${escapeHtml(r.id)}" data-field="description" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40">${escapeHtml(r.description || '')}</textarea>
                </label>
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-xs text-coastal-light">Ausstattung (Amenities, komma-getrennt)</span>
                        <textarea rows="2" data-room-id="${escapeHtml(r.id)}" data-field="amenities" data-list="1" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40">${escapeHtml((r.amenities || []).join(', '))}</textarea>
                    </label>
                    <label class="block">
                        <span class="text-xs text-coastal-light">Merkmale (Features, komma-getrennt)</span>
                        <textarea rows="2" data-room-id="${escapeHtml(r.id)}" data-field="features" data-list="1" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40">${escapeHtml((r.features || []).join(', '))}</textarea>
                    </label>
                </div>

                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-wider text-coastal-light">Services</p>
                    <div data-room-services="${escapeHtml(r.id)}" class="text-xs text-coastal-light/60">Noch geladen...</div>
                </div>

                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-wider text-coastal-light">Kalenderkanäle</p>
                    ${channels}
                    ${extranet}
                    <div class="flex gap-2 pt-1">
                        <button type="button" data-action="admin-dashboard#saveChannels" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-xs px-4 py-1.5 rounded-full bg-coastal text-white hover:bg-terracotta">Kanäle speichern</button>
                        <button type="button" data-action="admin-dashboard#syncRoom" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-xs px-4 py-1.5 rounded-full border border-olive text-olive hover:bg-olive/10">Jetzt synchronisieren</button>
                    </div>
                    <div class="pt-3 border-t border-sand-warm/60">
                        <p class="text-xs uppercase tracking-wider text-coastal-light mb-2">Eigener Belegungs-Feed (iCal-Export)</p>
                        <div class="flex items-center gap-2">
                            <input type="text" readonly value="${escapeHtml(r.ical_export?.url || '')}"
                                   class="flex-1 px-2 py-1.5 rounded-lg bg-sand border border-sand-warm text-xs text-coastal-light font-mono">
                            <button type="button" data-action="admin-dashboard#copyExportUrl" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-xs px-3 py-1.5 rounded-full border border-sand-warm text-coastal hover:bg-sand" title="Feed-URL kopieren">Kopieren</button>
                            <button type="button" data-action="admin-dashboard#rotateExportToken" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-xs px-3 py-1.5 rounded-full border border-terracotta text-terracotta hover:bg-terracotta/10" title="Neuen Token erzeugen; alte URL wird ungültig">Neu</button>
                        </div>
                        <p class="text-[10px] text-coastal-light mt-1">Diese URL in Vrbo/HomeAway, Google Kalender oder einem Channel-Manager als Import eintragen.</p>
                    </div>
                </div>

                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-wider text-coastal-light">Galerie</p>
                    <div class="flex flex-wrap gap-2">${gallery || '<span class="text-xs text-coastal-light/60">Noch keine Bilder.</span>'}</div>
                    <label class="inline-flex items-center gap-2 text-xs text-coastal cursor-pointer border border-sand-warm rounded-full px-4 py-2 bg-white hover:bg-sand">
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" data-action="change->admin-dashboard#uploadImage" data-admin-dashboard-room-param="${escapeHtml(r.id)}">
                        Bild hochladen (JPG/PNG/WebP, max. 5 MB)
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-action="admin-dashboard#saveRoom" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-sm px-6 py-2 rounded-full bg-coastal text-white hover:bg-terracotta">Stammdaten speichern</button>
                    <button type="button" data-action="admin-dashboard#openSeasons" data-admin-dashboard-room-param="${escapeHtml(r.id)}" class="text-sm px-6 py-2 rounded-full border border-terracotta text-terracotta hover:bg-terracotta/10">Saisonzeiten</button>
                    <label class="inline-flex items-center gap-2 text-sm text-coastal cursor-pointer ml-auto">
                        <input type="checkbox" data-action="admin-dashboard#toggleRoomActive" data-admin-dashboard-room-param="${escapeHtml(r.id)}" ${r.isActive ? 'checked' : ''} class="w-4 h-4 rounded border-sand-warm text-terracotta focus:ring-terracotta/40">
                        ${r.isActive ? 'Aktiv' : 'Inaktiv'}
                    </label>
                </div>
            </div>
        </details>`;
    }

    textField(label, field, value, type = 'text') {
        return `
            <label class="block">
                <span class="text-xs text-coastal-light">${label}</span>
                <input type="${type}" ${type === 'number' ? 'step="1" min="1"' : ''} value="${escapeHtml(String(value ?? ''))}"
                       class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal focus:outline-none focus:ring-2 focus:ring-terracotta/40" data-field="${field}">
            </label>`;
    }

    roomCard(roomId) {
        return this.roomsCardsTarget.querySelector(`details[data-room-id="${roomId}"]`);
    }

    roomById(roomId) {
        return this.rooms.find((r) => r.id === roomId);
    }

    async createRoom(event) {
        event.preventDefault();
        const form = this.newRoomFormTarget;
        const payload = {
            name: form.querySelector('[data-field="name"]').value.trim(),
            capacity: Number(form.querySelector('[data-field="capacity"]').value),
            basePrice: form.querySelector('[data-field="basePrice"]').value.trim(),
        };

        const { ok, data } = await apiPost('/api/admin/rooms', payload);
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Wohnung konnte nicht angelegt werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        form.reset();
        await this.loadRooms();
    }

    async saveRoom(event) {
        const roomId = event.params.room;
        const details = this.roomCard(roomId);
        const payload = {};
        details.querySelectorAll('[data-field]').forEach((el) => {
            const field = el.dataset.field;
            if (field === 'capacity') {
                payload[field] = Number(el.value);
            } else if (field === 'extraBeds') {
                payload[field] = el.value.trim() === '' ? null : Number(el.value);
            } else if (field === 'extraBedPrice') {
                const value = el.value.trim().replace(',', '.');
                payload[field] = value === '' ? null : value;
            } else if (field === 'sizeSqm') {
                payload[field] = el.value.trim() === '' ? null : Number(el.value);
            } else if (field === 'basePrice') {
                payload[field] = el.value.trim().replace(',', '.');
            } else if (field === 'cleaningFee') {
                const value = el.value.trim().replace(',', '.');
                payload[field] = value === '' ? null : value;
            } else if (el.dataset.list) {
                payload[field] = el.value.split(',').map((v) => v.trim()).filter(Boolean);
            } else {
                payload[field] = el.value;
            }
        });

        const { ok, data } = await apiPatch(`/api/admin/rooms/${roomId}`, payload);
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Wohnung konnte nicht gespeichert werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    async toggleRoomActive(event) {
        const roomId = event.params.room;
        const isActive = event.target.checked;
        const { ok, data } = await apiPatch(`/api/admin/rooms/${roomId}`, { isActive });
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Status konnte nicht geändert werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            await this.loadRooms();
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    async saveChannels(event) {
        const roomId = event.params.room;
        const details = this.roomCard(roomId);
        const channelFields = { booking_com: 'icalUrlBooking', homeaway: 'icalUrlHomeaway', google: 'icalUrlGoogle' };
        const payload = {};
        details.querySelectorAll('[data-channel]').forEach((el) => {
            payload[channelFields[el.dataset.channel]] = el.value.trim() || null;
        });
        details.querySelectorAll('[data-extranet]').forEach((el) => {
            payload[el.dataset.extranet] = el.value.trim() || null;
        });

        const { ok, data } = await apiPatch(`/api/admin/rooms/${roomId}`, payload);
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Kanäle konnten nicht gespeichert werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    async syncRoom(event) {
        const roomId = event.params.room;
        const { ok, data } = await apiPost(`/api/admin/rooms/${roomId}/sync`, {});
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Synchronisierung fehlgeschlagen.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    async copyExportUrl(event) {
        const roomId = event.params.room;
        const details = this.roomCard(roomId);
        const input = details?.querySelector('input[readonly]');
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
            const original = event.target.textContent;
            event.target.textContent = 'Kopiert ✓';
            setTimeout(() => { event.target.textContent = original; }, 1500);
        } catch {
            input.select();
        }
    }

    async rotateExportToken(event) {
        const roomId = event.params.room;
        if (!window.confirm('Neuen Token erzeugen? Die bisherige Feed-URL wird ungültig und muss in allen Portalen aktualisiert werden.')) {
            return;
        }
        const { ok, data } = await apiPost(`/api/admin/rooms/${roomId}/ical-token`, {});
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Token konnte nicht erneuert werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    // ---------------- Galerie ----------------

    async uploadImage(event) {
        const roomId = event.params.room;
        const file = event.target.files?.[0];
        if (!file) return;

        const formData = new FormData();
        formData.append('image', file);

        const { ok, data } = await apiUpload(`/api/admin/rooms/${roomId}/images`, formData);
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Upload fehlgeschlagen.';
            this.roomsErrorTarget.classList.remove('hidden');
            event.target.value = '';
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        event.target.value = '';
        await this.loadRooms();
    }

    async moveImageUp(event) {
        const { room, index } = event.params;
        const images = [...(this.roomById(room).images || [])];
        if (index <= 0) return;
        [images[index - 1], images[index]] = [images[index], images[index - 1]];
        await this.persistImageOrder(room, images);
    }

    async deleteImage(event) {
        const { room, index } = event.params;
        const url = (this.roomById(room).images || [])[index];
        if (!url || !window.confirm('Dieses Bild wirklich löschen?')) return;

        const { ok, data } = await apiDelete(`/api/admin/rooms/${room}/images`, { url });
        if (!ok) {
            this.roomsErrorTarget.textContent = data?.message || 'Bild konnte nicht gelöscht werden.';
            this.roomsErrorTarget.classList.remove('hidden');
            return;
        }
        this.roomsErrorTarget.classList.add('hidden');
        await this.loadRooms();
    }

    async persistImageOrder(roomId, images) {
        const { ok } = await apiPut(`/api/admin/rooms/${roomId}/images`, { images });
        if (ok) {
            await this.loadRooms();
        }
    }

    // ---------------- Saisonzeiten ----------------

    openSeasons(event) {
        const roomId = event.params.room;
        const modal = this.seasonsModalTarget;
        modal.classList.remove('hidden');
        const calendarElement = modal.querySelector('[data-controller="seasons-calendar"]');
        const calendar = this.application.getControllerForElementAndIdentifier(calendarElement, 'seasons-calendar');
        if (calendar) {
            calendar.open(roomId, this.roomById(roomId)?.name || '');
        }
    }

    closeSeasons() {
        this.seasonsModalTarget.classList.add('hidden');
    }

    // ---------------- Manuelle Buchung / Blockierung ----------------

    setupManualBookingForm() {
        const select = this.manualBookingRoomTarget;
        select.innerHTML = this.rooms.map((r) => `<option value="${escapeHtml(r.id)}">${escapeHtml(r.name)} (max. ${r.capacity})</option>`).join('');
        this.updateGuestCountOptions();
    }

    updateGuestCountOptions() {
        const room = this.roomById(this.manualBookingRoomTarget.value);
        const capacity = room?.capacity || 20;
        this.manualBookingGuestCountTarget.innerHTML = '<option value="">—</option>' +
            Array.from({ length: capacity }, (_, i) => `<option value="${i + 1}">${i + 1} Person(en)</option>`).join('');
    }

    async createManualBooking(event) {
        event.preventDefault();
        const form = this.manualBookingFormTarget;
        const payload = {
            room_id: this.manualBookingRoomTarget.value,
            start_date: form.querySelector('[data-field="start_date"]').value,
            end_date: form.querySelector('[data-field="end_date"]').value,
            guest_name: form.querySelector('[data-field="guest_name"]').value.trim(),
            guest_email: form.querySelector('[data-field="guest_email"]').value.trim(),
            guest_phone: form.querySelector('[data-field="guest_phone"]').value.trim() || null,
            guest_count: this.manualBookingGuestCountTarget.value ? Number(this.manualBookingGuestCountTarget.value) : null,
            notes: form.querySelector('[data-field="notes"]').value.trim() || null,
            status: form.querySelector('[data-field="status"]').value,
        };

        const { ok, data } = await apiPost('/api/admin/bookings', payload);
        if (!ok) {
            this.manualBookingErrorTarget.textContent = data?.message || 'Buchung konnte nicht angelegt werden.';
            this.manualBookingErrorTarget.classList.remove('hidden');
            return;
        }
        this.manualBookingErrorTarget.classList.add('hidden');
        form.reset();
        this.setupManualBookingForm();
        this.toggleBookingComBlockHint();
        await this.loadBookings();
    }

    toggleBookingComBlockHint() {
        if (!this.hasBookingComBlockButtonTarget) return;
        const form = this.manualBookingFormTarget;
        const isBlocked = form.querySelector('[data-field="status"]').value === 'blocked';
        this.bookingComBlockButtonTarget.classList.toggle('hidden', !isBlocked);
        if (this.hasBookingComBlockHintTarget) {
            this.bookingComBlockHintTarget.classList.toggle('hidden', !isBlocked);
        }
    }

    async openBookingComBlocking(event) {
        event.preventDefault();
        const form = this.manualBookingFormTarget;
        const start = form.querySelector('[data-field="start_date"]').value;
        const end = form.querySelector('[data-field="end_date"]').value;
        if (!start || !end) {
            this.manualBookingErrorTarget.textContent = 'Bitte An- und Abreise angeben, bevor der Extranet-Link geöffnet wird.';
            this.manualBookingErrorTarget.classList.remove('hidden');
            return;
        }
        this.manualBookingErrorTarget.classList.add('hidden');

        const room = this.roomById(this.manualBookingRoomTarget.value);
        const extranetUrl = room?.channels?.booking_com?.extranet_url || 'https://admin.booking.com/';
        const range = `${start} bis ${end}`;
        await this.copyToClipboard(`${range} (Anreise: ${start}, Abreise: ${end})`);

        if (this.hasBookingComBlockHintTarget) {
            this.bookingComBlockHintTarget.textContent = 'Zeitraum kopiert: Im Extranet unter Verfügbarkeit einfügen und sperren.';
            this.bookingComBlockHintTarget.classList.remove('hidden');
        }

        window.open(extranetUrl, '_blank', 'noopener');
    }

    async copyToClipboard(text) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                return true;
            }
        } catch (e) {
        }
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        let copied = false;
        try {
            copied = document.execCommand('copy');
        } catch (e) {
            copied = false;
        }
        document.body.removeChild(textarea);
        return copied;
    }

    // ---------------- Admin-Einladungen ----------------

    async loadInvitations() {
        const { ok, data } = await apiGet('/api/admin/invitations');
        if (!ok || !data?.data) return;

        const statusLabels = { open: 'Offen', used: 'Benutzt', expired: 'Abgelaufen' };
        const statusClasses = {
            open: 'bg-olive/10 text-olive border-olive/30',
            used: 'bg-coastal/5 text-coastal border-coastal/20',
            expired: 'bg-red-50 text-red-700 border-red-200',
        };

        this.invitationsBodyTarget.innerHTML = data.data.length === 0
            ? '<tr><td colspan="4" class="py-4 text-coastal-light text-sm">Noch keine Einladungen erstellt.</td></tr>'
            : data.data.map((invitation) => `
            <tr class="border-b border-sand-warm/60">
                <td class="py-2 pr-4 text-coastal">${escapeHtml(invitation.email)}</td>
                <td class="py-2 pr-4"><span class="px-3 py-1 rounded-full border text-[11px] font-medium ${statusClasses[invitation.status] || ''}">${statusLabels[invitation.status] || invitation.status}</span></td>
                <td class="py-2 pr-4 text-coastal-light">${escapeHtml(invitation.expiresAt)}</td>
                <td class="py-2">${invitation.status === 'open'
                    ? `<button type="button" data-action="admin-dashboard#revokeInvitation" data-id-param="${invitation.id}" class="text-xs px-4 py-1.5 rounded-full bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">Widerrufen</button>`
                    : '–'}</td>
            </tr>`).join('');
    }

    async createInvitation(event) {
        this.invitationsErrorTarget.classList.add('hidden');
        const email = this.invitationEmailTarget.value.trim();

        const { ok, data } = await apiPost('/api/admin/invitations', { email });
        if (!ok) {
            this.invitationsErrorTarget.textContent = data?.error || 'Einladung konnte nicht erstellt werden.';
            this.invitationsErrorTarget.classList.remove('hidden');
            return;
        }

        this.invitationEmailTarget.value = '';
        await this.loadInvitations();
    }

    async revokeInvitation(event) {
        const id = event.params.id;
        const { ok, data } = await apiDelete(`/api/admin/invitations/${id}`);
        if (!ok) {
            this.invitationsErrorTarget.textContent = data?.error || 'Einladung konnte nicht widerrufen werden.';
            this.invitationsErrorTarget.classList.remove('hidden');
            return;
        }
        await this.loadInvitations();
    }

    // ---------------- Einstellungen ----------------

    async loadSettings() {
        const { ok, data } = await apiGet('/api/admin/settings');
        if (!ok || !data?.data) return;

        this.settingsBodyTarget.innerHTML = data.data.map((s) => `
            <div class="flex flex-col sm:flex-row sm:items-center gap-2 border-b border-sand-warm py-3">
                <div class="sm:w-56">
                    <p class="text-sm font-medium text-coastal">${escapeHtml(s.key)}</p>
                    <p class="text-[11px] text-coastal-light">${escapeHtml(s.description || '')}</p>
                </div>
                <div class="flex items-center gap-2 flex-1">
                    ${s.type === 'text' ? `
                        <textarea rows="3" data-setting-key="${escapeHtml(s.key)}" class="flex-1 px-3 py-1.5 rounded-lg bg-sand border border-sand-warm text-sm text-coastal">${escapeHtml(String(s.value ?? ''))}</textarea>` : s.choices ? `
                        <select data-setting-key="${escapeHtml(s.key)}" class="px-3 py-1.5 rounded-lg bg-sand border border-sand-warm text-sm text-coastal">
                            ${s.choices.map((c) => `<option value="${escapeHtml(c)}" ${s.value === c ? 'selected' : ''}>${escapeHtml(c === 'on' ? 'aktiviert' : (c === 'off' ? 'deaktiviert' : c))}</option>`).join('')}
                        </select>` : `
                        <input type="number" min="${s.min ?? 1}" max="${s.max ?? 60}" value="${escapeHtml(String(s.value))}" data-setting-key="${escapeHtml(s.key)}"
                               class="w-32 px-3 py-1.5 rounded-lg bg-sand border border-sand-warm text-sm text-coastal">
                    `}
                    <span class="text-[11px] text-coastal-light/70">Default: ${escapeHtml(String(s.default))}</span>
                    <button type="button" data-action="admin-dashboard#saveSetting" data-admin-dashboard-key-param="${escapeHtml(s.key)}" class="ml-auto text-xs px-4 py-1.5 rounded-full bg-coastal text-white hover:bg-terracotta">Speichern</button>
                </div>
            </div>`).join('');
    }

    async saveSetting(event) {
        const key = event.params.key;
        const input = this.settingsBodyTarget.querySelector(`[data-setting-key="${key}"]`);
        const value = input?.value ?? null;

        const { ok, data } = await apiPut('/api/admin/settings', { [key]: value });
        if (!ok) {
            this.settingsErrorTarget.textContent = data?.message || 'Einstellung konnte nicht gespeichert werden.';
            this.settingsErrorTarget.classList.remove('hidden');
            return;
        }
        this.settingsErrorTarget.classList.add('hidden');
        await this.loadSettings();
    }

    async logout(event) {
        event.preventDefault();
        try {
            await logout();
        } finally {
            window.location.href = '/';
        }
    }

    // ---------------- Services (globaler Katalog) ----------------

    async loadServices() {
        const { ok, data } = await apiGet('/api/admin/services');
        if (!ok || !data?.data) {
            this.servicesErrorTarget.textContent = data?.message || 'Services konnten nicht geladen werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        this.services = data.data;
        this.servicesBodyTarget.innerHTML = this.services.length
            ? this.services.map((s) => this.renderServiceCard(s)).join('')
            : '<p class="text-coastal-light text-sm">Noch keine Services angelegt.</p>';
        this.rooms.forEach((r) => this.loadRoomServices(r.id));
    }

    renderServiceCard(s) {
        return `
        <details data-service-id="${escapeHtml(s.id)}" class="bg-sand/40 rounded-2xl border border-sand-warm overflow-hidden">
            <summary class="px-5 py-4 flex flex-wrap items-center justify-between gap-2 cursor-pointer list-none">
                <span class="font-medium text-coastal">${escapeHtml(s.name)}
                    <span class="text-xs text-coastal-light ml-2">${escapeHtml(s.pricing_type_label)} · ${formatPrice(s.base_price)} € ${s.is_required ? '· <span class="text-terracotta">Pflicht</span>' : '· optional'}${s.isActive ? '' : ' · <span class="text-red-600">inaktiv</span>'}</span>
                </span>
                <span class="text-xs text-terracotta">${s.room_count ?? 0} Wohnung(en) ▾</span>
            </summary>
            <div class="px-5 pb-5 space-y-4 border-t border-sand-warm">
                <div class="grid sm:grid-cols-2 gap-3 pt-4">
                    <label class="block">
                        <span class="text-xs text-coastal-light">Name</span>
                        <input type="text" data-svc-field="name" value="${escapeHtml(s.name)}" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal">
                    </label>
                    <label class="block">
                        <span class="text-xs text-coastal-light">Preislogik</span>
                        <select data-svc-field="pricingType" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal">
                            <option value="per_person_per_night" ${s.pricing_type === 'per_person_per_night' ? 'selected' : ''}>pro Person / Nacht</option>
                            <option value="per_person" ${s.pricing_type === 'per_person' ? 'selected' : ''}>pro Person</option>
                            <option value="per_accommodation_per_night" ${s.pricing_type === 'per_accommodation_per_night' ? 'selected' : ''}>pro Unterkunft / Nacht</option>
                            <option value="per_accommodation" ${s.pricing_type === 'per_accommodation' ? 'selected' : ''}>pro Unterkunft</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs text-coastal-light">Basispreis (€)</span>
                        <input type="text" data-svc-field="basePrice" value="${escapeHtml(String(s.base_price))}" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal">
                    </label>
                    <label class="block">
                        <span class="text-xs text-coastal-light">Individueller Servicetext</span>
                        <textarea rows="2" data-svc-field="description" placeholder="z.B. Reichhaltiges Frühstück mit regionalen Produkten" class="w-full px-3 py-2 rounded-lg bg-white border border-sand-warm text-sm text-coastal">${escapeHtml(s.description || '')}</textarea>
                    </label>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <label class="inline-flex items-center gap-1.5 text-sm text-coastal cursor-pointer">
                        <input type="checkbox" data-svc-field="isRequired" ${s.is_required ? 'checked' : ''} class="w-4 h-4 rounded border-sand-warm accent-olive"> Pflichtservice
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-sm text-coastal cursor-pointer">
                        <input type="checkbox" data-svc-field="isActive" ${s.isActive ? 'checked' : ''} class="w-4 h-4 rounded border-sand-warm accent-olive"> Aktiv
                    </label>
                    <button type="button" data-action="admin-dashboard#saveService" data-admin-dashboard-id-param="${escapeHtml(s.id)}" class="text-sm px-5 py-2 rounded-full bg-coastal text-white hover:bg-terracotta">Speichern</button>
                    <button type="button" data-action="admin-dashboard#deleteService" data-admin-dashboard-id-param="${escapeHtml(s.id)}" class="text-sm px-5 py-2 rounded-full border border-red-200 text-red-700 hover:bg-red-50">Löschen</button>
                </div>
            </div>
        </details>`;
    }

    serviceCard(serviceId) {
        return this.servicesBodyTarget.querySelector(`details[data-service-id="${serviceId}"]`);
    }

    serviceById(serviceId) {
        return (this.services || []).find((s) => s.id === serviceId);
    }

    async createService(event) {
        event.preventDefault();
        const form = this.newServiceFormTarget;
        const payload = {
            name: form.querySelector('[data-field="name"]').value.trim(),
            pricingType: form.querySelector('[data-field="pricingType"]').value,
            basePrice: form.querySelector('[data-field="basePrice"]').value.trim().replace(',', '.'),
            isRequired: form.querySelector('[data-field="isRequired"]').checked,
        };

        const { ok, data } = await apiPost('/api/admin/services', payload);
        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Service konnte nicht angelegt werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        form.reset();
        await this.loadServices();
    }

    async saveService(event) {
        const serviceId = event.params.id;
        const card = this.serviceCard(serviceId);
        const value = (field) => card.querySelector(`[data-svc-field="${field}"]`);
        const payload = {
            name: value('name').value.trim(),
            pricingType: value('pricingType').value,
            basePrice: value('basePrice').value.trim().replace(',', '.'),
            description: value('description').value.trim() || null,
            isRequired: value('isRequired').checked,
            isActive: value('isActive').checked,
        };

        const { ok, data } = await apiPatch(`/api/admin/services/${serviceId}`, payload);
        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Service konnte nicht gespeichert werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        await this.loadServices();
    }

    async deleteService(event) {
        const serviceId = event.params.id;
        if (!window.confirm('Diesen Service endgültig löschen? Er wird aus allen Wohnungen entfernt.')) return;
        const { ok, data } = await apiDelete(`/api/admin/services/${serviceId}`);
        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Service konnte nicht gelöscht werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        await this.loadServices();
    }

    // ---------------- Service-Zuweisung je Wohnung ----------------

    async loadRoomServices(roomId) {
        const container = this.roomsCardsTarget.querySelector(`[data-room-services="${roomId}"]`);
        if (!container) return;

        const [assignments, seasons, overrides] = await Promise.all([
            apiGet(`/api/admin/rooms/${roomId}/services`),
            apiGet(`/api/admin/rooms/${roomId}/seasons`),
            apiGet(`/api/admin/services`),
        ]);

        if (!assignments.ok || !seasons.ok) {
            container.textContent = 'Services konnten nicht geladen werden.';
            return;
        }

        const assigned = assignments.data.data;
        const roomSeasons = seasons.data.data;

        const overridePromises = assigned.map((a) => apiGet(`/api/admin/services/${a.id}/overrides`));
        const overrideResults = await Promise.all(overridePromises);
        const overridesByService = {};
        assigned.forEach((a, index) => {
            overridesByService[a.id] = overrideResults[index].ok ? (overrideResults[index].data.data || []) : [];
        });

        const renderOverrides = (service) => {
            if (roomSeasons.length === 0) {
                return '<p class="text-[11px] text-coastal-light/60 mt-1">Keine Saisonzeiten angelegt – Saison-Overrides erst nach Anlage einer Saison möglich.</p>';
            }
            return roomSeasons.map((season) => {
                const override = (overridesByService[service.id] || []).find((o) => o.season_id === season.id);
                return `
                    <div class="flex items-center gap-2">
                        <span class="w-56 truncate" title="${escapeHtml(season.name)} (${season.start_date} – ${season.end_date})">${escapeHtml(season.name)} <span class="text-coastal-light/60">(${season.start_date})</span></span>
                        <input type="text" placeholder="Basis ${escapeHtml(String(service.base_price))} €"
                               data-override-season="${escapeHtml(season.id)}" data-override-service="${escapeHtml(service.id)}" data-override-room="${escapeHtml(roomId)}"
                               value="${override ? escapeHtml(String(override.price)) : ''}"
                               class="w-28 px-2 py-1 rounded-lg bg-sand border border-sand-warm text-xs text-coastal">
                        <button type="button" data-action="admin-dashboard#saveServiceOverride" data-admin-dashboard-service-param="${escapeHtml(service.id)}" data-admin-dashboard-season-param="${escapeHtml(season.id)}" data-admin-dashboard-room-param="${escapeHtml(roomId)}" class="text-[11px] px-2 py-1 rounded-full border border-sand-warm text-coastal hover:bg-sand">OK</button>
                        ${override ? `<button type="button" data-action="admin-dashboard#clearServiceOverride" data-admin-dashboard-service-param="${escapeHtml(service.id)}" data-admin-dashboard-season-param="${escapeHtml(season.id)}" data-admin-dashboard-room-param="${escapeHtml(roomId)}" class="text-[11px] px-2 py-1 rounded-full border border-red-200 text-red-700 hover:bg-red-50">X</button>` : ''}
                    </div>`;
            }).join('');
        };

        container.innerHTML = (this.services || []).length === 0
            ? '<span class="text-coastal-light/60">Noch keine Services im Katalog angelegt.</span>'
            : (this.services || []).map((service) => {
                const isAssigned = assigned.some((a) => a.id === service.id);
                return `
                <details class="rounded-xl border border-sand-warm bg-white/60" ${isAssigned ? 'open' : ''}>
                    <summary class="px-3 py-2 flex items-center justify-between gap-2 cursor-pointer list-none">
                        <label class="inline-flex items-center gap-2 text-sm text-coastal">
                            <input type="checkbox" data-action="admin-dashboard#toggleRoomService" data-admin-dashboard-room-param="${escapeHtml(roomId)}" data-admin-dashboard-service-param="${escapeHtml(service.id)}" ${isAssigned ? 'checked' : ''} class="w-4 h-4 rounded border-sand-warm accent-olive">
                            ${escapeHtml(service.name)} <span class="text-xs text-coastal-light">${escapeHtml(service.pricing_type_label)} · ${formatPrice(service.base_price)} € ${service.is_required ? '· Pflicht' : ''}</span>
                        </label>
                    </summary>
                    <div class="px-3 pb-3 space-y-1 border-t border-sand-warm/60">
                        <p class="text-[11px] text-coastal-light pt-2">Saison-Preis-Overrides (leer = Basispreis ${formatPrice(service.base_price)} €):</p>
                        ${renderOverrides(service)}
                    </div>
                </details>`;
            }).join('');
    }

    async toggleRoomService(event) {
        const roomId = event.params.room;
        const serviceId = event.params.service;
        const assign = event.target.checked;

        const { ok, data } = assign
            ? await apiPost(`/api/admin/rooms/${roomId}/services`, { service_id: serviceId })
            : await apiDelete(`/api/admin/rooms/${roomId}/services/${serviceId}`);

        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Zuweisung konnte nicht geändert werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            await this.loadRoomServices(roomId);
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        await this.loadRoomServices(roomId);
    }

    async saveServiceOverride(event) {
        const { room, service, season } = event.params;
        const input = this.roomsCardsTarget.querySelector(`[data-override-service="${service}"][data-override-season="${season}"][data-override-room="${room}"]`);
        const price = (input?.value || '').trim().replace(',', '.').replace(/ .*/, '');
        if (price === '') return;

        const { ok, data } = await apiPut(`/api/admin/services/${service}/overrides/${season}`, { price });
        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Saison-Preis konnte nicht gespeichert werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        await this.loadRoomServices(room);
    }

    async clearServiceOverride(event) {
        const { room, service, season } = event.params;
        if (!window.confirm('Saison-Preis-Override entfernen (Basispreis gilt wieder)?')) return;
        const { ok, data } = await apiDelete(`/api/admin/services/${service}/overrides/${season}`);
        if (!ok) {
            this.servicesErrorTarget.textContent = data?.message || 'Saison-Preis konnte nicht entfernt werden.';
            this.servicesErrorTarget.classList.remove('hidden');
            return;
        }
        this.servicesErrorTarget.classList.add('hidden');
        await this.loadRoomServices(room);
    }
}
