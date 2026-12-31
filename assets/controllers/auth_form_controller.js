import { Controller } from '@hotwired/stimulus';
import { apiGet, apiPost } from '../lib/api.js';

/**
 * Login- und Registrierungsformular.
 *
 * Markup:
 *   <form data-controller="auth-form"
 *         data-auth-form-mode-value="login"
 *         data-auth-form-redirect-value="/admin">
 *
 * Login (zweistufig):
 *   1. E-Mail eingeben → Prüfung via /api/login/check-email.
 *      Administratoren: Passwortfeld erscheint.
 *      Gäste: Magic-Link wird angefordert (sofern eine Reise vorliegt).
 *   2. Passwort eingeben → Admin-Login via /api/login.
 *
 * Registrierung: E-Mail + Passwort (+ optionaler Einladungs-Token).
 */
export default class extends Controller {
    static values = {
        mode: { type: String, default: 'login' }, // 'login' | 'register'
        redirect: { type: String, default: '/' },
    };

    static targets = ['error', 'submit', 'info', 'email', 'passwordGroup'];

    passwordRequired = false;

    async submit(event) {
        event.preventDefault();
        this.errorTarget.classList.add('hidden');
        if (this.hasInfoTarget) {
            this.infoTarget.classList.add('hidden');
        }

        const formData = new FormData(this.element);
        const email = String(formData.get('email') || '').trim();
        const password = String(formData.get('password') || '');
        const inviteToken = String(formData.get('inviteToken') || '').trim();

        if (!email) {
            this.showError('Bitte geben Sie Ihre E-Mail-Adresse ein.');
            return;
        }

        if (this.modeValue === 'login' && !this.passwordRequired) {
            await this.checkEmail(email);
            return;
        }

        if (this.modeValue === 'login' && !password) {
            this.showError('Bitte geben Sie Ihr Passwort ein.');
            return;
        }

        if (this.modeValue === 'register' && password.length < 8) {
            this.showError('Das Passwort muss mindestens 8 Zeichen lang sein.');
            return;
        }

        const originalHtml = this.submitTarget.innerHTML;
        this.submitTarget.disabled = true;
        this.submitTarget.innerHTML = '<span class="loading-spinner !border-coastal/30 !border-t-coastal"></span>';

        try {
            const payload = this.modeValue === 'register'
                ? { email, password, inviteToken }
                : { email, password };
            const endpoint = this.modeValue === 'register' ? '/api/register' : '/api/login';
            const { ok, status, data } = await apiPost(endpoint, payload);

            if (ok && (status === 200 || status === 201)) {
                if (this.modeValue === 'register') {
                    window.location.href = '/login?registered=1';
                } else {
                    const me = await apiGet('/api/me');
                    const isAdmin = (me.data?.user?.roles || []).includes('ROLE_ADMIN');
                    window.location.href = isAdmin ? '/admin' : this.redirectValue;
                }
                return;
            }

            this.showError(data?.error || data?.message || 'Anmeldung fehlgeschlagen. Bitte versuchen Sie es erneut.');
        } catch {
            this.showError('Netzwerkfehler. Bitte versuchen Sie es erneut.');
        } finally {
            this.submitTarget.disabled = false;
            this.submitTarget.innerHTML = originalHtml;
        }
    }

    async checkEmail(email) {
        const originalHtml = this.submitTarget.innerHTML;
        this.submitTarget.disabled = true;
        this.submitTarget.innerHTML = '<span class="loading-spinner !border-coastal/30 !border-t-coastal"></span>';

        try {
            const { ok, status, data } = await apiPost('/api/login/check-email', { email });

            if (ok && status === 200 && data?.passwordRequired) {
                this.passwordRequired = true;
                this.passwordGroupTarget.classList.remove('hidden');
                this.passwordGroupTarget.querySelector('input[type="password"]')?.focus();
                this.submitTarget.textContent = 'Anmelden';
                return;
            }

            if (ok && status === 200) {
                await this.requestMagicLink(email);
                return;
            }

            this.showError(data?.error || 'Prüfung fehlgeschlagen. Bitte versuchen Sie es erneut.');
        } catch {
            this.showError('Netzwerkfehler. Bitte versuchen Sie es erneut.');
        } finally {
            this.submitTarget.disabled = false;
            this.submitTarget.innerHTML = originalHtml;
        }
    }

    async requestMagicLink(email) {
        const originalHtml = this.submitTarget.innerHTML;
        this.submitTarget.disabled = true;
        this.submitTarget.innerHTML = '<span class="loading-spinner !border-coastal/30 !border-t-coastal"></span>';

        try {
            const { ok, status, data } = await apiPost('/api/guest/magic-link', { email });

            if (ok && status === 200) {
                this.showInfo(data?.message || 'Sofern eine Reise vorliegt, wurde eine E-Mail mit Ihrem Zugangslink versendet.');
                return;
            }

            this.showError(data?.error || data?.message || 'Anfrage fehlgeschlagen. Bitte versuchen Sie es erneut.');
        } catch {
            this.showError('Netzwerkfehler. Bitte versuchen Sie es erneut.');
        } finally {
            this.submitTarget.disabled = false;
            this.submitTarget.innerHTML = originalHtml;
        }
    }

    showError(message) {
        this.errorTarget.textContent = message;
        this.errorTarget.classList.remove('hidden');
    }

    showInfo(message) {
        if (!this.hasInfoTarget) {
            return;
        }
        this.infoTarget.textContent = message;
        this.infoTarget.classList.remove('hidden');
    }
}
