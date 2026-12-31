import { Controller } from '@hotwired/stimulus';
import { apiGet, apiPatch, apiPost, apiDelete } from '../lib/api.js';
import { escapeHtml, formatPrice } from '../lib/format.js';

const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

function toKey(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function fromKey(key) {
    return new Date(`${key}T12:00:00`);
}

function addDays(date, days) {
    const d = new Date(date);
    d.setDate(d.getDate() + days);
    return d;
}

function diffDays(a, b) {
    return Math.round((fromKey(b) - fromKey(a)) / 86400000);
}

/**
 * Grafischer Saisonkalender im Admin-Bereich:
 * - Drag über Tage legt den Zeitraum einer neuen Saison fest
 * - Saisonbalken per Drag & Drop verschieben, an den Kanten ziehen zum Verlängern/Verkürzen
 * - Preis, Reinigungsgebühr und Mindestaufenthalt pro Saison; allgemeiner Mindestaufenthalt pro Wohnung
 */
export default class extends Controller {
    static targets = [
        'title', 'legend', 'grid', 'monthLabel', 'defaultMinStay',
        'formPanel', 'formTitle', 'seasonId', 'fieldName', 'fieldStart', 'fieldEnd',
        'fieldPrice', 'fieldCleaning', 'fieldExtraBed', 'fieldMinStay', 'formError', 'deleteButton',
    ];

    connect() {
        this.roomId = null;
        this.room = null;
        this.seasons = [];
        this.editingId = null;
        this.view = null;
        this.drag = null;
        this.selection = null;
        this._onDocMouseUp = (e) => this.finishDrag(e);
    }

    disconnect() {
        document.removeEventListener('mouseup', this._onDocMouseUp);
    }

    async open(roomId, roomName) {
        this.roomId = roomId;
        this.view = new Date();
        this.editingId = null;
        this.selection = null;
        this.hideForm();
        await Promise.all([this.loadRoom(), this.loadSeasons()]);
        this.titleTarget.textContent = `Saisonzeiten · ${roomName}`;
        this.defaultMinStayTarget.value = this.room?.default_min_stay_nights ?? '';
        this.render();
    }

    async loadRoom() {
        const { ok, data } = await apiGet('/api/admin/rooms');
        if (ok && Array.isArray(data?.data)) {
            this.room = data.data.find((r) => r.id === this.roomId) || null;
        }
    }

    async loadSeasons() {
        const { ok, data } = await apiGet(`/api/admin/rooms/${this.roomId}/seasons`);
        if (ok && data?.data) {
            this.seasons = data.data;
        }
    }

    // ---------------- Darstellung ----------------

    prevMonth() {
        this.view.setMonth(this.view.getMonth() - 1);
        this.render();
    }

    nextMonth() {
        this.view.setMonth(this.view.getMonth() + 1);
        this.render();
    }

    render() {
        const year = this.view.getFullYear();
        const month = this.view.getMonth();
        this.monthLabelTarget.textContent = `${MONTHS[month]} ${year}`;

        const first = new Date(year, month, 1);
        const gridStart = addDays(first, -(first.getDay() + 6) % 7);
        const weeks = [];
        for (let w = 0; w < 6; w++) {
            weeks.push(Array.from({ length: 7 }, (_, i) => {
                const date = addDays(gridStart, w * 7 + i);
                return { key: toKey(date), inMonth: date.getMonth() === month, weekend: [5, 6].includes(date.getDay()) };
            }));
        }

        const seasons = this.previewSeasons();
        const today = toKey(new Date());
        const html = `
            <div class="grid grid-cols-7 mb-1">
                ${WEEKDAYS.map((d) => `<div class="text-center text-[10px] uppercase tracking-wide text-coastal-light py-1">${d}</div>`).join('')}
            </div>
            <div class="space-y-1">
                ${weeks.map((week) => this.renderWeek(week, seasons, today)).join('')}
            </div>`;
        this.gridTarget.innerHTML = html;
        this.renderLegend(seasons);
    }

    renderWeek(week, seasons, today) {
        const w0 = week[0].key;
        const w6 = week[6].key;
        const cells = week.map((day) => {
            const season = seasons.find((s) => s.start_date <= day.key && s.end_date >= day.key);
            const inSelection = this.selection && day.key >= this.selection.from && day.key <= this.selection.to;
            const base = ['h-16', 'border', 'border-sand-warm/60', 'text-xs', 'select-none'];
            const color = inSelection
                ? 'bg-olive/20 text-coastal'
                : season
                    ? 'bg-terracotta/10 text-coastal'
                    : day.inMonth
                        ? (day.weekend ? 'bg-sand text-coastal' : 'bg-white text-coastal')
                        : 'bg-sand/50 text-coastal-light/40';
            const price = season ? season.price_per_night : (this.room?.basePrice ?? '');
            return `
                <div data-seasons-calendar-day-param="${day.key}"
                     data-action="mousedown->seasons-calendar#dayDown mouseenter->seasons-calendar#dayHover"
                     class="${base.concat(color).join(' ')} ${day.key === today ? 'ring-1 ring-olive' : ''}">
                    <span class="block px-1.5 pt-1 font-semibold">${day.inMonth ? Number(day.key.slice(-2)) : ''}</span>
                    <span class="block px-1.5 text-[9px] text-coastal-light">${escapeHtml(String(price))} €</span>
                </div>`;
        }).join('');

        const bars = seasons
            .filter((s) => s.start_date <= w6 && s.end_date >= w0)
            .map((s) => this.renderBar(s, w0))
            .join('');

        return `
            <div class="relative">
                <div class="grid grid-cols-7 gap-px">${cells}</div>
                <div class="relative h-7 mt-px">
                    ${bars}
                </div>
            </div>`;
    }

    renderBar(season, w0) {
        const colStart = Math.max(0, diffDays(w0, season.start_date));
        const colEnd = Math.min(6, diffDays(w0, season.end_date));
        const width = colEnd - colStart + 1;
        if (width <= 0) return '';
        const label = `${escapeHtml(season.name)} · ${formatPrice(season.price_per_night)} €${season.min_stay_nights ? ` · mind. ${season.min_stay_nights} N.` : ''}`;
        return `
            <div data-seasons-calendar-season-param="${escapeHtml(season.id)}"
                 data-action="mousedown->seasons-calendar#barDown"
                 class="absolute top-0 h-7 rounded-md bg-terracotta text-white text-[10px] font-medium flex items-center overflow-hidden cursor-grab select-none shadow"
                 style="left: calc(${colStart} / 7 * 100% + 2px); width: calc(${width} / 7 * 100% - 4px);">
                <span data-mode="start" class="shrink-0 w-1.5 h-full bg-terracotta-dark cursor-ew-resize"></span>
                <span class="truncate px-1.5">${label}</span>
                <span data-mode="end" class="shrink-0 w-1.5 h-full bg-terracotta-dark cursor-ew-resize ml-auto"></span>
            </div>`;
    }

    renderLegend(seasons) {
        this.legendTarget.innerHTML = seasons.length === 0
            ? '<span class="text-[10px] text-coastal-light">Noch keine Saisonzeiten – es gilt der Basispreis.</span>'
            : '<span class="text-[10px] text-coastal-light">Balken verschieben · an den Kanten ziehen zum Anpassen · klicken zum Bearbeiten · über Tage ziehen für neue Saison</span>';
    }

    previewSeasons() {
        if (!this.drag?.seasonId) return this.seasons;
        return this.seasons.map((s) => (s.id === this.drag.seasonId ? this.applyDrag(s) : s));
    }

    // ---------------- Drag & Drop ----------------

    barDown(event) {
        event.preventDefault();
        event.stopPropagation();
        const mode = event.target.dataset.mode === 'start' ? 'start'
            : event.target.dataset.mode === 'end' ? 'end' : 'move';
        this.drag = {
            mode,
            seasonId: event.params.season,
            moved: false,
            offset: 0,
            lastDate: null,
        };
        document.addEventListener('mouseup', this._onDocMouseUp);
    }

    dayDown(event) {
        if (event.button !== 0) return;
        this.selection = { from: event.params.day, to: event.params.day };
        this.drag = { mode: 'selection', moved: false };
        document.addEventListener('mouseup', this._onDocMouseUp);
        this.render();
    }

    dayHover(event) {
        this.dragDate = event.params.day;
        if (!this.drag || this.drag.mode === 'selection') {
            if (this.drag?.mode === 'selection') {
                this.selection.to = event.params.day;
                if (this.selection.to < this.selection.from) {
                    const t = this.selection.from;
                    this.selection.from = this.selection.to;
                    this.selection.to = t;
                }
                this.render();
            }
            return;
        }
        if (!this.drag.lastDate) {
            this.drag.lastDate = event.params.day;
            return;
        }
        if (this.drag.lastDate !== event.params.day) {
            this.drag.moved = true;
            if (this.drag.mode === 'move') {
                this.drag.offset += diffDays(this.drag.lastDate, event.params.day);
            }
            this.drag.lastDate = event.params.day;
            this.render();
        }
    }

    applyDrag(season) {
        const drag = this.drag;
        if (!drag || !drag.lastDate) return season;
        if (drag.mode === 'move') {
            if (!drag.offset) return season;
            return {
                ...season,
                start_date: toKey(addDays(fromKey(season.start_date), drag.offset)),
                end_date: toKey(addDays(fromKey(season.end_date), drag.offset)),
            };
        }
        if (drag.mode === 'start') {
            const startDate = toKey(minDate(fromKey(drag.lastDate), fromKey(season.end_date)));
            return startDate === season.start_date ? season : { ...season, start_date: startDate };
        }
        const endDate = toKey(maxDate(fromKey(drag.lastDate), fromKey(season.start_date)));
        return endDate === season.end_date ? season : { ...season, end_date: endDate };
    }

    async finishDrag() {
        document.removeEventListener('mouseup', this._onDocMouseUp);
        const drag = this.drag;
        this.drag = null;

        if (!drag) return;
        if (drag.mode === 'selection') {
            const { from, to } = this.selection;
            this.selection = null;
            if (from && to && from !== to) {
                this.openCreateForm(from, to);
            } else {
                this.render();
            }
            return;
        }

        const season = this.seasons.find((s) => s.id === drag.seasonId);
        if (!season) return;
        if (!drag.moved) {
            this.openEditForm(season);
            return;
        }
        const payload = this.datesFromDrag(season, drag);
        if (!payload) {
            this.render();
            return;
        }
        const { ok, data } = await apiPatch(`/api/admin/seasons/${season.id}`, payload);
        if (!ok) {
            window.alert(data?.message || 'Saisonzeit konnte nicht aktualisiert werden.');
        }
        await this.loadSeasons();
        this.render();
    }

    datesFromDrag(season, drag) {
        if (!drag.lastDate) return null;
        if (drag.mode === 'move') {
            if (!drag.offset) return null;
            return {
                startDate: toKey(addDays(fromKey(season.start_date), drag.offset)),
                endDate: toKey(addDays(fromKey(season.end_date), drag.offset)),
            };
        }
        if (drag.mode === 'start') {
            const startDate = toKey(minDate(fromKey(drag.lastDate), fromKey(season.end_date)));
            return startDate === season.start_date ? null : { startDate };
        }
        const endDate = toKey(maxDate(fromKey(drag.lastDate), fromKey(season.start_date)));
        return endDate === season.end_date ? null : { endDate };
    }

    // ---------------- Formular ----------------

    openCreateForm(startDate, endDate) {
        this.editingId = null;
        this.formTitleTarget.textContent = `Neue Saisonzeit: ${startDate} bis ${endDate}`;
        this.seasonIdTarget.value = '';
        this.fieldNameTarget.value = '';
        this.fieldStartTarget.value = startDate;
        this.fieldEndTarget.value = endDate;
        this.fieldPriceTarget.value = '';
        this.fieldCleaningTarget.value = '';
        this.fieldExtraBedTarget.value = '';
        this.fieldMinStayTarget.value = '';
        this.deleteButtonTarget.classList.add('hidden');
        this.formErrorTarget.classList.add('hidden');
        this.formPanelTarget.classList.remove('hidden');
        this.render();
    }

    openEditForm(season) {
        this.editingId = season.id;
        this.formTitleTarget.textContent = `Saisonzeit bearbeiten: ${season.name}`;
        this.seasonIdTarget.value = season.id;
        this.fieldNameTarget.value = season.name;
        this.fieldStartTarget.value = season.start_date;
        this.fieldEndTarget.value = season.end_date;
        this.fieldPriceTarget.value = season.price_per_night;
        this.fieldCleaningTarget.value = season.cleaning_fee ?? '';
        this.fieldExtraBedTarget.value = season.extra_bed_price ?? '';
        this.fieldMinStayTarget.value = season.min_stay_nights ?? '';
        this.deleteButtonTarget.classList.remove('hidden');
        this.formErrorTarget.classList.add('hidden');
        this.formPanelTarget.classList.remove('hidden');
        this.render();
    }

    hideForm() {
        this.formPanelTarget.classList.add('hidden');
    }

    async saveSeason(event) {
        event.preventDefault();
        const payload = {
            name: this.fieldNameTarget.value.trim(),
            startDate: this.fieldStartTarget.value,
            endDate: this.fieldEndTarget.value,
            pricePerNight: this.fieldPriceTarget.value.trim(),
        };
        const cleaning = this.fieldCleaningTarget.value.trim();
        if (cleaning) payload.cleaningFee = cleaning;
        const extraBed = this.fieldExtraBedTarget.value.trim();
        payload.extraBedPrice = extraBed ? extraBed : null;
        const minStay = this.fieldMinStayTarget.value.trim();
        payload.minStayNights = minStay ? Number(minStay) : null;

        const result = this.editingId
            ? await apiPatch(`/api/admin/seasons/${this.editingId}`, payload)
            : await apiPost(`/api/admin/rooms/${this.roomId}/seasons`, payload);

        if (!result.ok) {
            this.formErrorTarget.textContent = result.data?.message || 'Saisonzeit konnte nicht gespeichert werden.';
            this.formErrorTarget.classList.remove('hidden');
            return;
        }
        this.hideForm();
        await this.loadSeasons();
        this.render();
    }

    async deleteSeason() {
        if (!this.editingId) return;
        if (!window.confirm('Diese Saisonzeit löschen?')) return;
        const { ok } = await apiDelete(`/api/admin/seasons/${this.editingId}`);
        if (ok) {
            this.hideForm();
            await this.loadSeasons();
            this.render();
        }
    }

    async saveDefaultMinStay(event) {
        const value = event.target.value.trim();
        const { ok, data } = await apiPatch(`/api/admin/rooms/${this.roomId}`, {
            defaultMinStayNights: value ? Number(value) : null,
        });
        if (!ok) {
            window.alert(data?.message || 'Mindestaufenthalt konnte nicht gespeichert werden.');
            return;
        }
        this.room = data?.data || this.room;
    }
}

function minDate(a, b) {
    return a < b ? new Date(a) : new Date(b);
}

function maxDate(a, b) {
    return a > b ? new Date(a) : new Date(b);
}
