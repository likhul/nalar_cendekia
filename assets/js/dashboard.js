/* Grafik dashboard (Chart.js). Data dibaca dari JSON yang dibuat PHP. */
(function () {
  'use strict';
  var dataEl = document.getElementById('dashData');
  if (!dataEl || typeof Chart === 'undefined') return;
  var d = JSON.parse(dataEl.textContent), charts = [];
  var css = function (n) { return getComputedStyle(document.documentElement).getPropertyValue(n).trim(); };

  function build() {
    charts.forEach(function (c) { c.destroy(); });
    charts = [];
    Chart.defaults.color = css('--ink2');
    Chart.defaults.font.family = "'Nunito', sans-serif";
    var grid = css('--line');

    var c1 = document.getElementById('chartDaftar');
    if (c1) {
      charts.push(new Chart(c1, {
        type: 'line',
        data: { labels: d.bulan, datasets: [
          { label: 'Siswa terdaftar', data: d.siswa, borderColor: css('--blue'), backgroundColor: css('--blue-soft'), fill: true, tension: 0.3, pointRadius: 4 },
          { label: 'Calon siswa masuk', data: d.calon, borderColor: css('--gold'), backgroundColor: 'transparent', tension: 0.3, pointRadius: 4, borderDash: [6, 4] }
        ] },
        options: {
          responsive: true, maintainAspectRatio: false,
          scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: grid } }, x: { grid: { display: false } } },
          plugins: { legend: { position: 'bottom' } }
        }
      }));
    }

    var c2 = document.getElementById('chartLevel');
    if (c2) {
      var warna = { Bronze: '--bronze', Silver: '--silver', Gold: '--gold' };
      charts.push(new Chart(c2, {
        type: 'doughnut',
        data: { labels: d.level.labels, datasets: [{
          data: d.level.data,
          backgroundColor: d.level.labels.map(function (l) { return css(warna[l] || '--blue'); }),
          borderColor: css('--paper'), borderWidth: 3
        }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } }
      }));
    }
  }

  build();
  new MutationObserver(build).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
})();