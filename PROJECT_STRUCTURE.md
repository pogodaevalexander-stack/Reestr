# Реестр АОТК — структура проекта и описание файлов

Документ описывает архитектуру, структуру каталогов, назначение каждого файла,
основные функции и потоки данных проекта.

---

## 1. Что это за проект

«Реестр АОТК» — внутреннее веб-приложение на **PHP + MySQL** (рассчитано на XAMPP),
которое ведёт учёт:

- **отключений** (плановых и аварийных) и **повреждений** на сетях;
- **благоустройств** (хранятся в той же таблице `outages` с типом `improvement`);
- **обращений граждан** (звонки, статусы, операторы);
- **адресов домов** (`houses`) с координатами для карты;
- **учётных записей** с ролями `admin` / `operator` / `user`;
- **журнала действий** (`audit_log`) и **архива** записей (JSONL).

Дополнительно приложение:

- строит карту Омска на Яндекс.Картах с «ползунком времени»;
- считает статистику по операторам и графики по месяцам;
- выгружает обращения и отключения в **XLSX** и формирует **факсограммы DOCX**;
- поддерживает режим «только просмотр» для роли `user`.

---

## 2. Архитектура и поток запроса

```
Браузер
  │
  ├─ HTML-страницы (public/*.php) ── серверный рендер + общий каркас (partials)
  │        │
  │        └─ JS (public/assets/js/*.js)
  │                 │  fetch(JSON)
  │                 ▼
  │        public/api/index.php  ── единая JSON-точка входа
  │                 │
  │                 ▼
  │        src/repositories/*.php  ── SQL-запросы через PDO
  │                 │
  │                 ▼
  │             MySQL (БД reestr)
  │
  └─ Скачивание файлов: public/export.php (XLSX), public/faxogram.php (DOCX)
```

- **Точка входа веб-сервера:** корневой `.htaccess` перенаправляет всё в `public/`.
  Корневой `index.php` дополнительно редиректит на `public/index.php`.
- **Инициализация:** любой PHP-скрипт подключает `src/bootstrap.php`
  (сессия, конфиг, PDO, автозагрузка репозиториев, помощники, авто-миграции).
- **Авторизация:** сессия PHP (`$_SESSION['auth_user']`), пароли — `password_hash`/`password_verify`.
- **JSON API:** все AJAX-запросы идут в `public/api/index.php?action=...&op=...`.
- **Рендеринг:** HTML собирается на сервере (`head.php` + страница + `footer.php`),
  данные таблиц/карты подгружаются JS-ом через API.

---

## 3. Дерево проекта

