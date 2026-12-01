<?php
/*Базовая конфигурация «Реестра».*/
return [
    // Подключение к MySQL (стандарт XAMPP: пользователь root, пароль пустой)
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'reestr',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    // Создайте отдельные ключи JavaScript API и HTTP Геокодера:
    // https://yandex.ru/maps-api/console/
    'yandex_maps_api_key'     => '76d84887-204c-4c2c-bc82-b0b1bbe77288',
    'yandex_geocoder_api_key' => 'c3256984-03a4-4c60-b80d-e299efbce82d',
    // Карта и геопоиск ограничены Омской областью. Координаты: [широта, долгота].
    'map_center' => [55.5, 73.3],
    'map_bounds' => [[53.43, 70.35], [58.58, 76.30]],
    'map_zoom'   => 7,
];
