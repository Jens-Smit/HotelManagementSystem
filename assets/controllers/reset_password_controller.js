import { Controller } from '@hotwired/stimulus';
import { apiPost } from '../lib/api.js';

export default class extends Controller {
    static targets = ['message'];

    async submit(event) {
        event.preventDefault();
        const token = new URLSearchParams(window.location.search).get('token') || '';
        const newPassword = new FormData(this.element).get('password');
        this.showMessage('', '');

        try {
            const { ok, data } = await apiPost('/api/password/reset', { token, newPassword });
            if (ok) {
                window.location.href = '/login';
                return;
            }
            this.showMessage(data?.error || 'Zurücksetzen fehlgeschlagen.', 'error');
        } catch {
            this.showMessage('Netzwerkfehler. Bitte erneut versuchen.', 'error');
        }
    }

    showMessage(text, type) {
        const message = this.messageTarget;
        if (text === '') {
            message.classList.add('hidden');
            message.classList.remove('bg-red-50', 'border-red-200', 'text-red-700', 'bg-olive/10', 'border-olive/30', 'text-olive');
            message.textContent = '';
            return;
        }
        message.classList.remove('hidden');
        if (type === 'error') {
            message.classList.add('bg-red-50', 'border', 'border-red-200', 'text-red-700');
            message.classList.remove('bg-olive/10', 'border-olive/30', 'text-olive');
        } else {
            message.classList.add('bg-olive/10', 'border', 'border-olive/30', 'text-olive');
            message.classList.remove('bg-red-50', 'border-red-200', 'text-red-700');
        }
        message.textContent = text;
    }
}
