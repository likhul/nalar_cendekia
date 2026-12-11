/* Modal tangani keluhan: isi data dari tombol yang diklik. */
(function () {
  'use strict';
  var m = document.getElementById('tanganiModal');
  if (!m) return;
  m.addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget, d = b && b.dataset;
    if (!d) return;
    document.getElementById('tgId').value = d.id;
    document.getElementById('tgNama').textContent = d.nama;
    document.getElementById('tgKat').textContent = d.kategori;
    document.getElementById('tgDesk').textContent = d.deskripsi;
    document.getElementById('tgStatus').value = d.status;
    document.getElementById('tgTl').value = d.tl;
  });
})();