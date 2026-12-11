/* Formulir siswa: daftar program menyesuaikan jenjang yang dipilih */
(function () {
  'use strict';
  var j = document.getElementById('jenjang'), p = document.getElementById('program_id');
  if (!j || !p) return;
  function filter() {
    Array.prototype.forEach.call(p.options, function (o) {
      if (!o.value) return;
      var ok = !j.value || o.dataset.jenjang === j.value;
      o.hidden = !ok;
      o.disabled = !ok;
    });
    if (p.selectedOptions[0] && p.selectedOptions[0].disabled) p.value = '';
  }
  j.addEventListener('change', filter);
  filter();
})();
