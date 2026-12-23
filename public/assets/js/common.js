/* ============================================================
   Реестр · общие утилиты: API, тосты, подсказка адресов, часы
   ============================================================ */
'use strict';

const $  = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

/* ---------- экранирование и подсветка поиска ---------- */
function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
  ));
}

function hl(text, q) {
  text = String(text ?? '');
  if (!q) return esc(text);
  const needle = esc(q).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  return esc(text).replace(new RegExp(needle, 'ig'), (m) => `<mark>${m}</mark>`);
}

/* ---------- запросы к PHP API ---------- */
function api(params = {}, opts = {}) {
  const cleanParams = Object.fromEntries(Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''));
  const qs  = new URLSearchParams(cleanParams).toString();
  const url = (window.APP ? window.APP.base : '') + '/api/index.php' + (qs ? '?' + qs : '');
  return fetch(url, {
    method:  opts.method || 'GET',
    headers: opts.body ? { 'Content-Type': 'application/json; charset=utf-8' } : undefined,
    body:    opts.body ? JSON.stringify(opts.body) : undefined,
  }).then(async (r) => {
    let j = {};
    try { j = await r.json(); } catch (_) { /* не JSON */ }
    if (!r.ok || j.ok === false) throw new Error(j.error || 'Ошибка запроса (' + r.status + ')');
    return j;
  });
}

/* ---------- всплывающие уведомления ---------- */
function toast(msg, kind = 'info') {
  const box = $('#toasts');
  if (!box) return;
  const el = document.createElement('div');
  el.className = 'toast ' + kind;
  el.innerHTML = `<span class="t-ico" aria-hidden="true"></span><div>${esc(msg)}</div>`;
  box.appendChild(el);
  requestAnimationFrame(() => el.classList.add('show'));
  setTimeout(() => { el.classList.remove('show'); setTimeout(() => el.remove(), 350); }, 4200);
}

/* ---------- мелочевка ---------- */
function debounce(fn, ms = 300) {
  let t;
  return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
}

