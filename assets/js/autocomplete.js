/**
 * Nalar Cendekia CRM — Smart Autocomplete Text Input
 *
 * Menggantikan elemen <select> yang kaku (siswa, tentor, mapel) menjadi
 * input teks pencarian langsung (autocomplete).
 * Pengguna cukup mengetik satu atau beberapa abjad/huruf, saran nama
 * langsung muncul dan bisa dipilih secara instan.
 */
(function () {
  'use strict';

  // Target select yang otomatis diubah jadi autocomplete text input
  var TARGET_SELECTORS = [
    'select.ts-select',
    'select.ac-select',
    'select[data-autocomplete]',
    'select[name="pelanggan_id"]',
    'select[name="pendaftaran_id"]',
    'select[name="tentor_id"]',
    'select[name="mata_pelajaran_id"]',
    'select[name="membership_id"]',
    '#tbPendaftaran',
    '#tbMapel',
    '#pelanggan_id',
    '#selectKelas'
  ];

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function highlightMatch(text, query) {
    if (!query) return escapeHtml(text);
    var safeText = escapeHtml(text);
    var q = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    var reg = new RegExp('(' + q + ')', 'gi');
    return safeText.replace(reg, '<span class="nc-ac-highlight">$1</span>');
  }

  function convertSelectToAutocomplete(selectEl) {
    if (!selectEl || selectEl.dataset.acInit === '1') return;
    if (selectEl.classList.contains('no-ac') || selectEl.hasAttribute('data-no-ac')) return;

    selectEl.dataset.acInit = '1';

    // Ambil placeholder dari opsi pertama kosong jika ada
    var firstOpt = selectEl.querySelector('option[value=""]');
    var placeholderText = selectEl.getAttribute('placeholder') || '';
    if (!placeholderText && firstOpt) {
      placeholderText = firstOpt.textContent.replace(/^—\s*/, '').replace(/\s*—$/, '').trim();
    }
    if (!placeholderText) {
      var name = selectEl.name || selectEl.id || '';
      if (name.indexOf('pelanggan') !== -1 || name.indexOf('pendaftaran') !== -1) {
        placeholderText = 'Ketik nama siswa...';
      } else if (name.indexOf('tentor') !== -1) {
        placeholderText = 'Ketik nama tentor...';
      } else if (name.indexOf('mapel') !== -1) {
        placeholderText = 'Ketik mata pelajaran...';
      } else {
        placeholderText = 'Ketik untuk mencari...';
      }
    }

    // Buat wrapper & elemen input autocomplete
    var wrap = document.createElement('div');
    wrap.className = 'nc-ac-wrap position-relative';

    var group = document.createElement('div');
    group.className = 'input-group';

    var iconSpan = document.createElement('span');
    iconSpan.className = 'input-group-text bg-transparent text-muted nc-ac-icon';
    iconSpan.innerHTML = '<i class="bi bi-search"></i>';

    var input = document.createElement('input');
    input.type = 'text';
    input.className = selectEl.className.replace(/\b(form-select|ts-select|ac-select)\b/g, '') + ' form-control nc-ac-input';
    input.placeholder = placeholderText;
    input.autocomplete = 'off';
    input.spellcheck = false;

    // Jika select asli disabled / required
    if (selectEl.disabled) input.disabled = true;
    if (selectEl.required) {
      input.required = true;
      selectEl.required = false; // Hindari browser "An invalid form control is not focusable"
      selectEl.dataset.wasRequired = '1';
    }

    // Tombol clear "x"
    var clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'btn btn-outline-secondary nc-ac-clear-btn';
    clearBtn.innerHTML = '&times;';
    clearBtn.style.display = 'none';

    group.appendChild(iconSpan);
    group.appendChild(input);
    group.appendChild(clearBtn);

    // Dropdown list saran
    var menu = document.createElement('div');
    menu.className = 'nc-ac-menu shadow-lg';
    menu.style.display = 'none';

    wrap.appendChild(group);
    wrap.appendChild(menu);

    // Sembunyikan select asli dan pasang wrapper
    selectEl.style.display = 'none';
    selectEl.parentNode.insertBefore(wrap, selectEl.nextSibling);

    // Sinkronisasi teks awal jika sudah ada opsi terpilih
    function syncInitialText() {
      var selOpt = selectEl.selectedOptions[0];
      if (selOpt && selOpt.value !== '') {
        input.value = selOpt.textContent.trim();
        clearBtn.style.display = '';
      } else {
        input.value = '';
        clearBtn.style.display = 'none';
      }
    }
    syncInitialText();

    var activeIndex = -1;
    var currentMatches = [];

    function getOptionsData() {
      var opts = [];
      var optionElements = selectEl.querySelectorAll('option');
      optionElements.forEach(function (opt) {
        if (opt.value === '' && opt.textContent.indexOf('—') !== -1) return;
        opts.push({
          value: opt.value,
          text: opt.textContent.trim(),
          subtext: opt.dataset.subtext || '',
          disabled: opt.disabled
        });
      });
      return opts;
    }

    function renderMatches(query) {
      var q = (query || '').trim().toLowerCase();
      var allOpts = getOptionsData();

      if (allOpts.length === 0) {
        menu.innerHTML = '<div class="nc-ac-empty text-muted small p-2 text-center"><i class="bi bi-info-circle me-1"></i>Pilihan belum tersedia</div>';
        menu.style.display = 'block';
        return;
      }

      currentMatches = allOpts.filter(function (item) {
        if (!q) return true;
        return item.text.toLowerCase().indexOf(q) !== -1;
      });

      if (currentMatches.length === 0) {
        menu.innerHTML = '<div class="nc-ac-empty text-muted small p-2 text-center"><i class="bi bi-search me-1"></i>Tidak ada nama yang cocok dengan "<strong>' + escapeHtml(query) + '</strong>"</div>';
        menu.style.display = 'block';
        return;
      }

      var html = '';
      currentMatches.forEach(function (item, idx) {
        var isSelected = (selectEl.value === item.value);
        html += '<div class="nc-ac-item ' + (isSelected ? 'active' : '') + '" data-idx="' + idx + '">';
        html += '  <div class="nc-ac-title">' + highlightMatch(item.text, q) + '</div>';
        if (item.subtext) {
          html += '  <div class="nc-ac-sub small text-muted">' + escapeHtml(item.subtext) + '</div>';
        }
        html += '</div>';
      });

      menu.innerHTML = html;
      menu.style.display = 'block';
      activeIndex = -1;
    }

    function selectMatch(item) {
      if (!item) return;
      input.value = item.text;
      selectEl.value = item.value;
      clearBtn.style.display = '';
      menu.style.display = 'none';
      input.classList.remove('is-invalid');

      // Trigger event change asli pada select
      var evt = new Event('change', { bubbles: true });
      selectEl.dispatchEvent(evt);
    }

    // Input events
    input.addEventListener('focus', function () {
      if (input.disabled) return;
      renderMatches(input.value);
    });

    input.addEventListener('input', function () {
      clearBtn.style.display = input.value ? '' : 'none';
      renderMatches(input.value);
      // Jika input dikosongkan user
      if (input.value === '') {
        selectEl.value = '';
        var evt = new Event('change', { bubbles: true });
        selectEl.dispatchEvent(evt);
      }
    });

    // Keyboard navigation
    input.addEventListener('keydown', function (e) {
      var items = menu.querySelectorAll('.nc-ac-item');
      if (menu.style.display === 'none' || items.length === 0) {
        if (e.key === 'ArrowDown') {
          renderMatches(input.value);
        }
        return;
      }

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIndex = (activeIndex + 1) % items.length;
        updateActiveItem(items);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIndex = (activeIndex - 1 + items.length) % items.length;
        updateActiveItem(items);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (activeIndex >= 0 && currentMatches[activeIndex]) {
          selectMatch(currentMatches[activeIndex]);
        } else if (currentMatches.length > 0) {
          selectMatch(currentMatches[0]);
        }
      } else if (e.key === 'Escape') {
        menu.style.display = 'none';
      }
    });

    function updateActiveItem(items) {
      items.forEach(function (el, i) {
        if (i === activeIndex) {
          el.classList.add('focused');
          el.scrollIntoView({ block: 'nearest' });
        } else {
          el.classList.remove('focused');
        }
      });
    }

    // Klik item saran
    menu.addEventListener('mousedown', function (e) {
      e.preventDefault(); // cegah input blur sebelum klik terproses
      var itemEl = e.target.closest('.nc-ac-item');
      if (!itemEl) return;
      var idx = parseInt(itemEl.dataset.idx, 10);
      if (currentMatches[idx]) {
        selectMatch(currentMatches[idx]);
      }
    });

    // Tombol clear
    clearBtn.addEventListener('click', function () {
      input.value = '';
      selectEl.value = '';
      clearBtn.style.display = 'none';
      menu.style.display = 'none';
      input.focus();
      var evt = new Event('change', { bubbles: true });
      selectEl.dispatchEvent(evt);
    });

    // Tutup dropdown saat klik di luar
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) {
        menu.style.display = 'none';
        // Validasi: jika teks input tidak cocok sama sekali dengan pilihan
        if (input.value && selectEl.value === '') {
          var matched = getOptionsData().find(function (o) {
            return o.text.toLowerCase() === input.value.trim().toLowerCase();
          });
          if (matched) {
            selectMatch(matched);
          } else {
            input.value = '';
            clearBtn.style.display = 'none';
          }
        }
      }
    });

    // Observer: Sinkronisasi jika options atau atribut select berubah secara dinamis oleh JS
    if (typeof MutationObserver !== 'undefined') {
      var obs = new MutationObserver(function () {
        input.disabled = selectEl.disabled;
        var fo = selectEl.querySelector('option[value=""]');
        if (selectEl.disabled) {
          input.value = '';
          clearBtn.style.display = 'none';
          if (fo) {
            input.placeholder = fo.textContent.replace(/^—\s*/, '').replace(/\s*—$/, '').trim();
          }
        } else {
          if (fo && fo.textContent) {
            var pt = fo.textContent.replace(/^—\s*/, '').replace(/\s*—$/, '').trim();
            if (pt) input.placeholder = 'Ketik nama / ' + pt.toLowerCase();
          }
          syncInitialText();
        }
      });
      obs.observe(selectEl, { childList: true, attributes: true, attributeFilter: ['disabled'] });
    }

    // Ekspos method sync
    selectEl._ncSyncAutocomplete = syncInitialText;
  }

  function initAll(root) {
    var container = root || document;
    TARGET_SELECTORS.forEach(function (sel) {
      var elements = container.querySelectorAll(sel);
      elements.forEach(function (el) {
        convertSelectToAutocomplete(el);
      });
    });
  }

  // Hook bootstrap modal show agar input siap saat modal terbuka
  document.addEventListener('shown.bs.modal', function (e) {
    initAll(e.target);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }

  window.ncInitAutocomplete = initAll;
})();
