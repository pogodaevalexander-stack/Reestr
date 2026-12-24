<?php
/**
 * JSON API «Реестра» — единственная точка для JavaScript.
 *
 *   GET  api/index.php?action=stats
 *   GET  api/index.php?action=map
 *   GET  api/index.php?action=houses&op=list&q=…
 *   POST api/index.php?action=houses&op=update|delete
 *   (аналогично: outages, appeals)
 */
require_once __DIR__ . '/../../src/bootstrap.php';

if (auth_user() === null) {
    fail('Необходима авторизация.', 401);
}
$apiUser = auth_user();
$accountCheck = Database::pdo()->prepare('SELECT login, full_name, role, is_active FROM accounts WHERE id = ? LIMIT 1');
$accountCheck->execute([(int)$apiUser['id']]);
$activeAccount = $accountCheck->fetch();
if ($activeAccount === false || (int)$activeAccount['is_active'] !== 1) {
    logout_user();
    fail('Учётная запись неактивна. Войдите в систему заново.', 401);
}
$_SESSION['auth_user'] = array_merge($apiUser, [
    'login' => $activeAccount['login'], 'full_name' => $activeAccount['full_name'], 'role' => $activeAccount['role'],
]);
$apiUser = $_SESSION['auth_user'];

$action = (string)($_GET['action'] ?? '');
$op     = (string)($_GET['op'] ?? 'list');
$in     = body_input();

if (($apiUser['role'] ?? '') === 'user' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    fail('Роль «Пользователь» имеет доступ только для просмотра.', 403);
}