function countUp(el, to) {
  to = Number(to) || 0;
  const dur = 750, t0 = performance.now();
  const step = (t) => {
    const k = Math.min(1, (t - t0) / dur);
    el.textContent = Math.round(to * (1 - Math.pow(1 - k, 3)));
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

function fmtDT(s) {
  if (!s) return '—';
  const d = new Date(String(s).replace(' ', 'T'));
  if (isNaN(d)) return String(s);
  return d.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit', year: '2-digit' })
       + ' ' + d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
}

/* двухшаговое подтверждение: «Удалить» → «Точно удалить?» */
function confirmSwap(btn, { label2 = 'Точно?', ms = 3500 } = {}) {
  if (btn.dataset.armed) {
    btn.dataset.armed = '';
    btn.classList.remove('armed');
    return true;
  }
  const first = btn.textContent.trim();
  btn.dataset.armed  = '1';
  btn.classList.add('armed');
  btn.textContent = label2;
  setTimeout(() => {
    if (btn.isConnected && btn.dataset.armed) {
      btn.dataset.armed = '';
      btn.classList.remove('armed');
      btn.textContent = first;
    }
  }, ms);
  return false;
}

/* ---------- часы в шапке ---------- */
function startClock() {
  const el = $('#clock');
  if (!el) return;
  const tick = () => { el.textContent = new Date().toLocaleTimeString('ru-RU'); };
  tick();
  setInterval(tick, 1000);
}

/* ---------- бейджи активных отключений / благоустройств / звонков в меню ---------- */
async function loadBadges() {
  try {
    const d  = (await api({ action: 'stats' })).data;
    const b1 = $('#badge-outages');
    const b2 = $('#badge-calls');
    const b3 = $('#badge-improvements');
    if (b1) { b1.textContent = d.outages;         b1.hidden = !d.outages; }
    if (b2) { b2.textContent = d.appeals_in_work; b2.hidden = !d.appeals_in_work; }
    if (b3) { b3.textContent = d.improvements;    b3.hidden = !d.improvements; }
  } catch (_) { /* бейджи не критичны */ }
}

/* ---------- геокодирование в браузере через JS API Яндекс.Карт ----------
   Не требует исходящих HTTPS-запросов с сервера: запрос уходит
   напрямую из браузера по уже загруженному ключу YANDEX_MAPS_KEY. */
async function yandexGeocode(q) {
  if (typeof ymaps === 'undefined' || !window.APP?.hasYandex || !window.YMAPS?.bounds) return [];
  try {
    await new Promise((resolve) => ymaps.ready(resolve));
    const [[south, west], [north, east]] = window.YMAPS.bounds;
    const res = await ymaps.geocode('Омская область, ' + q, {
      boundedBy: window.YMAPS.bounds,
      strictBounds: true,
      results: 6,
    });

    const items = [];
    res.geoObjects.each((obj) => {
      const text = typeof obj.getAddressLine === 'function' ? obj.getAddressLine() : '';
      const pos  = obj.geometry?.getCoordinates?.();
      if (!text || !Array.isArray(pos) || pos.length < 2) return;
      const lat = Number(pos[0]);
      const lng = Number(pos[1]);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      if (lat < south || lat > north || lng < west || lng > east) return;
      items.push({ text, lat, lng });
    });
    return items;
  } catch (err) {
    console.warn('AddressSuggest: ymaps.geocode failed:', err?.message || err);
    return [];
  }
}

/* ---------- подсказка адресов: своя база домов + Яндекс.Карты ----------
   Ожидает разметку .sg-wrap:
   <input class="sg-input"> <input class="sg-lat"> <input class="sg-lng">
   <span class="sg-badge"> <ul class="sg-list">   */
class AddressSuggest {
  constructor(input) {
    this.input = input;
    this.wrap  = input.closest('.sg-wrap');
    this.list  = this.wrap && this.wrap.querySelector('.sg-list');
    this.latIn = this.wrap && this.wrap.querySelector('.sg-lat');
    this.lngIn = this.wrap && this.wrap.querySelector('.sg-lng');
    this.badge = this.wrap && this.wrap.querySelector('.sg-badge');
    this.items = [];
    this.idx   = -1;
    this.seq   = 0;
    if (!this.list) return;

    const run = debounce(async (q) => {
      if (!q || q.length < 3) { this.seq++; this.hide(); return; }
      const seq = ++this.seq;
      try {
        // Запросы идут независимо: падение houses не должно убивать подсказки Яндекса.
        const results = await Promise.allSettled([
          api({ action: 'houses', op: 'list', q }),
          yandexGeocode(q),
        ]);
        if (seq !== this.seq) return; // ответ устарел, пользователь уже изменил запрос

        const housesResult = results[0];
        const geocodeResult = results[1];

        const localItems = (housesResult && housesResult.status === 'fulfilled' && Array.isArray(housesResult.value.data))
          ? housesResult.value.data.map((house) => ({ text: house.address, lat: house.lat, lng: house.lng }))
          : [];
        const remoteItems = (geocodeResult && geocodeResult.status === 'fulfilled' && Array.isArray(geocodeResult.value))
          ? geocodeResult.value
          : [];

        if (housesResult && housesResult.status === 'rejected') {
          console.warn('AddressSuggest: houses request failed:', housesResult.reason?.message || housesResult.reason);
        }
        if (geocodeResult && geocodeResult.status === 'rejected') {
          console.warn('AddressSuggest: ymaps.geocode request failed:', geocodeResult.reason?.message || geocodeResult.reason);
        }

        const unique = new Map();
        [...localItems, ...remoteItems].forEach((item) => {
          if (!item || !item.text) return;
          const key = String(item.text).toLocaleLowerCase();
          if (!unique.has(key)) unique.set(key, item);
        });
        this.items = Array.from(unique.values()).slice(0, 8);
        this.idx = -1;
        this.render();
      } catch (err) {
        console.error('AddressSuggest error:', err);
        if (seq === this.seq) this.hide();
      }
    }, 300);

    this.input.addEventListener('input', () => {
      this.clearPick();
      run(this.input.value.trim());
    });
    this.input.addEventListener('focus', () => this.show());
    this.input.addEventListener('blur',  () => setTimeout(() => this.hide(), 180));
    this.input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' && this.items.length)      { e.preventDefault(); this.move(1); }
      else if (e.key === 'ArrowUp' && this.items.length)   { e.preventDefault(); this.move(-1); }
      else if (e.key === 'Enter' && this.idx >= 0)         { e.preventDefault(); this.pick(this.idx); }
      else if (e.key === 'Escape') this.hide();
    });
  }

  render() {
    if (!this.items.length) { this.hide(); return; }
    this.list.innerHTML = this.items.map((it, i) =>
      `<li data-i="${i}" class="${i === this.idx ? 'is-sel' : ''}"><span class="sg-pin" aria-hidden="true"></span>${esc(it.text)}</li>`
    ).join('');
    this.list.hidden = false;
    $$('.sg-list li', this.wrap).forEach((li) =>
      li.addEventListener('mousedown', (e) => { e.preventDefault(); this.pick(Number(li.dataset.i)); })
    );
  }

  move(d) {
    this.idx = (this.idx + d + this.items.length) % this.items.length;
    this.render();
  }

  show() { if (this.items.length && this.list) this.list.hidden = false; }

  hide() {
    this.idx = -1;
    if (this.list) { this.list.hidden = true; this.list.innerHTML = ''; }
  }

  clearPick() {
    if (this.badge) this.badge.hidden = true;
    this.input.classList.remove('is-pinned');
    if (this.latIn) this.latIn.value = '';
    if (this.lngIn) this.lngIn.value = '';
  }

  pick(i) {
    const it = this.items[i];
    if (!it) return;
    this.input.value = it.text;
    if (this.latIn) this.latIn.value = it.lat;
    if (this.lngIn) this.lngIn.value = it.lng;
    if (this.badge) this.badge.hidden = false;
    this.input.classList.add('is-pinned');
    this.hide();
  }
}

