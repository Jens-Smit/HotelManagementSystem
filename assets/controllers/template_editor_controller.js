import { Controller } from '@hotwired/stimulus';
import { apiGet, apiPut } from '../lib/api.js';
import { escapeHtml } from '../lib/format.js';

/**
 * Rutschfester WYSIWYG-Editor für E-Mail- und Rechnungsvorlagen:
 * feste Toolbar (kein schwebendes Menü), formatierender Textbereich mit
 * Platzhalter-Einfügung und Sofort-Speicherung über die Admin-API.
 */
export default class extends Controller {
    static targets = [
        'list', 'form', 'formPanel', 'formError', 'formTitle',
        'editor', 'subject', 'placeholderSelect', 'saveButton',
    ];

    templates = [];
    currentKey = null;

    async connect() {
        await this.loadTemplates();
    }

    async loadTemplates() {
        const { ok, data } = await apiGet('/api/admin/templates');
        if (!ok || !data?.data) return;

        this.templates = data.data;
        this.listTarget.innerHTML = this.templates.map((t) => `
            <button type="button" data-action="template-editor#openTemplate" data-template-editor-key-param="${escapeHtml(t.key)}"
                    class="w-full flex items-center justify-between gap-3 px-4 py-3 rounded-2xl border border-sand-warm bg-sand/60 hover:bg-sand text-left">
                <span>
                    <span class="block text-sm font-medium text-coastal">${escapeHtml(t.name)}</span>
                    <span class="block text-[11px] text-coastal-light">${t.type === 'email' ? 'E-Mail-Vorlage' : 'Rechnungsvorlage'}</span>
                </span>
                <span class="text-xs text-terracotta font-medium">Bearbeiten</span>
            </button>
        `).join('');
    }

    openTemplate(event) {
        const key = event.params.key;
        const template = this.templates.find((t) => t.key === key);
        if (!template) return;

        this.currentKey = key;
        this.formTitleTarget.textContent = template.name;
        this.formErrorTarget.classList.add('hidden');

        const hasSubject = template.type === 'email';
        this.subjectTarget.parentElement.classList.toggle('hidden', !hasSubject);
        this.subjectTarget.value = template.subject || '';

        this.editorTarget.innerHTML = template.body || '';
        this.placeholderSelectTarget.innerHTML = template.placeholders.map((p) => `<option value="${escapeHtml(p)}">${escapeHtml(p)}</option>`).join('');

        this.listTarget.classList.add('sm:col-span-2');
        this.formPanelTarget.classList.remove('hidden');
        this.formPanelTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    execCommand(event) {
        const command = event.params.command;
        this.editorTarget.focus();
        document.execCommand('styleWithCSS', false, 'false');
        document.execCommand(command, false, null);
    }

    insertPlaceholder() {
        const value = this.placeholderSelectTarget.value;
        if (!value) return;
        this.editorTarget.focus();
        document.execCommand('insertText', false, value);
    }

    async saveTemplate(event) {
        event.preventDefault();
        if (!this.currentKey) return;

        const body = this.editorTarget.innerHTML.trim();
        const subject = this.subjectTarget.value.trim();

        if (!body) {
            this.formErrorTarget.textContent = 'Der Vorlagentext darf nicht leer sein.';
            this.formErrorTarget.classList.remove('hidden');
            return;
        }
        if (!this.subjectTarget.parentElement.classList.contains('hidden') && !subject) {
            this.formErrorTarget.textContent = 'Bitte einen Betreff angeben.';
            this.formErrorTarget.classList.remove('hidden');
            return;
        }

        const original = this.saveButtonTarget.innerHTML;
        this.saveButtonTarget.disabled = true;
        this.saveButtonTarget.innerHTML = 'Speichern...';

        const { ok, data } = await apiPut(`/api/admin/templates/${this.currentKey}`, { subject, body });
        this.saveButtonTarget.disabled = false;
        this.saveButtonTarget.innerHTML = original;

        if (!ok) {
            this.formErrorTarget.textContent = data?.message || 'Vorlage konnte nicht gespeichert werden.';
            this.formErrorTarget.classList.remove('hidden');
            return;
        }
        this.formErrorTarget.classList.add('hidden');
        await this.loadTemplates();
    }
}
