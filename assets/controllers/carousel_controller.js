import { Controller } from '@hotwired/stimulus';
import { escapeHtml } from '../lib/format.js';

/**
 * Bild-Karussell mit Buttons, Dots, Zähler und Touch-Support.
 *
 * Markup:
 *   <div data-controller="carousel"
 *        data-carousel-slides-value='[{"src":"...","alt":"...","caption":"..."}]'>
 */
export default class extends Controller {
    static values = {
        slides: { type: Array, default: [] },
    };

    static classes = [];

    connect() {
        this.currentIndex = 0;
        this.touchStartX = 0;
        if (!this.slidesValue.length) {
            return;
        }
        this.render();
        this.goToSlide(0);

        this.onTouchStart = (e) => { this.touchStartX = e.changedTouches[0].screenX; };
        this.onTouchEnd = (e) => {
            const diff = this.touchStartX - e.changedTouches[0].screenX;
            if (Math.abs(diff) > 40) {
                this.goToSlide(this.currentIndex + (diff > 0 ? 1 : -1));
            }
        };
        this.element.addEventListener('touchstart', this.onTouchStart, { passive: true });
        this.element.addEventListener('touchend', this.onTouchEnd, { passive: true });
    }

    disconnect() {
        this.element.removeEventListener('touchstart', this.onTouchStart);
        this.element.removeEventListener('touchend', this.onTouchEnd);
    }

    render() {
        const slides = this.slidesValue;
        this.element.innerHTML = `
            <div class="carousel-track h-full w-full">
                ${slides.map((slide) => `
                    <div class="w-full h-full shrink-0 relative">
                        <img
                            src="${escapeHtml(slide.src)}"
                            alt="${escapeHtml(slide.alt)}"
                            loading="lazy"
                            onerror="this.src='https://placehold.co/1200x900/F3EDE2/1F2A30?text=${encodeURIComponent(slide.caption || 'Ferienwohnung')}'"
                            class="w-full h-full object-cover"
                        >
                        <div class="absolute inset-x-0 bottom-0 h-28 bg-gradient-to-t from-coastal/75 via-coastal/25 to-transparent"></div>
                        <span class="absolute bottom-10 left-5 right-5 text-white text-xs sm:text-sm font-medium drop-shadow-sm">${escapeHtml(slide.caption || '')}</span>
                    </div>
                `).join('')}
            </div>
            <div class="carousel-counter absolute top-4 right-4 bg-coastal/70 backdrop-blur-md text-white text-xs font-medium px-3 py-1 rounded-full">1 / ${slides.length}</div>
            <button type="button" aria-label="Vorheriges Bild" data-action="carousel#prev" class="carousel-prev absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white/85 hover:bg-terracotta text-coastal hover:text-white shadow-md flex items-center justify-center transition-all duration-200 opacity-90 sm:opacity-0 sm:group-hover:opacity-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <button type="button" aria-label="Nächstes Bild" data-action="carousel#next" class="carousel-next absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white/85 hover:bg-terracotta text-coastal hover:text-white shadow-md flex items-center justify-center transition-all duration-200 opacity-90 sm:opacity-0 sm:group-hover:opacity-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <div class="carousel-dots absolute bottom-3.5 left-1/2 -translate-x-1/2 flex items-center gap-1.5">
                ${slides.map((_, i) => `
                    <button type="button" aria-label="Bild ${i + 1}" data-action="carousel#goTo" data-carousel-index-param="${i}" class="h-2 rounded-full transition-all duration-300 ${i === 0 ? 'w-6 bg-white' : 'w-2 bg-white/50 hover:bg-white/80'}"></button>
                `).join('')}
            </div>
        `;

        this.track = this.element.querySelector('.carousel-track');
        this.counter = this.element.querySelector('.carousel-counter');
        this.dots = Array.from(this.element.querySelectorAll('.carousel-dots button'));
    }

    prev() {
        this.goToSlide(this.currentIndex - 1);
    }

    next() {
        this.goToSlide(this.currentIndex + 1);
    }

    goTo(event) {
        this.goToSlide(Number(event.params.index));
    }

    goToSlide(index) {
        if (!this.slidesValue.length) return;
        this.currentIndex = (index + this.slidesValue.length) % this.slidesValue.length;
        if (this.track) {
            this.track.style.transform = `translateX(-${this.currentIndex * 100}%)`;
        }
        if (this.counter) {
            this.counter.textContent = `${this.currentIndex + 1} / ${this.slidesValue.length}`;
        }
        this.dots?.forEach((dot, i) => {
            dot.className = i === this.currentIndex
                ? 'h-2 w-6 rounded-full bg-white transition-all duration-300'
                : 'h-2 w-2 rounded-full bg-white/50 hover:bg-white/80 transition-all duration-300';
        });
    }
}
