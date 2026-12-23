<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();
$page = 'stats';
$pageTitle = 'Статистика';
$pageScript = 'stats.js';
require __DIR__ . '/partials/head.php';
?>
<div class="page-grid">
  <section class="panel span-12">
    <div class="panel-head slim"><div><h2 class="panel-title">Сводка за период</h2><p class="panel-sub">Обращения, отключения, благоустройство и изоляция труб</p></div></div>
    <div class="toolbar filter-toolbar">
      <label class="search toolbar-search">
        <input type="search" id="st-q" placeholder="Поиск оператора" aria-label="Поиск оператора">
      </label>
      <div class="filter-picker" id="st-filter-picker">
        <button type="button" class="btn ghost filter-trigger" id="st-filter-toggle" aria-expanded="false" aria-controls="st-filter-popup"><span>Фильтр</span></button>
        <div class="filter-popup stats-filter-popup" id="st-filter-popup" hidden>
          <strong>Период статистики</strong>
          <label class="filter-period"><span>С</span><input type="datetime-local" id="st-from"></label>
          <label class="filter-period"><span>По</span><input type="datetime-local" id="st-to"></label>
          <div class="header-actions"><button type="button" class="btn primary sm" id="st-filter-search">Поиск</button><button type="button" class="btn ghost sm" id="st-filter-reset">Сбросить фильтры</button></div>
        </div>
      </div>
    </div>
    <div class="stats stats-kpi">
      <div class="stat" style="--c:var(--amber)"><p class="stat-label">Обращения</p><b class="stat-num" id="st-appeals">—</b></div>
      <div class="stat" style="--c:var(--red)"><p class="stat-label">Отключения</p><b class="stat-num" id="st-outages">—</b></div>
      <div class="stat" style="--c:var(--ok)"><p class="stat-label">Благоустройство</p><b class="stat-num" id="st-improvements">—</b></div>
      <div class="stat" style="--c:var(--orange)"><p class="stat-label">Изоляция труб</p><b class="stat-num" id="st-insulation">—</b></div>
    </div>
  </section>

  <section class="panel span-12">
    <div class="panel-head slim"><div><h2 class="panel-title">Работа операторов</h2><p class="panel-sub">Количество принятых и закрытых обращений за период</p></div></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th data-sort="text">Оператор</th><th data-sort="number">Принято обращений</th><th data-sort="number">Закрыто обращений</th></tr></thead><tbody id="st-operators"><tr><td colspan="3" class="empty">Загружаем…</td></tr></tbody></table></div>
  </section>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
