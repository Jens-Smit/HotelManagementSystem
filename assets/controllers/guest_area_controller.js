import { Controller } from '@hotwired/stimulus';
import { apiFetch } from '../lib/api.js';

/**
 * Gäste-Bereich: Lädt mit einem Magic-Link-Token (15 Minuten gültig)
 * die eigenen Reservierungen inkl. Status, Dokumenten und
 * Storno-Konditionen und ermöglicht die Stornierung mit Bestätigung.
 *
 * Markup:
 *   <section data-controller="guest-area">
 */
export default class extends Controller {
    static targets = ['userInfo', 'error', 'loading', 'bookings', 'cancelModal', 'cancelConditions', 'cancelError'];

    constructor(...args) {
        super(...args);
        this.token = null;
        this.pendingCancelBookingId = null;
    }

    connect() {
        const params = new URLSearchParams(window.location.search);
        this.token = params.get('token');

        if (!this.token) {
            this.showError('Kein gültiger Zugangslink. Bitte fordern Sie über die Anmeldeseite einen neuen Link an.');
            return;
        }

        if (window.history.replaceState) {
            window.history.replaceState({}, document.title, window.location.pathname);
        }

        this.load();
    }

    guestHeaders() {
        return { headers: { Authorization: `Guest ${this.token}` } };
    }

    async load() {
        this.errorTarget.classList.add('hidden');
        this.loadingTarget.classList.remove('hidden');

        const { ok, status, data } = await apiFetch('/api/guest/bookings', this.guestHeaders());

        this.loadingTarget.classList.add('hidden');

        if (!ok || status === 403 || !data?.data) {
            this.showError('Ihr Zugangslink ist ungültig oder abgelaufen. Bitte fordern Sie über die Anmeldeseite einen neuen Link an.');
            return;
        }

        const { ok: sessionOk, data: sessionData } = await apiFetch('/api/guest/session', this.guestHeaders());
        if (sessionOk && sessionData?.guest) {
            const expires = new Date(sessionData.guest.expiresAt).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
            this.userInfoTarget.textContent = `Angemeldet als ${sessionData.guest.email} – Zugriff gültig bis ${expires} Uhr.`;
        }

        this.renderBookings(data.data);
    }

    renderBookings(bookings) {
        const container = this.bookingsTarget;
        container.innerHTML = '';

        if (!bookings.length) {
            container.innerHTML = '<p class="text-coastal-light text-sm">Es liegt derzeit keine anstehende oder laufende Reise vor.</p>';
            return;
        }

        for (const booking of bookings) {
            container.insertAdjacentHTML('beforeend', this.bookingCard(booking));
        }
    }

    bookingCard(booking) {
        const conditions = booking.cancellationConditions || {};
        const applicable = conditions.applicable || { percent: 0, fee: 0 };
        const documents = (booking.documents || [])
            .map((doc) => `<li class="flex justify-between gap-4 py-1"><span class="text-coastal">Rechnung ${doc.invoiceNumber} (${doc.type === 'deposit' ? 'Anzahlung' : 'Restzahlung'})</span><span class="text-coastal-light">${doc.status === 'open' ? 'offen' : (doc.status === 'paid' ? 'bezahlt' : doc.status)}${doc.dueDate ? ` · fällig am ${this.formatDate(doc.dueDate)}` : ''}</span></li>`)
            .join('');
        const tierList = (conditions.tiers || [])
            .map((tier) => `<li class="py-1">Bis ${tier.daysBefore} Tag(e) vor Anreise: ${tier.percent}% des Reisepreises (Zeitraum ${this.formatDate(tier.from)} – ${this.formatDate(tier.to)})</li>`)
            .join('');

        const cancelFeeNote = applicable.percent > 0
            ? `Aktuell fallen bei Stornierung ${applicable.percent}% (EUR ${Number(applicable.fee).toFixed(2)}) als Stornogebühr an.`
            : (conditions.freeUntil ? `Stornierung ist derzeit kostenlos (kostenlos bis ${this.formatDate(conditions.freeUntil)}).` : 'Stornierung ist derzeit kostenlos.');

        const statusLabels = { pending: 'ausstehend', confirmed: 'bestätigt', wait_for_pay: 'wartet auf Zahlung' };
        const statusLabel = statusLabels[booking.status] || booking.status;

        return `
        <article class="bg-white rounded-3xl shadow-xl border border-sand-warm p-8">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
                <div>
                    <p class="text-xs uppercase tracking-[0.18em] text-olive font-semibold">Buchung ${booking.reference}</p>
                    <h2 class="font-serif text-2xl text-coastal mt-1">${booking.room}</h2>
                </div>
                <span class="px-4 py-2 rounded-full bg-olive/10 text-olive text-xs font-semibold uppercase tracking-wider">${statusLabel}</span>
            </div>
            <dl class="grid sm:grid-cols-2 gap-x-8 gap-y-3 text-sm mb-6">
                <div class="flex justify-between"><dt class="text-coastal-light">Check-in</dt><dd class="text-coastal font-medium">${this.formatDate(booking.startDate)}</dd></div>
                <div class="flex justify-between"><dt class="text-coastal-light">Check-out</dt><dd class="text-coastal font-medium">${this.formatDate(booking.endDate)}</dd></div>
                <div class="flex justify-between"><dt class="text-coastal-light">Gäste</dt><dd class="text-coastal font-medium">${booking.guestCount ?? '–'}</dd></div>
                <div class="flex justify-between"><dt class="text-coastal-light">Gesamtpreis</dt><dd class="text-coastal font-medium">EUR ${Number(booking.totalPrice).toFixed(2)}</dd></div>
            </dl>
            <div class="border-t border-sand-warm pt-5 mb-6">
                <h3 class="text-xs uppercase tracking-wider text-coastal font-semibold mb-2">Dokumente &amp; Zahlungen</h3>
                <ul class="text-sm">${documents || '<li class="text-coastal-light py-1">Keine Dokumente hinterlegt.</li>'}</ul>
            </div>
            <div class="border-t border-sand-warm pt-5">
                <h3 class="text-xs uppercase tracking-wider text-coastal font-semibold mb-2">Storno-Konditionen</h3>
                <ul class="text-sm text-coastal-light space-y-1 list-disc list-inside mb-3">
                    ${tierList || '<li>Keine Storno-Staffel hinterlegt.</li>'}
                </ul>
                <p class="text-sm text-coastal font-medium mb-4">${cancelFeeNote}</p>
                <button type="button" data-action="guest-area#openCancelModal" data-booking-id="${booking.id}"
                        class="bg-red-600 hover:bg-red-700 text-white font-medium text-sm px-6 py-3 rounded-full shadow-md transition">
                    Reservierung stornieren
                </button>
            </div>
        </article>`;
    }