```
Reestr-main/
├─ .htaccess                     # rewrite корня → public/
├─ .gitignore                    # игнор конфига, логов, архива, .exe
├─ index.php                     # редирект на public/index.php
├─ setup.bat                     # установка: junction в htdocs + импорт reestr.sql
├─ add_account.bat               # запуск tools/add_account.php
├─ r.json()).then(console.log)   # пустой случайный файл-артефакт (см. п. 10)
├─ dump_docx.py                  # диагностика DOCX (текст параграфов)
├─ dump_docx2.py                 # диагностика DOCX (свойства параграфов и связи)
├─ dump_docx3.py                 # извлечение media из DOCX
│
├─ archive/                      # архив записей (вне public/)
│  ├─ .htaccess                  # Require all denied
│  ├─ README.txt                 # описание архива
│  ├─ 2026-12.jsonl              # накопленный архив (генерируется, в .gitignore)
│  ├─ .archive.lock              # lock-файл архиватора (runtime)
│  └─ .last-run                  # маркер последнего месяца (runtime)
│
├─ faxogramm/                    # шаблоны и картинки для факсограмм
│  ├─ faxogramm_obrazets.docx    # образец факсограммы
│  ├─ image1.png                 # бланк, вставляется первым в DOCX
│  └─ 1.png                      # дополнительное изображение/исходник
│
├─ logo/                         # логотипы проекта
│  ├─ Итоговый.svg
│  └─ Итоговый_ImgID1.png
│
├─ public/                       # веб-корень приложения
│  ├─ index.php                  # Главная: статистика, карта, график
│  ├─ login.php                  # вход
│  ├─ logout.php                 # выход
│  ├─ outages.php                # список отключений
│  ├─ outage_form.php            # форма отключения/благоустройства
│  ├─ improvements.php           # список благоустройств (обёртка outages.php)
│  ├─ improvement_form.php       # форма благоустройства (обёртка outage_form.php)
│  ├─ appeals.php                # список обращений
│  ├─ appeal_form.php            # карточка обращения
│  ├─ stats.php                  # статистика операторов
│  ├─ archive.php                # архив (только admin)
│  ├─ accounts.php               # учётные записи (только admin)
│  ├─ admin_audit.php            # журнал действий (только admin)
│  ├─ admin_delete.php           # удаление по периоду (только admin)
│  ├─ admin_stats.php            # legacy-редирект на stats.php
│  ├─ export.php                 # выгрузка XLSX
│  ├─ faxogram.php               # выгрузка DOCX-факсограммы
│  ├─ api/
│  │  └─ index.php               # единый JSON API
│  ├─ partials/
│  │  ├─ head.php                # <head>, сайдбар, шапка, открытие <main>
│  │  └─ footer.php              # закрытие разметки, подключение JS
│  ├─ assets/
│  │  ├─ css/app.css             # все стили приложения
│  │  └─ js/                     # клиентские скрипты страниц
│  │     ├─ common.js
│  │     ├─ main.js
│  │     ├─ outages.js
│  │     ├─ outage_form.js
│  │     ├─ appeals.js
│  │     ├─ appeal_form.js
│  │     ├─ stats.js
│  │     ├─ archive.js
│  │     ├─ accounts.js
│  │     ├─ admin_audit.js
│  │     └─ admin_delete.js
│  └─ logo/
│     └─ Итоговый_ImgID1.png     # копия логотипа для веба
│
├─ sql/
│  ├─ reestr.sql                 # схема БД + безопасные миграции
│  └─ test_data.txt              # тестовые данные (90 обращений, 100 отключений)
│
├─ src/                          # серверное ядро
│  ├─ bootstrap.php              # сессия, PDO, помощники, миграции, архив
│  ├─ config.php                 # настройки БД, ключи Яндекса, карта
│  ├─ FaxogramGenerator.php      # генератор DOCX-факсограммы
│  └─ repositories/
│     ├─ AccountRepository.php
│     ├─ AppealRepository.php
│     ├─ HouseRepository.php
│     └─ OutageRepository.php
│
└─ tools/                        # утилиты командной строки
   ├─ add_account.php            # создание аккаунта из консоли
   ├─ make_faxogram.py           # генератор DOCX на Python
   └─ scan_faxogram_sample.py    # проверка структуры DOCX
```

---

## 4. Корневые файлы

| Файл | Роль и содержимое |
| --- | --- |
| `.htaccess` | Включает `RewriteEngine`, не трогает уже направленные `public/`, пустой запрос ведёт на `public/index.php`, всё остальное — в `public/`. |
| `index.php` | Простой PHP-редирект (302) на `public/index.php` с учётом текущего каталога. |
| `.gitignore` | Игнорирует `src/config.php` (локальные креды), `.env`, ключи, логи, `*.tmp`, `*.bak`, `archive/*.jsonl`, lock-файлы архива и локальные `*.exe`. |
| `setup.bat` | Быстрая установка под XAMPP: создаёт junction `htdocs/<проект>` → папка проекта, проверяет MySQL по TCP, по запросу импортирует `sql/reestr.sql`, выводит ссылку запуска. |
| `add_account.bat` | Находит `php.exe` (XAMPP или PATH) и запускает `tools/add_account.php`. |
| `dump_docx.py` | Диагностика: печатает текст всех параграфов `word/document.xml` из DOCX. |
| `dump_docx2.py` | Диагностика: печатает текст, свойства параграфов (`pPr`) и изображения/связи DOCX. |
| `dump_docx3.py` | Извлекает все файлы `word/media/*` из DOCX в указанную папку. |
| `r.json()).then(console.log)` | Пустой (0 байт) файл со случайным именем — очевидный артефакт копирования/консоли; на работу не влияет, его можно удалить. |
| `xampp-windows-x64-...exe` | Локальный установщик XAMPP, в `.gitignore`, к приложению не относится. |

