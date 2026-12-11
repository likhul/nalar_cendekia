/* Interaksi umum: sidebar, tema, toast, konfirmasi, validasi, loading, filter tabel, fetch AJAX */
(function () {
  'use strict';
  var NC = (window.NC = window.NC || {});
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---- Sidebar responsif ---- */
  var sidebar = $('#sidebar'), backdrop = $('#sidebarBackdrop'), sbBtn = $('#sidebarToggle');
  function setSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('show', open);
    if (backdrop) backdrop.classList.toggle('show', open);
  }
  if (sbBtn) sbBtn.addEventListener('click', function () { setSidebar(!sidebar.classList.contains('show')); });
  if (backdrop) backdrop.addEventListener('click', function () { setSidebar(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setSidebar(false); });

  /* ---- Menjaga posisi scroll sidebar agar tidak reset ke atas saat berpindah halaman ---- */
  if (sidebar) {
    try {
      var savedScroll = sessionStorage.getItem('sidebar-scroll');
      if (savedScroll !== null) {
        sidebar.scrollTop = Number(savedScroll);
      } else {
        var activeItem = sidebar.querySelector('.nav-link-item.active');
        if (activeItem) {
          activeItem.scrollIntoView({ block: 'nearest' });
        }
      }
    } catch (e) {}

    sidebar.addEventListener('scroll', function () {
      try { sessionStorage.setItem('sidebar-scroll', sidebar.scrollTop); } catch (e) {}
    }, { passive: true });

    window.addEventListener('beforeunload', function () {
      try { sessionStorage.setItem('sidebar-scroll', sidebar.scrollTop); } catch (e) {}
    });
  }

  /* ---- Tema terang/gelap ---- */
  var themeBtn = $('#themeToggle');
  function paintThemeIcon() {
    if (!themeBtn) return;
    var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    themeBtn.innerHTML = '<i class="bi ' + (dark ? 'bi-sun' : 'bi-moon-stars') + '"></i>';
  }
  if (themeBtn) {
    paintThemeIcon();
    themeBtn.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-bs-theme', next);
      try { localStorage.setItem('nc-theme', next); } catch (e) {}
      paintThemeIcon();
    });
  }

  /* ---- Notifikasi (toast) ---- */
  NC.toast = function (message, type) {
    var stack = $('#toastStack');
    if (!stack) return;
    var map = { success: 'text-bg-success', danger: 'text-bg-danger', warning: 'text-bg-warning', info: 'text-bg-primary' };
    var el = document.createElement('div');
    el.className = 'toast align-items-center ' + (map[type] || map.success);
    el.setAttribute('role', 'status');
    el.innerHTML = '<div class="d-flex"><div class="toast-body"></div>' +
      '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button></div>';
    el.querySelector('.toast-body').textContent = message;
    stack.appendChild(el);
    var t = new bootstrap.Toast(el, { delay: 3500 });
    el.addEventListener('hidden.bs.toast', function () { el.remove(); });
    t.show();
  };
  var flash = $('#flashData');
  if (flash) NC.toast(flash.dataset.message, flash.dataset.type);

  /* ---- Loading indicator ---- */
  NC.showLoading = function () { var o = $('#loadingOverlay'); if (o) o.hidden = false; };
  NC.hideLoading = function () { var o = $('#loadingOverlay'); if (o) o.hidden = true; };
  window.addEventListener('pageshow', NC.hideLoading);

  /* ---- Modal konfirmasi: NC.confirm(pesan).then(function (ya) {...}) ---- */
  NC.confirm = function (message) {
    return new Promise(function (resolve) {
      var modalEl = $('#confirmModal');
      if (!modalEl) { resolve(window.confirm(message)); return; }
      var modal = bootstrap.Modal.getOrCreateInstance(modalEl), ok = false;
      $('#confirmMessage').textContent = message;
      $('#confirmOk').onclick = function () { ok = true; modal.hide(); };
      modalEl.addEventListener('hidden.bs.modal', function () { resolve(ok); }, { once: true });
      modal.show();
    });
  };

  /* ---- Submit form: validasi, konfirmasi hapus, loading ---- */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!(f instanceof HTMLFormElement)) return;
    if (f.classList.contains('needs-validation') && !f.checkValidity()) {
      e.preventDefault();
      e.stopPropagation();
      f.classList.add('was-validated');
      var bad = f.querySelector(':invalid');
      if (bad) bad.focus();
      return;
    }
    if (f.dataset.confirm && f.dataset.confirmed !== '1') {
      e.preventDefault();
      NC.confirm(f.dataset.confirm).then(function (yes) {
        if (!yes) return;
        f.dataset.confirmed = '1';
        if (f.hasAttribute('data-loading')) NC.showLoading();
        f.submit();
      });
      return;
    }
    if (f.hasAttribute('data-loading')) {
      NC.showLoading();
      $$('button[type="submit"]', f).forEach(function (b) { setTimeout(function () { b.disabled = true; }, 0); });
    }
  });

  /* ---- Pencarian dan filter tabel di sisi klien ----
     <input data-filter-table="#tabel">                   -> cari teks di semua kolom
     <select data-filter-table="#tabel" data-col="3">     -> cocokkan isi kolom ke-3 (mulai 0) */
  function applyFilters(sel) {
    var table = $(sel);
    if (!table) return;
    var ctrls = $$('[data-filter-table="' + sel + '"]');
    $$('tbody tr', table).forEach(function (tr) {
      var show = ctrls.every(function (c) {
        var v = c.value.trim().toLowerCase();
        if (v === '') return true;
        if (c.dataset.col !== undefined) {
          var cell = tr.children[Number(c.dataset.col)];
          return cell && cell.textContent.trim().toLowerCase() === v;
        }
        return tr.textContent.toLowerCase().indexOf(v) !== -1;
      });
      tr.hidden = !show;
    });
  }
  document.addEventListener('input', function (e) {
    var sel = e.target.dataset && e.target.dataset.filterTable;
    if (sel) applyFilters(sel);
  });
  document.addEventListener('change', function (e) {
    var sel = e.target.dataset && e.target.dataset.filterTable;
    if (sel && e.target.tagName === 'SELECT') applyFilters(sel);
  });

  /* ---- AJAX: NC.fetchJson(url, {method, data}) -> Promise<objek JSON> ----
     Token CSRF dan header AJAX ditambahkan otomatis. data berupa objek biasa atau FormData. */
  NC.fetchJson = function (url, opts) {
    opts = opts || {};
    var meta = $('meta[name="csrf-token"]');
    var headers = { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': meta ? meta.content : '' };
    var body = null;
    if (opts.data instanceof FormData) {
      body = opts.data;
    } else if (opts.data) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(opts.data);
    }
    return fetch(url, { method: opts.method || (body ? 'POST' : 'GET'), headers: headers, body: body, credentials: 'same-origin' })
      .then(function (r) {
        return r.json().catch(function () { return { ok: false, message: 'Respons server tidak valid.' }; })
          .then(function (j) { if (!r.ok && j.ok !== false) j.ok = false; return j; });
      })
      .catch(function () { return { ok: false, message: 'Tidak dapat terhubung ke server.' }; });
  };
})();
