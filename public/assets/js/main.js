/* ============================================================
  Реестр · Главная: статистика, карта и месячные графики
   ============================================================ */
'use strict';

const TYPE = {
  shutdown:    { label: 'Отключение',     short: 'Откл.',   color: '#d71920' },
  damage:      { label: 'Повреждение',    short: 'Повр.',   color: '#f97316' },
  improvement: { label: 'Благоустройство', short: 'Благоу…', color: '#0fb409' },
};
const CALL_COLOR = '#d71920';
const CALL_LABEL = 'Обращения';
const CALL_SHORT = 'Обр.';

const state = { map: null, monthlyStats: null, monthlyMetric: 'appeals' };

document.addEventListener('DOMContentLoaded', () => {
  loadStats();
  loadMonthlyCharts();
  initMap();
  $$('.chart-switch-btn').forEach((button) => button.addEventListener('click', () => {
    state.monthlyMetric = button.dataset.chart;
    $$('.chart-switch-btn').forEach((tab) => {
      const selected = tab === button;
      tab.classList.toggle('is-active', selected);
      tab.setAttribute('aria-selected', String(selected));
    });
    if (state.monthlyStats) renderMonthlyChart(state.monthlyStats);
  }));
  window.addEventListener('resize', debounce(() => {
    if (state.monthlyStats) renderMonthlyChart(state.monthlyStats);
  }, 120));
  document.addEventListener('themechange', () => {
    if (state.monthlyStats) renderMonthlyChart(state.monthlyStats);
  });
});

/* ---------- статистика ---------- */
async function loadStats() {
  try {
    const d = (await api({ action: 'stats' })).data;
    ['outages_mkd', 'outages_social', 'outages_other', 'appeals_in_work'].forEach((k) => {
      const el = document.querySelector(`[data-stat="${k}"]`);
      if (el) countUp(el, d[k]);
    });
  } catch (e) { toast(e.message, 'err'); }
}

/* ---------- месячные графики ---------- */
async function loadMonthlyCharts() {
  try {
    const data = (await api({ action: 'monthly_stats' })).data;
    state.monthlyStats = data;
    renderMonthlyChart(data);
  } catch (error) {
    $('#monthly-chart-total').textContent = error.message;
  }
}

function renderMonthlyChart(data) {
  const month = new Date(`${data.month}-01T00:00:00`).toLocaleDateString('ru-RU', { month: 'long', year: 'numeric' });
  const metric = state.monthlyMetric;
  const seriesTotal = data.days.reduce((sum, row) => sum + row[metric], 0);
  const max = Math.max(1, ...data.days.flatMap((row) => [row.appeals, row.outages]));
  const isAppeals = metric === 'appeals';
  $('#monthly-chart-title').textContent = isAppeals ? 'Обращения за месяц' : 'Отключения за месяц';
  $('#monthly-chart-total').textContent = `${month} · всего: ${seriesTotal}`;
  $('#monthly-chart-link').href = (window.APP?.base || '') + (isAppeals ? '/appeals.php' : '/outages.php');
  drawMonthlyChart($('#monthly-chart'), data.days, metric, isAppeals ? '#b45309' : '#d71920', max);
}

function drawMonthlyChart(canvas, rows, key, color, max) {
  const ratio = window.devicePixelRatio || 1;
  const width = canvas.clientWidth;
  const height = canvas.clientHeight;
  if (!width || !height) return;
  canvas.width = width * ratio;
  canvas.height = height * ratio;
  const context = canvas.getContext('2d');
  context.scale(ratio, ratio);
  const styles = getComputedStyle(document.documentElement);
  const gridColor = styles.getPropertyValue('--chart-grid').trim() || '#ececef';
  const labelColor = styles.getPropertyValue('--chart-label').trim() || '#6d6d76';
  const pad = { top: 12, right: 12, bottom: 28, left: 34 };
  const plotWidth = width - pad.left - pad.right;
  const plotHeight = height - pad.top - pad.bottom;
  context.font = '11px Golos Text, sans-serif';
  context.textAlign = 'right';
  context.textBaseline = 'middle';
  for (let tick = 0; tick <= 4; tick++) {
    const value = Math.ceil(max * (4 - tick) / 4);
    const y = pad.top + plotHeight * tick / 4;
    context.strokeStyle = gridColor;
    context.beginPath(); context.moveTo(pad.left, y); context.lineTo(width - pad.right, y); context.stroke();
    context.fillStyle = labelColor; context.fillText(String(value), pad.left - 7, y);
  }
  const step = plotWidth / Math.max(1, rows.length - 1);
  context.beginPath();
  rows.forEach((row, index) => {
    const x = pad.left + index * step;
    const y = pad.top + plotHeight * (1 - row[key] / max);
    if (index === 0) context.moveTo(x, y); else context.lineTo(x, y);
  });
  context.strokeStyle = color; context.lineWidth = 2.5; context.lineJoin = 'round'; context.stroke();
  rows.forEach((row, index) => {
    if (index % 5 !== 0 && index !== rows.length - 1) return;
    const x = pad.left + index * step;
    context.fillStyle = labelColor; context.textAlign = 'center'; context.textBaseline = 'top';
    context.fillText(String(row.day), x, height - pad.bottom + 8);
  });
}

