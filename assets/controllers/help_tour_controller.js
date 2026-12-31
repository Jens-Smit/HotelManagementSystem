import { Controller } from '@hotwired/stimulus';

const TTS_ATTRIBUTE = 'data-help-tts-enabled';
const TTS_AUDIO_DIR = '/audio/help-tour/';
const BASE_STEP_DURATION_MS = 2500;
const MS_PER_CHARACTER = 55;
const NEXT_STEP_DELAY_MS = 900;

/**
 * Hilfe-Tour: führt Schritt für Schritt durch die nachgebildeten
 * Admin-Bereiche. Jeder Schritt hebt das zugehörige Feld hervor,
 * zeigt den Erklärungstext in einer Sprechblase an und liest ihn
 * optional per Sprachsynthese (Text-to-Speech) vor.
 *
 * Markup:
 *   <section data-controller="help-tour">
 *     <div data-help-tour-step data-help-tour-target-selector="#feld"
 *          data-help-tour-title="Wohnung" data-help-tour-text="..."></div>
 *     <button data-action="help-tour#start">...</button>
 *     <div data-help-tour-target="bubble" class="hidden help-bubble">...</div>
 *   </section>
 */
export default class HelpTourController extends Controller {
  static targets = [
    'bubble',
    'bubbleTitle',
    'bubbleText',
    'stepLabel',
    'startButton',
  ];

  static classes = ['active'];

  connect() {
    this.steps = Array.from(this.element.querySelectorAll('[data-help-tour-step]'));
    this.stepIndex = -1;
    this.timer = null;
    this.demoTimer = null;
    this.utterance = null;
    this.audioElement = null;

    this.onVoicesChanged = () => {
      window.speechSynthesis.getVoices();
    };
    if (typeof window.speechSynthesis !== 'undefined' && typeof window.speechSynthesis.onvoiceschanged !== 'undefined') {
      window.speechSynthesis.onvoiceschanged = this.onVoicesChanged;
    }

    this.onStartElsewhere = this.stop.bind(this);
    document.addEventListener('help-tour:start', this.onStartElsewhere);
  }

  disconnect() {
    document.removeEventListener('help-tour:start', this.onStartElsewhere);
    this.stop();
  }

  get ttsEnabled() {
    return document.documentElement.getAttribute(TTS_ATTRIBUTE) === 'true';
  }

  start() {
    document.dispatchEvent(new CustomEvent('help-tour:start', { detail: { source: this.element } }));
    this.stepIndex = -1;
    this.bubbleTarget.classList.remove('hidden');
    this.startButtonTarget.disabled = true;
    this.next();
  }

  stop() {
    this.clearTimer();
    this.clearDemoTimer();
    this.cancelSpeech();
    this.stepIndex = -1;
    this.bubbleTarget.classList.add('hidden');
    this.startButtonTarget.disabled = false;
    this.unhighlight();
    document.dispatchEvent(new CustomEvent('help-tour:demo', { detail: { action: 'reset' } }));
  }

  next() {
    if (this.stepIndex >= this.steps.length - 1) {
      this.stop();
      return;
    }
    this.showStep(this.stepIndex + 1);
  }

  prev() {
    if (this.stepIndex <= 0) {
      return;
    }
    this.showStep(this.stepIndex - 1);
  }

  pauseResume(event) {
    const button = event.currentTarget;
    if (this.timer !== null || this.utterance !== null || this.audioElement !== null) {
      this.clearTimer();
      this.cancelSpeech();
      button.textContent = 'Fortsetzen';
    } else {
      button.textContent = 'Pause';
      this.scheduleAfterMs(this.stepDuration(this.bubbleTextTarget.textContent));
    }
  }