---

## 5. Каталог `src/` — серверное ядро

### 5.1 `src/config.php`

Возвращает массив настроек:

- `db` — host `127.0.0.1`, port `3306`, name `reestr`, user `root`, пустой пароль, `utf8mb4`;
- `yandex_maps_api_key`, `yandex_geocoder_api_key` — ключи Яндекс.Карт и HTTP-геокодера;
- `map_center` — центр Омска `[54.9893, 73.3682]`;
- `map_bounds` — прямоугольник допустимых координат;
- `map_zoom` — начальный зум.

> Файл указан в `.gitignore`, но уже отслеживается git; при смене окружения правится вручную.

### 5.2 `src/bootstrap.php`

Подключается всеми страницами и API. Делает:

1. `session_start()`, включает вывод ошибок (для продакшена отключается).
2. `config()` — статически кэширует конфиг.
3. `app_base_url()` — вычисляет базовый URL (`BASE`) по `SCRIPT_NAME`, корректно обрабатывая `/api/`.
4. Авторизация:
   - `auth_user()` — текущий пользователь из сессии;
   - `login_user(array $user)` — пересоздаёт сессию, сохраняет id/login/ФИО/роль;
   - `logout_user()` — очищает сессию и куки;
   - `require_auth()` — требует вход и **перепроверяет активность аккаунта в БД**;
   - `require_admin()` — дополнительно требует роль `admin` (иначе 403).
5. CSRF: `csrf_token()` (32 случайных байта) и `verify_csrf_token()` (через `hash_equals`).
6. Константы `BASE`, `YANDEX_MAPS_KEY`, `YANDEX_GEOCODER_KEY`, `MAP_CENTER`, `MAP_BOUNDS`, `MAP_ZOOM`.
7. Класс `Database` — singleton PDO (исключения, `FETCH_ASSOC`, реальные prepared statements).
8. Автозагрузчик `spl_autoload_register` для четырёх репозиториев.
9. Помощники:
   - `json_response(array, code)` — JSON-ответ и выход;
   - `fail(string, code)` — ответ `{ok:false,error}`;
   - `body_input()` — объединяет `$_POST` и JSON-тело запроса;
   - `e(?string)` — HTML-экранирование;
   - `get_stats()` — сводка для Главной/бейджей: число адресов в отключении, суммы МКД/соц/прочее, обращения в работе, активные благоустройства;
   - `audit_log(action, entity, entityId, before, after)` — пишет действие в `audit_log`;
   - `archive_recent_records()` — раз в календарный месяц дописывает в `archive/YYYY-MM.jsonl` снимок обращений и отключений за последние 3 месяца (lock-файл + маркер месяца, без дублей);
   - `ensure_feature_schema()` — «ленивая» миграция: добавляет недостающие колонки/типы/таблицу `audit_log` и бэкфиллит `closed_at`/`closed_by`.
10. В конце выполняет `ensure_feature_schema()` и `archive_recent_records()`.

### 5.3 `src/FaxogramGenerator.php`

Генератор DOCX-факсограммы по образцу `faxogramm/faxogramm_obrazets.docx`.

