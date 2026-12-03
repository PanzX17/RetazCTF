/**
 * RetazCTF PromptBar - AI Chat Input Component
 * Faithful Vanilla JS implementation of React Bits PromptBar
 * Features: Morphing Send Arrow/Square, @ and / Popover Menus, Model Picker,
 * Effort Slider with Canvas Sparks Particle Engine, and Chip Attachments.
 */

(function (window, document) {
  'use strict';

  const ARROW_UP = [12, 4.5, 18.5, 11, 14.25, 11, 14.25, 19.5, 9.75, 19.5, 9.75, 11, 5.5, 11];
  const SQUARE = [12, 6, 18, 6, 18, 12, 18, 18, 6, 18, 6, 12, 6, 6];
  const LINE_HEIGHT = 22;
  const TRACK_EDGE = 11;

  function mix(a, b, t) {
    return a + (b - a) * t;
  }

  function pathAt(a, b, t) {
    let d = '';
    for (let i = 0; i < a.length; i += 2) {
      d += `${i ? 'L' : 'M'}${mix(a[i], b[i], t).toFixed(2)} ${mix(a[i + 1], b[i + 1], t).toFixed(2)}`;
    }
    return `${d}Z`;
  }

  function cubicEaseInOut(t) {
    return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
  }

  class PromptBarInstance {
    constructor(rootEl, options = {}) {
      this.root = rootEl;
      this.options = Object.assign({
        maxRows: 5,
        morphDuration: 240,
        squash: 0.12,
        tilt: 8,
        models: [
          { key: 'kancil-sokratik', name: 'Pemandu Sokratik', tag: 'Direkomendasikan' },
          { key: 'kancil-analis', name: 'Analis Kode & Log', tag: 'Mendalam' }
        ],
        efforts: ['Rendah', 'Sedang', 'Tinggi', 'Maksimal'],
        defaultEffort: 'Sedang',
        sources: [
          { key: 'modul', name: '@modul', description: 'Kurikulum & silabus praktikum', icon: 'book' },
          { key: 'bilik', name: '@bilik', description: 'Status kontainer gVisor & IP', icon: 'box' },
          { key: 'cve', name: '@cve', description: 'Taksonomi celah NIST NVD & CVE', icon: 'shield' },
          { key: 'dokumen', name: '@dokumen', description: 'Panduan & remedi kerentanan', icon: 'file' }
        ],
        commands: [
          { key: 'petunjuk', name: '/petunjuk', description: 'Minta bimbingan arah bertingkat' },
          { key: 'analisis', name: '/analisis', description: 'Minta tinjauan analisis baris kode' },
          { key: 'ringkas', name: '/ringkas', description: 'Ringkas benang percakapan ini' },
          { key: 'bersihkan', name: '/bersihkan', description: 'Bersihkan riwayat percakapan' }
        ],
        onSend: null,
        onStop: null,
        onEffortChange: null,
        onModelChange: null
      }, options);

      this.busy = false;
      this.currentEffortIndex = Math.max(0, this.options.efforts.indexOf(this.options.defaultEffort));
      if (this.currentEffortIndex < 0) this.currentEffortIndex = 1;
      this.currentModelKey = this.options.models.length ? this.options.models[0].key : '';
      this.attachments = [];
      this.isListening = false;

      // Particle system state
      this.sparksActive = false;
      this.sparksRaf = null;
      this.sparks = [];
      this.typingEnergy = 0;
      this.lastTypingTime = performance.now();

      // Send glyph animation state
      this.glyphProgress = 0;
      this.glyphAnimRaf = null;

      // Active menu
      this.activeMenu = null; // 'token', 'model', 'effort'

      this.initElements();
      this.bindEvents();
      this.updateEffortDisplay();
      this.adjustTextareaHeight();
      this.updateArmedState();
    }

    initElements() {
      this.fieldEl = this.root.querySelector('.prompt-bar__field');
      this.textarea = this.root.querySelector('.prompt-bar__input');
      this.sendBtn = this.root.querySelector('.prompt-bar__send');
      this.sendGlyphPath = this.root.querySelector('.prompt-bar__glyph path');
      this.sendGlyphSvg = this.root.querySelector('.prompt-bar__glyph');
      this.toolBtn = this.root.querySelector('[data-action="tool"]');
      this.modelPickBtn = this.root.querySelector('[data-action="pick-model"]');
      this.effortPickBtn = this.root.querySelector('[data-action="pick-effort"]');
      this.micBtn = this.root.querySelector('[data-action="dictate"]');
      this.chipsContainer = this.root.querySelector('.prompt-bar__chips');
      this.sparksCanvas = this.root.querySelector('.prompt-bar__sparks');

      // Popover menus
      this.tokenMenu = this.root.querySelector('.prompt-bar__menu[data-kind="token"]');
      this.modelMenu = this.root.querySelector('.prompt-bar__menu[data-kind="model"]');
      this.effortMenu = this.root.querySelector('.prompt-bar__menu[data-kind="effort"]');
      this.glowEl = this.tokenMenu ? this.tokenMenu.querySelector('.prompt-bar__glow') : null;
      this.tokenListEl = this.tokenMenu ? this.tokenMenu.querySelector('.prompt-bar__menu-list') : null;

      // Effort slider elements
      if (this.effortMenu) {
        this.effortLevelEl = this.effortMenu.querySelector('.prompt-bar__effort-level');
        this.effortTrack = this.effortMenu.querySelector('.prompt-bar__effort-track');
        this.effortFill = this.effortMenu.querySelector('.prompt-bar__effort-fill');
        this.effortThumb = this.effortMenu.querySelector('.prompt-bar__effort-thumb');
      }

      // Initialize glyph to ARROW_UP
      if (this.sendGlyphPath) {
        this.sendGlyphPath.setAttribute('d', pathAt(ARROW_UP, SQUARE, 0));
      }
    }

    bindEvents() {
      // Textarea auto-grow & keyboard handling
      if (this.textarea) {
        this.textarea.addEventListener('input', () => {
          this.adjustTextareaHeight();
          this.updateArmedState();
          this.checkTokenTrigger();
          this.boostTypingSparks();
        });

        this.textarea.addEventListener('keydown', (e) => {
          if (this.activeMenu === 'token' && this.handleTokenMenuKey(e)) {
            return;
          }

          if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            this.handleSendClick();
          } else if (e.key === 'Escape') {
            this.closeAllMenus();
          }
        });
      }

      // Send / Stop button
      if (this.sendBtn) {
        this.sendBtn.addEventListener('click', (e) => {
          e.preventDefault();
          this.handleSendClick();
        });
      }

      // Tool '+' button
      if (this.toolBtn) {
        this.toolBtn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (this.activeMenu === 'token') {
            this.closeAllMenus();
          } else {
            this.openTokenMenu('');
          }
        });
      }

      // Model picker button
      if (this.modelPickBtn) {
        this.modelPickBtn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (this.activeMenu === 'model') {
            this.closeAllMenus();
          } else {
            this.closeAllMenus();
            this.openMenu('model');
          }
        });
      }

      // Effort slider button
      if (this.effortPickBtn) {
        this.effortPickBtn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (this.activeMenu === 'effort') {
            this.closeAllMenus();
          } else {
            this.closeAllMenus();
            this.openMenu('effort');
          }
        });
      }

      // Effort track click & drag
      if (this.effortTrack) {
        const updateFromTrack = (clientX) => {
          const rect = this.effortTrack.getBoundingClientRect();
          const w = Math.max(1, rect.width - 2 * TRACK_EDGE);
          const ratio = Math.max(0, Math.min(1, (clientX - rect.left - TRACK_EDGE) / w));
          const idx = Math.round(ratio * (this.options.efforts.length - 1));
          this.setEffortIndex(idx);
        };

        this.effortTrack.addEventListener('pointerdown', (e) => {
          e.preventDefault();
          updateFromTrack(e.clientX);

          const onPointerMove = (moveEv) => updateFromTrack(moveEv.clientX);
          const onPointerUp = () => {
            window.removeEventListener('pointermove', onPointerMove);
            window.removeEventListener('pointerup', onPointerUp);
          };

          window.addEventListener('pointermove', onPointerMove);
          window.addEventListener('pointerup', onPointerUp);
        });
      }

      // Mic button toggle
      if (this.micBtn) {
        this.micBtn.addEventListener('click', (e) => {
          e.preventDefault();
          this.toggleDictate();
        });
      }

      // Global click to close menus
      document.addEventListener('pointerdown', (e) => {
        if (!this.root.contains(e.target)) {
          this.closeAllMenus();
        }
      });
    }

    adjustTextareaHeight() {
      if (!this.textarea) return;
      this.textarea.style.height = '0px';
      const maxHeight = LINE_HEIGHT * this.options.maxRows;
      const targetHeight = Math.min(this.textarea.scrollHeight, maxHeight);
      this.textarea.style.height = `${Math.max(LINE_HEIGHT, targetHeight)}px`;
      this.textarea.style.overflowY = this.textarea.scrollHeight > maxHeight ? 'auto' : 'hidden';
    }

    updateArmedState() {
      if (!this.sendBtn) return;
      const hasText = this.textarea ? this.textarea.value.trim().length > 0 : false;
      const hasAttachments = this.attachments.length > 0;
      const armed = hasText || hasAttachments;

      if (this.busy) {
        this.sendBtn.setAttribute('data-busy', 'true');
        this.sendBtn.removeAttribute('data-armed');
        this.sendBtn.removeAttribute('disabled');
      } else {
        this.sendBtn.removeAttribute('data-busy');
        if (armed) {
          this.sendBtn.setAttribute('data-armed', 'true');
          this.sendBtn.removeAttribute('disabled');
        } else {
          this.sendBtn.removeAttribute('data-armed');
          this.sendBtn.setAttribute('disabled', 'disabled');
        }
      }
    }

    setBusy(isBusy) {
      if (this.busy === isBusy) return;
      this.busy = isBusy;
      this.animateSendGlyph(isBusy ? 1 : 0);
      this.updateArmedState();
    }

    animateSendGlyph(targetProgress) {
      if (this.glyphAnimRaf) {
        cancelAnimationFrame(this.glyphAnimRaf);
      }

      const startProgress = this.glyphProgress;
      const duration = this.options.morphDuration || 240;
      const startTime = performance.now();
      const dir = targetProgress > startProgress ? 1 : -1;

      const step = (now) => {
        const elapsed = now - startTime;
        const norm = Math.min(1, elapsed / duration);
        const eased = cubicEaseInOut(norm);
        this.glyphProgress = mix(startProgress, targetProgress, eased);

        if (this.sendGlyphPath) {
          this.sendGlyphPath.setAttribute('d', pathAt(ARROW_UP, SQUARE, this.glyphProgress));
        }

        const goo = Math.sin(this.glyphProgress * Math.PI);
        const sx = 1 - this.options.squash * goo;
        if (this.sendGlyphSvg) {
          this.sendGlyphSvg.style.transform = goo
            ? `rotate(${dir * this.options.tilt * goo}deg) scale(${sx}, ${1 / sx})`
            : '';
        }

        if (norm < 1) {
          this.glyphAnimRaf = requestAnimationFrame(step);
        } else {
          this.glyphProgress = targetProgress;
          if (this.sendGlyphPath) {
            this.sendGlyphPath.setAttribute('d', pathAt(ARROW_UP, SQUARE, targetProgress));
          }
          if (this.sendGlyphSvg) {
            this.sendGlyphSvg.style.transform = '';
          }
        }
      };

      this.glyphAnimRaf = requestAnimationFrame(step);
    }

    handleSendClick() {
      if (this.busy) {
        if (typeof this.options.onStop === 'function') {
          this.options.onStop();
        }
        const event = new CustomEvent('kancil:stop', { bubbles: true });
        this.root.dispatchEvent(event);
      } else {
        const text = this.textarea ? this.textarea.value.trim() : '';
        if (!text && this.attachments.length === 0) return;

        const payload = {
          text,
          attachments: [...this.attachments],
          model: this.currentModelKey,
          effort: this.options.efforts[this.currentEffortIndex]
        };

        if (typeof this.options.onSend === 'function') {
          this.options.onSend(text, payload);
        }

        const event = new CustomEvent('kancil:send', {
          bubbles: true,
          detail: payload
        });
        this.root.dispatchEvent(event);

        // Clear textarea & attachments
        if (this.textarea) {
          this.textarea.value = '';
          this.adjustTextareaHeight();
        }
        this.attachments = [];
        this.renderChips();
        this.updateArmedState();
        this.closeAllMenus();
      }
    }

    checkTokenTrigger() {
      if (!this.textarea) return;
      const text = this.textarea.value;
      const selEnd = this.textarea.selectionEnd || text.length;
      const sub = text.slice(0, selEnd);
      const match = /(^|\s)([@/])([\w-]*)$/.exec(sub);

      if (match) {
        const symbol = match[2];
        const query = match[3].toLowerCase();
        this.openTokenMenu(symbol, query);
      } else if (this.activeMenu === 'token') {
        this.closeAllMenus();
      }
    }

    openTokenMenu(symbol, query = '') {
      if (!this.tokenMenu || !this.tokenListEl) return;
      this.activeMenu = 'token';
      this.tokenMenu.setAttribute('data-open', 'true');
      this.closeMenu('model');
      this.closeMenu('effort');

      const isCommand = symbol === '/';
      const items = isCommand ? this.options.commands : this.options.sources;
      const filtered = items.filter(item => {
        if (!query) return true;
        return item.name.toLowerCase().includes(query) || (item.description && item.description.toLowerCase().includes(query));
      });

      this.tokenListEl.innerHTML = '';
      if (filtered.length === 0) {
        // The typed query is user text: it goes in as text, never as markup.
        const empty = document.createElement('div');
        empty.className = 'prompt-bar__empty';
        empty.textContent = 'Tidak ada pilihan untuk \u201C' + query + '\u201D';
        this.tokenListEl.appendChild(empty);
        return;
      }

      filtered.forEach((item, idx) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'prompt-bar__row';
        btn.setAttribute('data-index', idx);
        const rowName = document.createElement('span');
        rowName.className = 'prompt-bar__row-name';
        rowName.textContent = item.name;
        const rowDesc = document.createElement('span');
        rowDesc.className = 'prompt-bar__row-desc';
        rowDesc.textContent = item.description || '';
        btn.append(rowName, rowDesc);

        btn.addEventListener('click', () => {
          this.insertToken(item.name);
          this.closeAllMenus();
        });

        btn.addEventListener('mouseenter', () => this.moveGlowTo(btn));
        this.tokenListEl.appendChild(btn);
      });

      const firstBtn = this.tokenListEl.querySelector('.prompt-bar__row');
      if (firstBtn) this.moveGlowTo(firstBtn);
    }

    moveGlowTo(el) {
      if (!this.glowEl || !el) return;
      this.glowEl.style.opacity = '1';
      this.glowEl.style.top = `${el.offsetTop}px`;
      this.glowEl.style.height = `${el.offsetHeight}px`;
    }

    handleTokenMenuKey(e) {
      if (!this.tokenListEl) return false;
      const rows = Array.from(this.tokenListEl.querySelectorAll('.prompt-bar__row'));
      if (rows.length === 0) return false;

      const activeEl = rows.find(r => r.getAttribute('data-focused') === 'true') || rows[0];
      let activeIdx = rows.indexOf(activeEl);

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = (activeIdx + 1) % rows.length;
        rows.forEach(r => r.removeAttribute('data-focused'));
        rows[activeIdx].setAttribute('data-focused', 'true');
        this.moveGlowTo(rows[activeIdx]);
        return true;
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = (activeIdx - 1 + rows.length) % rows.length;
        rows.forEach(r => r.removeAttribute('data-focused'));
        rows[activeIdx].setAttribute('data-focused', 'true');
        this.moveGlowTo(rows[activeIdx]);
        return true;
      } else if (e.key === 'Enter' || e.key === 'Tab') {
        e.preventDefault();
        if (rows[activeIdx]) {
          rows[activeIdx].click();
        }
        return true;
      }
      return false;
    }

    insertToken(tokenName) {
      if (!this.textarea) return;
      const text = this.textarea.value;
      const selEnd = this.textarea.selectionEnd || text.length;
      const sub = text.slice(0, selEnd);
      const match = /(^|\s)([@/])([\w-]*)$/.exec(sub);

      if (match) {
        const start = match.index + match[1].length;
        this.textarea.value = text.slice(0, start) + tokenName + ' ' + text.slice(selEnd);
        this.textarea.selectionStart = this.textarea.selectionEnd = start + tokenName.length + 1;
      } else {
        this.textarea.value += (this.textarea.value ? ' ' : '') + tokenName + ' ';
      }
      this.textarea.focus();
      this.adjustTextareaHeight();
      this.updateArmedState();
    }

    openMenu(kind) {
      this.activeMenu = kind;
      if (kind === 'model' && this.modelMenu) {
        this.modelMenu.setAttribute('data-open', 'true');
        if (this.modelPickBtn) this.modelPickBtn.setAttribute('data-on', 'true');
      } else if (kind === 'effort' && this.effortMenu) {
        this.effortMenu.setAttribute('data-open', 'true');
        if (this.effortPickBtn) this.effortPickBtn.setAttribute('data-on', 'true');
      }
    }

    closeMenu(kind) {
      if (kind === 'token' && this.tokenMenu) {
        this.tokenMenu.removeAttribute('data-open');
        if (this.glowEl) this.glowEl.style.opacity = '0';
      } else if (kind === 'model' && this.modelMenu) {
        this.modelMenu.removeAttribute('data-open');
        if (this.modelPickBtn) this.modelPickBtn.removeAttribute('data-on');
      } else if (kind === 'effort' && this.effortMenu) {
        this.effortMenu.removeAttribute('data-open');
        if (this.effortPickBtn) this.effortPickBtn.removeAttribute('data-on');
      }
    }

    closeAllMenus() {
      this.closeMenu('token');
      this.closeMenu('model');
      this.closeMenu('effort');
      this.activeMenu = null;
    }

    setEffortIndex(idx) {
      this.currentEffortIndex = Math.max(0, Math.min(this.options.efforts.length - 1, idx));
      this.updateEffortDisplay();

      const effortLabel = this.options.efforts[this.currentEffortIndex];
      if (typeof this.options.onEffortChange === 'function') {
        this.options.onEffortChange(effortLabel);
      }
      this.root.dispatchEvent(new CustomEvent('kancil:effort-change', {
        bubbles: true,
        detail: { effort: effortLabel, index: this.currentEffortIndex }
      }));
    }

    updateEffortDisplay() {
      const total = this.options.efforts.length;
      const ratio = total > 1 ? this.currentEffortIndex / (total - 1) : 0;
      const label = this.options.efforts[this.currentEffortIndex];
      const isMax = this.currentEffortIndex === total - 1;

      // Update CSS variables
      this.root.style.setProperty('--pb-effort-fill', `${(ratio * 100).toFixed(1)}%`);
      this.root.style.setProperty('--pb-effort-x', `calc(${TRACK_EDGE}px + ${(ratio * 100).toFixed(1)}% - ${(2 * TRACK_EDGE * ratio).toFixed(1)}px)`);

      if (this.effortLevelEl) {
        this.effortLevelEl.textContent = label;
      }

      if (this.effortPickBtn) {
        const nameEl = this.effortPickBtn.querySelector('.prompt-bar__pick-name');
        if (nameEl) nameEl.textContent = label;
      }

      if (isMax) {
        this.root.setAttribute('data-max', '');
        this.startSparks();
      } else {
        this.root.removeAttribute('data-max');
        this.stopSparks();
      }
    }

    setModel(modelKey) {
      const model = this.options.models.find(m => m.key === modelKey);
      if (!model) return;
      this.currentModelKey = modelKey;

      if (this.modelPickBtn) {
        const nameEl = this.modelPickBtn.querySelector('.prompt-bar__pick-name');
        if (nameEl) nameEl.textContent = model.name;
      }

      if (this.modelMenu) {
        this.modelMenu.querySelectorAll('.prompt-bar__row').forEach(row => {
          if (row.getAttribute('data-key') === modelKey) {
            row.setAttribute('data-active', 'true');
          } else {
            row.removeAttribute('data-active');
          }
        });
      }

      if (typeof this.options.onModelChange === 'function') {
        this.options.onModelChange(model);
      }
      this.root.dispatchEvent(new CustomEvent('kancil:model-change', {
        bubbles: true,
        detail: { model }
      }));
    }

    startSparks() {
      if (this.sparksActive || !this.sparksCanvas) return;
      this.sparksActive = true;
      const ctx = this.sparksCanvas.getContext('2d');
      if (!ctx) return;

      let w = 0, h = 0;
      const resize = () => {
        const rect = this.sparksCanvas.getBoundingClientRect();
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        w = rect.width;
        h = rect.height;
        this.sparksCanvas.width = Math.round(w * dpr);
        this.sparksCanvas.height = Math.round(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      };

      const spawn = (burst) => {
        return {
          x: Math.random() * w,
          y: burst ? h * (0.2 + Math.random() * 0.8) : h + 3,
          r: 0.9 + Math.random() * 1.2,
          vy: -(6 + Math.random() * 8),
          sway: (Math.random() - 0.5) * 12,
          phase: Math.random() * Math.PI * 2,
          life: burst ? Math.random() * 1.2 : 0,
          span: 2.2 + Math.random() * 2.2
        };
      };

      resize();
      this.sparks = [];
      for (let i = 0; i < 24; i++) {
        this.sparks.push(spawn(true));
      }

      let last = performance.now();
      const tick = (now) => {
        if (!this.sparksActive) return;
        const dt = Math.min(0.05, (now - last) / 1000);
        last = now;

        this.typingEnergy *= Math.exp(-dt / 0.8);
        const energy = this.typingEnergy;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#a78bfa';

        for (let i = 0; i < this.sparks.length; i++) {
          const p = this.sparks[i];
          p.life += dt * (1 + energy * 1.5);
          if (p.life >= p.span) {
            Object.assign(p, spawn(false));
          }

          p.y += p.vy * dt * (1 + energy * 0.8);
          if (p.y < -4) {
            p.y = h + 3;
            p.x = Math.random() * w;
          }

          const k = p.life / p.span;
          const twinkle = 0.6 + 0.4 * Math.sin(now / 180 + p.phase);
          const edge = Math.min(1, Math.max(0, p.y / 14), Math.max(0, (h - p.y) / 14));
          ctx.globalAlpha = Math.min(1, Math.sin(k * Math.PI) * (0.85 + energy * 0.3) * twinkle) * edge;

          ctx.beginPath();
          ctx.arc(
            p.x + Math.sin((now / 800) + p.phase) * p.sway,
            p.y,
            p.r * twinkle * (1 + energy * 0.3),
            0,
            Math.PI * 2
          );
          ctx.fill();
        }

        this.sparksRaf = requestAnimationFrame(tick);
      };

      this.sparksRaf = requestAnimationFrame(tick);
    }

    stopSparks() {
      this.sparksActive = false;
      if (this.sparksRaf) {
        cancelAnimationFrame(this.sparksRaf);
        this.sparksRaf = null;
      }
      if (this.sparksCanvas) {
        const ctx = this.sparksCanvas.getContext('2d');
        if (ctx) ctx.clearRect(0, 0, this.sparksCanvas.width, this.sparksCanvas.height);
      }
    }

    boostTypingSparks() {
      this.typingEnergy = Math.min(2.5, this.typingEnergy + 0.35);
    }

    addAttachment(fileName) {
      if (this.attachments.includes(fileName)) return;
      this.attachments.push(fileName);
      this.renderChips();
      this.updateArmedState();
    }

    removeAttachment(idx) {
      this.attachments.splice(idx, 1);
      this.renderChips();
      this.updateArmedState();
    }

    renderChips() {
      if (!this.chipsContainer) return;
      this.chipsContainer.innerHTML = '';
      if (this.attachments.length === 0) return;

      this.attachments.forEach((file, idx) => {
        const chip = document.createElement('span');
        chip.className = 'prompt-bar__chip';

        const svgNs = 'http://www.w3.org/2000/svg';
        const icon = document.createElementNS(svgNs, 'svg');
        for (const [k, v] of Object.entries({ width: '12', height: '12', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) {
          icon.setAttribute(k, v);
        }
        const pagePath = document.createElementNS(svgNs, 'path');
        pagePath.setAttribute('d', 'M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z');
        const fold = document.createElementNS(svgNs, 'polyline');
        fold.setAttribute('points', '14 2 14 8 20 8');
        icon.append(pagePath, fold);

        // The file name comes from the user's machine: text only, never markup.
        const chipName = document.createElement('span');
        chipName.className = 'prompt-bar__chip-name';
        chipName.textContent = file;

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'prompt-bar__chip-x';
        removeBtn.setAttribute('aria-label', 'Hapus ' + file);
        const xIcon = document.createElementNS(svgNs, 'svg');
        for (const [k, v] of Object.entries({ width: '10', height: '10', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2.5', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' })) {
          xIcon.setAttribute(k, v);
        }
        for (const [x1, y1, x2, y2] of [['18', '6', '6', '18'], ['6', '6', '18', '18']]) {
          const line = document.createElementNS(svgNs, 'line');
          line.setAttribute('x1', x1); line.setAttribute('y1', y1); line.setAttribute('x2', x2); line.setAttribute('y2', y2);
          xIcon.appendChild(line);
        }
        removeBtn.appendChild(xIcon);
        chip.append(icon, chipName, removeBtn);

        chip.querySelector('.prompt-bar__chip-x').addEventListener('click', (e) => {
          e.stopPropagation();
          this.removeAttachment(idx);
        });

        this.chipsContainer.appendChild(chip);
      });
    }

    toggleDictate() {
      this.isListening = !this.isListening;
      if (this.micBtn) {
        if (this.isListening) {
          this.micBtn.setAttribute('data-on', 'true');
          this.micBtn.innerHTML = `
            <span class="prompt-bar__eq" aria-hidden="true">
              <i></i><i></i><i></i>
            </span>
          `;
        } else {
          this.micBtn.removeAttribute('data-on');
          this.micBtn.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/>
              <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
              <line x1="12" y1="19" x2="12" y2="22"/>
            </svg>
          `;
        }
      }
    }

    focus() {
      if (this.textarea) this.textarea.focus();
    }

    getValue() {
      return this.textarea ? this.textarea.value : '';
    }

    setValue(val) {
      if (this.textarea) {
        this.textarea.value = val;
        this.adjustTextareaHeight();
        this.updateArmedState();
      }
    }

    clear() {
      this.setValue('');
      this.attachments = [];
      this.renderChips();
    }
  }

  // Global namespace & auto-initializer
  window.KancilPromptBar = {
    init: function (el, options) {
      if (!el) return null;
      if (el._kancilPromptBar) {
        if (options) {
          Object.assign(el._kancilPromptBar.options, options);
        }
        return el._kancilPromptBar;
      }
      const instance = new PromptBarInstance(el, options);
      el._kancilPromptBar = instance;
      return instance;
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-kancil-prompt-bar]').forEach(function (barEl) {
      window.KancilPromptBar.init(barEl);
    });
  });

})(window, document);
