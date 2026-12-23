'use strict';

let operatorRows = [];

document.addEventListener('DOMContentLoaded', () => {
  const picker = $('#st-filter-picker');
  const popup = $('#st-filter-popup');
  const toggle = $('#st-filter-toggle');
  $('#st-from').addEventListener('change', updateStatsFilterLabel);
  $('#st-to').addEventListener('change', updateStatsFilterLabel);
  $('#st-filter-search').addEventListener('click', () => {
    loadStatsPage();
    popup.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
  });
  $('#st-q').addEventListener('input', renderOperatorStats);
  toggle.addEventListener('click', () => {
    popup.hidden = !popup.hidden;
    toggle.setAttribute('aria-expanded', String(!popup.hidden));
  });
  $('#st-filter-reset').addEventListener('click', () => {
    $('#st-from').value = '';
    $('#st-to').value = '';
    updateStatsFilterLabel();
    loadStatsPage();
  });
  document.addEventListener('pointerdown', (event) => {
    if (!picker.contains(event.target)) {
      popup.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      popup.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    }
  });
  loadStatsPage();
});

function updateStatsFilterLabel() {
  const active = [$('#st-from').value, $('#st-to').value].filter(Boolean).length;
  $('#st-filter-toggle').querySelector('span').textContent = active ? `Фильтр: ${active}` : 'Фильтр';
}

async function loadStatsPage() {
  await Promise.all([loadOperatorStats(), loadRecordStats()]);
}

async function loadOperatorStats() {
  try {
    const result = await api({ action: 'operator_stats', from: $('#st-from').value, to: $('#st-to').value });
    operatorRows = result.data;
    renderOperatorStats();
  } catch (error) { toast(error.message, 'err'); }
}

async function loadRecordStats() {
  try {
    const result = await api({ action: 'records_stats', from: $('#st-from').value, to: $('#st-to').value });
    const d = result.data || {};
    $('#st-appeals').textContent = d.appeals ?? 0;
    $('#st-outages').textContent = d.outages ?? 0;
    $('#st-improvements').textContent = d.improvements ?? 0;
    $('#st-insulation').textContent = d.pipe_insulation ?? 0;
  } catch (error) { toast(error.message, 'err'); }
}

function renderOperatorStats() {
    const body = $('#st-operators');
    const query = $('#st-q').value.trim().toLocaleLowerCase('ru');
    const rows = operatorRows.filter((row) => String(row.operator_name || 'Не указан').toLocaleLowerCase('ru').includes(query));
    if (!rows.length) {
      body.innerHTML = `<tr><td colspan="3" class="empty">${query ? 'Операторы не найдены.' : 'За выбранный период обращений нет.'}</td></tr>`;
      return;
    }
    body.innerHTML = rows.map((row) => `<tr><td>${esc(row.operator_name || 'Не указан')}</td><td>${row.received}</td><td>${row.closed}</td></tr>`).join('');
}
