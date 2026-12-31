import { Controller } from '@hotwired/stimulus';
import { checkAvailability, createBooking, fetchRooms } from '../lib/api.js';
import { addDaysStr, calcNights, escapeHtml, formatDateDE, formatPrice } from '../lib/format.js';

/**
 * Buchungsflow: Verfügbarkeitsprüfung (Schritt 1), Kontaktdaten (Schritt 2)
 * und Buchungsbestätigung (Schritt 3).
 *
 * Das Element umschließt den gesamten Abschnitt #buchen:
 *   <section id="buchen" data-controller="booking">
 *
 * Die Element-IDs (booking-apartment, check-form, ...) bleiben bestehen,
 * da die E2E-Tests darauf zugreifen.
 */
export default class extends Controller {
    connect() {
        this.selection = null;
        this.rooms = [];

        this.onRoomsLoaded = (event) => {
            this.rooms = event.detail.rooms || [];
            this.updateRoomReferences();
        };
        this.onRoomSelected = (event) => {
            this.apartmentSelect().value = event.detail.roomId;
        };
        window.addEventListener('rooms:loaded', this.onRoomsLoaded);
        window.addEventListener('room:selected', this.onRoomSelected);

        this.setDefaultDates();
        this.loadPriceHint();
    }

    disconnect() {
        window.removeEventListener('rooms:loaded', this.onRoomsLoaded);
        window.removeEventListener('room:selected', this.onRoomSelected);
    }

    /* ---------- Helfer für Elemente (IDs bleiben für E2E/Kompatibilität) ---------- */

    el(id) {
        return this.element.querySelector(`#${id}`);
    }

    apartmentSelect() {
        return this.el('booking-apartment');
    }

    /* ---------- Initialisierung ---------- */

    setDefaultDates() {
        const today = addDaysStr(0);
        const checkinEl = this.el('booking-checkin');
        const checkoutEl = this.el('booking-checkout');
        checkinEl.min = today;
        checkoutEl.min = addDaysStr(1);
        checkinEl.value = addDaysStr(11);
        checkoutEl.value = addDaysStr(15);
    }

    async loadPriceHint() {
        try {
            this.rooms = await fetchRooms();
        } catch {
            this.rooms = this.rooms || [];
        }
        this.updateRoomReferences();
    }

    updateRoomReferences() {
        const select = this.apartmentSelect();
        if (!select) return;

        if (this.rooms.length) {
            select.innerHTML = '<option value="any">Beliebige freie Wohnung</option>';
            this.rooms.forEach((room) => {
                const opt = document.createElement('option');
                opt.value = room.id;
                opt.textContent = room.name;
                select.appendChild(opt);
            });

            const firstRoom = this.rooms[0];
            const price = parseFloat(firstRoom.basePrice || 0);
            const cleaning = parseFloat(firstRoom.cleaningFee || 0);
            this.el('price-hint').innerHTML = `Preis: <strong class="text-coastal">${formatPrice(price)} € / Nacht</strong> · Endreinigung: <strong class="text-coastal">${formatPrice(cleaning)} € einmalig</strong>`;
        } else {
            this.el('price-hint').textContent = 'Preis wird geladen...';
        }
    }

    updatePriceHintForSelection() {
        const s = this.selection;
        if (!s) return;

        const prices = s.nightlySegments.length ? s.nightlySegments.map((seg) => seg.price) : [s.pricePerNight];
        const min = Math.min(...prices);
        const max = Math.max(...prices);
        const priceLabel = min === max ? formatPrice(min) : `${formatPrice(min)}–${formatPrice(max)}`;

        this.el('price-hint').innerHTML = `Preis: <strong class="text-coastal">${priceLabel} € / Nacht</strong> · Endreinigung: <strong class="text-coastal">${formatPrice(s.cleaningFee)} € einmalig</strong>`;
    }

    /* ---------- Formular-Actions ---------- */

