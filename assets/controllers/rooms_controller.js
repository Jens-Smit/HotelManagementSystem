import { Controller } from '@hotwired/stimulus';
import { fetchRooms } from '../lib/api.js';
import { escapeHtml, formatPrice } from '../lib/format.js';

/**
 * Lädt die Zimmer aus der API und rendert die Zimmerkarten,
 * Statistiken und den Einleitungstext.
 *
 * Markup:
 *   <section data-controller="rooms" data-rooms-debug-value="false">
 */
export default class extends Controller {
    async connect() {
        this.rooms = [];
        try {
            this.rooms = await fetchRooms();
        } catch {
            this.rooms = [];
        }
        this.render();
        this.dispatch('rooms:loaded', { detail: { rooms: this.rooms }, bubbles: true, prefix: false });
    }

    render() {
        const container = this.element.querySelector('#rooms-container');
        const intro = this.element.querySelector('#rooms-intro');
        if (!container) return;

        if (!this.rooms.length) {
            container.innerHTML = `
                <div class="col-span-full text-center py-12">
                    <p class="text-coastal-light">Die Ferienwohnungen konnten nicht geladen werden. Bitte versuchen Sie es später erneut.</p>
                    <p class="text-xs text-coastal-light mt-2">Stellen Sie sicher, dass die API läuft und die Fixtures geladen sind (<code>php bin/console doctrine:fixtures:load</code>).</p>
                </div>
            `;
            if (intro) intro.textContent = '';
            return;
        }

        const firstRoom = this.rooms[0];
        const price = parseFloat(firstRoom.basePrice || 0);
        const cleaning = parseFloat(firstRoom.cleaningFee || 0);

        if (intro) {
            intro.innerHTML = `Beide Wohnungen bieten identischen Komfort, ${escapeHtml(firstRoom.sizeSqm || 50)} m² Wohnfläche für bis zu ${escapeHtml(firstRoom.capacity || 4)} Personen und denselben fairen Übernachtungspreis von <strong class="text-coastal">${formatPrice(price)} € / Nacht</strong>.`;
        }

        const statRooms = this.element.querySelector('#stat-rooms');
        const statSize = this.element.querySelector('#stat-size');
        if (statRooms) statRooms.textContent = String(this.rooms.length);
        if (statSize) statSize.textContent = `${firstRoom.sizeSqm || 50} m²`;

        container.innerHTML = this.rooms.map((room, idx) => this.renderRoomCard(room, idx)).join('');
    }

    renderRoomCard(room, idx) {
        const roomPrice = parseFloat(room.basePrice || 0);
        const roomCleaning = parseFloat(room.cleaningFee || 0);
        const images = room.images || [];
        const amenities = room.amenities || [];
        const features = room.features || [];

        const slides = images.map((src, i) => ({
            src,
            alt: `${room.name} – Bild ${i + 1}`,
            caption: i === 0 ? room.name : '',
        }));

        return `
            <article class="bg-white rounded-3xl overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 border border-sand-warm flex flex-col">
                <div class="relative aspect-[4/3] overflow-hidden bg-sand-warm group"
                     data-controller="carousel"
                     data-carousel-slides-value="${escapeHtml(JSON.stringify(slides))}">
                </div>
                <div class="p-6 sm:p-8 flex-1 flex flex-col">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                        <div>
                            <span class="text-[11px] uppercase tracking-[0.2em] text-olive font-semibold">${escapeHtml(room.floor || 'Ferienwohnung')}</span>
                            <h3 class="font-serif text-2xl sm:text-3xl text-coastal mt-0.5">${escapeHtml(room.name)}</h3>
                        </div>
                        <div class="text-right">
                            <span class="font-serif text-2xl text-terracotta font-semibold">${formatPrice(roomPrice)} €</span>
                            <span class="block text-xs text-coastal-light">pro Nacht · zzgl. ${formatPrice(roomCleaning)} € Endreinigung</span>
                        </div>
                    </div>
                    <p class="text-sm text-coastal-light leading-relaxed mb-6">${escapeHtml(room.shortDescription || room.description || '')}</p>
                    <div class="flex flex-wrap gap-2 mb-6">
                        ${amenities.map((a) => `<span class="px-3 py-1 rounded-full bg-sand text-coastal text-xs font-medium border border-sand-warm">${escapeHtml(a)}</span>`).join('')}
                    </div>
                    <div class="grid grid-cols-2 gap-y-2.5 gap-x-4 text-xs sm:text-sm text-coastal-light mb-8 pt-5 border-t border-sand-warm">
                        ${features.map((f) => `<div class="flex items-center gap-2"><span class="text-olive">✓</span> ${escapeHtml(f)}</div>`).join('')}
                    </div>
                    <button type="button" data-action="rooms#selectRoom" data-rooms-room-id-param="${escapeHtml(room.id)}" class="mt-auto w-full bg-terracotta hover:bg-terracotta-dark text-white font-medium text-sm py-3.5 px-6 rounded-full shadow-sm hover:shadow-md transition-all duration-300 flex items-center justify-center gap-2">
                        Verfügbarkeit prüfen &amp; buchen
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </button>
                </div>
            </article>
        `;
    }

    /**
     * Wählt eine Wohnung aus und scrollt zum Buchungsformular.
     * Das Buchungsformular (booking_controller) lauscht auf das Event.
     */
    selectRoom(event) {
        const roomId = event.params.roomId;
        this.dispatch('room:selected', { detail: { roomId }, bubbles: true, prefix: false });
        document.getElementById('buchen')?.scrollIntoView({ behavior: 'smooth' });
    }
}
