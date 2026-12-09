// Chart.js initializers for Admin & Mobilizer Dashboards and Reports
function renderPortalCharts(districtData, mobilizerData, mobilizerMonthlyData = []) {
  const distCanvas = document.getElementById('districtChart');
  if (distCanvas && typeof Chart !== 'undefined') {
    new Chart(distCanvas, {
      type: 'bar',
      data: {
        labels: districtData.map((d) => d.district_name),
        datasets: [
          {
            label: 'Registered',
            data: districtData.map((d) => Number(d.registered)),
            backgroundColor: '#0A7EA4',
          },
          {
            label: 'Passed',
            data: districtData.map((d) => Number(d.passed)),
            backgroundColor: '#1A7A4A',
          },
        ],
      },
      options: {
        responsive: true,
        plugins: { legend: { position: 'top' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });
  }

  const lineCanvas = document.getElementById('mobilizerLineChart');
  if (lineCanvas && typeof Chart !== 'undefined') {
    const palette = ['#0F2340', '#0A7EA4', '#1A7A4A', '#D4860A', '#B52A2A'];
    if (Array.isArray(mobilizerMonthlyData) && mobilizerMonthlyData.length > 0) {
      const months = [...new Set(mobilizerMonthlyData.map((r) => r.ym))].sort();
      const mobMap = {};
      mobilizerMonthlyData.forEach((r) => {
        if (!mobMap[r.mobcode]) {
          mobMap[r.mobcode] = { name: r.pro_name, values: {} };
        }
        mobMap[r.mobcode].values[r.ym] = Number(r.passed);
      });
      const datasets = Object.keys(mobMap).map((code, idx) => ({
        label: mobMap[code].name + ' (' + code + ')',
        data: months.map((m) => mobMap[code].values[m] || 0),
        borderColor: palette[idx % palette.length],
        backgroundColor: palette[idx % palette.length],
        tension: 0.25,
        fill: false,
      }));
      new Chart(lineCanvas, {
        type: 'line',
        data: { labels: months, datasets },
        options: {
          responsive: true,
          plugins: { legend: { position: 'top' } },
          scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
        },
      });
    } else {
      new Chart(lineCanvas, {
        type: 'line',
        data: {
          labels: mobilizerData.map((m) => m.pro_name),
          datasets: [
            {
              label: 'Registered',
              data: mobilizerData.map((m) => Number(m.registered)),
              borderColor: '#0F2340',
              backgroundColor: '#0F2340',
              tension: 0.25,
            },
            {
              label: 'Passed',
              data: mobilizerData.map((m) => Number(m.passed)),
              borderColor: '#1A7A4A',
              backgroundColor: '#1A7A4A',
              tension: 0.25,
            },
            {
              label: 'Failed / Absent',
              data: mobilizerData.map((m) => Number(m.failed)),
              borderColor: '#B52A2A',
              backgroundColor: '#B52A2A',
              tension: 0.25,
            },
          ],
        },
        options: {
          responsive: true,
          plugins: { legend: { position: 'top' } },
          scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
        },
      });
    }
  }
}