- `build(array $outage, array $signer = []): string` — читает `faxogramm/image1.png`, собирает ZIP-пакет DOCX в памяти и возвращает бинарную строку; `$signer` содержит `full_name` и `position` подписывающего оператора;
- `document(array $outage, array $signer = [])` — формирует `word/document.xml`: бланк-изображение **первым элементом**, затем шапка, «ФАКСОГРАММА», адрес, причина, период, список отключаемых объектов, итоговые количества, табличная подпись (должность из аккаунта слева, ФИО оператора справа) вместо блока «Зам. Генерального директора… / Р.Г. Завгородний»;
- `signatureTable()`, `signatureCell()` — таблица подписи без границ: должность в левой ячейке с выравниванием по левому краю, ФИО в правой — по правому;
- `imageParagraph()` — вставляет PNG через DrawingML (`rId6`, фиксированные размеры);
- `p()`, `r()`, `tab()` — конструкторы параграфов, текстовых runs и табуляции;
- `line()`, `periodPart()`, `supplyPhrase()` — нормализация текста и дат, подбор фразы («горячего водоснабжения» и т.п.) по причине;
- `contentTypes()`, `rootRels()`, `documentRels()`, `styles()` — служебные части OOXML;
- `zip(array $files)` — минимальный ZIP-writer (локальные заголовки + центральный каталог) без `ZipArchive`, которого нет в XAMPP.

### 5.4 `src/repositories/` — слой доступа к данным

Все репозитории получают PDO через `Database::pdo()`.

**`AccountRepository.php`** — аккаунты:
- `findByLogin(login)` — поиск по логину;
- `verify(login, password)` — проверка активности и `password_verify`;
- `all()` — список без хэшей;
- `create(...)` — валидация и вставка с `password_hash`;
- `update(id, ..., actorId)` — транзакционное обновление с защитой: нельзя понизить/отключить себя и нельзя убрать последнего активного админа;
- `delete(id, actorId)` — удаление с теми же защитами;
- приватные валидаторы `validateLogin`, `validatePassword` (≥10 символов), `validateFullName`, `validateRole`.

**`AppealRepository.php`** — обращения:
- `list(q, todayOnly, fields, status, from, to)` — фильтры + поиск по выбранным полям (ID, адрес, ФИО, телефон, тип, статус, даты, оператор);
- `find(id)`;
- `create(...)` — типы `information`/`false_call` сразу получают статус `completed` и `closed_at`/`closed_by`;
- `update(...)` — сохраняет/сбрасывает дату закрытия;
- `setStatus(id, status, operatorName)` — закрытие с `NOW()` и проверкой существования;
- `delete(id)`;
- `operatorStats(from, to)` — принято/закрыто по каждому оператору.

**`HouseRepository.php`** — адреса домов:
- `all(q)` — список с числом активных отключений, поиск по ID/адресу;
- `find(id)`;
- `findOrCreate(address, lat, lng)` — поиск по адресу, обновление координат или создание; валидация длины 5–255;
- `update(id, address, lat, lng)`;
- `delete(id)`.

**`OutageRepository.php`** — отключения/повреждения/благоустройства:
- `list(q, type, status, from, to)` — JOIN с `houses`, фильтры по типу (в т.ч. псевдотип `outage` = shutdown+damage), статусу, периоду фактического начала, «умный» поиск по ID/адресу/причине/названиям категорий и видов;
- `active()` — активные отключения и повреждения для карты;
- `find(id)`;
- `create(...)` / `update(array $in)` (частичное обновление) / `delete(id)`;
- `validType()`, `validDetail()` — проверка допустимых значений.

---

## 6. Каталог `public/` — веб-приложение

### 6.1 Общие части

**`partials/head.php`** — открывает HTML, подключает шрифты и `app.css`, объявляет `window.APP` (base, hasYandex, readOnly) и `window.YMAPS`, подключает API Яндекс.Карт, рисует сайдбар с разделами (архив/журнал/удаление/пользователи — только admin), шапку с пользователем, выбором автообновления и часами, открывает `<main class="content">`.

