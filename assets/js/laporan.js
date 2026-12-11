/**
 * laporan.js — Chart.js interaktif untuk halaman Laporan Nalar Cendekia CRM
 * Semua chart dibuat sesuai tema CSS (light/dark) dan data dari PHP JSON.
 */
(function () {
  'use strict';

  /* ── Helpers ── */
  const style = getComputedStyle(document.documentElement);
  const css   = (v) => style.getPropertyValue(v).trim();
  const dark  = () => document.documentElement.getAttribute('data-bs-theme') === 'dark';

  function themeColors() {
    return {
      blue   : css('--blue'),
      leaf   : css('--leaf'),
      coral  : css('--coral'),
      sun    : css('--sun'),
      muted  : css('--muted'),
      ink    : css('--ink'),
      ink2   : css('--ink2'),
      paper  : css('--paper'),
      paper2 : css('--paper2'),
      line   : css('--line'),
    };
  }

  function globalDefaults(c) {
    Chart.defaults.color  = c.ink2;
    Chart.defaults.borderColor = c.line;
    Chart.defaults.font.family = "'Nunito', 'Segoe UI', system-ui, sans-serif";
    Chart.defaults.font.size   = 12;
    Chart.defaults.font.weight = '700';
  }

  function gridOpts(c) {
    return { color: c.line, drawBorder: false };
  }

  function tooltipOpts() {
    return {
      backgroundColor: dark() ? '#1C2A42' : '#fff',
      titleColor: dark() ? '#EAF0FB' : '#1B2A41',
      bodyColor : dark() ? '#B4C0D6' : '#46566F',
      borderColor: dark() ? '#2B3B57' : '#D3DDEB',
      borderWidth: 1,
      cornerRadius: 10,
      padding: 10,
    };
  }

  /* ── Load data dari PHP ── */
  const dataEl = document.getElementById('chartData');
  if (!dataEl) return;
  const D = JSON.parse(dataEl.textContent);

  /* ── Init ── */
  function init() {
    const c = themeColors();
    globalDefaults(c);

    // Grafik Tren Pendapatan (Keuangan)
    buildTren(c);
    // Grafik Presensi 6 Bulan
    buildPresensi(c);
    // Grafik Akuisisi
    buildAkuisisi(c);
    // Grafik Retensi (donut)
    buildRetensi(c);
    // Grafik Winback Tren
    buildWinback(c);
    // Grafik Level Member (donut)
    buildMemLevel(c);
  }

  /* ── Tren Pendapatan 12 Bulan ── */
  function buildTren(c) {
    const el = document.getElementById('chartTren');
    if (!el || !D.tren) return;
    new Chart(el, {
      type: 'bar',
      data: {
        labels: D.tren.labels,
        datasets: [{
          label: 'Pendapatan (Rp)',
          data: D.tren.values,
          backgroundColor: c.blue + '33',
          borderColor: c.blue,
          borderWidth: 2,
          borderRadius: 8,
          borderSkipped: false,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            ...tooltipOpts(),
            callbacks: {
              label: (ctx) => ' Rp' + ctx.raw.toLocaleString('id-ID'),
            }
          }
        },
        scales: {
          x: { grid: { display: false }, ticks: { color: c.ink2 } },
          y: {
            grid: gridOpts(c),
            ticks: {
              color: c.ink2,
              callback: (v) => 'Rp' + (v >= 1000000 ? (v/1000000).toFixed(1)+'jt' : v.toLocaleString('id-ID')),
            }
          }
        }
      }
    });
  }

  /* ── Presensi 6 Bulan ── */
  function buildPresensi(c) {
    const el = document.getElementById('chartPresensi');
    if (!el || !D.pres6) return;
    new Chart(el, {
      type: 'line',
      data: {
        labels: D.pres6.labels,
        datasets: [
          {
            label: 'Hadir', data: D.pres6.hadir,
            borderColor: c.leaf, backgroundColor: c.leaf + '22',
            borderWidth: 2.5, pointRadius: 5, pointBackgroundColor: c.leaf,
            tension: 0.35, fill: true,
          },
          {
            label: 'Alpa', data: D.pres6.alpa,
            borderColor: c.coral, backgroundColor: c.coral + '22',
            borderWidth: 2.5, pointRadius: 5, pointBackgroundColor: c.coral,
            tension: 0.35, fill: true,
          }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: 'top' }, tooltip: tooltipOpts() },
        scales: {
          x: { grid: { display: false }, ticks: { color: c.ink2 } },
          y: { grid: gridOpts(c), ticks: { color: c.ink2 }, beginAtZero: true }
        }
      }
    });
  }

  /* ── Akuisisi 6 Bulan ── */
  function buildAkuisisi(c) {
    const el = document.getElementById('chartAkuisisi');
    if (!el || !D.aku) return;
    new Chart(el, {
      type: 'bar',
      data: {
        labels: D.aku.labels,
        datasets: [
          {
            label: 'Leads Masuk', data: D.aku.leads,
            backgroundColor: c.blue + '44', borderColor: c.blue,
            borderWidth: 2, borderRadius: 6, borderSkipped: false,
          },
          {
            label: 'Siswa Baru', data: D.aku.siswa,
            backgroundColor: c.leaf + '55', borderColor: c.leaf,
            borderWidth: 2, borderRadius: 6, borderSkipped: false,
          }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: 'top' }, tooltip: tooltipOpts() },
        scales: {
          x: { grid: { display: false }, ticks: { color: c.ink2 } },
          y: { grid: gridOpts(c), ticks: { color: c.ink2, stepSize: 1 }, beginAtZero: true }
        }
      }
    });
  }

  /* ── Retensi Donut ── */
  function buildRetensi(c) {
    const el = document.getElementById('chartRetensi');
    if (!el || !D.ret) return;
    new Chart(el, {
      type: 'doughnut',
      data: {
        labels: ['Aman', 'Perlu Perhatian', 'Berisiko'],
        datasets: [{
          data: [D.ret.aman, D.ret.perhatian, D.ret.berisiko],
          backgroundColor: [c.leaf + 'CC', c.sun + 'CC', c.coral + 'CC'],
          borderColor: [c.leaf, c.sun, c.coral],
          borderWidth: 2,
          hoverOffset: 8,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
          legend: { position: 'bottom' },
          tooltip: tooltipOpts(),
        }
      }
    });
  }

  /* ── Winback Tren 6 Bulan ── */
  function buildWinback(c) {
    const el = document.getElementById('chartWinback');
    if (!el || !D.wb) return;
    new Chart(el, {
      type: 'bar',
      data: {
        labels: D.wb.labels,
        datasets: [{
          label: 'Siswa Keluar',
          data: D.wb.values,
          backgroundColor: c.coral + '44',
          borderColor: c.coral,
          borderWidth: 2,
          borderRadius: 8,
          borderSkipped: false,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: tooltipOpts() },
        scales: {
          x: { grid: { display: false }, ticks: { color: c.ink2 } },
          y: { grid: gridOpts(c), ticks: { color: c.ink2, stepSize: 1 }, beginAtZero: true }
        }
      }
    });
  }

  /* ── Level Member Donut ── */
  function buildMemLevel(c) {
    const el = document.getElementById('chartMemLevel');
    if (!el || !D.memLevel) return;
    new Chart(el, {
      type: 'doughnut',
      data: {
        labels: D.memLevel.labels,
        datasets: [{
          data: D.memLevel.data,
          backgroundColor: ['#B87333CC', '#8793AACC', '#D9A400CC'],
          borderColor: ['#B87333', '#8793AA', '#D9A400'],
          borderWidth: 2,
          hoverOffset: 8,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        cutout: '60%',
        plugins: { legend: { position: 'bottom' }, tooltip: tooltipOpts() }
      }
    });
  }

  /* ── Search filter tabel ── */
  function initSearch(inputId, tableId) {
    const inp = document.getElementById(inputId);
    const tbl = document.getElementById(tableId);
    if (!inp || !tbl) return;
    inp.addEventListener('input', () => {
      const q = inp.value.toLowerCase();
      tbl.querySelectorAll('tbody tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    init();
    initSearch('searchKeu',  'tblKeuangan');
    initSearch('searchPres', 'tblPresensi');

    // Simpan tab aktif pada form filter
    document.querySelectorAll('.tab-nav-item').forEach(a => {
      a.addEventListener('click', () => {
        const key = a.getAttribute('href').match(/tab=([^&]+)/)?.[1];
        const hidden = document.getElementById('tabHidden');
        if (key && hidden) hidden.value = key;
      });
    });

    // Tombol Cetak
    const btnCetak = document.getElementById('btnCetakLaporan');
    if (btnCetak) btnCetak.addEventListener('click', () => window.print());

    // Re-init charts saat dark mode toggle
    const observer = new MutationObserver(() => {
      Chart.instances && Object.values(Chart.instances).forEach(ch => ch.destroy());
      init();
    });
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
  });

})();