/* ---------- сортировка таблиц по столбцам ----------
   Клик по заголовку сортирует таблицу (повторный клик меняет направление).
   Тип можно задать атрибутом data-sort="text|number|date|off" на <th>;
   если он не указан, тип определяется автоматически по значениям ячеек.
   Отдельная ячейка может задать своё значение через data-sort-value. */
const tableSortState = new WeakMap();
const SORT_DATE_RE = /^(\d{2})\.(\d{2})\.(\d{2,4})(?:\s+(\d{1,2}):(\d{2}))?$/;

function sortCellText(cell) {
  return (cell?.textContent || '').replace(/\s+/g, ' ').trim();
}

function sortParseNumber(text) {
  const cleaned = String(text).replace(/[\s\u00a0]/g, '').replace(',', '.');
  if (!/^[-+]?\d+(?:\.\d+)?$/.test(cleaned)) return null;
  const value = Number(cleaned);
  return Number.isFinite(value) ? value : null;
}

function sortParseDate(text) {
  const value = String(text);
  const match = value.match(SORT_DATE_RE);
  if (match) {
    let year = Number(match[3]);
    if (year < 100) year += 2000;
    return new Date(year, Number(match[2]) - 1, Number(match[1]), Number(match[4] || 0), Number(match[5] || 0)).getTime();
  }
  const parsed = new Date(value.replace(' ', 'T')).getTime();
  return Number.isFinite(parsed) ? parsed : null;
}

function detectSortKind(rows, index) {
  const values = rows.map((row) => sortCellText(row.cells[index])).filter((text) => text && text !== '—');
  if (!values.length) return 'text';
  if (values.every((text) => sortParseDate(text) !== null)) return 'date';
  if (values.every((text) => sortParseNumber(text) !== null)) return 'number';
  return 'text';
}

function sortCellValue(cell, kind) {
  if (!cell) return kind === 'text' ? '' : null;
  if (cell.dataset.sortValue !== undefined) {
    const raw = cell.dataset.sortValue;
    if (kind === 'number') return sortParseNumber(raw);
    if (kind === 'date') return sortParseDate(raw);
    return raw;
  }
  const text = sortCellText(cell);
  if (kind === 'number') return sortParseNumber(text);
  if (kind === 'date') return sortParseDate(text);
  return text;
}

function compareSortValues(a, b, kind, direction) {
  const aEmpty = a === null || a === '';
  const bEmpty = b === null || b === '';
  if (aEmpty && bEmpty) return 0;
  if (aEmpty) return 1;   // пустые значения всегда в конце
  if (bEmpty) return -1;
  const cmp = (kind === 'number' || kind === 'date')
    ? Number(a) - Number(b)
    : String(a).localeCompare(String(b), 'ru', { numeric: true, sensitivity: 'base' });
  return cmp * direction;
}

function sortableRows(table) {
  const tbody = table.tBodies && table.tBodies[0];
  if (!tbody) return { tbody: null, rows: [] };
  const rows = Array.from(tbody.rows).filter((row) => (
    !row.classList.contains('empty') && !row.querySelector('td[colspan]')
  ));
  return { tbody, rows };
}

function applyTableSort(table) {
  const state = tableSortState.get(table);
  if (!state) return;
  const { tbody, rows } = sortableRows(table);
  if (!tbody || rows.length < 2) return;

  const header = table.tHead && table.tHead.rows[0];
  const th = header && header.cells[state.index];
  if (!th) return;

  const kind = th.dataset.sort && th.dataset.sort !== 'off' ? th.dataset.sort : detectSortKind(rows, state.index);
  const direction = state.dir === 'desc' ? -1 : 1;
  const decorated = rows.map((row) => ({ row, value: sortCellValue(row.cells[state.index], kind) }));
  decorated.sort((a, b) => compareSortValues(a.value, b.value, kind, direction));

  const desired = decorated.map((item) => item.row);
  if (desired.every((row, index) => row === rows[index])) return; // уже отсортировано

  const fragment = document.createDocumentFragment();
  desired.forEach((row) => fragment.appendChild(row));
  tbody.appendChild(fragment);
}