    async checkAvailability(event) {
        event.preventDefault();

        const checkError = this.el('check-error');
        const availabilityResult = this.el('availability-result');
        const bookingForm = this.el('booking-form');
        checkError.classList.add('hidden');
        availabilityResult.classList.add('hidden');
        bookingForm.classList.add('hidden');
        this.selection = null;

        const aptChoice = this.apartmentSelect().value;
        const checkIn = this.el('booking-checkin').value;
        const checkOut = this.el('booking-checkout').value;
        const guests = parseInt(this.el('booking-guests').value, 10);
        const todayStr = addDaysStr(0);

        if (!checkIn || !checkOut) {
            this.showError(checkError, 'Bitte wählen Sie ein Anreise- und ein Abreisedatum aus.');
            return;
        }
        if (checkIn < todayStr) {
            this.showError(checkError, 'Das Anreisedatum darf nicht in der Vergangenheit liegen.');
            return;
        }
        if (checkOut <= checkIn) {
            this.showError(checkError, 'Das Abreisedatum muss nach dem Anreisedatum liegen.');
            return;
        }

        const submitBtn = this.el('check-submit-btn');
        const originalBtnHtml = submitBtn.innerHTML;
        this.setButtonLoading(submitBtn, true);

        try {
            const result = await checkAvailability(checkIn, checkOut, guests);
            availabilityResult.classList.remove('hidden');

            if (!result.success || !result.rooms || result.rooms.length === 0) {
                this.showAvailabilityError(availabilityResult,
                    'Im gewählten Zeitraum leider belegt',
                    `Vom ${formatDateDE(checkIn)} bis ${formatDateDE(checkOut)} ist keine Ferienwohnung für ${guests} ${guests === 1 ? 'Person' : 'Personen'} verfügbar. Bitte wählen Sie einen anderen Zeitraum.`);
                return;
            }

            let availableRooms = result.rooms;
            if (aptChoice !== 'any') {
                availableRooms = result.rooms.filter((r) => r.id === aptChoice);
            }

            if (availableRooms.length === 0) {
                const roomName = this.rooms.find((r) => r.id === aptChoice)?.name || 'Die gewählte Wohnung';
                this.showAvailabilityError(availabilityResult,
                    `${escapeHtml(roomName)} ist in diesem Zeitraum belegt`,
                    `Vom ${formatDateDE(checkIn)} bis ${formatDateDE(checkOut)} ist ${escapeHtml(roomName)} leider nicht verfügbar. Bitte wählen Sie einen anderen Zeitraum oder eine andere Wohnung.`);
                return;
            }

            const room = availableRooms[0];
            const fullRoom = this.rooms.find((r) => r.id === room.id) || room;
            const nights = result.search_criteria?.nights || calcNights(checkIn, checkOut);
            const pricePerNight = parseFloat(room.price_per_night || fullRoom.basePrice || 0);
            const cleaningFee = parseFloat(room.cleaning_fee || fullRoom.cleaningFee || 0);
            const stayPrice = parseFloat(room.stay_price || (pricePerNight * nights));
            const totalPrice = parseFloat(room.total_price || (stayPrice + cleaningFee));
            const nightlySegments = Array.isArray(room.nightly_prices) && room.nightly_prices.length
                ? room.nightly_prices
                    .map((seg) => ({
                        price: parseFloat(seg.price),
                        season: typeof seg.season === 'string' && seg.season ? seg.season : null,
                        nights: parseInt(seg.nights, 10) || 0,
                    }))
                    .filter((seg) => seg.nights > 0 && !Number.isNaN(seg.price))
                : [];

            this.selection = {
                roomId: room.id,
                roomName: room.name || fullRoom.name,
                checkIn,
                checkOut,
                guests,
                nights,
                pricePerNight,
                cleaningFee,
                stayPrice,
                totalPrice,
                nightlySegments,
                extraBeds: {
                    max: parseInt(room.extra_beds?.max ?? '0', 10) || 0,
                    pricePerPersonNight: parseFloat(room.extra_beds?.price_per_person_night ?? '0') || 0,
                },
                services: Array.isArray(room.services) ? room.services : [],
                selectedServiceIds: [],
                extraBedsCount: 0,
            };

            availabilityResult.innerHTML = this.renderAvailabilityResult();
            this.updatePriceHintForSelection();
            this.el('booking-submit-label').textContent = result.payment_required
                ? 'Zahlungspflichtig buchen'
                : 'Verbindlich buchen';
            this.el('selected-apt-label').textContent = `${this.selection.roomName} (${formatDateDE(checkIn)} – ${formatDateDE(checkOut)})`;
            bookingForm.classList.remove('hidden');
        } catch (err) {
            this.showError(checkError, 'Fehler bei der Verfügbarkeitsprüfung. Bitte versuchen Sie es erneut.');
        } finally {
            this.setButtonLoading(submitBtn, false, originalBtnHtml);
        }
    }

