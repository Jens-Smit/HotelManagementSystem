import { Controller } from '@hotwired/stimulus';
import { apiGet } from '../lib/api.js';
import { escapeHtml, formatDateDE } from '../lib/format.js';

const SOURCE_COLORS = {
    website: 'bg-olive/80',
    booking_com: 'bg-blue-500/80',
    homeaway: 'bg-terracotta/80',
    google: 'bg-amber-500/80',
    manual: 'bg-coastal/70',
};

const SOURCE_LABELS = {
    website: 'Website',
    booking_com: 'Booking.com',
    homeaway: 'FeWo-direkt',
    google: 'Google',
    manual: 'Manuell',
};

const STATUS_LABELS = {
    pending: 'Ausstehend',
    confirmed: 'Bestätigt',
    wait_for_pay: 'Wartet auf Zahlung',
    cancelled: 'Storniert',
    blocked: 'Blockiert',
};

const DAY_MS = 86400000;

/**
 * Buchungskalender: Wochen- und Monatsansicht mit einer Zeile je
 * Wohnung und Balken je Buchung (An-/Abreise, Gast, Personenzahl, Kanal).
 *
 * Markup:
 *   <div data-controller="booking-calendar" data-booking-calendar-bookings-url-value="/api/admin/bookings/calendar">
 */
export default class extends Controller {
    static values = {
        bookingsUrl: { type: String, default: '/api/admin/bookings/calendar' },
        view: { type: String, default: 'month' },
        anchor: { type: String, default: '' },
    };

    static targets = ['grid', 'detail', 'viewSelect', 'includeInactive'];

    connect() {
        if (!this.anchorValue) {
            this.anchorValue = this.todayKey();
        }
        if (!this.hasViewSelectTarget) return;
        this.viewSelectTarget.value = this.viewValue;
        this.render();
    }

    async render() {
        const { from, to } = this.range();
        const params = new URLSearchParams({ from, to });
        this.includeInactiveChecked = this.hasIncludeInactiveTarget && this.includeInactiveTarget.checked;
        if (this.includeInactiveChecked) {
            params.set('includeInactive', '1');
        }

        const { ok, data } = await apiGet(`${this.bookingsUrlValue}?${params}`);
        if (!ok || !data?.data) {
            this.gridTarget.innerHTML = `<p class="text-red-700 text-sm">Kalender konnte nicht geladen werden.</p>`;
            return;
        }
        this.data_ = data;
        this.renderGrid();
        if (this.hasIncludeInactiveTarget && this.includeInactiveChecked) {
            this.includeInactiveTarget.checked = this.includeInactiveChecked;
        }
    }

    range() {
        const [y, m] = this.anchorValue.split('-').map(Number);
        if (this.viewValue === 'week') {
            const anchor = new Date(Date.UTC(y, m - 1, Number(this.anchorValue.split('-')[2] || 1)));
            const day = anchor.getUTCDay();
            const monday = new Date(anchor.getTime() - ((day + 6) % 7) * DAY_MS);
            const from = this.fmt(monday);
            const to = this.fmt(new Date(monday.getTime() + 7 * DAY_MS));
            return { from, to };
        }
        const first = new Date(Date.UTC(y, m - 1, 1));
        const nextMonth = new Date(Date.UTC(y, m, 1));
        const to = this.fmt(nextMonth);
        return { from: this.fmt(first), to };
    }

    days() {
        const { from, to } = this.range();
        const days = [];
        let cursor = new Date(`${from}T00:00:00Z`).getTime();
        const end = new Date(`${to}T00:00:00Z`).getTime();
        while (cursor < end) {
            days.push(new Date(cursor));
            cursor += DAY_MS;
        }
        return days;
    }

