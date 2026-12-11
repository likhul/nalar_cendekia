/* Membuat QR Code (SVG) dari atribut data-qr memakai library qrcode-generator (assets/js/vendor/qrcode.js). */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('[data-qr]'), function (el) {
    if (typeof qrcode === 'undefined') { el.textContent = el.dataset.qr; return; }
    var qr = qrcode(0, 'M');
    qr.addData(el.dataset.qr);
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
  });
})();
