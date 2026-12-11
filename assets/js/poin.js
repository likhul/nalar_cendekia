/* Form poin: menampilkan saldo member terpilih dan membatasi jumlah penukaran. */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('.form-poin'), function (form) {
    var sel = form.querySelector('[data-saldo-select]'), jml = form.querySelector('[data-jumlah]'), info = form.querySelector('[data-saldo-info]');
    var tukar = form.querySelector('input[name="aksi"]').value === 'tukar';
    function update() {
      var o = sel.selectedOptions[0];
      if (!o || !o.dataset.saldo) return;
      var saldo = parseInt(o.dataset.saldo, 10);
      if (tukar) { jml.max = saldo; info.textContent = 'Saldo tersedia: ' + saldo + ' poin.'; }
      else { info.textContent = 'Saldo saat ini: ' + saldo + ' poin. Isi angka negatif untuk mengurangi.'; }
    }
    sel.addEventListener('change', update);
    update();
  });
})();
