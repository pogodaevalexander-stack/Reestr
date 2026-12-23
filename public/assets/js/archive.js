'use strict';

const APPEAL_TYPE = {
  no_hot_water: 'Нет ГВС',
  no_heating: 'Нет теплоснабжения',
  information: 'Предоставление информации',
  other: 'Другое',
  false_call: 'Ложный вызов',
};
const OUTAGE_TYPE = {
  shutdown: 'Отключение',
  damage: 'Повреждение',
  improvement: 'Благоустройство',
};
const OUTAGE_DETAIL = {
  full_shutdown: 'Полное отключение',
  supply_without_circulation: 'Подача без циркуляции',
  damage_without_shutdown: 'Повреждение без отключения',
};

const archiveState = { q: '', entity: 'all', status: 'all', from: '', to: '' };
let archiveRows = [];

document.addEventListener('DOMContentLoaded', () => {
  archiveRows = parseArchiveRows();
  bindArchiveToolbar();
  renderArchive(archiveRows);
});

function parseArchiveRows() {
  const source = $('#ar-data');
  if (!source) return [];
  try {
    const parsed = JSON.parse(source.textContent || '[]');
    return Array.isArray(parsed) ? parsed : [];
  } catch (_) {
    return [];
  }
}

/* ---------- тулбар ---------- */

function bindArchiveToolbar() {
  const picker = $('#ar-filter-picker');
  const popup = $('#ar-filter-popup');
  const toggle = $('#ar-filter-toggle');

  $('#ar-q').addEventListener('input', debounce(() => {
    archiveState.q = $('#ar-q').value.trim();
    renderArchive(filterArchiveRows());
  }, 300));

  $$('input[type="radio"]', popup).forEach((control) => control.addEventListener('change', updateArchiveFilterLabel));
  $('#ar-from').addEventListener('change', updateArchiveFilterLabel);
  $('#ar-to').addEventListener('change', updateArchiveFilterLabel);

  toggle.addEventListener('click', () => {
    popup.hidden = !popup.hidden;
    toggle.setAttribute('aria-expanded', String(!popup.hidden));
  });
  document.addEventListener('pointerdown', (event) => {
    if (!picker.contains(event.target)) closeArchiveFilterPopup();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeArchiveFilterPopup();
  });

  $('#ar-filter-search').addEventListener('click', () => {
    applyArchiveFilters();
    closeArchiveFilterPopup();
  });
  $('#ar-filter-reset').addEventListener('click', () => {
    $$('input[type="radio"]', popup).forEach((control) => {
      if (control.value === 'all') control.checked = true;
    });
    $('#ar-q').value = '';
    $('#ar-from').value = '';
    $('#ar-to').value = '';
    applyArchiveFilters();
  });
}

function closeArchiveFilterPopup() {
  const popup = $('#ar-filter-popup');
  const toggle = $('#ar-filter-toggle');
  if (!popup || !toggle) return;
  popup.hidden = true;
  toggle.setAttribute('aria-expanded', 'false');
}

function updateArchiveFilterLabel() {
  const toggle = $('#ar-filter-toggle');
  const active = $$('input[type="radio"]:checked', $('#ar-filter-picker'))
    .filter((control) => control.value !== 'all').length
    + [$('#ar-from').value, $('#ar-to').value].filter(Boolean).length;
  toggle.querySelector('span').textContent = active ? `Фильтр: ${active}` : 'Фильтр';
}

function applyArchiveFilters() {
  const popup = $('#ar-filter-popup');
  const entity = popup.querySelector('input[name="ar-entity"]:checked');
  const status = popup.querySelector('input[name="ar-status"]:checked');
  archiveState.q = $('#ar-q').value.trim();
  archiveState.entity = entity ? entity.value : 'all';
  archiveState.status = status ? status.value : 'all';
  archiveState.from = $('#ar-from').value;
  archiveState.to = $('#ar-to').value;
  updateArchiveFilterLabel();
  renderArchive(filterArchiveRows());
}

/* ---------- фильтрация ---------- */

function filterArchiveRows() {
  const query = archiveState.q.toLocaleLowerCase('ru');
  const from = archiveState.from ? new Date(archiveState.from).getTime() : null;
  const to = archiveState.to ? new Date(archiveState.to).getTime() : null;

  return archiveRows.filter((entry) => {
    if (archiveState.entity !== 'all' && entry.entity !== archiveState.entity) return false;
    if (archiveState.status !== 'all' && archiveStatus(entry).key !== archiveState.status) return false;

    const archivedAt = archiveTime(entry);
    if (from !== null && (archivedAt === null || archivedAt < from)) return false;
    if (to !== null && (archivedAt === null || archivedAt > to)) return false;

    if (query && !archiveSearchText(entry).includes(query)) return false;
    return true;
  });
}