function updateSortIndicators(table, activeIndex, dir) {
  const header = table.tHead && table.tHead.rows[0];
  if (!header) return;
  Array.from(header.cells).forEach((th, index) => {
    if (index === activeIndex) {
      th.dataset.sortDir = dir;
      th.setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
    } else {
      delete th.dataset.sortDir;
      if (th.classList.contains('sortable')) th.setAttribute('aria-sort', 'none');
    }
  });
}

function sortTableBy(table, index) {
  const previous = tableSortState.get(table);
  const dir = previous && previous.index === index && previous.dir === 'asc' ? 'desc' : 'asc';
  tableSortState.set(table, { index, dir });
  updateSortIndicators(table, index, dir);
  applyTableSort(table);
}

function initTableSorting() {
  $$('table.tbl, table.account-table').forEach((table) => {
    if (table.dataset.sortReady === '1') return;
    table.dataset.sortReady = '1';
    const header = table.tHead && table.tHead.rows[0];
    if (!header) return;

    Array.from(header.cells).forEach((th, index) => {
      if (th.dataset.sort === 'off' || th.classList.contains('no-sort')) return;
      th.classList.add('sortable');
      th.tabIndex = 0;
      th.setAttribute('role', 'button');
      th.setAttribute('aria-sort', 'none');
      const activate = () => sortTableBy(table, index);
      th.addEventListener('click', activate);
      th.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          activate();
        }
      });
    });

    const tbody = table.tBodies && table.tBodies[0];
    if (tbody) {
      // После перерисовки тела таблицы (фильтры/загрузка данных)
      // восстанавливаем выбранную пользователем сортировку.
      const observer = new MutationObserver(() => applyTableSort(table));
      observer.observe(tbody, { childList: true });
    }
  });
}

function applyTheme(theme) {
  const t = theme === 'dark' ? 'dark' : 'light';
  document.documentElement.dataset.theme = t;
  try { localStorage.setItem('reestr-theme', t); } catch (_) {}
  const btn = $('#theme-toggle');
  if (btn) {
    const dark = t === 'dark';
    btn.textContent = dark ? 'Светлая тема' : 'Тёмная тема';
    btn.setAttribute('aria-pressed', String(dark));
    btn.title = dark ? 'Переключить на светлую тему' : 'Переключить на тёмную тему';
  }
  document.dispatchEvent(new CustomEvent('themechange', { detail: { theme: t } }));
}

function initThemeToggle() {
  const current = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
  applyTheme(current);
  const btn = $('#theme-toggle');
  if (!btn) return;
  btn.addEventListener('click', () => {
    applyTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
  });
}

document.addEventListener('DOMContentLoaded', () => {
  initThemeToggle();
  startClock();
  setupPageRefresh();
  loadBadges();
  initTableSorting();
  $$('.sg-input').forEach((el) => new AddressSuggest(el));
  $$('.excel-export').forEach((link) => link.addEventListener('click', saveExcelFile));
});

function setupPageRefresh() {
  const select = $('#auto-refresh');
  const button = $('#refresh-now');
  if (!select || !button) return;
  const key = 'reestr:auto-refresh-ms';
  const saved = localStorage.getItem(key) || '0';
  select.value = Array.from(select.options).some((option) => option.value === saved) ? saved : '0';
  let timer = null;
  const apply = () => {
    if (timer) clearInterval(timer);
    const interval = Number(select.value);
    localStorage.setItem(key, String(interval));
    if (interval > 0) timer = setInterval(() => window.location.reload(), interval);
  };
  select.addEventListener('change', apply);
  button.addEventListener('click', () => window.location.reload());
  apply();
}

async function saveExcelFile(event) {
  if (typeof window.showSaveFilePicker !== 'function') return;
  event.preventDefault();
  const link = event.currentTarget;

  try {
    const handle = await window.showSaveFilePicker({
      suggestedName: link.dataset.filename || 'export.xlsx',
      types: [{
        description: 'Книга Excel',
        accept: { 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': ['.xlsx'] },
      }],
    });
    const response = await fetch(link.href, { credentials: 'same-origin' });
    const contentType = response.headers.get('content-type') || '';
    if (!response.ok || !contentType.includes('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')) {
      throw new Error('Не удалось подготовить файл для экспорта. Возможно, потребуется войти в систему заново.');
    }

    const file = await handle.createWritable();
    await file.write(await response.blob());
    await file.close();
    toast('Файл Excel сохранён.', 'ok');
  } catch (error) {
    if (error.name !== 'AbortError') toast(error.message || 'Ошибка сохранения файла.', 'err');
  }
}