/* ---------- карта ---------- */
function sortableTime(value) {
  return value ? String(value).trim().replace(' ', 'T').slice(0, 19) : '';
}

function timeMs(value) {
  const text = sortableTime(value);
  if (!text) return null;
  const ms = new Date(text).getTime();
  return Number.isNaN(ms) ? null : ms;
}

/* Подпись типа: при числе >= 1000 длинное слово сокращается */
function typeLabel(type, count) {
  const t = TYPE[type] || TYPE.shutdown;
  return (count >= 1000) ? t.short : t.label;
}

/* Тег: подпись слева (ellipsis), число справа (tabular-nums, прижато вправо) */
function tagHtml(color, label, num) {
  return `<span class="mbal-tag" style="--c:${color};display:flex;align-items:baseline;gap:6px;max-width:100%">`
    + `<span class="mbal-tag-label" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0">${label}</span>`
    + `<span class="mbal-tag-num" style="margin-left:auto;flex:0 0 auto;font-variant-numeric:tabular-nums;text-align:right;white-space:nowrap">${num}</span>`
    + `</span>`;
}

async function initMap() {
  if (typeof ymaps === 'undefined') {
    showFallback('Скрипт Яндекс Карт не загрузился. Проверьте интернет-соединение и корректность ключа API.');
    return;
  }
  await new Promise((resolve) => ymaps.ready(resolve));

  let data;
  try {
    data = (await api({ action: 'map' })).data;
  } catch (e) {
    showFallback(e.message);
    return;
  }

  const map = new ymaps.Map('map',
    { center: window.YMAPS.center, zoom: window.YMAPS.zoom },
    { controls: ['zoomControl'], restrictMapArea: window.YMAPS.bounds });
  state.map = map;

  const timeline = [...new Set([
    ...data.outages.flatMap((o) => [sortableTime(o.actual_start), sortableTime(o.closed_at)]),
    ...data.appeals.flatMap((a) => [sortableTime(a.call_at), sortableTime(a.deleted_at)]),
    sortableTime(data.now),
  ].filter(Boolean))].sort();

  const mk = (o, color, html) => new ymaps.Placemark([o.lat, o.lng],
    { balloonContent: html, hintContent: o.address },
    { iconColor: color, preset: 'islands#circleDotIcon' });

  const isInBounds = (lat, lng) => {
    const [[south, west], [north, east]] = window.YMAPS.bounds;
    return lat >= south && lat <= north && lng >= west && lng <= east;
  };

  const slider = $('#map-time-slider');
  const label = $('#map-time-label');
  const timelineBox = $('#map-timeline');
  const note = $('#map-note');

  if (timeline.length > 1 && slider) {
    slider.min = '0';
    slider.max = String(timeline.length - 1);
    slider.value = String(timeline.length - 1);
    if (timelineBox) timelineBox.hidden = false;
    slider.addEventListener('input', () => renderMapAt(Number(slider.value)));
    const reset = $('#map-time-reset');
    if (reset) reset.addEventListener('click', () => {
      slider.value = String(timeline.length - 1);
      renderMapAt(Number(slider.value));
    });
  }

  function renderMapAt(index) {
    const at = timeline[Math.max(0, Math.min(index, timeline.length - 1))] || '';
    const atMs = timeMs(at);

    const cShutdown = new ymaps.GeoObjectCollection();
    const cDamage = new ymaps.GeoObjectCollection();
    const cImprovement = new ymaps.GeoObjectCollection();
    const cCall = new ymaps.GeoObjectCollection();
    let noCoords = 0;
    let outsideOmsk = 0;
    const typeCounts = { shutdown: 0, damage: 0, improvement: 0 };

    data.outages.forEach((o) => {
      const start = timeMs(o.actual_start);
      const end = timeMs(o.closed_at);
      if (atMs !== null && start !== null && start > atMs) return;
      if (atMs !== null && end !== null && end <= atMs) return;
      if (o.lat == null || o.lng == null) { noCoords++; return; }
      if (!isInBounds(Number(o.lat), Number(o.lng))) { outsideOmsk++; return; }
      const typeKey = o.type === 'damage' ? 'damage' : (o.type === 'improvement' ? 'improvement' : 'shutdown');
      typeCounts[typeKey]++;
      const t = TYPE[typeKey];
      const collection = typeKey === 'damage' ? cDamage
        : (typeKey === 'improvement' ? cImprovement : cShutdown);

      // Вся информация о типе — в одной строке тега, без отдельного mbal-id,
      // который раньше ломал flex-выравнивание в «Благоустройстве».
      const insulation = (typeKey === 'improvement' && Number(o.pipe_insulation) === 1)
        ? ' · Изоляция труб' : '';
      const labelText = typeLabel(typeKey, typeCounts[typeKey]) + ' · отключено' + insulation;

      collection.add(mk(o, t.color,
        `<div class="mbal">`
        + `<b>${esc(o.address)}</b>`
        + tagHtml(t.color, labelText, `#${o.id}`)
        + (o.reason ? `<span class="mbal-id mono">${esc(o.reason)}</span>` : '')
        + `</div>`));
    });

    const groups = new Map();
    data.appeals.forEach((a) => {
      const call = timeMs(a.call_at);
      const deleted = timeMs(a.deleted_at);
      if (atMs !== null && call !== null && call > atMs) return;
      if (atMs !== null && deleted !== null && deleted <= atMs) return;
      if (a.lat == null || a.lng == null) { noCoords++; return; }
      if (!isInBounds(Number(a.lat), Number(a.lng))) { outsideOmsk++; return; }
      const key = `${a.address}|${a.lat}|${a.lng}`;
      if (!groups.has(key)) {
        groups.set(key, { address: a.address, lat: a.lat, lng: a.lng, calls: 0, last: null });
      }
      const group = groups.get(key);
      group.calls++;
      if (!group.last || (call !== null && call > timeMs(group.last.call_at))) group.last = a;
    });

    const hotGroups = [...groups.values()].filter((g) => g.calls > 3);
    hotGroups.forEach((g, i) => {
      const callLabel = (i + 1 >= 1000 ? CALL_SHORT : CALL_LABEL) + ' · звонков:';
      cCall.add(mk(
        { lat: g.lat, lng: g.lng, address: g.address },
        CALL_COLOR,
        `<div class="mbal">`
        + `<b>${esc(g.address)}</b>`
        + tagHtml(CALL_COLOR, callLabel, String(g.calls))
        + `<span class="mbal-id mono">последний ${fmtDT(g.last?.call_at)}`
        + (g.last?.fio ? ` · ${esc(g.last.fio)}` : '')
        + (g.last?.phone ? ` · ${esc(g.last.phone)}` : '')
        + `</span>`
        + `</div>`
      ));
    });

    map.geoObjects.removeAll();
    map.geoObjects.add(cShutdown);
    map.geoObjects.add(cDamage);
    map.geoObjects.add(cImprovement);
    map.geoObjects.add(cCall);

    const total = cShutdown.getAll().length + cDamage.getAll().length
      + cImprovement.getAll().length + cCall.getAll().length;
    const suffix = (noCoords ? ` · ${noCoords} без координат` : '')
      + (outsideOmsk ? ` · ${outsideOmsk} вне Омской области` : '');
    if (note) note.textContent = `${total} объектов` + (at ? ` на ${fmtDT(at)}` : ' на карте') + suffix;
    if (label) label.textContent = at ? fmtDT(at) : '—';
  }

  renderMapAt(Number(slider ? slider.value : 0));
}

function showFallback(msg) {
  const fb = $('#map-fallback');
  const m  = $('#map');
  if (m) m.style.display = 'none';
  if (!fb) return;
  fb.hidden = false;
  if (msg) { const p = fb.querySelector('p'); if (p) p.textContent = msg; }
}