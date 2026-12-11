/* Modal catat pembayaran: isi data tagihan dan beri tahu apakah pembayaran akan tepat waktu. */
(function () {
  'use strict';
  var modal = document.getElementById('bayarModal');
  if (!modal) return;
  var tgl = document.getElementById('tanggal_bayar'), info = document.getElementById('bayarInfo');
  var tempo = '', member = '0';
  function hint() {
    var tepat = tgl.value && tgl.value <= tempo;
    info.className = 'small ' + (tepat ? 'text-success' : 'text-danger');
    info.textContent = tepat ? (member === '1' ? 'Tepat waktu: member mendapat poin pembayaran.' : 'Tepat waktu (bukan member aktif, tanpa poin).')
                             : 'Melewati jatuh tempo: tidak mendapat poin.';
  }
  modal.addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget;
    if (!b) return;
    document.getElementById('bayarId').value = b.dataset.id;
    document.getElementById('bayarNama').textContent = b.dataset.nama;
    document.getElementById('bayarJumlah').textContent = b.dataset.jumlah;
    document.getElementById('bayarTempo').textContent = b.dataset.tempo;
    tempo = b.dataset.tempo; member = b.dataset.member;
    hint();
  });
  tgl.addEventListener('change', hint);
})();
