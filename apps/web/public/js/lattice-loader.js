/**
 * LatticeLoader (React Bits vanilla JS port for RetazCTF)
 * Faithful implementation of lattice matrix pulse animation, check/cross morphing, and stopwatch timer.
 */
(function() {
  'use strict';

  var PATTERNS = {
    arrow: { 3: { cells: [1, 2, 3, 0, 1, 2, 1, 2, 3], loop: 7.2, scale: 1 } },
    dots: { 3: { cells: [0, 1, 2, 0, 1, 2, 0, 1, 2], loop: 3, scale: 2.4 } },
    ripple: { 3: { cells: [2, 1, 2, 1, 0, 1, 2, 1, 2], loop: 4.8, scale: 1.5 } },
    spiral: { 3: { cells: [0, 1, 2, 7, 8, 3, 6, 5, 4], loop: 9, scale: 1.2, lit: 0.35 } },
    orbit: {
      3: { cells: [0, 1, 2, 7, null, 3, 6, 5, 4], loop: 8, scale: 1.2 },
      4: { cells: [0, 1, 2, 3, 11, null, null, 4, 10, null, null, 5, 9, 8, 7, 6], loop: 6, scale: 1.2, lit: 0.45 }
    },
    snake: {
      3: { cells: [0, 1, 2, 5, 4, 3, 6, 7, 8], loop: 9, scale: 1, lit: 0.35 },
      4: { cells: [0, 1, 2, 3, 7, 6, 5, 4, 8, 9, 10, 11, 15, 14, 13, 12], loop: 16, scale: 1, lit: 0.25 }
    },
    sweep: { 4: { cells: [0, 1, 2, 3, 1, 2, 3, 4, 2, 3, 4, 5, 3, 4, 5, 6], loop: 5, scale: 1, lit: 0.45 } },
    spin: { 4: { cells: [0, 0, 1, 1, 0, 0, 1, 1, 3, 3, 2, 2, 3, 3, 2, 2], loop: 4, scale: 1.6, lit: 0.35 } },
    rain: { 4: { cells: [0, 2, 1, 3, 1, 3, 2, 4, 2, 4, 3, 5, 3, 5, 4, 6], loop: 4, scale: 1.2, lit: 0.35 } },
    pulse: { 4: { cells: [2, 1, 1, 2, 1, 0, 0, 1, 1, 0, 0, 1, 2, 1, 1, 2], loop: 2.4, scale: 2.5, lit: 0.45 } }
  };

  var DEFAULT_PATTERN = { 3: 'orbit', 4: 'sweep' };

  var MARKS = {
    3: { done: [2, 3, 5, 7], error: [0, 2, 4, 6, 8] },
    4: { done: [7, 8, 10, 13], error: [0, 3, 5, 6, 9, 10, 12, 15] }
  };

  function resolvePattern(pattern, grid) {
    if (typeof pattern === 'string') {
      var named = PATTERNS[pattern];
      return (named && named[grid]) || PATTERNS[DEFAULT_PATTERN[grid]][grid];
    }
    if (pattern && Array.isArray(pattern.cells)) {
      var cells = [];
      for (var i = 0; i < grid * grid; i++) {
        cells.push(pattern.cells[i] != null ? pattern.cells[i] : null);
      }
      var validCells = cells.filter(function(v) { return v != null; });
      var max = validCells.length > 0 ? Math.max.apply(Math, validCells) : 0;
      return {
        cells: cells,
        loop: pattern.loop != null ? pattern.loop : max + 4.2,
        scale: pattern.scale != null ? pattern.scale : 1,
        lit: pattern.lit != null ? pattern.lit : 0.62
      };
    }
    return PATTERNS[DEFAULT_PATTERN[grid]][grid];
  }

  function fmt(ds) {
    return ds < 600
      ? (ds / 10).toFixed(1) + 's'
      : Math.floor(ds / 600) + 'm ' + ((ds % 600) / 10).toFixed(1) + 's';
  }

  function spoken(ds) {
    return ds < 600
      ? (ds / 10).toFixed(1) + ' detik'
      : Math.floor(ds / 600) + ' menit ' + ((ds % 600) / 10).toFixed(1) + ' detik';
  }

  function KancilLatticeLoader(element, options) {
    options = options || {};
    this.el = typeof element === 'string' ? document.querySelector(element) : element;
    if (!this.el) return;

    this.options = {
      label: options.label || this.el.getAttribute('data-label') || 'Memproses',
      doneLabel: options.doneLabel || this.el.getAttribute('data-done-label') || 'Selesai dalam',
      errorLabel: options.errorLabel || this.el.getAttribute('data-error-label') || 'Gagal setelah',
      status: options.status || this.el.getAttribute('data-status') || 'working',
      pattern: options.pattern || this.el.getAttribute('data-pattern') || 'orbit',
      grid: parseInt(options.grid || this.el.getAttribute('data-grid') || 3, 10),
      shape: options.shape || this.el.getAttribute('data-shape') || 'round',
      color: options.color || this.el.getAttribute('data-color') || 'currentColor',
      doneColor: options.doneColor || this.el.getAttribute('data-done-color') || 'var(--lumut, #22c55e)',
      errorColor: options.errorColor || this.el.getAttribute('data-error-color') || 'var(--aksen, #ef4444)',
      cellSize: parseInt(options.cellSize || this.el.getAttribute('data-cell-size') || 6, 10),
      gap: parseInt(options.gap || this.el.getAttribute('data-gap') || 2, 10),
      fontSize: parseInt(options.fontSize || this.el.getAttribute('data-font-size') || 14, 10),
      step: parseInt(options.step || this.el.getAttribute('data-step') || 90, 10),
      idleOpacity: parseFloat(options.idleOpacity || this.el.getAttribute('data-idle-opacity') || 0.15),
      glow: options.glow !== undefined ? options.glow : this.el.hasAttribute('data-glow'),
      glowColor: options.glowColor || this.el.getAttribute('data-glow-color') || '',
      showTimer: options.showTimer !== undefined ? options.showTimer : this.el.getAttribute('data-show-timer') !== 'false',
      elapsed: options.elapsed !== undefined ? options.elapsed : (this.el.getAttribute('data-elapsed') ? parseFloat(this.el.getAttribute('data-elapsed')) : null)
    };

    this.n = this.options.grid === 4 ? 4 : 3;
    this.pat = resolvePattern(this.options.pattern, this.n);
    this.marks = MARKS[this.n];
    this.d = this.options.step * this.pat.scale;
    this.cycle = Math.round(this.pat.loop * this.d);

    this.ds = 0;
    this.timerId = null;
    this.startedAt = null;

    this.render();
    this.setStatus(this.options.status);
  }

  KancilLatticeLoader.prototype.render = function() {
    var self = this;
    var opts = this.options;
    var n = this.n;
    var pat = this.pat;

    this.el.className = 'lattice-loader ' + (this.el.className || '').replace(/lattice-loader\s*/g, '').trim();
    this.el.setAttribute('role', 'status');
    this.el.setAttribute('data-status', opts.status);
    this.el.setAttribute('data-shape', opts.shape);
    if (opts.glow) {
      this.el.setAttribute('data-glow', '');
    } else {
      this.el.removeAttribute('data-glow');
    }

    this.el.style.setProperty('--ll-n', n);
    this.el.style.setProperty('--ll-cell', opts.cellSize + 'px');
    this.el.style.setProperty('--ll-gap', opts.gap + 'px');
    this.el.style.setProperty('--ll-font', opts.fontSize + 'px');
    this.el.style.setProperty('--ll-color', opts.color);
    this.el.style.setProperty('--ll-mark', opts.status === 'error' ? opts.errorColor : opts.doneColor);
    this.el.style.setProperty('--ll-idle', opts.idleOpacity);
    this.el.style.setProperty('--ll-glow', opts.glowColor || opts.color);
    this.el.style.setProperty('--ll-mark-glow', opts.glowColor || (opts.status === 'error' ? opts.errorColor : opts.doneColor));
    this.el.style.setProperty('--ll-cycle', this.cycle + 'ms');

    // Build internal HTML if empty or needs structure
    var runCellsHtml = pat.cells.map(function(unit) {
      var isHole = unit == null;
      var litAttr = pat.lit && pat.lit !== 0.62 ? ' data-lit="' + Math.round(pat.lit * 100) + '"' : '';
      var delayStyle = !isHole ? ' style="animation-delay: ' + Math.round(unit * self.d) + 'ms;"' : '';
      var holeAttr = isHole ? ' data-hole' : '';
      return '<span class="lattice-loader__cell"' + holeAttr + litAttr + delayStyle + '></span>';
    }).join('');

    var markCellsHtml = pat.cells.map(function(_, i) {
      return '<span class="lattice-loader__cell" data-idx="' + i + '"></span>';
    }).join('');

    this.el.innerHTML =
      '<span class="lattice-loader__grid" aria-hidden="true">' +
        '<span class="lattice-loader__layer lattice-loader__run">' + runCellsHtml + '</span>' +
        '<span class="lattice-loader__layer lattice-loader__mark">' + markCellsHtml + '</span>' +
      '</span>' +
      '<span class="lattice-loader__label" aria-hidden="true">' +
        '<span class="lattice-loader__text lattice-loader__text--working" ' + (opts.status === 'working' ? 'data-active' : '') + '>' + opts.label + '</span>' +
        '<span class="lattice-loader__text lattice-loader__text--done" ' + (opts.status === 'done' ? 'data-active' : '') + '>' + opts.doneLabel + '</span>' +
        '<span class="lattice-loader__text lattice-loader__text--error" ' + (opts.status === 'error' ? 'data-active' : '') + '>' + opts.errorLabel + '</span>' +
      '</span>' +
      (opts.showTimer ? '<span class="lattice-loader__timer" aria-hidden="true">0.0s</span>' : '') +
      '<span class="lattice-loader__sr">' + opts.label + ', sedang berlangsung</span>';

    this.timerEl = this.el.querySelector('.lattice-loader__timer');
    this.srEl = this.el.querySelector('.lattice-loader__sr');
    this.markCells = this.el.querySelectorAll('.lattice-loader__mark .lattice-loader__cell');
    this.textWorking = this.el.querySelector('.lattice-loader__text--working');
    this.textDone = this.el.querySelector('.lattice-loader__text--done');
    this.textError = this.el.querySelector('.lattice-loader__text--error');
  };

  KancilLatticeLoader.prototype.paint = function(ds) {
    this.ds = ds;
    if (this.timerEl) {
      this.timerEl.textContent = fmt(ds);
    }
  };

  KancilLatticeLoader.prototype.setStatus = function(status) {
    var self = this;
    var opts = this.options;
    opts.status = status;
    this.el.setAttribute('data-status', status);

    // Update mark color property
    var markColor = status === 'error' ? opts.errorColor : opts.doneColor;
    this.el.style.setProperty('--ll-mark', markColor);
    this.el.style.setProperty('--ll-mark-glow', opts.glowColor || markColor);

    // Update active label text
    if (this.textWorking) this.textWorking.removeAttribute('data-active');
    if (this.textDone) this.textDone.removeAttribute('data-active');
    if (this.textError) this.textError.removeAttribute('data-active');

    if (status === 'working' && this.textWorking) this.textWorking.setAttribute('data-active', '');
    if (status === 'done' && this.textDone) this.textDone.setAttribute('data-active', '');
    if (status === 'error' && this.textError) this.textError.setAttribute('data-active', '');

    // Update mark cells (centang / silang)
    var markType = status === 'error' ? 'error' : 'done';
    var activeIndices = this.marks[markType] || [];
    if (this.markCells) {
      for (var i = 0; i < this.markCells.length; i++) {
        if (activeIndices.indexOf(i) !== -1) {
          this.markCells[i].setAttribute('data-on', '');
        } else {
          this.markCells[i].removeAttribute('data-on');
        }
      }
    }

    // Timer management
    if (this.timerId) {
      clearInterval(this.timerId);
      this.timerId = null;
    }

    if (opts.elapsed != null) {
      this.paint(Math.round(opts.elapsed * 10));
    } else if (status === 'working') {
      this.startedAt = performance.now();
      this.paint(0);
      this.timerId = setInterval(function() {
        var elapsedMs = performance.now() - self.startedAt;
        self.paint(Math.floor(elapsedMs / 100));
      }, 100);
    }

    // Screen reader announcement
    if (this.srEl) {
      if (status === 'working') {
        this.srEl.textContent = opts.label + ', sedang berlangsung';
      } else {
        var prefix = status === 'done' ? opts.doneLabel : opts.errorLabel;
        this.srEl.textContent = prefix + (opts.showTimer ? ' ' + spoken(this.ds) : '');
      }
    }
  };

  KancilLatticeLoader.prototype.destroy = function() {
    if (this.timerId) {
      clearInterval(this.timerId);
      this.timerId = null;
    }
  };

  // Global factory function
  window.KancilLatticeLoader = KancilLatticeLoader;
  window.createLatticeLoader = function(element, options) {
    return new KancilLatticeLoader(element, options);
  };

  // Auto initialize existing data-lattice-loader elements
  document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('[data-lattice-loader]').forEach(function(el) {
      if (!el._latticeLoader) {
        el._latticeLoader = new KancilLatticeLoader(el);
      }
    });
  });
})();

