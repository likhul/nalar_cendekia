/* Formulir calon siswa: kolom "direkomendasikan oleh" hanya muncul untuk sumber Referral */
(function () {
  'use strict';
  var s = document.getElementById('sumber'), g = document.getElementById('grupPemberi');
  if (!s || !g) return;
  function toggle() { g.hidden = s.value !== 'Referral'; }
  s.addEventListener('change', toggle);
  toggle();
})();