**`partials/footer.php`** — закрывает `<main>`/`.shell`, добавляет контейнер тостов, повторно объявляет `window.APP`, подключает `common.js` и скрипт страницы (`$pageScript`) с версией по `filemtime`.

### 6.2 Страницы

| Файл | Доступ | Назначение |
| --- | --- | --- |
| `index.php` | авторизованные | Главная: 4 счётчика, карта с ползунком времени, переключаемый месячный график (обращения/отключения). |
| `login.php` | гость | Автономная страница входа; проверяет логин/пароль через `AccountRepository::verify`, поддерживает `next`. |
| `logout.php` | авторизованные | `logout_user()` и редирект на вход. |
| `outages.php` | авторизованные | Список отключений: поиск, фильтр по типу/статусу/периоду, экспорт, создание, закрытие, факсограмма. Тот же файл обслуживает благоустройства (`$isImprovementPage`). |
| `improvements.php` | авторизованные | Двухстрочная обёртка: подключает `outages.php`, который определяет страницу по имени скрипта. |
| `outage_form.php` | оператор/admin | Создание/редактирование отключения или благоустройства; подсказки адреса, динамические поля, закрытие/удаление, предзаполнение из отключения (`from_outage`). Роль `user` редиректится на список. |
| `improvement_form.php` | оператор/admin | Выставляет `$_GET['type']='improvement'` и подключает `outage_form.php`. |
| `appeals.php` | авторизованные | Список обращений: поиск по выбранным полям, фильтр статуса/периода, экспорт, создание. |
| `appeal_form.php` | авторизованные (запись — не `user`) | Карточка обращения: создание/редактирование, закрытие, удаление; для `user` поля блокируются. |
| `stats.php` | авторизованные | Таблица «оператор — принято — закрыто» с фильтром периода. |
| `archive.php` | **admin** | Читает `archive/YYYY-MM.jsonl`, отдаёт записи в JS, фильтры по разделу/статусу/периоду/поиску. |
| `accounts.php` | **admin** | CRUD пользователей (создание, редактирование в `<dialog>`, удаление) + CSRF + аудит. |
| `admin_audit.php` | **admin** | Журнал действий с фильтрами по периоду, оператору, действию, разделу. |
| `admin_delete.php` | **admin** | Массовое удаление обращений/отключений за период. |
| `admin_stats.php` | авторизованные | Legacy-редирект 302 на `stats.php`. |
| `export.php` | авторизованные | Формирует XLSX (см. п. 6.3). |
| `faxogram.php` | авторизованные | По `id` отключения строит DOCX через `FaxogramGenerator`; подпись берёт из текущей учётной записи (должность `position` и ФИО) и отдаёт файл как вложение. |

### 6.3 `public/export.php` — экспорт в Excel

- Принимает `type=appeals|outages`, `from`, `to`; не-админам период принудительно ограничивается последним месяцем.
- `export_filter()` — строгая проверка даты `Y-m-d H:i`.
- `create_xlsx(rows, dateColumns, numericColumns, sheetName)` — собирает минимальный OOXML-пакет (лист, стили, книга).
- `xlsx_cell()`, `xlsx_date_serial()`, `xlsx_column_name()`, `xlsx_escape()` — ячейки, серийные даты Excel, имена колонок, XML-экранирование.
- `xlsx_zip(files)` — ZIP через `gzdeflate` (снова из-за отсутствия `ZipArchive`).
- `export_outage_type/detail()`, `export_appeal_type()` — человекочитаемые подписи.

### 6.4 `public/api/index.php` — JSON API

Единая точка для JS. Перед switch:

- требует авторизацию (401), перепроверяет активность аккаунта;
- запрещает не-GET запросы роли `user` (403);
- читает `action`, `op` и тело (`body_input`);
- ловит `PDOException`/`Throwable` и отдаёт `{ok:false,error}`.

Действия (`action`):