  showStep(index) {
    this.clearTimer();
    this.clearDemoTimer();
    this.cancelSpeech();
    this.unhighlight();

    const step = this.steps[index];
    if (!step) {
      this.stop();
      return;
    }
    this.stepIndex = index;

    const title = step.getAttribute('data-help-tour-title') || '';
    const text = step.getAttribute('data-help-tour-text') || '';

    this.bubbleTitleTarget.textContent = title;
    this.bubbleTextTarget.textContent = text;
    this.stepLabelTarget.textContent = `Schritt ${index + 1} von ${this.steps.length}`;

    const target = document.querySelector(step.getAttribute('data-help-tour-target-selector'));
    if (target) {
      target.classList.add('help-highlight');
      target.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    const demoAction = step.getAttribute('data-help-tour-demo');
    if (demoAction) {
      // Demo-Aktion erst auslösen, wenn die Erklärung beim Handgriff
      // angelangt ist – nicht schon beim Erscheinen der Sprechblase
      const delayMs = Math.round(this.stepDuration(text) / 2);
      this.demoTimer = setTimeout(() => {
        this.demoTimer = null;
        if (this.stepIndex === index && !this.bubbleTarget.classList.contains('hidden')) {
          document.dispatchEvent(new CustomEvent('help-tour:demo', { detail: { action: demoAction } }));
        }
      }, delayMs);
    }

    // Nach dem Ende der Vorlesung nur noch die kurze Übergangspause warten
    const advance = () => this.scheduleAfterMs(NEXT_STEP_DELAY_MS);
    if (!this.speak(text, advance)) {
      this.scheduleAfterMs(this.stepDuration(text) + NEXT_STEP_DELAY_MS);
    }
  }

  scheduleAfterMs(delayMs) {
    if (!this.bubbleTarget.classList.contains('hidden')) {
      this.timer = setTimeout(() => this.next(), delayMs);
    }
  }

  stepDuration(text) {
    return Math.max(BASE_STEP_DURATION_MS, (text || '').length * MS_PER_CHARACTER);
  }

  speak(text, onEnd) {
    if (!this.ttsEnabled || !text) {
      return false;
    }
    this.playStepAudio(text, onEnd).then((played) => {
      if (!played && this.stepIndex >= 0 && this.bubbleTextTarget.textContent === text) {
        if (!this.speakWithBrowser(text, onEnd)) {
          onEnd();
        }
      }
    });

    return true;
  }

  async playStepAudio(text, onEnd) {
    if (typeof Audio === 'undefined' || typeof crypto === 'undefined' || !crypto.subtle) {
      return false;
    }
    const data = new TextEncoder().encode(text);
    const digest = await crypto.subtle.digest('SHA-1', data);
    const hash = Array.from(new Uint8Array(digest))
      .map((byte) => byte.toString(16).padStart(2, '0'))
      .join('');
    const audio = new Audio(`${TTS_AUDIO_DIR}${hash}.mp3`);
    this.audioElement = audio;
    return new Promise((resolve) => {
      audio.onended = () => {
        this.audioElement = null;
        if (onEnd) {
          onEnd();
        }
      };
      audio.onerror = () => {
        if (this.audioElement === audio) {
          this.audioElement = null;
        }
        resolve(false);
      };
      const promise = audio.play();
      if (promise) {
        promise.then(() => resolve(true)).catch(() => {
          if (this.audioElement === audio) {
            this.audioElement = null;
          }
          resolve(false);
        });
      } else {
        resolve(true);
      }
    });
  }

  speakWithBrowser(text, onEnd) {
    if (!this.ttsEnabled || !text || typeof window.speechSynthesis === 'undefined') {
      return false;
    }
    this.utterance = new SpeechSynthesisUtterance(this.normalizeForSpeech(text));
    this.utterance.lang = 'de-DE';
    this.utterance.rate = 0.95;
    this.utterance.pitch = 1;
    const germanVoice = this.bestGermanVoice();
    if (germanVoice) {
      this.utterance.voice = germanVoice;
    }
    this.utterance.onend = () => {
      this.utterance = null;
      if (onEnd) {
        onEnd();
      }
    };
    this.utterance.onerror = () => {
      this.utterance = null;
      if (onEnd) {
        onEnd();
      }
    };
    window.speechSynthesis.speak(this.utterance);

    return true;
  }

  bestGermanVoice() {
    const germanVoices = window.speechSynthesis.getVoices().filter((voice) => voice.lang.toLowerCase().startsWith('de'));
    if (germanVoices.length === 0) {
      return null;
    }
    const score = (voice) => {
      const name = voice.name.toLowerCase();
      if (name.includes('natural') || name.includes('neural')) {
        return 3;
      }
      if (name.startsWith('google')) {
        return 2;
      }
      if (name.includes('premium') || name.includes('enhanced')) {
        return 2;
      }
      if (voice.localService === false) {
        return 1;
      }
      return 0;
    };
    return germanVoices.reduce((best, voice) => (score(voice) > score(best) ? voice : best));
  }

  normalizeForSpeech(text) {
    return text
      .replace(/\s*→\s*/g, ' zu ')
      .replace(/\s*[-–—]\s*/g, ', ')
      .replace(/\s*:\s*/g, ': ')
      .replace(/\.{3,}/g, '… ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  cancelSpeech() {
    if (this.audioElement !== null) {
      this.audioElement.pause();
      this.audioElement.onended = null;
      this.audioElement.onerror = null;
      this.audioElement = null;
    }
    if (typeof window.speechSynthesis !== 'undefined') {
      window.speechSynthesis.cancel();
    }
    this.utterance = null;
  }

  clearTimer() {
    if (this.timer !== null) {
      clearTimeout(this.timer);
      this.timer = null;
    }
  }

  clearDemoTimer() {
    if (this.demoTimer !== null) {
      clearTimeout(this.demoTimer);
      this.demoTimer = null;
    }
  }

  unhighlight() {
    this.element.querySelectorAll('.help-highlight').forEach((element) => element.classList.remove('help-highlight'));
  }
}
