/* Form touchpoint: pilihan siswa/calon dan kategori keluhan muncul sesuai pilihan. */
(function () {
  'use strict';
  var form = document.querySelector('#tpModal form');
  if (!form) return;
  var radios = form.querySelectorAll('input[name="subjek"]'), jenis = document.getElementById('tpJenis'), kat = document.getElementById('tpKategoriWrap');
  function subjek() { return form.querySelector('input[name="subjek"]:checked').value; }
  function update() {
    Array.prototype.forEach.call(form.querySelectorAll('[data-subjek]'), function (el) {
      var aktif = el.dataset.subjek === subjek();
      el.hidden = !aktif;
      var sel = el.querySelector('select'); if (sel) { sel.required = aktif; if (!aktif) sel.value = ''; }
    });
    kat.hidden = !(jenis.value === 'Keluhan' && subjek() === 'siswa');
  }
  Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', update); });
  jenis.addEventListener('change', update);
  update();
  if (new URLSearchParams(location.search).get('buka') === '1') { new bootstrap.Modal(document.getElementById('tpModal')).show(); }
})();