| Action | op | Что делает |
| --- | --- | --- |
| `geocode` | — | Поиск адреса через HTTP-геокодер Яндекса в границах Омска (минимум 3 символа). Сейчас подсказки в форме идут через JS API Яндекс.Карт в браузере (`AddressSuggest`), этот action оставлен как серверный запасной вариант. |
| `stats` | — | Сводка `get_stats()`. |
| `monthly_stats` | — | Число обращений и отключений по дням текущего месяца. |
| `operator_stats` | — | Принято/закрыто по операторам за период. |
| `audit` | — | Журнал (admin): фильтры + списки значений для селектов, лимит 5000. |
| `delete_period` | — | Массовое удаление (admin) в транзакции + запись в журнал. |
| `map` | — | Активные отключения с координатами + обращения; закрытые отключения и удалённые обращения восстанавливаются из `audit_log` для исторической карты. |
| `houses` | `list` / `update` / `delete` | Адреса домов (delete — admin), с аудитом. |
| `outages` | `get` / `list` / `create` / `update` / `delete` | Отключения: валидация типов/видов/количеств, автосоздание дома, при `is_active=0` запись закрывается удалением с событием `close`, аудит. |
| `appeals` | `get` / `list` / `create` / `update` / `delete` / `set_status` | Обращения: валидация, автоподстановка оператора из аккаунта, закрытие, аудит. |

Локальные помощники API: `self_lat`, `self_lng`, `api_admin_only`, `api_datetime_filter`, `api_datetime_end_filter` (конец минуты `:59`), `api_required_filter`, `self_datetime`, `self_required_datetime`, `self_validate_appeal`, `self_validate_appeal_details`.

---

## 7. `public/assets/` — стили и клиентские скрипты

### 7.1 `css/app.css`

Единый файл стилей: CSS-переменные темы (бело-чёрно-красная палитра, шрифты
Unbounded/Golos Text/JetBrains Mono), каркас (сайдбар, шапка, контент), панели,
таблицы, «пилюли» статусов и категорий, формы, модалки/диалоги, тосты,
карта, графики, адаптивность, стили архива и журнала.

### 7.2 JS-файлы

**`common.js`** — общая библиотека (глобальные `$`, `$$`):
- `esc()` / `hl()` — экранирование и подсветка поиска;
- `api(params, opts)` — fetch к `api/index.php`, нормализация ошибок;
- `toast()`, `debounce()`, `countUp()`, `fmtDT()`, `confirmSwap()`;
- `startClock()`, `loadBadges()` — часы и бейджи меню;
- класс `AddressSuggest` — подсказки адреса (локальные `houses` + Яндекс-геокодер, клавиатурная навигация, пины lat/lng);
- `setupPageRefresh()` — автообновление страницы с сохранением в `localStorage`;
- `saveExcelFile()` — сохранение XLSX через File System Access API.

**`main.js`** — Главная:
- `loadStats()` — анимация счётчиков;
- `loadMonthlyCharts()` / `renderMonthlyChart()` / `drawMonthlyChart()` — график на canvas;
- `initMap()` — Яндекс.Карта, сбор «таймлайна» событий, `renderMapAt()` — отрисовка отключений/повреждений/благоустройств и «горячих» адресов (>3 звонков) на выбранный момент;
- `showFallback()` — сообщение, если карта не загрузилась.

**`outages.js`** — список отключений/благоустройств: фильтры, модалка «Создать благоустройство?», загрузка/рендер таблицы, переход в карточку, закрытие записи, обновление ссылки экспорта.

**`outage_form.js`** — форма отключения/благоустройства: переключение полей по типу, загрузка записи, предзаполнение из отключения, сбор/валидация данных, создание/обновление/закрытие/удаление, закрытие исходного отключения после создания благоустройства.

**`appeals.js`** — список обращений: панель фильтров, поиск по выбранным полям, рендер таблицы, переход в карточку, ссылка экспорта.

