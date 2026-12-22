<?php
/** Реестр домов (адреса из базы). */
final class HouseRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    /** Все дома, опционально поиск по ID или адресу. */
    public function all(?string $q = null): array
    {
        $q = $q !== null ? trim($q) : null;

        if ($q !== null && $q !== '') {
            // Подсказки адреса: ищем и в реестре домов, и среди уже введённых адресов обращений.
            // Токенизация делает поиск устойчивым к лишним пробелам и разному порядку слов.
            $tokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $tokenConds = [];
            $tokenArgs = [];
            foreach ($tokens as $token) {
                $tokenConds[] = 'address LIKE ?';
                $tokenArgs[] = '%' . $token . '%';
            }
            $tokenWhere = $tokenConds ? implode(' AND ', $tokenConds) : 'address LIKE ?';
            if (!$tokenConds) {
                $tokenArgs[] = '%' . $q . '%';
            }

            $sql = "SELECT MIN(id) AS id, address, MAX(lat) AS lat, MAX(lng) AS lng,
                           MAX(active_outages) AS active_outages, MIN(src_priority) AS src_priority
                    FROM (
                        SELECT h.id, h.address, h.lat, h.lng,
                               (SELECT COUNT(*) FROM outages o
                                 WHERE o.house_id = h.id AND o.is_active = 1 AND o.type IN ('shutdown','damage')) AS active_outages,
                               1 AS src_priority
                        FROM houses h
                        WHERE CAST(h.id AS CHAR) = ? OR ($tokenWhere)

                        UNION ALL

                        SELECT NULL AS id, a.address, a.lat, a.lng, 0 AS active_outages, 2 AS src_priority
                        FROM appeals a
                        WHERE $tokenWhere
                          AND a.address IS NOT NULL AND a.address <> ''
                    ) t
                    GROUP BY address
                    ORDER BY MIN(src_priority) ASC, address ASC
                    LIMIT 20";

            $args = array_merge([$q], $tokenArgs, $tokenArgs);
            $st = $this->db->prepare($sql);
            $st->execute($args);
            return $st->fetchAll();
        }

        $sql = 'SELECT h.*,
                       (SELECT COUNT(*) FROM outages o
                         WHERE o.house_id = h.id AND o.is_active = 1 AND o.type IN (\'shutdown\',\'damage\')) AS active_outages
                FROM houses h
                ORDER BY h.address ASC';
        $st = $this->db->prepare($sql);
        $st->execute();
        return $st->fetchAll();
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM houses WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public function findOrCreate(string $address, ?float $lat, ?float $lng): int
    {
        $address = trim($address);
        if (mb_strlen($address) < 5 || mb_strlen($address) > 255) {
            throw new InvalidArgumentException('Укажите адрес длиной от 5 до 255 символов.');
        }
        $st = $this->db->prepare('SELECT id FROM houses WHERE address = ? LIMIT 1');
        $st->execute([$address]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            if ($lat !== null && $lng !== null) {
                $this->db->prepare('UPDATE houses SET lat = ?, lng = ? WHERE id = ?')->execute([$lat, $lng, $id]);
            }
            return (int)$id;
        }
        $st = $this->db->prepare('INSERT INTO houses (address, lat, lng) VALUES (?, ?, ?)');
        $st->execute([$address, $lat, $lng]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, string $address, ?float $lat, ?float $lng): void
    {
        $st = $this->db->prepare('UPDATE houses SET address = ?, lat = ?, lng = ? WHERE id = ?');
        $st->execute([$address, $lat, $lng, $id]);
    }

    public function delete(int $id): void
    {
        $st = $this->db->prepare('DELETE FROM houses WHERE id = ?');
        $st->execute([$id]);
    }
}
