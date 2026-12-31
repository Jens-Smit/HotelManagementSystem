import { Controller } from '@hotwired/stimulus';

/**
 * Sticky-Navigation: Wechsel des Stils beim Scrollen und
 * Ein-/Ausblenden des mobilen Menüs.
 *
 * Markup:
 *   <header data-controller="nav">
 *     <span data-nav-target="brandTitle" ...>
 *     <nav data-nav-target="links" ...>
 *     <button data-action="nav#toggleMobileMenu" ...>
 *     <div data-nav-target="mobileMenu" ...>
 */
export default class extends Controller {
    static targets = ['brandTitle', 'brandSub', 'links', 'mobileMenu'];

    connect() {
        this.onScroll = this.onScroll.bind(this);
        window.addEventListener('scroll', this.onScroll, { passive: true });
        this.onScroll();
    }

    disconnect() {
        window.removeEventListener('scroll', this.onScroll);
    }

    onScroll() {
        const scrolled = window.scrollY > 50;

        this.element.classList.toggle('nav-scrolled', scrolled);

        if (this.hasBrandTitleTarget) {
            this.brandTitleTarget.classList.toggle('text-white', !scrolled);
            this.brandTitleTarget.classList.toggle('text-coastal', scrolled);
        }
        if (this.hasBrandSubTarget) {
            this.brandSubTarget.classList.toggle('text-white/80', !scrolled);
            this.brandSubTarget.classList.toggle('text-olive', scrolled);
        }
        if (this.hasLinksTarget) {
            this.linksTarget.classList.toggle('text-white/95', !scrolled);
            this.linksTarget.classList.toggle('text-coastal', scrolled);
        }
    }

    toggleMobileMenu() {
        if (this.hasMobileMenuTarget) {
            this.mobileMenuTarget.classList.toggle('hidden');
        }
    }

    hideMobileMenu() {
        if (this.hasMobileMenuTarget) {
            this.mobileMenuTarget.classList.add('hidden');
        }
    }
}
