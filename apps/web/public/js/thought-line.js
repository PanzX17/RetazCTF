/**
 * RetazCTF ThoughtLine - AI Thinking Animation Component
 * Faithful Vanilla JS implementation of React Bits ThoughtLine
 * Features: Breathing Sparkle Glyph, Sweeping Text Shimmer, Tabular Live Stopwatch (100ms),
 * Collapsible Chain-of-Thought Steps Trace, and Crossfade Settle Transition.
 */

(function (window, document) {
  'use strict';

  function fmtTime(ds) {
    if (ds < 600) {
      return (ds / 10).toFixed(1) + 's';
    }
    const mins = Math.floor(ds / 600);
    const secs = ((ds % 600) / 10).toFixed(1);
    return mins + 'm ' + secs + 's';
  }

  function spokenTime(ds) {
    if (ds < 600) {
      return (ds / 10).toFixed(1) + ' detik';
    }
    const mins = Math.floor(ds / 600);
    const secs = ((ds % 600) / 10).toFixed(1);
    return mins + ' menit ' + secs + ' detik';
  }

  class ThoughtLineInstance {
    constructor(rootEl, options = {}) {
      this.root = rootEl;
      this.options = Object.assign({
        label: 'Pemandu menganalisis...',
        doneLabel: 'Menalar selama',
        glyph: 'sparkle',
        steps: [],
        collapsible: true,
        collapseOnSettle: true,
        showTimer: true,
        settleDuration: 350,
        working: true,
        onSettle: null
      }, options);

      this.isWorking = this.options.working;
      this.isOpen = true;
      this.currentStepIdx = 0;
      this.elapsedDecisecs = 0;
      this.timerInterval = null;
      this.startTime = performance.now();

      this.initDOMElements();
      this.bindEvents();
      this.renderSteps();

      if (this.isWorking) {
        this.startTimer();
      } else {
        this.settle(false);
      }
    }

    initDOMElements() {
      this.root.classList.add('thought-line');
      if (this.isWorking) {
        this.root.setAttribute('data-working', '');
      }

      this.headBtn = this.root.querySelector('.thought-line__head');
      this.glyphEl = this.root.querySelector('.thought-line__glyph');
      this.workTextEl = this.root.querySelector('.thought-line__text:not(.thought-line__text--done)');
      this.doneTextEl = this.root.querySelector('.thought-line__text--done');
      this.timerEl = this.root.querySelector('.thought-line__timer');
      this.chevronEl = this.root.querySelector('.thought-line__chevron');
      this.traceEl = this.root.querySelector('.thought-line__trace');
      this.stepsEl = this.root.querySelector('.thought-line__steps');
      this.srEl = this.root.querySelector('.thought-line__sr');

      // Set initial active text states
      if (this.workTextEl) {
        if (this.isWorking) {
          this.workTextEl.setAttribute('data-active', 'true');
        } else {
          this.workTextEl.removeAttribute('data-active');
        }
      }
      if (this.doneTextEl) {
        if (this.isWorking) {
          this.doneTextEl.removeAttribute('data-active');
        } else {
          this.doneTextEl.setAttribute('data-active', 'true');
        }
      }

      if (this.srEl) {
        this.srEl.textContent = this.options.label;
      }
    }

    bindEvents() {
      if (this.headBtn && this.options.collapsible) {
        this.headBtn.setAttribute('data-toggle', 'true');
        this.headBtn.setAttribute('tabindex', '0');
        this.headBtn.addEventListener('click', (e) => {
          e.preventDefault();
          this.toggle();
        });
      }
    }

    renderSteps() {
      if (!this.stepsEl) return;
      this.stepsEl.innerHTML = '';

      const steps = this.options.steps;
      if (!steps || steps.length === 0) {
        if (this.chevronEl) this.chevronEl.removeAttribute('data-on');
        return;
      }

      if (this.chevronEl) this.chevronEl.setAttribute('data-on', 'true');

      steps.forEach((stepText, idx) => {
        const isDone = !this.isWorking || idx < steps.length - 1;
        const stepRow = document.createElement('div');
        stepRow.className = 'thought-line__step';
        if (isDone) stepRow.setAttribute('data-done', 'true');

        stepRow.innerHTML = `
          <span class="thought-line__mark" aria-hidden="true">
            ${isDone ? this.getTickSvg() : '<i class="thought-line__pulse"></i>'}
          </span>
          <span class="thought-line__step-text">${stepText}</span>
        `;
        this.stepsEl.appendChild(stepRow);
      });

      this.updateOpenState();
    }

    getTickSvg() {
      return `
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="20 6 9 17 4 12"></polyline>
        </svg>
      `;
    }

    startTimer() {
      this.stopTimer();
      this.startTime = performance.now();
      this.timerInterval = setInterval(() => {
        const now = performance.now();
        this.elapsedDecisecs = Math.floor((now - this.startTime) / 100);
        if (this.timerEl) {
          this.timerEl.textContent = fmtTime(this.elapsedDecisecs);
        }
      }, 100);
    }

    stopTimer() {
      if (this.timerInterval) {
        clearInterval(this.timerInterval);
        this.timerInterval = null;
      }
    }

    settle(animated = true) {
      if (!this.isWorking && animated) return;
      this.isWorking = false;
      this.stopTimer();

      this.root.removeAttribute('data-working');

      // Crossfade label from working to done
      if (this.workTextEl) this.workTextEl.removeAttribute('data-active');
      if (this.doneTextEl) this.doneTextEl.setAttribute('data-active', 'true');
      if (this.timerEl) {
        this.timerEl.setAttribute('data-done', 'true');
        this.timerEl.textContent = fmtTime(this.elapsedDecisecs);
      }

      // Mark all steps as complete
      if (this.stepsEl) {
        this.stepsEl.querySelectorAll('.thought-line__step').forEach((row) => {
          row.setAttribute('data-done', 'true');
          const mark = row.querySelector('.thought-line__mark');
          if (mark) mark.innerHTML = this.getTickSvg();
        });
      }

      // Collapse trace if collapseOnSettle
      if (this.options.collapseOnSettle) {
        this.isOpen = false;
        this.updateOpenState();
      }

      const seconds = this.elapsedDecisecs / 10;
      if (this.srEl) {
        this.srEl.textContent = `${this.options.doneLabel} ${spokenTime(this.elapsedDecisecs)}`;
      }

      if (typeof this.options.onSettle === 'function') {
        this.options.onSettle(seconds);
      }

      this.root.dispatchEvent(new CustomEvent('thoughtline:settle', {
        bubbles: true,
        detail: { seconds }
      }));
    }

    toggle() {
      if (!this.options.steps || this.options.steps.length === 0) return;
      this.isOpen = !this.isOpen;
      this.updateOpenState();
    }

    updateOpenState() {
      const open = this.isOpen && this.options.steps && this.options.steps.length > 0;
      if (open) {
        this.root.setAttribute('data-open', 'true');
        if (this.traceEl) this.traceEl.setAttribute('data-open', 'true');
        if (this.headBtn) this.headBtn.setAttribute('aria-expanded', 'true');
      } else {
        this.root.removeAttribute('data-open');
        if (this.traceEl) this.traceEl.removeAttribute('data-open');
        if (this.headBtn) this.headBtn.setAttribute('aria-expanded', 'false');
      }
    }

    addStep(stepText) {
      if (!this.options.steps) this.options.steps = [];
      this.options.steps.push(stepText);
      this.renderSteps();
    }

    destroy() {
      this.stopTimer();
    }
  }

  // Global namespace & auto-initializer
  window.KancilThoughtLine = {
    init: function (el, options) {
      if (!el) return null;
      if (el._kancilThoughtLine) {
        if (options) Object.assign(el._kancilThoughtLine.options, options);
        return el._kancilThoughtLine;
      }
      const instance = new ThoughtLineInstance(el, options);
      el._kancilThoughtLine = instance;
      return instance;
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-kancil-thought-line]').forEach(function (el) {
      window.KancilThoughtLine.init(el);
    });
  });

})(window, document);

