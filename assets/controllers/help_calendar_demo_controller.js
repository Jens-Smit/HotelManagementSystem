import { Controller } from '@hotwired/stimulus';

const DAY_MS = 86400000;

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

const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/**
 * Statische Demo des echten Buchungskalenders für die Hilfe-Seite.
 * Zeigt Wohnungzeilen mit farbigen Buchungsbalken wie im Admin-Bereich,
 * unterstützt Monats-/Wochenansicht und eine Detailkarte je Balken.
 *
 * Die Hilfe-Tour steuert die Demo über data-help-tour-demo-Attribute;
 * der help_tour_controller sendet dafür help-tour:demo-Ereignisse
 * (Aktionen: calendar-view-week, calendar-view-month, calendar-open-detail, reset).
 *
 * Markup:
 *   <div data-controller="help-calendar-demo">
 *     <select data-help-calendar-demo-target="viewSelect" data-action="help-calendar-demo#changeView">…</select>
 *     <div data-help-calendar-demo-target="grid"></div>
 *     <div data-help-calendar-demo-target="detail" class="hidden"></div>
 *   </div>
 */
export default class extends Controller {
    static targets = ['grid', 'detail', 'viewSelect'];

    static values = { view: { type: String, default: 'month' } };

    connect() {
        const now = new Date();
        this.anchor = new Date(Date.UTC(now.getFullYear(), now.getMonth(), 12));
        this.rooms = [
            {
                name: 'Seeblick', capacity: 4, bookings: [
                    { guest: 'Familie Müller', source: 'website', status: 'confirmed', count: 3, start: 3, end: 7 },
                    { guest: 'J. Baxter', source: 'booking_com', status: 'pending', count: 2, start: 10, end: 14 },
                    { guest: 'A. Klein', source: 'google', status: 'confirmed', count: 2, start: 19, end: 22 },
                    { guest: 'Wartung', source: 'manual', status: 'blocked', count: 0, start: 26, end: 28 },
                ],
            },
            {
                name: 'Hafenblick', capacity: 2, bookings: [
                    { guest: 'A. Weber', source: 'website', status: 'confirmed', count: 2, start: 5, end: 9 },
                    { guest: 'P. Turner', source: 'homeaway', status: 'pending', count: 2, start: 12, end: 16 },
                    { guest: 'Eigennutzung', source: 'manual', status: 'blocked', count: 0, start: 24, end: 25 },
                ],
            },
        ];

        this.onDemo = (event) => this.applyDemo(event.detail ? event.detail.action : null);
        document.addEventListener('help-tour:demo', this.onDemo);
        this.render();
    }

    disconnect() {
        document.removeEventListener('help-tour:demo', this.onDemo);
    }

    applyDemo(action) {
        switch (action) {
            case 'calendar-view-week':
                this.setView('week');
                break;
            case 'calendar-view-month':
                this.setView('month');
                break;
            case 'calendar-open-detail':
                this.openFirstDetail();
                break;
            case 'reset':
                this.hideDetail();
                this.setView('month');
                break;
            default:
                break;
        }
    }

    changeView(event) {
        this.setView(event.target.value);
    }

    setView(view) {
        this.viewValue = view;
        if (this.hasViewSelectTarget) {
            this.viewSelectTarget.value = view;
        }
        this.render();
    }

    prev() {
        this.move(-1);
    }

    today() {
        const now = new Date();
        this.anchor = new Date(Date.UTC(now.getFullYear(), now.getMonth(), 12));
        this.render();
    }

    next() {
        this.move(1);
    }

    move(direction) {
        if (this.viewValue === 'week') {
            this.anchor = new Date(this.anchor.getTime() + 7 * direction * DAY_MS);
        } else {
            const y = this.anchor.getUTCFullYear();
            const m = this.anchor.getUTCMonth() + direction;
            this.anchor = new Date(Date.UTC(y, m, 12));
        }
        this.render();
    }

    days() {
        if (this.viewValue === 'week') {
            const day = this.anchor.getUTCDay();
            const monday = new Date(this.anchor.getTime() - ((day + 6) % 7) * DAY_MS);
            return Array.from({ length: 7 }, (_, i) => new Date(monday.getTime() + i * DAY_MS));
        }
        const y = this.anchor.getUTCFullYear();
        const m = this.anchor.getUTCMonth();
        const total = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
        return Array.from({ length: total }, (_, i) => new Date(Date.UTC(y, m, i + 1)));
    }

    fmt(date) {
        return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
    }

    fmtDE(date) {
        return `${String(date.getUTCDate()).padStart(2, '0')}.${String(date.getUTCMonth() + 1).padStart(2, '0')}.${date.getUTCFullYear()}`;
    }

    bookingDates(booking) {
        const y = this.anchor.getUTCFullYear();
        const m = this.anchor.getUTCMonth();
        return {
            start: this.fmt(new Date(Date.UTC(y, m, booking.start))),
            end: this.fmt(new Date(Date.UTC(y, m, booking.end))),
        };
    }

    title() {
        const y = this.anchor.getUTCFullYear();
        if (this.viewValue === 'week') {
            const day = this.anchor.getUTCDay();
            const monday = new Date(this.anchor.getTime() - ((day + 6) % 7) * DAY_MS);
            const sunday = new Date(monday.getTime() + 6 * DAY_MS);
            return `KW: ${this.fmtDE(monday)} – ${this.fmtDE(sunday)}`;
        }
        return `${MONTHS[this.anchor.getUTCMonth()]} ${y}`;
    }

