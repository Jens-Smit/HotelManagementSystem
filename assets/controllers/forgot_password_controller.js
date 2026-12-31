import { Controller } from '@hotwired/stimulus';
import { apiPost } from '../lib/api.js';

/**
 * "Passwort vergessen"-Formular:
 * Fordert per /api/password/request-reset eine Reset-E-Mail an.
 */
export default class extends Controller {
    static targets = ['message', 'submit'];

    async submit(event) {
        event.preventDefault();
        const email = String(new FormData(this.element).get('email') || '').trim();
        this.showMessage('', '');

        if (!email) {
            this.showMessage('Bitte geben Sie Ihre E-Mail-Adresse ein.', 'error');
            return;
        }

        const originalHtml = this.submitTarget.innerHTML;
        this.submitTarget.disabled = true;
        this.submitTarget.innerHTML = '<span class="loading-spinner !border-coastal/30 !border-t-coastal"></span>';

        try {
            const { ok, data } = await apiPost('/api/password/request-reset', { email });
            if (ok) {
                this.showMessage(data?.message || 'Falls die E-Mail existiert, wurde eine Reset-E-Mail versendet.', 'success');
                this.element.reset();
                return;
            }
            this.showMessage(data?.error || 'Anfrage fehlgeschlagen. Bitte später erneut versuchen.', 'error');
        } catch {
            this.showMessage('Netzwerkfehler. Bitte erneut versuchen.', 'error');
        } finally {
            this.submitTarget.disabled = false;
            this.submitTarget.innerHTML = originalHtml;
        }
    }

    showMessage(text, type) {
        const message = this.messageTarget;
        if (text === '') {
            message.classList.add('hidden');
            message.classList.remove('bg-red-50', 'border', 'border-red-200', 'text-red-700', 'bg-olive/10', 'border-olive/30', 'text-olive');
            message.textContent = '';
            return;
        }
        message.classList.remove('hidden');
        if (type === 'error') {
            message.classList.add('bg-red-50', 'border', 'border-red-200', 'text-red-700');
            message.classList.remove('bg-olive/10', 'border-olive/30', 'text-olive');
        } else {
            message.classList.add('bg-olive/10', 'border', 'border-olive/30', 'text-olive');
            message.classList.remove('bg-red-50', 'border', 'border-red-200', 'text-red-700');
        }
        message.textContent = text;
    }
}