    async submitBooking(event) {
        event.preventDefault();

        const bookingFormError = this.el('booking-form-error');
        bookingFormError.classList.add('hidden');

        if (!this.selection) return;

        const firstName = this.el('guest-firstname').value.trim();
        const lastName = this.el('guest-lastname').value.trim();
        const email = this.el('guest-email').value.trim();
        const phone = this.el('guest-phone').value.trim();
        const note = this.el('guest-note').value.trim();

        if (!firstName || !lastName || !email || !email.includes('@') || !phone) {
            this.showError(bookingFormError, 'Bitte füllen Sie alle Pflichtfelder (Vorname, Nachname, gültige E-Mail, Telefon) aus.');
            return;
        }

        const submitBtn = this.el('booking-submit-btn');
        const originalBtnHtml = submitBtn.innerHTML;
        this.setButtonLoading(submitBtn, true);

        try {
            const { status, data } = await createBooking({
                room_id: this.selection.roomId,
                start_date: this.selection.checkIn,
                end_date: this.selection.checkOut,
                guest_name: `${firstName} ${lastName}`,
                guest_email: email,
                guest_phone: phone,
                guest_count: this.selection.guests,
                extra_beds: this.selection.extraBedsCount || null,
                service_ids: this.selection.selectedServiceIds,
            });

            if (data && data.success) {
                this.showConfirmation(data, { firstName, lastName, note, email });
            } else {
                let errorMsg = data?.message || 'Buchung fehlgeschlagen.';
                if (data?.error === 'INTERNAL_CONFLICT' || data?.error === 'EXTERNAL_CONFLICT') {
                    errorMsg = 'Die Wohnung wurde in der Zwischenzeit bereits gebucht. Bitte prüfen Sie die Verfügbarkeit erneut.';
                } else if (data?.error === 'VALIDATION_ERROR' && data.errors) {
                    errorMsg = Object.values(data.errors).join(' ');
                }
                this.showError(bookingFormError, errorMsg);
            }
        } catch (err) {
            this.showError(bookingFormError, 'Netzwerkfehler. Bitte versuchen Sie es erneut.');
        } finally {
            this.setButtonLoading(submitBtn, false, originalBtnHtml);
        }
    }

    resetBookingFlow() {
        this.el('booking-form').reset();
        this.el('availability-result').classList.add('hidden');
        this.el('booking-form').classList.add('hidden');
        this.el('booking-confirmation').classList.add('hidden');
        this.el('availability-step').classList.remove('hidden');
        this.selection = null;
        this.setDefaultDates();
    }

    /* ---------- Rendering ---------- */

    renderNightRows() {
        const s = this.selection;

        if (s.nightlySegments.length) {
            return s.nightlySegments.map((seg) => `
                    <div class="flex justify-between text-coastal-light">
                        <span>${seg.nights} × ${formatPrice(seg.price)} € Übernachtungspreis${seg.season ? ` (${escapeHtml(seg.season)})` : ''}</span>
                        <span>${formatPrice(seg.price * seg.nights)} €</span>
                    </div>`).join('');
        }

        // Fallback ohne Segmentdaten: pauschale Zeile nur, wenn sie zur Summe passt
        const uniform = Math.abs(s.stayPrice - s.pricePerNight * s.nights) < 0.005;
        return `
                    <div class="flex justify-between text-coastal-light">
                        <span>${uniform ? `${s.nights} × ${formatPrice(s.pricePerNight)} € Übernachtungspreis` : `Übernachtungspreis (${s.nights} ${s.nights === 1 ? 'Nacht' : 'Nächte'})`}</span>
                        <span>${formatPrice(s.stayPrice)} €</span>
                    </div>`;
    }

    /* ---------- Extras: Aufbettung & Services ---------- */

