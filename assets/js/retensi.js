/* Modal retensi: isi id dan nama siswa dari tombol yang diklik. */
(function () {
  'use strict';
  function bind(modalId, idField, namaField) {
    var m = document.getElementById(modalId);
    if (!m) return;
    m.addEventListener('show.bs.modal', function (e) {
      var b = e.relatedTarget;
      if (!b) return;
      document.getElementById(idField).value = b.dataset.id;
      document.getElementById(namaField).textContent = b.dataset.nama;
    });
  }
  bind('tlModal', 'tlId', 'tlNama');
  bind('berhentiModal', 'bhId', 'bhNama');
})();