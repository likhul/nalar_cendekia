/* Scan QR kartu member (jsQR) + pencarian nomor manual + pencatatan presensi hadir (AJAX). */
(function () {
  'use strict';
  var base = document.querySelector('meta[name="base-url"]').content;
  var video = document.getElementById('video'), canvas = document.getElementById('scanCanvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
  var box = document.getElementById('scanBox'), info = document.getElementById('kameraInfo');
  var btnStart = document.getElementById('btnKamera'), btnStop = document.getElementById('btnStop');
  var hasil = document.getElementById('hasil'), stream = null, raf = 0, terakhir = '', waktuTerakhir = 0, metode = 'manual';

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
  function pill(text, cls) { return el('span', 'pill ' + (cls || ''), text); }

  function tampil(m) {
    hasil.innerHTML = '';
    var w = el('div', 'hasil-kartu');
    w.appendChild(el('div', 'nama', m.nama));
    var baris = el('div', 'd-flex flex-wrap gap-2 align-items-center');
    baris.appendChild(pill(m.level, m.level.toLowerCase()));
    baris.appendChild(el('span', 'fw-bold', m.nomor));
    baris.appendChild(pill(m.status_member === 'aktif' ? 'Member aktif' : 'Member nonaktif', m.status_member === 'aktif' ? 'good' : 'bad'));
    w.appendChild(baris);
    w.appendChild(el('div', 'small text-muted', 'Jenjang ' + m.jenjang + ' \u00b7 saldo ' + m.saldo + ' poin \u00b7 pembayaran bulan ini: ' + m.pembayaran));

    if (m.status_siswa !== 'aktif') {
      w.appendChild(el('div', 'alert alert-danger small mb-0', 'Siswa berstatus tidak aktif. Presensi tidak dapat dicatat.'));
    } else if (m.presensi_hari_ini) {
      w.appendChild(el('div', 'alert alert-info small mb-0', 'Presensi hari ini sudah tercatat: ' + m.presensi_hari_ini + '.'));
    } else {
      var b = el('button', 'btn btn-primary', 'Catat hadir');
      b.type = 'button';
      b.addEventListener('click', function () { catat(m, b); });
      w.appendChild(b);
      if (m.status_member === 'aktif') w.appendChild(el('div', 'small text-muted', 'Member aktif mendapat ' + m.poin_hadir + ' poin.'));
    }
    hasil.appendChild(w);
  }

  function pesan(teks, cls) { hasil.innerHTML = ''; hasil.appendChild(el('div', 'alert alert-' + cls + ' small mb-0', teks)); }

  function playBeep() {
    try {
      var actx = new (window.AudioContext || window.webkitAudioContext)();
      var osc = actx.createOscillator();
      var gain = actx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(880, actx.currentTime);
      gain.gain.setValueAtTime(0.15, actx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, actx.currentTime + 0.15);
      osc.connect(gain);
      gain.connect(actx.destination);
      osc.start();
      osc.stop(actx.currentTime + 0.15);
    } catch (e) {}
  }

  function cari(nomor) {
    NC.showLoading();
    NC.fetchJson(base + '/scan/index.php?cari=' + encodeURIComponent(nomor)).then(function (j) {
      NC.hideLoading();
      if (j.ok) {
        playBeep();
        tampil(j.member);
        var autoHadir = document.getElementById('autoHadir');
        if (autoHadir && autoHadir.checked && !j.member.presensi_hari_ini && j.member.status_siswa === 'aktif') {
          catat(j.member, null);
        }
      } else {
        pesan(j.message || 'Member tidak ditemukan.', 'warning');
        NC.toast(j.message || 'Member tidak ditemukan.', 'warning');
      }
    });
  }

  function catat(m, tombol) {
    if (tombol) tombol.disabled = true;
    var fd = new FormData();
    fd.append('aksi', 'presensi'); fd.append('pelanggan_id', m.pelanggan_id); fd.append('status', 'hadir'); fd.append('metode', metode);
    NC.fetchJson(base + '/aktivitas/proses.php', { method: 'POST', data: fd }).then(function (j) {
      NC.toast(j.message || 'Terjadi kesalahan.', j.ok ? 'success' : 'danger');
      cari(m.nomor);
    });
  }

  document.getElementById('formManual').addEventListener('submit', function (e) {
    e.preventDefault();
    var v = document.getElementById('nomorManual').value.trim();
    if (v) { metode = 'manual'; cari(v); }
  });

  /* ---- Kamera ---- */
  function loop() {
    if (video.readyState === video.HAVE_ENOUGH_DATA) {
      canvas.width = video.videoWidth; canvas.height = video.videoHeight;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
      var kode = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
      var now = Date.now();
      if (kode && kode.data && (kode.data !== terakhir || now - waktuTerakhir > 4000)) {
        terakhir = kode.data; waktuTerakhir = now; metode = 'scan';
        document.getElementById('nomorManual').value = kode.data;
        cari(kode.data);
      }
    }
    raf = requestAnimationFrame(loop);
  }
  function stop() {
    cancelAnimationFrame(raf);
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    stream = null; box.hidden = true; btnStop.hidden = true; btnStart.hidden = false;
    info.textContent = 'Kamera dihentikan.';
  }
  btnStop.addEventListener('click', stop);
  btnStart.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      info.className = 'alert alert-warning small';
      info.textContent = 'Browser ini tidak mendukung kamera (atau halaman tidak dibuka lewat localhost/HTTPS). Gunakan input nomor member.';
      return;
    }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; video.play();
      box.hidden = false; btnStop.hidden = false; btnStart.hidden = true;
      info.className = 'alert alert-secondary small'; info.textContent = 'Arahkan QR Code pada kartu ke kamera.';
      raf = requestAnimationFrame(loop);
    }).catch(function () {
      info.className = 'alert alert-warning small';
      info.textContent = 'Kamera tidak dapat diakses (izin ditolak atau tidak ada kamera). Gunakan input nomor member.';
    });
  });
  window.addEventListener('pagehide', stop);
})();
