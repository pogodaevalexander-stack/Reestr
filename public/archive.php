<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_admin();
$page = 'archive';
$pageTitle = 'Архив';
$pageScript = 'archive.js';
$directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'archive';
$files = glob($directory . DIRECTORY_SEPARATOR . '20??-??.jsonl') ?: [];
rsort($files, SORT_STRING);
$allowedMonths = array_map(static fn(string $path): string => basename($path, '.jsonl'), $files);
$selected = (string)($_GET['month'] ?? '');
if ($selected === '' || !in_array($selected, $allowedMonths, true)) $selected = $allowedMonths[0] ?? '';
$records = [];
if ($selected !== '') {
    $path = $directory . DIRECTORY_SEPARATOR . $selected . '.jsonl';
    foreach (@file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $entry = json_decode($line, true);
        if (is_array($entry) && isset($entry['entity'], $entry['record'])) $records[] = $entry;
    }
    $records = array_reverse($records);
}
$archiveJson = json_encode(
    $records,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
if ($archiveJson === false) $archiveJson = '[]';
require __DIR__ . '/partials/head.php';
?>
<div class="page-grid">
  <section class="panel span-12 archive-panel">
    <div class="panel-head slim">
      <div>
        <h2 class="panel-title">Архив записей</h2>
        <p class="panel-sub" id="ar-count">записей: <?= count($records) ?></p>
      </div>
      <?php if ($allowedMonths !== []): ?>
        <form method="get" class="header-actions">
          <label class="field-label" for="archive-month">Месяц</label>
          <select id="archive-month" name="month" onchange="this.form.submit()">
            <?php foreach ($allowedMonths as $month): ?>
              <option value="<?= e($month) ?>"<?= $month === $selected ? ' selected' : '' ?>><?= e($month) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      <?php endif; ?>
    </div>
    <div class="toolbar archive-toolbar">
      <div class="appeal-search">
        <div class="search">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input type="search" id="ar-q" placeholder="Поиск по архиву" aria-label="Поиск по архиву">
        </div>
        <div class="filter-picker" id="ar-filter-picker">
          <button type="button" class="btn ghost filter-trigger" id="ar-filter-toggle" aria-expanded="false" aria-controls="ar-filter-popup">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16l-6.5 7.5v5l-3 1.5v-6.5L4 5Z"/></svg>
            <span>Фильтр</span>
          </button>
          <div class="filter-popup archive-filter-popup" id="ar-filter-popup" hidden>
            <strong>Фильтры архива</strong>
            <span class="filter-group-title">Раздел</span>
            <label><input type="radio" name="ar-entity" value="all" checked> Все записи</label>
            <label><input type="radio" name="ar-entity" value="appeals"> Обращения</label>
            <label><input type="radio" name="ar-entity" value="outages"> Отключения</label>
            <span class="filter-group-title">Статус</span>
            <label><input type="radio" name="ar-status" value="all" checked> Все статусы</label>
            <label><input type="radio" name="ar-status" value="active"> Активные / в работе</label>
            <label><input type="radio" name="ar-status" value="done"> Завершённые / восстановленные</label>
            <span class="filter-group-title">Период архивации</span>
            <label class="filter-period"><span>С</span><input type="datetime-local" id="ar-from"></label>
            <label class="filter-period"><span>По</span><input type="datetime-local" id="ar-to"></label>
            <div class="header-actions">
              <button type="button" class="btn primary sm" id="ar-filter-search">Поиск</button>
              <button type="button" class="btn ghost sm" id="ar-filter-reset">Сбросить фильтры</button>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="tbl-wrap">
      <table class="tbl" id="ar-table">
        <thead>
          <tr>
            <th data-sort="date">Дата архива</th>
            <th data-sort="text">Раздел</th>
            <th data-sort="text">Статус</th>
            <th data-sort="number">Номер</th>
            <th data-sort="date">Дата записи</th>
            <th data-sort="text">Адрес</th>
            <th data-sort="text">Заявитель</th>
            <th data-sort="text">Телефон</th>
            <th data-sort="text">Описание</th>
            <th data-sort="text">Оператор</th>
          </tr>
        </thead>
        <tbody><tr><td colspan="10" class="empty">Загружаем…</td></tr></tbody>
      </table>
    </div>
  </section>
</div>
<script id="ar-data" type="application/json"><?= $archiveJson ?></script>
<?php require __DIR__ . '/partials/footer.php'; ?>