function archiveTime(entry) {
  const value = new Date(String(entry.archived_at || '').replace(' ', 'T')).getTime();
  return Number.isFinite(value) ? value : null;
}

function archiveSearchText(entry) {
  const record = entry.record || {};
  const type = archiveTypeInfo(entry);
  return [
    entry.archive_month,
    entry.archived_at,
    type.label,
    type.detail,
    archiveStatus(entry).label,
    entry.record_id ?? record.id ?? '',
    archiveRecordDate(entry),
    record.address,
    record.fio,
    record.phone,
    archiveDescription(entry),
    record.operator_name,
    entry.entity === 'outages' ? archiveOutageStats(record) : '',
  ].join(' ').toLocaleLowerCase('ru');
}

/* ---------- данные записи ---------- */

function archiveStatus(entry) {
  const record = entry.record || {};
  if (entry.entity === 'appeals') {
    const done = String(record.status || '').toLowerCase() === 'completed';
    return {
      key: done ? 'done' : 'active',
      label: done ? 'Завершено' : 'В работе',
      cls: done ? 'on' : 'hot',
    };
  }
  const active = Number(record.is_active ?? 0) === 1;
  return {
    key: active ? 'active' : 'done',
    label: active ? 'Активно' : 'Восстановлено',
    cls: active ? 'hot' : 'on',
  };
}

function archiveTypeInfo(entry) {
  const record = entry.record || {};
  if (entry.entity === 'appeals') {
    return {
      label: 'Обращение',
      cls: 'off',
      detail: APPEAL_TYPE[record.type] || 'Другое',
    };
  }
  const type = ['shutdown', 'damage', 'improvement'].includes(record.type) ? record.type : 'shutdown';
  let detail = '';
  if (type === 'improvement') {
    detail = Number(record.pipe_insulation) === 1 ? 'Изоляция труб' : '';
  } else if (type === 'shutdown') {
    detail = record.detail_type === 'supply_without_circulation' ? 'Подача без циркуляции' : 'Полное отключение';
  } else if (type === 'damage') {
    detail = record.detail_type === 'damage_without_shutdown'
      ? 'Повреждение без отключения'
      : (record.detail_type === 'supply_without_circulation' ? 'Подача без циркуляции' : 'Полное отключение');
  } else {
    detail = OUTAGE_DETAIL[record.detail_type] || '';
  }
  return {
    label: OUTAGE_TYPE[type],
    cls: `category-${type}`,
    detail,
  };
}

function archiveRecordDate(entry) {
  const record = entry.record || {};
  return entry.entity === 'appeals' ? record.call_at : record.actual_start;
}

function archiveDescription(entry) {
  const record = entry.record || {};
  return entry.entity === 'appeals' ? record.subject : record.reason;
}

function archiveOutageStats(record) {
  return `МКД: ${Number(record.mkd_count || 0)} · Соц.: ${Number(record.social_count || 0)} · Прочее: ${Number(record.other_count || 0)}`;
}

/* ---------- отрисовка ---------- */

function renderArchive(rows) {
  const tbody = $('#ar-table tbody');
  $('#ar-count').textContent = `записей: ${rows.length}`;

  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="10" class="empty">Архивных записей не найдено.</td></tr>';
    return;
  }

  const query = archiveState.q;
  tbody.innerHTML = rows.map((entry) => {
    const record = entry.record || {};
    const status = archiveStatus(entry);
    const type = archiveTypeInfo(entry);
    const isAppeal = entry.entity === 'appeals';
    const detail = type.detail ? ` <small>${hl(type.detail, query)}</small>` : '';
    const stats = !isAppeal ? `<br><small>${hl(archiveOutageStats(record), query)}</small>` : '';
    const id = entry.record_id ?? record.id ?? '';

    return `
      <tr class="${status.key === 'active' ? '' : 'row-off'} archive-row">
        <td class="mono sm">${hl(fmtDT(entry.archived_at), query)}</td>
        <td><span class="pill ${type.cls}">${hl(type.label, query)}</span>${detail}</td>
        <td><span class="pill ${status.cls}">${hl(status.label, query)}</span></td>
        <td><span class="idchip mono">${hl(String(id), query)}</span></td>
        <td class="mono sm">${hl(fmtDT(archiveRecordDate(entry)), query)}</td>
        <td class="td-addr">${hl(record.address || '—', query)}</td>
        <td>${isAppeal ? hl(record.fio || '—', query) : '—'}</td>
        <td class="mono sm">${isAppeal ? hl(record.phone || '—', query) : '—'}</td>
        <td>${hl(archiveDescription(entry) || '—', query)}${stats}</td>
        <td>${hl(record.operator_name || '—', query)}</td>
      </tr>`;
  }).join('');
}