    renderExtrasBlock() {
        const s = this.selection;
        const extraBeds = s.extraBeds.max > 0
            ? `
            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                <span class="text-coastal-light">Aufbettung <span class="text-xs">(${formatPrice(s.extraBeds.pricePerPersonNight)} € / Person / Nacht)</span></span>
                <select data-action="booking#extraBedsChanged" class="px-3 py-1.5 rounded-lg bg-sand border border-sand-warm text-sm text-coastal">
                    ${Array.from({ length: s.extraBeds.max + 1 }, (_, i) => `<option value="${i}">${i}</option>`).join('')}
                </select>
            </div>`
            : '';

        const services = s.services.length
            ? s.services.map((svc) => {
                const label = `${escapeHtml(svc.name)} <span class="text-xs">(${escapeHtml(svc.pricing_type_label)})</span>`;
                const priceLabel = `${formatPrice(svc.total_price)} €${svc.description ? ` – <span class="text-xs">${escapeHtml(svc.description)}</span>` : ''}`;
                if (svc.is_required) {
                    return `
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-coastal-light">${label} <span class="text-[10px] uppercase tracking-wide text-terracotta">inklusive / verpflichtend</span></span>
                        <span class="text-coastal font-medium">${priceLabel}</span>
                    </div>`;
                }
                return `
                <label class="flex flex-wrap items-center justify-between gap-2 cursor-pointer">
                    <span class="inline-flex items-center gap-2 text-coastal-light">
                        <input type="checkbox" value="${escapeHtml(svc.id)}" data-action="booking#serviceChanged" class="w-4 h-4 rounded border-sand-warm accent-terracotta">
                        ${label}
                    </span>
                    <span class="text-coastal font-medium">${priceLabel}</span>
                </label>`;
            }).join('')
            : '';

        if (!extraBeds && !services) {
            return '';
        }

        return `
                    <div class="pt-2.5 mt-2.5 border-t border-sand-warm/60 space-y-1.5">
                        <p class="text-xs uppercase tracking-wider text-coastal-light">Extras &amp; Services</p>
                        ${extraBeds}
                        ${services}
                    </div>`;
    }

    extraBedsChanged(event) {
        const s = this.selection;
        if (!s) return;
        s.extraBedsCount = parseInt(event.target.value, 10) || 0;
        this.updateExtrasTotal();
    }

    serviceChanged(event) {
        const s = this.selection;
        if (!s) return;
        const id = event.target.value;
        const checked = event.target.checked;
        s.selectedServiceIds = checked
            ? [...s.selectedServiceIds, id]
            : s.selectedServiceIds.filter((sid) => sid !== id);
        this.updateExtrasTotal();
    }

    updateExtrasTotal() {
        const s = this.selection;
        const totalEl = this.el('extras-total') || this.element.querySelector('[data-booking-target="extrasTotal"]');
        if (!s || !totalEl) return;

        let total = s.totalPrice;
        total += s.extraBeds.pricePerPersonNight * s.extraBedsCount * s.nights;
        s.services.forEach((svc) => {
            if (svc.is_required || s.selectedServiceIds.includes(svc.id)) {
                total += parseFloat(svc.total_price) || 0;
            }
        });

        totalEl.textContent = `${formatPrice(total)} €`;
    }

    renderAvailabilityResult() {
        const s = this.selection;
        return `
            <div class="p-6 rounded-2xl bg-[#F1F5EE] border border-olive/30 space-y-5">
                <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4">
                    <div class="w-11 h-11 rounded-full bg-olive/15 text-olive flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <div>
                        <h4 class="font-semibold text-coastal">${escapeHtml(s.roomName)} ist verfügbar!</h4>
                        <p class="text-sm text-coastal-light">${formatDateDE(s.checkIn)} bis ${formatDateDE(s.checkOut)} · ${s.nights} ${s.nights === 1 ? 'Nacht' : 'Nächte'} · ${s.guests} ${s.guests === 1 ? 'Gast' : 'Gäste'}</p>
                    </div>
                </div>
                <div class="bg-white rounded-xl p-4 sm:p-5 border border-olive/15 text-sm space-y-2">
                    ${this.renderNightRows()}
                    <div class="flex justify-between text-coastal-light">
                        <span>Endreinigung (einmalig)</span>
                        <span>${formatPrice(s.cleaningFee)} €</span>
                    </div>
                    ${this.renderExtrasBlock()}
                    <div class="flex justify-between font-semibold text-coastal text-base pt-2.5 border-t border-sand-warm">
                        <span>Gesamtpreis</span>
                        <span class="text-terracotta" data-booking-target="extrasTotal">${formatPrice(s.totalPrice)} €</span>
                    </div>
                </div>
            </div>
        `;
    }