    renderGrid() {
        const days = this.days();
        const total = days.length;
        const todayStr = this.todayKey();

        const header = `
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-2">
                    <button type="button" data-action="booking-calendar#prev" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">‹ Zurück</button>
                    <button type="button" data-action="booking-calendar#today" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">Heute</button>
                    <button type="button" data-action="booking-calendar#next" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">Vor ›</button>
                    <span class="ml-2 font-serif text-lg text-coastal">${escapeHtml(this.title())}</span>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <label class="inline-flex items-center gap-2 text-coastal-light">
                        <input type="checkbox" data-booking-calendar-target="includeInactive" data-action="booking-calendar#render" class="w-4 h-4 rounded border-sand-warm text-terracotta">
                        Inaktive anzeigen
                    </label>
                    ${this.legend()}
                </div>
            </div>
            <div class="overflow-x-auto">
              <div class="min-w-[720px]">
                <div class="flex mb-1">
                    <div class="w-40 shrink-0 text-xs text-coastal-light px-2 py-1">Wohnung</div>
                    <div class="flex-1 grid" style="grid-template-columns:repeat(${total},minmax(0,1fr))">
                        ${days.map((d) => {
                            const weekend = [0, 6].includes(d.getUTCDay());
                            const isToday = this.fmt(d) === todayStr;
                            return `<div class="text-[10px] leading-tight text-center px-0.5 py-1 rounded ${weekend ? 'text-terracotta font-semibold' : 'text-coastal-light'} ${isToday ? 'bg-terracotta/15 text-terracotta' : ''}">
                                <span class="block">${escapeHtml(['So','Mo','Di','Mi','Do','Fr','Sa'][d.getUTCDay()])}</span>
                                <span class="block">${d.getUTCDate()}</span>
                            </div>`;
                        }).join('')}
                    </div>
                </div>
                ${(this.data_.data || []).map((row) => this.renderRow(row, days, total)).join('')}
              </div>
            </div>
        `;

        this.gridTarget.innerHTML = header;
    }

    renderRow(row, days, total) {
        const from = this.data_.from;
        const todayStr = this.todayKey();
        const dayWidth = 100 / total;
        const bookings = row.bookings || [];
        const startsOn = new Set(bookings.map((b) => b.start_date));
        const endsOn = new Set(bookings.map((b) => b.end_date));
        const bars = bookings.map((b) => {
            // Belegung läuft vom Anreisetag bis einschließlich Abreisetag
            const startOff = this.dayOffset(b.start_date, from);
            const endOff = this.dayOffset(b.end_date, from) + 1;
            let left = Math.max(0, startOff);
            let right = Math.min(total, endOff);
            if (right <= left) return '';

            // Übergabetag: Vorgänger reist ab, Nachfolger reist am selben Tag an
            if (endsOn.has(b.start_date)) left += 0.5;
            if (startsOn.has(b.end_date)) right -= 0.5;
            const span = Math.max(0.5, right - left);

            const color = SOURCE_COLORS[b.source] || 'bg-coastal/60';
            const statusStyle = b.status === 'pending' ? 'border-dashed border-olive' : (b.status === 'blocked' ? 'border-dotted border-coastal' : '');
            return `<div data-action="click->booking-calendar#showDetail" data-booking-calendar-detail-param="${escapeHtml(JSON.stringify({ ...b, room: row.room.name }))}"
                class="absolute top-1 h-7 rounded-full ${color} ${statusStyle} border-2 text-white text-[10px] leading-6 px-2 overflow-hidden whitespace-nowrap cursor-pointer hover:opacity-90"
                style="left:calc(${left * dayWidth}% + 2px); width:calc(${span * dayWidth}% - 4px); min-width:1.5rem;">
                <span class="opacity-90">▸</span> ${escapeHtml(b.guest_name || '')}${b.guest_count ? ` (${b.guest_count}P)` : ''} · ${escapeHtml(SOURCE_LABELS[b.source] || b.source)}
            </div>`;
        }).join('');

        return `
            <div class="flex items-stretch border-t border-sand-warm">
                <div class="w-40 shrink-0 px-2 py-2 text-sm">
                    <span class="font-medium text-coastal ${row.room.isActive ? '' : 'opacity-50'}">${escapeHtml(row.room.name)}</span>
                    <span class="block text-[10px] text-coastal-light">bis ${row.room.capacity} Personen${row.room.isActive ? '' : ' · inaktiv'}</span>
                </div>
                <div class="flex-1 relative h-9" style="background:repeating-linear-gradient(to right, var(--tw-gradient-stops));">
                    ${days.map((d, i) => {
                        const weekend = [0, 6].includes(d.getUTCDay());
                        const isToday = this.fmt(d) === todayStr;
                        return `<div class="absolute top-0 bottom-0 border-l ${weekend ? 'bg-sand/40' : ''} ${isToday ? 'bg-terracotta/10' : ''}" style="left:${i * dayWidth}%; width:${dayWidth}%"></div>`;
                    }).join('')}
                    ${bars}
                </div>
            </div>
        `;
    }