try {
    switch ($action) {

        case 'geocode': {
            $query = trim((string)($_GET['q'] ?? ''));
            if (mb_strlen($query) < 3) {
                json_response(['ok' => true, 'data' => []]);
            }
            if (YANDEX_GEOCODER_KEY === '') {
                fail('Не настроен ключ HTTP Геокодера.', 503);
            }

            [[$south, $west], [$north, $east]] = MAP_BOUNDS;
            $url = 'https://geocode-maps.yandex.ru/v1/?' . http_build_query([
                'apikey' => YANDEX_GEOCODER_KEY,
                'format' => 'json',
                'lang' => 'ru_RU',
                'results' => 6,
                'rspn' => 1,
                'bbox' => "$west,$south~$east,$north",
                'geocode' => 'Омская область, ' . $query,
            ], '', '&');

            $caFile = __DIR__ . '/../../src/cacert.pem';
            $decoded = null;
            $detail = '';

            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                $curlOptions = [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_USERAGENT => 'Reestr/1.0',
                    CURLOPT_HTTPHEADER => ['Accept: application/json'],
                ];
                if (is_file($caFile)) {
                    $curlOptions[CURLOPT_CAINFO] = $caFile;
                }
                curl_setopt_array($ch, $curlOptions);
                $curlResponse = curl_exec($ch);
                $curlError = curl_error($ch);
                $curlCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $decoded = is_string($curlResponse) ? json_decode($curlResponse, true) : null;
                if (!is_array($decoded)) {
                    $detail = $curlError !== '' ? $curlError : ('HTTP ' . $curlCode);
                    if (is_string($curlResponse) && trim($curlResponse) !== '') {
                        $snippet = trim((string)preg_replace('/\s+/', ' ', strip_tags($curlResponse)));
                        if ($snippet !== '') {
                            $detail .= '; ответ: ' . mb_substr($snippet, 0, 180);
                        }
                    }
                }
            } else {
                $contextOptions = [
                    'http' => [
                        'timeout' => 8,
                        'ignore_errors' => true,
                        'header' => "Accept: application/json\r\nUser-Agent: Reestr/1.0\r\n",
                    ],
                ];
                if (is_file($caFile)) {
                    $contextOptions['ssl'] = [
                        'verify_peer' => true,
                        'verify_peer_name' => true,
                        'cafile' => $caFile,
                    ];
                }
                error_clear_last();
                $streamResponse = @file_get_contents($url, false, stream_context_create($contextOptions));
                $decoded = is_string($streamResponse) ? json_decode($streamResponse, true) : null;
                if (!is_array($decoded)) {
                    $lastErr = error_get_last()['message'] ?? '';
                    $detail = $lastErr !== '' ? (string)$lastErr : (string)($http_response_header[0] ?? '');
                    if (is_string($streamResponse) && trim($streamResponse) !== '') {
                        $snippet = trim((string)preg_replace('/\s+/', ' ', strip_tags($streamResponse)));
                        if ($snippet !== '') {
                            $detail .= '; ответ: ' . mb_substr($snippet, 0, 180);
                        }
                    }
                }
            }

            if (!is_array($decoded)) {
                $detail = (string)preg_replace('/([?&]apikey=)[^&\s]+/i', '$1***', $detail);
                fail('Не удалось получить ответ от Геокодера Яндекса. ' . ($detail !== '' ? ('Причина: ' . $detail) : 'Проверьте ключ и подключение.'), 502);
            }
            if (isset($decoded['error'])) {
                $apiError = is_scalar($decoded['error'])
                    ? (string)$decoded['error']
                    : (string)json_encode($decoded['error'], JSON_UNESCAPED_UNICODE);
                fail('Геокодер Яндекса отклонил запрос: ' . $apiError, 502);
            }

            $members = $decoded['response']['GeoObjectCollection']['featureMember'] ?? [];
            $data = [];
            foreach ($members as $member) {
                $object = $member['GeoObject'] ?? [];
                $text = $object['metaDataProperty']['GeocoderMetaData']['text'] ?? '';
                $position = preg_split('/\s+/', trim((string)($object['Point']['pos'] ?? '')));
                if ($text === '' || count($position) !== 2 || !is_numeric($position[0]) || !is_numeric($position[1])) {
                    continue;
                }
                $lng = (float)$position[0];
                $lat = (float)$position[1];
                if ($lat < $south || $lat > $north || $lng < $west || $lng > $east) {
                    continue;
                }
                $data[] = ['text' => $text, 'lat' => $lat, 'lng' => $lng];
            }
            json_response(['ok' => true, 'data' => $data]);
        }

        case 'stats':
            json_response(['ok' => true, 'data' => get_stats()]);
            break;

        case 'monthly_stats': {
            $monthStart = new DateTimeImmutable('first day of this month 00:00:00');
            $nextMonth = $monthStart->modify('first day of next month');
            $daysInMonth = (int)$monthStart->format('t');
            $pdo = Database::pdo();
            $appealsQuery = $pdo->prepare('SELECT DAY(created_at) AS day, COUNT(*) AS total FROM appeals WHERE created_at >= ? AND created_at < ? GROUP BY DAY(created_at)');
            $appealsQuery->execute([$monthStart->format('Y-m-d H:i:s'), $nextMonth->format('Y-m-d H:i:s')]);
            $outagesQuery = $pdo->prepare("SELECT DAY(created_at) AS day, COUNT(*) AS total FROM outages WHERE created_at >= ? AND created_at < ? AND type IN ('shutdown','damage') GROUP BY DAY(created_at)");
            $outagesQuery->execute([$monthStart->format('Y-m-d H:i:s'), $nextMonth->format('Y-m-d H:i:s')]);
            $appeals = array_fill(1, $daysInMonth, 0);
            $outages = array_fill(1, $daysInMonth, 0);
            foreach ($appealsQuery->fetchAll() as $row) $appeals[(int)$row['day']] = (int)$row['total'];
            foreach ($outagesQuery->fetchAll() as $row) $outages[(int)$row['day']] = (int)$row['total'];
            $data = [];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $data[] = ['day' => $day, 'appeals' => $appeals[$day], 'outages' => $outages[$day]];
            }
            json_response(['ok' => true, 'data' => ['month' => $monthStart->format('Y-m'), 'days' => $data]]);
        }

        case 'operator_stats':
            $from = api_datetime_filter($_GET['from'] ?? null);
            $to = api_datetime_end_filter($_GET['to'] ?? null);
            $stats = (new AppealRepository())->operatorStats($from, $to);
            json_response(['ok' => true, 'data' => $stats]);

        case 'records_stats': {
            $from = api_datetime_filter($_GET['from'] ?? null);
            $to = api_datetime_end_filter($_GET['to'] ?? null);
            $pdo = Database::pdo();
            $appealsWhere = [];
            $outagesWhere = ["type IN ('shutdown','damage')"];
            $improvementsWhere = ["type = 'improvement'"];
            $insulationWhere = ["type = 'improvement'", "pipe_insulation = 1"];
            $appealsArgs = [];
            $outagesArgs = [];
            $improvementsArgs = [];
            $insulationArgs = [];
            if ($from !== null) {
                $appealsWhere[] = 'created_at >= ?'; $appealsArgs[] = $from;
                $outagesWhere[] = 'created_at >= ?'; $outagesArgs[] = $from;
                $improvementsWhere[] = 'created_at >= ?'; $improvementsArgs[] = $from;
                $insulationWhere[] = 'created_at >= ?'; $insulationArgs[] = $from;
            }
            if ($to !== null) {
                $appealsWhere[] = 'created_at <= ?'; $appealsArgs[] = $to;
                $outagesWhere[] = 'created_at <= ?'; $outagesArgs[] = $to;
                $improvementsWhere[] = 'created_at <= ?'; $improvementsArgs[] = $to;
                $insulationWhere[] = 'created_at <= ?'; $insulationArgs[] = $to;
            }
            $count = static function (string $sql, array $args) use ($pdo): int {
                $st = $pdo->prepare($sql);
                $st->execute($args);
                return (int)$st->fetchColumn();
            };
            $appealsSql = 'SELECT COUNT(*) FROM appeals' . ($appealsWhere ? ' WHERE ' . implode(' AND ', $appealsWhere) : '');
            $outagesSql = 'SELECT COUNT(*) FROM outages WHERE ' . implode(' AND ', $outagesWhere);
            $improvementsSql = 'SELECT COUNT(*) FROM outages WHERE ' . implode(' AND ', $improvementsWhere);
            $insulationSql = 'SELECT COUNT(*) FROM outages WHERE ' . implode(' AND ', $insulationWhere);
            json_response(['ok' => true, 'data' => [
                'appeals' => $count($appealsSql, $appealsArgs),
                'outages' => $count($outagesSql, $outagesArgs),
                'improvements' => $count($improvementsSql, $improvementsArgs),
                'pipe_insulation' => $count($insulationSql, $insulationArgs),
            ]]);
        }

        case 'audit': {
            api_admin_only($apiUser);
            $from = api_datetime_filter($_GET['from'] ?? null);
            $to = api_datetime_end_filter($_GET['to'] ?? null);
            $actor = trim((string)($_GET['actor'] ?? ''));
            $filterAction = trim((string)($_GET['filter_action'] ?? ''));
            $entity = trim((string)($_GET['entity'] ?? ''));
            $conditions = [];
            $args = [];
            if ($from !== null) { $conditions[] = 'created_at >= ?'; $args[] = $from; }
            if ($to !== null) { $conditions[] = 'created_at <= ?'; $args[] = $to; }
            if ($actor !== '') { $conditions[] = 'actor_name = ?'; $args[] = $actor; }
            if ($filterAction !== '') { $conditions[] = 'action = ?'; $args[] = $filterAction; }
            if ($entity !== '') { $conditions[] = 'entity = ?'; $args[] = $entity; }
            $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
            $st = Database::pdo()->prepare('SELECT id, actor_name, action, entity, entity_id, details, created_at FROM audit_log' . $where . ' ORDER BY id DESC LIMIT 5000');
            $st->execute($args);
            $pdo = Database::pdo();
            $filters = [
                'actors' => $pdo->query("SELECT DISTINCT actor_name FROM audit_log WHERE actor_name <> '' ORDER BY actor_name")->fetchAll(PDO::FETCH_COLUMN),
                'actions' => $pdo->query("SELECT DISTINCT action FROM audit_log WHERE action <> '' ORDER BY action")->fetchAll(PDO::FETCH_COLUMN),
                'entities' => $pdo->query("SELECT DISTINCT entity FROM audit_log WHERE entity <> '' ORDER BY entity")->fetchAll(PDO::FETCH_COLUMN),
            ];
            json_response(['ok' => true, 'data' => $st->fetchAll(), 'filters' => $filters]);
        }

        case 'delete_period': {
            api_admin_only($apiUser);
            $from = api_required_filter($_POST['from'] ?? $in['from'] ?? null);
            $to = api_datetime_end_filter($_POST['to'] ?? $in['to'] ?? null);
            if ($to === null) fail('Для удаления обязательно укажите начало и конец периода.');
            $entity = (string)($in['entity'] ?? '');
            $allowed = ['appeals', 'outages', 'improvements'];
            if (!in_array($entity, $allowed, true) || $from > $to) fail('Укажите корректный раздел и период.');

            $table = $entity === 'appeals' ? 'appeals' : 'outages';
            $column = $entity === 'appeals' ? 'call_at' : 'actual_start';
            $typeCondition = '';
            $args = [$from, $to];
            if ($entity === 'outages') {
                $typeCondition = " AND `type` IN ('shutdown','damage')";
            } elseif ($entity === 'improvements') {
                $typeCondition = " AND `type` = 'improvement'";
            }

            $pdo = Database::pdo();
            $pdo->beginTransaction();
            try {
                $query = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` BETWEEN ? AND ?" . $typeCondition);
                $query->execute($args);
                $deletedCount = (int)$query->fetchColumn();
                $delete = $pdo->prepare("DELETE FROM `$table` WHERE `$column` BETWEEN ? AND ?" . $typeCondition);
                $delete->execute($args);
                audit_log('period_delete', $entity, null, null, ['from' => $from, 'to' => $to, 'count' => $deletedCount]);
                $pdo->commit();
                json_response(['ok' => true, 'data' => ['deleted' => $deletedCount]]);
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        }

        case 'map': {
            $pdo = Database::pdo();

            $houses = [];
            foreach ($pdo->query('SELECT id, address, lat, lng FROM houses')->fetchAll() as $house) {
                $houses[(int)$house['id']] = $house;
            }

            // Отключения + благоустройства: активные записи с координатами.
            $outages = $pdo->query("
                SELECT o.id, o.type, o.reason, o.actual_start, o.pipe_insulation, h.address, h.lat, h.lng
                FROM outages o
                JOIN houses h ON h.id = o.house_id
                WHERE o.is_active = 1
                AND h.lat IS NOT NULL AND h.lng IS NOT NULL
            ")->fetchAll();
            foreach ($outages as &$outage) $outage['closed_at'] = null;
            unset($outage);

            // Закрытые отключения удаляются из таблицы — восстанавливаем их из журнала действий.
            $closedOutages = $pdo->query("
                SELECT entity_id, created_at, details
                FROM audit_log
                WHERE entity = 'outage' AND action IN ('close', 'delete')
                  AND entity_id IS NOT NULL AND details IS NOT NULL
                ORDER BY created_at ASC
            ")->fetchAll();
            $seenOutages = [];
            foreach ($closedOutages as $event) {
                $id = (int)$event['entity_id'];
                if (isset($seenOutages[$id])) continue;
                $details = json_decode((string)$event['details'], true);
                $before = is_array($details['before'] ?? null) ? $details['before'] : null;
                if ($before === null) continue;
                $house = $houses[(int)($before['house_id'] ?? 0)] ?? null;
                $address = (string)($before['address'] ?? ($house['address'] ?? ''));
                $lat = $before['lat'] ?? ($house['lat'] ?? null);
                $lng = $before['lng'] ?? ($house['lng'] ?? null);
                if ($lat === null || $lng === null) continue;
                $seenOutages[$id] = true;
                $outages[] = [
                    'id'           => $id,
                    'type'         => (string)($before['type'] ?? 'shutdown'),
                    'reason'       => $before['reason'] ?? null,
                    'actual_start' => $before['actual_start'] ?? null,
                    'pipe_insulation' => (int)($before['pipe_insulation'] ?? 0),
                    'address'      => $address,
                    'lat'          => $lat,
                    'lng'          => $lng,
                    'closed_at'    => $event['created_at'],
                ];
            }

            // Обращения с координатами: по ним клиент считает «горячие» адреса на нужный момент.
            $appeals = $pdo->query("
                SELECT id, address, lat, lng, fio, phone, call_at, closed_at, NULL AS deleted_at
                FROM appeals
                WHERE lat IS NOT NULL AND lng IS NOT NULL
            ")->fetchAll();
            $appealIds = array_map('intval', array_column($appeals, 'id'));

            // Удалённые обращения тоже доступны только в журнале действий.
            $deletedAppeals = $pdo->query("
                SELECT entity_id, created_at, details
                FROM audit_log
                WHERE entity = 'appeal' AND action = 'delete'
                  AND entity_id IS NOT NULL AND details IS NOT NULL
                ORDER BY created_at ASC
            ")->fetchAll();
            foreach ($deletedAppeals as $event) {
                $id = (int)$event['entity_id'];
                if (in_array($id, $appealIds, true)) continue;
                $details = json_decode((string)$event['details'], true);
                $before = is_array($details['before'] ?? null) ? $details['before'] : null;
                if ($before === null || ($before['lat'] ?? null) === null || ($before['lng'] ?? null) === null) continue;
                $appealIds[] = $id;
                $appeals[] = [
                    'id'         => $id,
                    'address'    => (string)($before['address'] ?? ''),
                    'lat'        => $before['lat'],
                    'lng'        => $before['lng'],
                    'fio'        => (string)($before['fio'] ?? ''),
                    'phone'      => (string)($before['phone'] ?? ''),
                    'call_at'    => $before['call_at'] ?? null,
                    'closed_at'  => $before['closed_at'] ?? null,
                    'deleted_at' => $event['created_at'],
                ];
            }

            json_response(['ok' => true, 'data' => [
                'outages' => $outages,
                'appeals' => $appeals,
                'now'     => date('Y-m-d H:i:s'),
            ]]);
        }
        break;

        case 'houses': {
            $r = new HouseRepository();
            switch ($op) {
                case 'list':
                    json_response(['ok' => true, 'data' => $r->all($_GET['q'] ?? null)]);

                case 'update': {
                    $id      = (int)($in['id'] ?? 0);
                    $address = trim((string)($in['address'] ?? ''));
                    if ($id <= 0 || mb_strlen($address) < 5) fail('Некорректные данные.');
                    $before = $r->find($id);
                    if ($before === null) fail('Дом не найден.', 404);
                    $r->update($id, $address, self_lat($in), self_lng($in));
                    audit_log('update', 'house', $id, $before, $r->find($id));
                    json_response(['ok' => true]);
                }

                case 'delete': {
                    api_admin_only($apiUser);
                    $id = (int)($in['id'] ?? 0);
                    $before = $r->find($id);
                    $r->delete($id);
                    audit_log('delete', 'house', $id, $before, null);
                    json_response(['ok' => true]);
                }

                default:
                    fail("Неизвестная операция: $op");
            }
        }
        break;

        case 'outages': {
            $r = new OutageRepository();
            switch ($op) {
                case 'get': {
                    $outage = $r->find((int)($_GET['id'] ?? 0));
                    if ($outage === null) fail('Отключение не найдено.', 404);
                    json_response(['ok' => true, 'data' => $outage]);
                }

                case 'list':
                    json_response(['ok' => true, 'data' => $r->list(
                        $_GET['q'] ?? null,
                        $_GET['type'] ?? 'all',
                        $_GET['status'] ?? 'all',
                        api_datetime_filter($_GET['from'] ?? null),
                        api_datetime_end_filter($_GET['to'] ?? null)
                    )]);

                case 'create': {
                    $houseId = (int)($in['house_id'] ?? 0);
                    $address = trim((string)($in['address'] ?? ''));
                    $type    = (string)($in['type'] ?? '');
                    $detailType = (string)($in['detail_type'] ?? 'full_shutdown');
                    $reason  = trim((string)($in['reason'] ?? ''));
                    $plannedStart = $type === 'improvement' ? null : self_datetime($in['planned_start'] ?? null);
                    $actualStart = $type === 'improvement'
                        ? (self_datetime($in['actual_start'] ?? null) ?? date('Y-m-d H:i:s'))
                        : self_required_datetime($in['actual_start'] ?? null, 'Укажите фактическое время отключения.');
                    $planned = $type === 'improvement' ? null : self_datetime($in['planned_end'] ?? null);
                    $mkdCount = filter_var($in['mkd_count'] ?? null, FILTER_VALIDATE_INT);
                    $socialCount = filter_var($in['social_count'] ?? null, FILTER_VALIDATE_INT);
                    $otherCount = filter_var($in['other_count'] ?? null, FILTER_VALIDATE_INT);
                    $pipeInsulation = !empty($in['pipe_insulation']) ? 1 : 0;

                    if (!OutageRepository::validType($type)) fail('Выберите категорию отключения.');
                    if (!OutageRepository::validDetail($detailType)) fail('Выберите вид отключения.');
                    if ($type !== 'improvement' && (!array_key_exists('mkd_count', $in) || !array_key_exists('social_count', $in) || !array_key_exists('other_count', $in)
                        || $mkdCount === false || $socialCount === false || $otherCount === false || $mkdCount < 0 || $socialCount < 0 || $otherCount < 0)) {
                        fail('Укажите целое неотрицательное количество МКД, соцобъектов и прочего.');
                    }
                    $operatorQuery = Database::pdo()->prepare('SELECT full_name, is_active FROM accounts WHERE id = ? LIMIT 1');
                    $operatorQuery->execute([(int)$apiUser['id']]);
                    $operator = $operatorQuery->fetch();
                    $operatorName = trim((string)($operator['full_name'] ?? ''));
                    if ($operator === false || (int)$operator['is_active'] !== 1 || $operatorName === '') {
                        fail('Заполните ФИО в учётной записи перед регистрацией отключения.', 422);
                    }
                    $houses = new HouseRepository();
                    if ($houseId > 0) {
                        $house = $houses->find($houseId);
                        if ($house === null) fail('Дом не найден в реестре.', 422);
                    } else {
                        $houseId = $houses->findOrCreate($address, self_lat($in), self_lng($in));
                    }

                    $id = $r->create($houseId, $type, $detailType, $plannedStart, $actualStart, $reason !== '' ? $reason : null, $planned,
                        $type === 'improvement' ? 0 : (int)$mkdCount, $type === 'improvement' ? 0 : (int)$socialCount,
                        $type === 'improvement' ? 0 : (int)$otherCount, $operatorName, $type === 'improvement' ? $pipeInsulation : 0);
                    audit_log('create', 'outage', $id, null, $r->find($id));
                    json_response(['ok' => true, 'data' => ['id' => $id]], 201);
                }

                case 'update':
                    $id = (int)($in['id'] ?? 0);
                    if ($id <= 0) fail('Не указано ID отключения.');
                    if (isset($in['type']) && !OutageRepository::validType((string)$in['type'])) fail('Выберите категорию отключения.');
                    if (isset($in['detail_type']) && !OutageRepository::validDetail((string)$in['detail_type'])) fail('Выберите вид отключения.');
                    foreach (['mkd_count', 'social_count', 'other_count'] as $countField) {
                        if (array_key_exists($countField, $in)) {
                            $count = filter_var($in[$countField], FILTER_VALIDATE_INT);
                            if ($count === false || $count < 0) fail('Количество домов должно быть целым неотрицательным числом.');
                            $in[$countField] = $count;
                        }
                    }
                    if (array_key_exists('pipe_insulation', $in)) {
                        $in['pipe_insulation'] = !empty($in['pipe_insulation']) ? 1 : 0;
                    }
                    $before = $r->find($id);
                    if ($before === null) fail('Отключение не найдено.', 404);
                    if (($in['type'] ?? $before['type']) === 'improvement') {
                        $in['planned_start'] = null;
                        $in['planned_end'] = null;
                        $in['mkd_count'] = 0;
                        $in['social_count'] = 0;
                        $in['other_count'] = 0;
                    } else {
                        $in['pipe_insulation'] = 0;
                    }
                    if (isset($in['address'])) {
                        $in['house_id'] = (new HouseRepository())->findOrCreate(trim((string)$in['address']), self_lat($in), self_lng($in));
                    }
                    if (isset($in['house_id']) && (new HouseRepository())->find((int)$in['house_id']) === null) fail('Дом не найден в реестре.', 422);
                    if (array_key_exists('planned_start', $in)) {
                        $in['planned_start'] = self_datetime($in['planned_start']);
                    }
                    if (array_key_exists('actual_start', $in)) {
                        $in['actual_start'] = self_required_datetime($in['actual_start'], 'Укажите фактическое время отключения.');
                    }
                    if (array_key_exists('planned_end', $in)) {
                        $in['planned_end'] = self_datetime($in['planned_end']);
                    }
                    if (array_key_exists('house_id', $in) && (int)$in['house_id'] <= 0) fail('Выберите дом из реестра.');
                    if (($before['type'] ?? '') !== 'improvement' && array_key_exists('is_active', $in) && (int)$in['is_active'] === 0) {
                        $r->delete($id);
                        audit_log('close', 'outage', $id, $before, null);
                        json_response(['ok' => true, 'data' => ['deleted' => true]]);
                    }
                    $r->update($in);
                    audit_log('update', 'outage', $id, $before, $r->find($id));
                    json_response(['ok' => true]);

                case 'delete':
                    api_admin_only($apiUser);
                    $deleteId = (int)($in['id'] ?? 0);
                    $before = $r->find($deleteId);
                    $r->delete($deleteId);
                    audit_log('delete', 'outage', $deleteId, $before, null);
                    json_response(['ok' => true]);

                default:
                    fail("Неизвестная операция: $op");
            }
        }
        break;

        case 'appeals': {
            $r = new AppealRepository();
            switch ($op) {
                case 'get': {
                    $appeal = $r->find((int)($_GET['id'] ?? 0));
                    if ($appeal === null) fail('Обращение не найдено.', 404);
                    json_response(['ok' => true, 'data' => $appeal]);
                }

                case 'list':
                    $today = (string)($_GET['today'] ?? '') === '1';
                    $fields = isset($_GET['fields']) ? explode(',', (string)$_GET['fields']) : [];
                    json_response(['ok' => true, 'data' => $r->list(
                        $_GET['q'] ?? null,
                        $today,
                        $fields,
                        (string)($_GET['status'] ?? 'all'),
                        api_datetime_filter($_GET['from'] ?? null),
                        api_datetime_end_filter($_GET['to'] ?? null)
                    )]);

                case 'create': {
                    [$address, $fio, $phone, $err] = self_validate_appeal($in);
                    if ($err) fail($err);
                    [$subject, $type, $err] = self_validate_appeal_details($in);
                    if ($err) fail($err);
                    $callAt = self_required_datetime($in['call_at'] ?? null, 'Укажите дату и время звонка.');
                    $user = auth_user();
                    $operatorQuery = Database::pdo()->prepare('SELECT full_name, is_active FROM accounts WHERE id = ? LIMIT 1');
                    $operatorQuery->execute([(int)($user['id'] ?? 0)]);
                    $operator = $operatorQuery->fetch();
                    if ($operator === false || (int)$operator['is_active'] !== 1) {
                        fail('Учётная запись неактивна. Войдите в систему заново.', 401);
                    }
                    $operatorName = trim((string)$operator['full_name']);
                    if ($operatorName === '') {
                        fail('Заполните ФИО в учётной записи перед регистрацией обращения.', 422);
                    }
                    $id = $r->create($address, $fio, $phone, $subject, $type, $callAt, $operatorName, self_lat($in), self_lng($in));
                    audit_log('create', 'appeal', $id, null, $r->find($id));
                    json_response(['ok' => true, 'data' => ['id' => $id]], 201);
                }

                case 'update': {
                    $id = (int)($in['id'] ?? 0);
                    [$address, $fio, $phone, $err] = self_validate_appeal($in);
                    if ($id <= 0) fail('Не указан ID обращения.');
                    if ($err) fail($err);
                    [$subject, $type, $err] = self_validate_appeal_details($in);
                    if ($err) fail($err);
                    $callAt = self_required_datetime($in['call_at'] ?? null, 'Укажите дату и время звонка.');
                    $existing = $r->find($id);
                    if ($existing === null) fail('Обращение не найдено.', 404);
                    $status = in_array($type, ['information', 'false_call'], true)
                        ? 'completed'
                        : (string)$existing['status'];
                    $r->update($id, $address, $fio, $phone, $subject, $type, $status, $callAt, self_lat($in), self_lng($in), (string)$apiUser['full_name']);
                    audit_log('update', 'appeal', $id, $existing, $r->find($id));
                    json_response(['ok' => true]);
                }

                case 'delete':
                    api_admin_only($apiUser);
                    $deleteId = (int)($in['id'] ?? 0);
                    $before = $r->find($deleteId);
                    $r->delete($deleteId);
                    audit_log('delete', 'appeal', $deleteId, $before, null);
                    json_response(['ok' => true]);

                case 'set_status':
                    $statusId = (int)($in['id'] ?? 0);
                    $before = $r->find($statusId);
                    $r->setStatus($statusId, (string)($in['status'] ?? ''), (string)$apiUser['full_name']);
                    audit_log('close', 'appeal', $statusId, $before, $r->find($statusId));
                    json_response(['ok' => true]);

                default:
                    fail("Неизвестная операция: $op");
            }
        }
        break;

        default:
            fail('Неизвестное действие. Доступны: stats, map, houses, outages, appeals.', 404);
    }
} catch (PDOException $e) {
    fail('Ошибка БД: ' . $e->getMessage(), 500);
} catch (Throwable $e) {
    fail('Ошибка сервера: ' . $e->getMessage(), 500);
}

/* ---------- локальные помощники валидации ---------- */

function self_lat(array $in): ?float
{
    $v = $in['lat'] ?? null;
    return is_numeric($v) ? (float)$v : null;
}

function self_lng(array $in): ?float
{
    $v = $in['lng'] ?? null;
    return is_numeric($v) ? (float)$v : null;
}

function api_admin_only(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') fail('Операция доступна только администратору.', 403);
}

function api_datetime_filter($value): ?string
{
    if ($value === null || trim((string)$value) === '') return null;
    return self_required_datetime($value, 'Укажите дату и время фильтра корректно.');
}

function api_datetime_end_filter($value): ?string
{
    $datetime = api_datetime_filter($value);
    if ($datetime === null) return null;
    return substr($datetime, 0, 16) . ':59';
}

function api_required_filter($value): string
{
    return self_required_datetime($value, 'Для удаления обязательно укажите начало и конец периода.');
}

/** 'YYYY-MM-DDTHH:MM' / 'YYYY-MM-DD' → 'Y-m-d H:i' | null */
function self_datetime($v): ?string
{
    if (!$v) return null;
    $v = trim((string)$v);
    if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', $v)) {
        return self_required_datetime(str_replace(' ', 'T', $v), 'Укажите корректную дату и время.');
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($date === false || $date->format('Y-m-d') !== $v) {
            fail('Укажите корректную дату.');
        }
        return $v . ' 23:59';
    }
    fail('Укажите корректную дату и время.');
}

/** Обязательная дата/время из datetime-local или SQL-формата. */
function self_required_datetime($v, string $message): string
{
    $value = trim((string)$v);
    $formats = [
        ['!Y-m-d\TH:i', 'Y-m-d\TH:i'],
        ['!Y-m-d H:i:s', 'Y-m-d H:i:s'],
        ['!Y-m-d H:i', 'Y-m-d H:i'],
    ];
    foreach ($formats as [$format, $expected]) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        if ($date !== false && $date->format($expected) === $value) {
            return $date->format('Y-m-d H:i:s');
        }
    }
    fail($message);
}

/** @return array{0:string,1:string,2:string,3:?string} */
function self_validate_appeal(array $in): array
{
    $address = trim((string)($in['address'] ?? ''));
    $fio     = trim((string)($in['fio'] ?? ''));
    $phone   = trim((string)($in['phone'] ?? ''));

    if (mb_strlen($address) < 5)                       return [$address, $fio, $phone, 'Укажите адрес (минимум 5 символов).'];
    if (mb_strlen($fio) < 5 || strpos($fio, ' ') === false) return [$address, $fio, $phone, 'Укажите ФИО полностью, например: Иванов Иван.'];
    if (!preg_match('/^[0-9+()\-\s]{6,20}$/', $phone)) return [$address, $fio, $phone, 'Укажите корректный номер телефона.'];
    return [$address, $fio, $phone, null];
}

/** @return array{0:string,1:string,2:?string} */
function self_validate_appeal_details(array $in): array
{
    $subject = trim((string)($in['subject'] ?? ''));
    $type = (string)($in['type'] ?? '');
    $allowedTypes = ['no_hot_water', 'no_heating', 'information', 'other', 'false_call'];

    if ($subject === '' || mb_strlen($subject) > 10000) {
        return [$subject, $type, 'Заполните состав обращения (не более 10 000 символов).'];
    }
    if (!in_array($type, $allowedTypes, true)) {
        return [$subject, $type, 'Выберите тип обращения.'];
    }
    return [$subject, $type, null];
}