**`appeal_form.js`** — карточка обращения: загрузка при `?id=`, клиентская валидация, создание/обновление, закрытие, удаление, режим только-чтение.

**`stats.js`** — статистика операторов: фильтр периода, загрузка и рендер, локальный поиск по имени.

**`archive.js`** — архив: парсит JSON из `#ar-data`, фильтрует по разделу/статусу/дате/поиску, нормализует статусы и типы, рендерит таблицу.

**`accounts.js`** — диалог редактирования пользователя: заполнение полей, защита собственной учётной записи (скрытые поля role/is_active), повторное открытие после ошибки.

**`admin_audit.js`** — журнал: загрузка с фильтрами, заполнение селектов, локальный поиск, человекочитаемая расшифровка изменений (`summarizeAudit`).

**`admin_delete.js`** — подтверждение и вызов `delete_period`.

---

## 8. База данных (`sql/reestr.sql`)

Скрипт **не удаляет данные**: создаёт таблицы при первой установке и аккуратно
добавляет недостающие поля/индексы на старых базах через процедуру
`migrate_reestr_schema()`.

Таблицы:

| Таблица | Ключевые поля |
| --- | --- |
| `accounts` | `login` (unique), `full_name`, `position` (должность для подписи факсограммы, у всех `Оператор диспечерской службы "АО Тепловая компания"`), `password_hash`, `role` ENUM(`operator`,`admin`,`user`), `is_active`, `created_at` |
| `houses` | `address` (unique 191), `lat`, `lng`, `created_at` |
| `outages` | `house_id` (FK → houses, CASCADE), `type` ENUM(`shutdown`,`damage`,`improvement`), `detail_type` ENUM(`full_shutdown`,`supply_without_circulation`,`damage_without_shutdown`), `planned_start`, `actual_start`, `planned_end`, `reason`, `mkd_count`, `social_count`, `other_count`, `operator_name`, `is_active`, `created_at` |
| `appeals` | `address`, `fio`, `phone`, `subject`, `type` ENUM(`no_hot_water`,`no_heating`,`information`,`other`,`false_call`), `status` ENUM(`in_work`,`completed`), `call_at`, `operator_name`, `lat`, `lng`, `created_at`, `updated_at`, `closed_at`, `closed_by` |
| `audit_log` | `actor_id`, `actor_name`, `action`, `entity`, `entity_id`, `details` JSON, `created_at` |

Миграции покрывают: роли, `full_name`, `position` (должность аккаунтов), `call_at` (из `created_at`), `operator_name`,
`subject`, `type`/`status` обращений, `detail_type`, счётчики, `planned_start`,
переименование `start_at` → `actual_start`, `closed_at`/`closed_by`, индексы.

`sql/test_data.txt` — тестовый набор: аккаунт `test_user` / `TestUser12345`,
30 адресов Омска, 90 обращений, 70 отключений/повреждений и 30 благоустройств;
повторный запуск очищает прошлые тестовые записи.

---

## 9. `tools/` и вспомогательные модули

| Файл | Роль |
| --- | --- |
| `tools/add_account.php` | CLI-создание аккаунта: валидация логина/ФИО/пароля, скрытый ввод пароля (PowerShell `Read-Host -AsSecureString` на Windows), первый созданный аккаунт получает роль `admin`, остальные — `operator`. |
| `tools/make_faxogram.py` | Python-генератор той же факсограммы DOCX (только stdlib): `document_xml`, `package_parts`, `make_docx`, CLI `--json`, `--out`, `--image`, `--set KEY=VALUE` (для подписи — `position` и `signer_full_name`). Удобен для офлайн-проверки шаблона. |
| `tools/scan_faxogram_sample.py` | Проверяет DOCX: размеры страницы/полей, число параграфов, что первое изображение идёт **выше первого текста**, перечисляет media. |
| `dump_docx.py` | Быстрый дамп текста DOCX. |
| `dump_docx2.py` | Дамп текста + свойств параграфов + связей изображений. |
| `dump_docx3.py` | Извлечение `word/media/*` из DOCX. |