    render() {
        const days = this.days();
        const total = days.length;
        const dayWidth = 100 / total;

        const header = `
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-2">
                    <button type="button" data-action="help-calendar-demo#prev" tabindex="-1" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">‹ Zurück</button>
                    <button type="button" data-action="help-calendar-demo#today" tabindex="-1" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">Heute</button>
                    <button type="button" data-action="help-calendar-demo#next" tabindex="-1" class="px-3 py-1.5 rounded-full border border-sand-warm text-coastal text-sm hover:bg-sand">Vor ›</button>
                    <span class="ml-2 font-serif text-lg text-coastal">${this.title()}</span>
                </div>
                <div class="flex items-center gap-3 text-sm">${this.legend()}</div>
            </div>
            <div class="overflow-x-auto">
              <div class="min-w-[720px]">
                <div class="flex mb-1">
                    <div class="w-40 shrink-0 text-xs text-coastal-light px-2 py-1">Wohnung</div>
                    <div class="flex-1 grid" style="grid-template-columns:repeat(${total},minmax(0,1fr))">
                        ${days.map((d) => `
                            <div class="text-[10px] leading-tight text-center px-0.5 py-1 rounded ${[0, 6].includes(d.getUTCDay()) ? 'text-terracotta font-semibold' : 'text-coastal-light'}">
                                <span class="block">${WEEKDAYS[d.getUTCDay()]}</span>
                                <span class="block">${d.getUTCDate()}</span>
                            </div>`).join('')}
                    </div>
                </div>
                ${this.rooms.map((room) => this.renderRow(room, days, total, dayWidth)).join('')}
              </div>
            </div>
        `;

        this.gridTarget.innerHTML = header;
    }

    renderRow(room, days, total, dayWidth) {
        const first = days[0].getTime();
        const bars = room.bookings.map((b) => {
            const { start, end } = this.bookingDates(b);
            const startOff = Math.round((new Date(`${start}T00:00:00Z`) - first) / DAY_MS);
            const endOff = Math.round((new Date(`${end}T00:00:00Z`) - first) / DAY_MS) + 1;
            const left = Math.max(0, startOff);
            const right = Math.min(total, endOff);
            if (right <= left) return '';

            const color = SOURCE_COLORS[b.source] || 'bg-coastal/60';
            const statusStyle = b.status === 'pending' ? 'border-dashed border-olive' : (b.status === 'blocked' ? 'border-dotted border-coastal' : '');
            return `<button type="button" tabindex="-1" data-action="help-calendar-demo#showDetail" data-help-calendar-demo-room-param="${room.name}" data-help-calendar-demo-guest-param="${b.guest}" data-help-calendar-demo-source-param="${b.source}" data-help-calendar-demo-status-param="${b.status}" data-help-calendar-demo-count-param="${b.count}" data-help-calendar-demo-start-param="${start}" data-help-calendar-demo-end-param="${end}"
                class="absolute top-1 h-7 rounded-full ${color} ${statusStyle} border-2 text-white text-[10px] leading-6 px-2 overflow-hidden whitespace-nowrap cursor-pointer hover:opacity-90"
                style="left:calc(${left * dayWidth}% + 2px); width:calc(${(right - left) * dayWidth}% - 4px); min-width:1.5rem;">
                <span class="opacity-90">▸</span> ${b.guest}${b.count ? ` (${b.count}P)` : ''} · ${SOURCE_LABELS[b.source] || b.source}
            </button>`;
        }).join('');

        return `
            <div class="flex items-stretch border-t border-sand-warm">
                <div class="w-40 shrink-0 px-2 py-2 text-sm">
                    <span class="font-medium text-coastal">${room.name}</span>
                    <span class="block text-[10px] text-coastal-light">bis ${room.capacity} Personen</span>
                </div>
                <div class="flex-1 relative h-9">
                    ${days.map((d, i) => `
                        <div class="absolute top-0 bottom-0 border-l ${[0, 6].includes(d.getUTCDay()) ? 'bg-sand/40' : ''}" style="left:${i * dayWidth}%; width:${dayWidth}%"></div>`).join('')}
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

    openFirstDetail() {
        const room = this.rooms[0];
        const booking = room.bookings[0];
        const { start, end } = this.bookingDates(booking);
        this.showDetailCard(room.name, {
            guest: booking.guest,
            source: booking.source,
            status: booking.status,
            count: booking.count,
            start,
            end,
        });
    }

    showDetail(event) {
        const p = event.params;
        this.showDetailCard(p.room, {
            guest: p.guest,
            source: p.source,
            status: p.status,
            count: p.count,
            start: p.start,
            end: p.end,
        });
    }

    showDetailCard(roomName, booking) {
        const from = this.fmtDE(new Date(`${booking.start}T00:00:00Z`));
        const to = this.fmtDE(new Date(`${booking.end}T00:00:00Z`));
        this.detailTarget.innerHTML = `
            <div class="p-4 rounded-xl bg-sand border border-sand-warm text-sm text-coastal">
                <div class="flex justify-between items-start gap-4">
                    <div>
                        <p class="font-serif text-lg">${booking.guest} · ${roomName}</p>
                        <p class="text-coastal-light mt-1">${from} → ${to} · ${SOURCE_LABELS[booking.source] || booking.source} · ${STATUS_LABELS[booking.status] || booking.status}${booking.count ? ` · ${booking.count} Personen` : ''}</p>
                        <p class="text-coastal-light mt-1">Demo-Daten: hier steht im Admin-Bereich die echte Buchung mit Preis und Aktionen.</p>
                    </div>
                    <button type="button" tabindex="-1" data-action="help-calendar-demo#closeDetail" class="text-coastal-light hover:text-coastal">✕</button>
                </div>
            </div>
        `;
        this.detailTarget.classList.remove('hidden');
    }

    closeDetail() {
        this.hideDetail();
    }

    hideDetail() {
        this.detailTarget.classList.add('hidden');
    }
}
