import { Controller } from '@hotwired/stimulus';

/**
 * Schaltet die Sprachausgabe (Text-to-Speech) der Hilfe-Touren
 * global ein bzw. aus und speichert die Wahl im Dokument-Wurzelelement.
 *
 * Markup:
 *   <button data-controller="help-tts-toggle" data-action="help-tts-toggle#toggle">
 */
export default class HelpTtsToggleController extends Controller {
  static values = { enabled: { type: Boolean, default: true } };

  connect() {
    document.documentElement.setAttribute('data-help-tts-enabled', this.enabledValue ? 'true' : 'false');
    this.updateLabel();
  }

  toggle() {
    this.enabledValue = !this.enabledValue;
    document.documentElement.setAttribute('data-help-tts-enabled', this.enabledValue ? 'true' : 'false');
    if (!this.enabledValue && typeof window.speechSynthesis !== 'undefined') {
      window.speechSynthesis.cancel();
    }
    this.updateLabel();
  }

  updateLabel() {
    this.element.textContent = this.enabledValue ? '🔊 Vorlesen: an' : '🔇 Vorlesen: aus';
  }
}
