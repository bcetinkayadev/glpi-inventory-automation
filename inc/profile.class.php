<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

class PluginFusinvopsautomationProfile
{
    public const TABLE = 'glpi_plugin_fusinvopsautomation_profiles';
    public const METHOD_SNMP = 'opsnetworkinventory';

    public static function install(): bool
    {
        global $DB;
        $sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `entities_id` int unsigned NOT NULL DEFAULT 0,
            `itemtype` varchar(255) NOT NULL,
            `items_id` int unsigned NOT NULL,
            `is_active` tinyint NOT NULL DEFAULT 0,
            `scan_mode` varchar(32) NOT NULL DEFAULT 'manual',
            `agents_id` int unsigned NOT NULL DEFAULT 0,
            `snmpcredentials_id` int unsigned NOT NULL DEFAULT 0,
            `ip_override` varchar(255) NOT NULL DEFAULT '',
            `interval_count` int unsigned NOT NULL DEFAULT 1,
            `interval_unit` varchar(16) NOT NULL DEFAULT 'days',
            `timeout_seconds` int unsigned NOT NULL DEFAULT 5,
            `threads` int unsigned NOT NULL DEFAULT 1,
            `retry_count` int unsigned NOT NULL DEFAULT 1,
            `next_run_at` timestamp DEFAULT NULL,
            `last_run_at` timestamp DEFAULT NULL,
            `last_task_id` int unsigned NOT NULL DEFAULT 0,
            `last_status` varchar(32) NOT NULL DEFAULT 'not_run',
            `last_message` text DEFAULT NULL,
            `date_creation` timestamp DEFAULT NULL,
            `date_mod` timestamp DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity_item` (`itemtype`, `items_id`),
            KEY `is_active` (`is_active`),
            KEY `next_run_at` (`next_run_at`),
            KEY `last_task_id` (`last_task_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC";
        return (bool) $DB->doQuery($sql);
    }

    public static function getForAsset(string $itemtype, int $items_id): array
    {
        global $DB;
        $iterator = $DB->request([
            'FROM' => self::TABLE,
            'WHERE' => ['itemtype' => $itemtype, 'items_id' => $items_id],
            'LIMIT' => 1,
        ]);
        $row = $iterator->current();
        return is_array($row) ? $row : [];
    }

    public static function getById(int $id): array
    {
        global $DB;
        $iterator = $DB->request([
            'FROM' => self::TABLE,
            'WHERE' => ['id' => $id],
            'LIMIT' => 1,
        ]);
        $row = $iterator->current();
        return is_array($row) ? $row : [];
    }

    public static function save(array $input): int
    {
        global $DB;
        $itemtype = (string) ($input['itemtype'] ?? '');
        $items_id = (int) ($input['items_id'] ?? 0);
        if ($itemtype === '' || $items_id <= 0 || !class_exists($itemtype)) {
            throw new InvalidArgumentException('Geçersiz varlık türü veya kayıt numarası.');
        }
        $item = getItemForItemtype($itemtype);
        if (!$item || !$item->getFromDB($items_id)) {
            throw new RuntimeException('Varlık kaydı bulunamadı.');
        }

        $mode = (string) ($input['scan_mode'] ?? 'manual');
        if (!in_array($mode, ['snmp', 'agent', 'manual'], true)) {
            $mode = 'manual';
        }
        if ($mode === 'snmp' && !PluginFusinvopsautomationStaticmisc::isSnmpItemtype($itemtype)) {
            throw new RuntimeException('SNMP için varlık tanımında Ağ aygıtı veya Yazıcı envanter kapasitesi seçilmelidir.');
        }
        if ($mode === 'agent' && !($item instanceof Computer) && !PluginFusinvopsautomationStaticmisc::isGenericInventoryItemtype($itemtype)) {
            throw new RuntimeException('GLPI Agent modu yalnızca bilgisayar ve Generic envanter sınıflarında kullanılabilir.');
        }

        $agents_id = max(0, (int) ($input['agents_id'] ?? 0));
        $snmpcredentials_id = max(0, (int) ($input['snmpcredentials_id'] ?? 0));
        if ($mode === 'snmp') {
            $available_agents = PluginFusinvopsautomationStaticmisc::getAvailableAgents();
            if ($agents_id <= 0 || !array_key_exists($agents_id, $available_agents)) {
                throw new RuntimeException('Network Inventory yeteneği açık bir GLPI Agent seçmelisiniz.');
            }
            if ($snmpcredentials_id <= 0) {
                $snmpcredentials_id = (int) ($item->fields['snmpcredentials_id'] ?? 0);
            }
            $credential = new SNMPCredential();
            if ($snmpcredentials_id <= 0 || !$credential->getFromDB($snmpcredentials_id)) {
                throw new RuntimeException('SNMP kimlik bilgisi seçmelisiniz.');
            }
        }

        $interval_count = max(1, min(365, (int) ($input['interval_count'] ?? 1)));
        $interval_unit = (string) ($input['interval_unit'] ?? 'days');
        if (!in_array($interval_unit, ['minutes', 'hours', 'days'], true)) {
            $interval_unit = 'days';
        }
        $is_active = ($mode === 'snmp' && !empty($input['is_active'])) ? 1 : 0;
        $now = date('Y-m-d H:i:s');
        $existing = self::getForAsset($itemtype, $items_id);

        $data = [
            'entities_id' => (int) ($item->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0)),
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'is_active' => $is_active,
            'scan_mode' => $mode,
            'agents_id' => $agents_id,
            'snmpcredentials_id' => $snmpcredentials_id,
            'ip_override' => trim((string) ($input['ip_override'] ?? '')),
            'interval_count' => $interval_count,
            'interval_unit' => $interval_unit,
            'timeout_seconds' => max(1, min(120, (int) ($input['timeout_seconds'] ?? 5))),
            'threads' => max(1, min(32, (int) ($input['threads'] ?? 1))),
            'retry_count' => max(0, min(5, (int) ($input['retry_count'] ?? 1))),
            'date_mod' => $now,
        ];