    showConfirmation(data, { firstName, lastName, note, email }) {
        const s = this.selection;
        this.el('conf-email').textContent = email;
        const payment = data?.details?.payment || null;
        const paymentHtml = payment && payment.status === 'wait_for_pay' ? `
            <div class="mt-4 p-4 rounded-2xl bg-amber-50 border border-amber-200 space-y-2">
                <p class="font-semibold text-amber-900">Anzahlung erforderlich – Reservierung wartet auf Zahlung</p>
                <p class="text-sm text-amber-900/80">
                    Um die Reservierung verbindlich zu machen, überweisen Sie bitte
                    <strong>${formatPrice(payment.deposit_amount)} €</strong> (${payment.deposit_percent}% des Gesamtpreises)
                    bis zum <strong>${formatDateDE(payment.deposit_due_date)}</strong>.
                </p>
                ${payment.bank_details ? `<p class="text-sm text-amber-900/80 whitespace-pre-line">${escapeHtml(payment.bank_details)}</p>` : ''}
                <p class="text-xs text-amber-900/60">
                    Verwendungszweck: ${escapeHtml(payment.booking_reference)} ·
                    Nach Zahlungseingang wird die Reservierung automatisch bestätigt. Ohne rechtzeitigen Zahlungseingang wird sie storniert.
                </p>
            </div>
        ` : '';
        this.el('conf-details').innerHTML = `
            <div class="flex justify-between pb-2.5 border-b border-sand-warm">
                <span class="text-coastal-light">Buchungsreferenz</span>
                <span class="font-mono font-semibold text-terracotta">${escapeHtml(data.booking_hash || data.booking_id || '—')}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-coastal-light">Unterkunft</span>
                <span class="font-medium text-coastal">${escapeHtml(s.roomName)}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-coastal-light">Zeitraum</span>
                <span class="font-medium text-coastal">${formatDateDE(s.checkIn)} – ${formatDateDE(s.checkOut)} (${s.nights} Nächte)</span>
            </div>
            <div class="flex justify-between">
                <span class="text-coastal-light">Gäste</span>
                <span class="font-medium text-coastal">${s.guests} ${s.guests === 1 ? 'Person' : 'Personen'}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-coastal-light">Gast</span>
                <span class="font-medium text-coastal">${escapeHtml(firstName)} ${escapeHtml(lastName)}</span>
            </div>
            ${note ? `<div class="flex justify-between gap-4"><span class="text-coastal-light shrink-0">Wunsch</span><span class="text-coastal text-right">${escapeHtml(note)}</span></div>` : ''}
            <div class="flex justify-between pt-2.5 border-t border-sand-warm text-base font-semibold">
                <span class="text-coastal">Gesamtpreis</span>
                <span class="text-terracotta">${formatPrice(data.total_price || s.totalPrice)} €</span>
            </div>
            ${paymentHtml}
        `;

        this.el('availability-step').classList.add('hidden');
        this.el('booking-confirmation').classList.remove('hidden');
    }

    showAvailabilityError(container, title, message) {
        container.innerHTML = `
            <div class="p-6 rounded-2xl bg-red-50 border border-red-200 flex flex-col sm:flex-row items-start sm:items-center gap-4">
                <div class="w-11 h-11 rounded-full bg-red-100 text-red-700 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </div>
                <div>
                    <h4 class="font-semibold text-red-900">${title}</h4>
                    <p class="text-sm text-red-800/80 mt-0.5">${message}</p>
                </div>
            </div>
        `;
    }

    showError(element, message) {
        element.textContent = message;
        element.classList.remove('hidden');
    }

    setButtonLoading(btn, loading, originalHtml = null) {
        if (loading) {
            btn.disabled = true;
            btn.innerHTML = '<span class="loading-spinner"></span><span>Wird geprüft...</span>';
        } else {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}
