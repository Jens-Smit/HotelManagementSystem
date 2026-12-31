import { Controller } from '@hotwired/stimulus';

/**
 * Blendet Navigations-/Header-Elemente abhängig vom
 * Anmeldestatus um (prüft /api/me).
 *
 * Markup:
 *   <div data-controller="session-nav">
 *     <a data-session-nav-target="anon" href="/login">Login</a>
 *     <a data-session-nav-target="user" href="/admin" class="hidden">Admin</a>
 *     <button data-session-nav-target="user" class="hidden" data-action="...">Logout</button>
 *   </div>
 */
export default class extends Controller {
    static targets = ['anon', 'user', 'admin'];
    static values = { loginUrl: { type: String, default: '/login' } };

    async connect() {
        const { ok, data } = await fetch('/api/me', { credentials: 'same-origin' });
        if (ok && data?.user) {
            this.anonTargets.forEach((el) => el.classList.add('hidden'));
            this.userTargets.forEach((el) => el.classList.remove('hidden'));
            const isAdmin = (data.user.roles || []).includes('ROLE_ADMIN');
            this.adminTargets.forEach((el) => el.classList.toggle('hidden', !isAdmin));
        }
    }
}