    openCancelModal(event) {
        this.pendingCancelBookingId = event.currentTarget.dataset.bookingId;
        this.cancelErrorTarget.classList.add('hidden');
        this.cancelConditionsTarget.innerHTML = '';
        this.cancelModalTarget.classList.remove('hidden');
        this.loadCancelConditions();
    }

    async loadCancelConditions() {
        const { ok, data } = await apiFetch(`/api/guest/bookings/${this.pendingCancelBookingId}/cancellation-conditions`, this.guestHeaders());

        if (!ok || !data?.data) {
            this.cancelConditionsTarget.innerHTML = '<p class="text-coastal">Konditionen konnten nicht geladen werden.</p>';
            return;
        }

        const conditions = data.data;
        const applicable = conditions.applicable || { percent: 0, fee: 0 };

        this.cancelConditionsTarget.innerHTML = `
            <p>Möchten Sie Ihre Reservierung wirklich stornieren?</p>
            <p class="font-medium text-coastal">${applicable.percent > 0
                ? `Es fällt eine Stornogebühr von ${applicable.percent}% des Reisepreises (EUR ${Number(applicable.fee).toFixed(2)}) an.`
                : 'Die Stornierung ist derzeit kostenlos.'}</p>
            ${conditions.freeUntil ? `<p class="text-coastal-light">Kostenlose Stornierung möglich bis ${this.formatDate(conditions.freeUntil)}.</p>` : ''}
            <p class="text-coastal-light">Die Stornierung ist verbindlich und kann nicht rückgängig gemacht werden.</p>`;
    }

    closeCancelModal() {
        this.cancelModalTarget.classList.add('hidden');
        this.pendingCancelBookingId = null;
    }

    async confirmCancel() {
        if (!this.pendingCancelBookingId) {
            return;
        }

        this.cancelErrorTarget.classList.add('hidden');

        const { ok, data } = await apiFetch(`/api/guest/bookings/${this.pendingCancelBookingId}/cancel`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Authorization: `Guest ${this.token}` },
            body: JSON.stringify({ confirm: true }),
        });

        if (!ok) {
            this.cancelErrorTarget.textContent = data?.message || data?.error || 'Stornierung fehlgeschlagen. Bitte versuchen Sie es erneut.';
            this.cancelErrorTarget.classList.remove('hidden');
            return;
        }

        this.closeCancelModal();
        this.load();
    }

    showError(message) {
        this.loadingTarget.classList.add('hidden');
        this.errorTarget.textContent = message;
        this.errorTarget.classList.remove('hidden');
    }

    formatDate(dateString) {
        return new Date(`${dateString}T00:00:00`).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }
}