`faxogramm/` содержит образец `faxogramm_obrazets.docx` и картинку бланка
`image1.png`, которая вставляется в начало каждой факсограммы.

---

## 10. Роли и права

| Роль | Возможности |
| --- | --- |
| `admin` | Всё: просмотр, создание/изменение/удаление записей, архивы, журнал, удаление по периоду, управление пользователями. |
| `operator` | Просмотр и работа с отключениями/обращениями, экспорт, факсограммы; без админ-разделов. |
| `user` | Только просмотр: API блокирует любые не-GET запросы, интерфейс скрывает кнопки создания/редактирования, формы становятся read-only. |

Дополнительно:

- `require_auth()` при каждом запросе сверяет `is_active` в БД — отключённый пользователь теряет сессию;
- в `accounts.php` и `AccountRepository` нельзя удалить/понизить себя или последнего активного администратора;
- все значимые изменения пишутся в `audit_log` (создание/изменение/закрытие/удаление, удаление за период, действия с аккаунтами).

---

## 11. Ключевые потоки данных

**Отключение / благоустройство:**
`outage_form.php` → `outage_form.js` → `api?action=outages&op=create|update`
→ проверки → `HouseRepository::findOrCreate` → `OutageRepository::create/update`
→ `audit_log` → JSON → тост и переход к списку → `outages.js` перечитывает `op=list`.

**Обращение:**
`appeal_form.php` → `appeal_form.js` → `api?action=appeals&op=create|update|set_status|delete`
→ `AppealRepository` → `audit_log` → возврат в список.

**Карта:**
`main.js` → `api?action=map` → активные отключения + обращения + восстановленные
из `audit_log` события → клиент строит таймлайн и рисует объекты на выбранный момент.

**Архив:**
`src/bootstrap.php` (`archive_recent_records`) раз в месяц пишет JSONL →
`archive.php` читает выбранный месяц → встраивает JSON в `#ar-data` →
`archive.js` фильтрует и рендерит.

**Экспорт/факсограмма:**
`export.php` и `faxogram.php` отдают готовые бинарные файлы (XLSX/DOCX),
собранные вручную (без внешних библиотек), поэтому работают на стандартном XAMPP.

---

## 12. Запуск и окружение

1. Установить XAMPP (Apache + MySQL + PHP 8).
2. Запустить `setup.bat` (создаст junction в `htdocs` и предложит импорт БД)
   либо вручную импортировать `sql/reestr.sql` через phpMyAdmin.
3. Проверить `src/config.php` (доступ к MySQL, ключи Яндекса).
4. Открыть `http://localhost/<проект>/`.
5. Первого пользователя создать через `add_account.bat` (он получит роль `admin`),
   дальше пользователей добавлять в разделе «Пользователи».

Требования: PHP с расширениями PDO MySQL, mbstring, zlib; MySQL 5.7+/MariaDB;
доступ в интернет для Яндекс.Карт и геокодера (иначе карта покажет fallback).
`ZipArchive` не требуется — ZIP для XLSX/DOCX собирается вручную.

---

## 13. Замечания по репозиторию

- `src/config.php` содержит реальные ключи и параметры БД, но перечислен в
  `.gitignore`; при публикации стоит вынести секреты в переменные окружения.
- `public/assets/js/main.js` и `sql/test_data.txt` — рабочие пользовательские
  файлы, менять их нужно осознанно.
- Файл `r.json()).then(console.log)` пустой и, судя по имени, появился случайно
  при копировании команды; его безопасно удалить.
- В корне лежит установщик XAMPP (~200 МБ) — он игнорируется git и не входит
  в приложение.
- Архив и lock-файлы (`archive/*.jsonl`, `.archive.lock`, `.last-run`)
  генерируются во время работы и в git не попадают.