        if ($is_active && $mode === 'snmp') {
            $data['next_run_at'] = !empty($input['run_immediately']) ? $now : ($existing['next_run_at'] ?? $now);
        } else {
            $data['next_run_at'] = null;
        }

        if ($existing) {
            $data['id'] = (int) $existing['id'];
            $DB->update(self::TABLE, $data, ['id' => (int) $existing['id']]);
            return (int) $existing['id'];
        }
        $data['date_creation'] = $now;
        $DB->insert(self::TABLE, $data);
        return (int) $DB->insertId();
    }

    public static function updateStatus(int $profile_id, string $status, string $message = '', int $task_id = 0): void
    {
        global $DB;
        $data = [
            'last_status' => $status,
            'last_message' => mb_substr($message, 0, 4000),
            'date_mod' => date('Y-m-d H:i:s'),
        ];
        if ($task_id > 0) {
            $data['last_task_id'] = $task_id;
            $data['last_run_at'] = date('Y-m-d H:i:s');
        }
        $DB->update(self::TABLE, $data, ['id' => $profile_id]);
    }

    public static function secondsFromInterval(array $profile): int
    {
        $count = max(1, (int) ($profile['interval_count'] ?? 1));
        return match ($profile['interval_unit'] ?? 'days') {
            'minutes' => $count * 60,
            'hours' => $count * 3600,
            default => $count * 86400,
        };
    }

    public static function getLatestInventoryState(int $task_id): ?int
    {
        global $DB;
        if ($task_id <= 0 || !$DB->tableExists('glpi_plugin_glpiinventory_taskjobs') || !$DB->tableExists('glpi_plugin_glpiinventory_taskjobstates')) {
            return null;
        }
        $iterator = $DB->request([
            'SELECT' => ['state.state'],
            'FROM' => 'glpi_plugin_glpiinventory_taskjobstates AS state',
            'LEFT JOIN' => [
                'glpi_plugin_glpiinventory_taskjobs AS job' => [
                    'ON' => ['job' => 'id', 'state' => 'plugin_glpiinventory_taskjobs_id'],
                ],
            ],
            'WHERE' => ['job.plugin_glpiinventory_tasks_id' => $task_id],
            'ORDER' => 'state.id DESC',
            'LIMIT' => 1,
        ]);
        $row = $iterator->current();
        return is_array($row) ? (int) $row['state'] : null;
    }

    public static function getStatusLabel(array $profile): array
    {
        $state = self::getLatestInventoryState((int) ($profile['last_task_id'] ?? 0));
        if ($state !== null) {
            return match ($state) {
                0 => ['Hazırlandı', 'warning'],
                1, 2 => ['Çalışıyor', 'info'],
                3 => ['Başarılı', 'success'],
                4 => ['Hata', 'danger'],
                5 => ['İptal edildi', 'danger'],
                6 => ['Ertelendi', 'warning'],
                default => ['Bilinmiyor', 'secondary'],
            };
        }
        return match ($profile['last_status'] ?? 'not_run') {
            'queued' => ['Ajan bekleniyor', 'warning'],
            'running' => ['Çalışıyor', 'info'],
            'success' => ['Başarılı', 'success'],
            'error' => ['Hata', 'danger'],
            'paused' => ['Duraklatıldı', 'secondary'],
            default => ['Henüz çalışmadı', 'secondary'],
        };
    }
}
