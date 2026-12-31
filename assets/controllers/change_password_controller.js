import { Controller } from '@hotwired/stimulus';
import { apiPost } from '../lib/api.js';

/**
 * "Passwort ändern"-Formular im Admin-Bereich:
 * Ändert das Passwort des angemeldeten Benutzers via /api/password/change.
 */
export default class extends Controller {
    static targets = ['message', 'submit'];

    async submit(event) {
        event.preventDefault();
        const formData = new FormData(this.element);
        const currentPassword = String(formData.get('currentPassword') || '');
        const newPassword = String(formData.get('newPassword') || '');
        const confirmPassword = String(formData.get('confirmPassword') || '');
        this.showMessage('', '');

        if (newPassword.length < 8) {
            this.showMessage('Das neue Passwort muss mindestens 8 Zeichen lang sein.', 'error');
            return;
        }
        if (newPassword !== confirmPassword) {
            this.showMessage('Die beiden neuen Passwörter stimmen nicht überein.', 'error');
            return;
        }

        const originalHtml = this.submitTarget.innerHTML;
        this.submitTarget.disabled = true;
        this.submitTarget.innerHTML = '<span class="loading-spinner !border-coastal/30 !border-t-coastal"></span>';

        try {
            const { ok, data } = await apiPost('/api/password/change', { currentPassword, newPassword });
            if (ok) {
                this.showMessage(data?.message || 'Passwort erfolgreich geändert.', 'success');
                this.element.reset();
                return;
            }
            this.showMessage(data?.error || 'Ändern fehlgeschlagen. Bitte erneut versuchen.', 'error');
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