    legend() {
        return `<div class="flex flex-wrap items-center gap-2 text-[10px] text-coastal-light">
            ${Object.entries(SOURCE_LABELS).map(([key, label]) => `<span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full ${SOURCE_COLORS[key]}"></span>${label}</span>`).join('')}
            <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-dashed border-olive"></span>ausstehend</span>
            <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-dotted border-coastal"></span>blockiert</span>
        </div>`;
    }

    showDetail(event) {
        const d = event.params.detail;
        this.detailTarget.innerHTML = `
            <div class="p-4 rounded-xl bg-sand border border-sand-warm text-sm text-coastal">
                <div class="flex justify-between items-start gap-4">
                    <div>
                        <p class="font-serif text-lg">${escapeHtml(d.guest_name || '')} · ${escapeHtml(d.room || '')}</p>
                        <p class="text-coastal-light mt-1">${formatDateDE(d.start_date)} → ${formatDateDE(d.end_date)} · ${escapeHtml(SOURCE_LABELS[d.source] || d.source)} · ${escapeHtml(STATUS_LABELS[d.status] || d.status)}${d.guest_count ? ` · ${d.guest_count} Personen` : ''}</p>
                        ${d.notes ? `<p class="text-coastal-light mt-1">Notiz: ${escapeHtml(d.notes)}</p>` : ''}
                    </div>
                    <button type="button" data-action="booking-calendar#closeDetail" class="text-coastal-light hover:text-coastal">✕</button>
                </div>
            </div>
        `;
        this.detailTarget.classList.remove('hidden');
    }

    closeDetail() {
        this.detailTarget.classList.add('hidden');
    }

    title() {
        const [y, m] = this.anchorValue.split('-').map(Number);
        const monthNames = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        if (this.viewValue === 'week') {
            const { from, to } = this.range();
            const toStr = this.fmt(new Date(new Date(`${to}T00:00:00Z`).getTime() - DAY_MS));
            return `KW: ${formatDateDE(from)} – ${formatDateDE(toStr)}`;
        }
        return `${monthNames[m - 1]} ${y}`;
    }

    prev() {
        this.move(-1);
    }

    next() {
        this.move(1);
    }

    move(direction) {
        let [y, m, d] = this.anchorValue.split('-').map(Number);
        if (this.viewValue === 'week') {
            const anchor = new Date(Date.UTC(y, m - 1, d || 1));
            anchor.setUTCDate(anchor.getUTCDate() + 7 * direction);
            this.anchorValue = this.fmt(anchor);
        } else {
            m += direction;
            y += Math.floor((m - 1) / 12);
            m = ((m - 1) % 12 + 12) % 12 + 1;
            this.anchorValue = `${y}-${String(m).padStart(2, '0')}-01`;
        }
        this.render();
    }

    today() {
        this.anchorValue = this.todayKey();
        this.render();
    }

    changeView(event) {
        this.viewValue = event.target.value;
        this.render();
    }

    fmt(date) {
        return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
    }

    todayKey() {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    }

    dayOffset(dateStr, fromStr) {
        return Math.round((new Date(`${dateStr}T00:00:00Z`) - new Date(`${fromStr}T00:00:00Z`)) / DAY_MS);
    }
}
