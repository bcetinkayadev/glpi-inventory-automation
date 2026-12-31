<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

class PluginFusinvopsautomationScheduler extends CommonDBTM
{
    public static function cronInfo($name): array
    {
        if ($name === 'dispatchDue') {
            return ['description' => 'IT Operations: zamanı gelen SNMP profillerini GLPI Inventory görevlerine dönüştürür.'];
        }
        return [];
    }

    public static function cronDispatchDue(?CronTask $task = null): bool
    {
        global $DB;
        $count = 0;
        $now = date('Y-m-d H:i:s');
        $iterator = $DB->request([
            'FROM' => PluginFusinvopsautomationProfile::TABLE,
            'WHERE' => [
                'is_active' => 1,
                'scan_mode' => 'snmp',
                'next_run_at' => ['<=', $now],
            ],
            'ORDER' => 'next_run_at ASC',
            'LIMIT' => 50,
        ]);

        foreach ($iterator as $profile) {
            if (self::hasPendingTask((int) ($profile['last_task_id'] ?? 0))) {
                continue;
            }
            try {
                self::dispatchProfile($profile, false);
                $count++;
            } catch (Throwable $e) {
                PluginFusinvopsautomationProfile::updateStatus((int) $profile['id'], 'error', $e->getMessage());
                $DB->update(PluginFusinvopsautomationProfile::TABLE, [
                    'next_run_at' => date('Y-m-d H:i:s', time() + 900),
                    'date_mod' => date('Y-m-d H:i:s'),
                ], ['id' => (int) $profile['id']]);
                Toolbox::logInFile('php-errors', '[fusinvopsautomation scheduler] ' . $e->getMessage());
            }
        }

        if ($task instanceof CronTask) {
            $task->addVolume($count);
        }
        return true;
    }

    public static function dispatchProfile(array $profile, bool $manual = false): int
    {
        global $DB;

        if (!(new Plugin())->isActivated('glpiinventory')) {
            throw new RuntimeException('GLPI Inventory etkin değil.');
        }
        if (($profile['scan_mode'] ?? '') !== 'snmp') {
            throw new RuntimeException('Bu profil SNMP taraması için yapılandırılmamış.');
        }
        if (!PluginFusinvopsautomationStaticmisc::isSnmpItemtype((string) $profile['itemtype'])) {
            throw new RuntimeException('Bu varlık sınıfı SNMP taramasını desteklemiyor.');
        }
        if (empty($profile['agents_id'])) {
            throw new RuntimeException('Profilde tarama aracısı seçilmemiş.');
        }

        $itemtype = (string) $profile['itemtype'];
        $items_id = (int) $profile['items_id'];
        $item = getItemForItemtype($itemtype);
        if (!$item || !$item->getFromDB($items_id)) {
            throw new RuntimeException('Hedef varlık bulunamadı.');
        }

        $agent_id = (int) $profile['agents_id'];
        $available_agents = PluginFusinvopsautomationStaticmisc::getAvailableAgents();
        if (!array_key_exists($agent_id, $available_agents)) {
            throw new RuntimeException('Seçilen GLPI Agent artık Network Inventory (SNMP) çalıştırma yetkisine sahip değil.');
        }
        $agent = new Agent();
        if (!$agent->getFromDB($agent_id)) {
            throw new RuntimeException('Seçilen GLPI Agent kaydı bulunamadı.');
        }

        $credential_id = (int) ($profile['snmpcredentials_id'] ?? 0);
        if ($credential_id <= 0 && isset($item->fields['snmpcredentials_id'])) {
            $credential_id = (int) $item->fields['snmpcredentials_id'];
        }
        $credential = new SNMPCredential();
        if ($credential_id <= 0 || !$credential->getFromDB($credential_id)) {
            throw new RuntimeException('SNMP kimlik bilgisi bulunamadı.');
        }

        $ip = trim((string) ($profile['ip_override'] ?? ''));
        if ($ip === '') {
            $ips = PluginGlpiinventoryToolbox::getIPforDevice($itemtype, $items_id);
            foreach (is_array($ips) ? $ips : [] as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $ip = $candidate;
                    break;
                }
            }
        }
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new RuntimeException('Geçerli IPv4 adresi bulunamadı. Varlığın Ağ bağlantı noktalarına IPv4 girin veya IP geçersiz kılma alanını doldurun.');
        }

        // Resolve the active plugin ID before creating a task so the Inventory
        // task runner can map plugins_id back to this module directory.
        $plugin_iterator = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_plugins',
            'WHERE'  => ['directory' => 'fusinvopsautomation', 'state' => 1],
            'LIMIT'  => 1,
        ]);
        $plugin_row = $plugin_iterator->current();
        $plugins_id = is_array($plugin_row) ? (int) $plugin_row['id'] : 0;
        if ($plugins_id <= 0) {
            throw new RuntimeException('IT Operations eklenti kaydı etkin değil; GLPI Inventory görev modülü eşleştirilemedi.');
        }

        $now = date('Y-m-d H:i:s');
        $interval_seconds = PluginFusinvopsautomationProfile::secondsFromInterval($profile);
        $task_name = 'IT Operations - ' . $item->getTypeName() . ' - ' . ($item->fields['name'] ?? ('#' . $items_id));
        $task = new PluginGlpiinventoryTask();
        $task_id = (int) $task->add([
            'entities_id' => (int) ($profile['entities_id'] ?? 0),
            'name' => $task_name,
            'comment' => 'IT Operations otomasyon profili #' . (int) $profile['id'],
            'is_active' => 0,
            'datetime_start' => date('Y-m-d H:i:s', time() - 30),
            'datetime_end' => null,
            'reprepare_if_successful' => 0,
            'is_deploy_on_demand' => 0,
        ]);
        if ($task_id <= 0) {
            throw new RuntimeException('GLPI Inventory görevi oluşturulamadı. Görev yönetimi yetkilerini ve eklenti günlüklerini kontrol edin.');
        }

        // GLPI Inventory resolves the runner class from the plugin directory ID + method name.
        // The ID must be stored in taskjobs.plugins_id, otherwise the agent cannot map the job
        // to PluginFusinvopsautomationOpsnetworkinventory.
        $targets = exportArrayToDB([[$itemtype => (string) $items_id]]);
        $actors = exportArrayToDB([[Agent::class => (string) (int) $profile['agents_id']]]);
        $job_fields = [
            'plugin_glpiinventory_tasks_id' => $task_id,
            'plugins_id' => $plugins_id,
            'entities_id' => (int) ($profile['entities_id'] ?? 0),
            'name' => 'SNMP - ' . ($item->fields['name'] ?? ('#' . $items_id)),
            'date_creation' => $now,
            'method' => PluginFusinvopsautomationProfile::METHOD_SNMP,
            'targets' => $targets,
            'actors' => $actors,
            'comment' => 'IT Operations otomatik SNMP taraması. IP: ' . $ip . ', SNMP kimlik ID: ' . $credential_id,
            'restrict_to_task_entity' => 0,
        ];
        if ($DB->fieldExists('glpi_plugin_glpiinventory_taskjobs', 'selection_type')) {
            $job_fields['selection_type'] = 'devices';
        }

        $job = new PluginGlpiinventoryTaskjob();
        $job_id = (int) $job->add($job_fields);
        if ($job_id <= 0) {
            $task->delete(['id' => $task_id], true);
            throw new RuntimeException('GLPI Inventory görev işi oluşturulamadı.');
        }

        if (!$task->getFromDB($task_id) || !$task->update(['id' => $task_id, 'is_active' => 1])) {
            $job->delete(['id' => $job_id], true);
            $task->delete(['id' => $task_id], true);
            throw new RuntimeException('GLPI Inventory görevi etkinleştirilemedi.');
        }

        // The Inventory plugin's own scheduler creates job-state rows and dispatches them to agents.
        PluginGlpiinventoryTask::cronTaskscheduler();

        $next_run = date('Y-m-d H:i:s', time() + $interval_seconds);
        $DB->update(PluginFusinvopsautomationProfile::TABLE, [
            'last_task_id' => $task_id,
            'last_run_at' => $now,
            'last_status' => 'queued',
            'last_message' => 'Görev GLPI Inventory kuyruğuna eklendi. Ajanın bir sonraki bağlantısında çalıştırılacak. Hedef IP: ' . $ip,
            'next_run_at' => !empty($profile['is_active']) ? $next_run : null,
            'date_mod' => $now,
        ], ['id' => (int) $profile['id']]);

        return $task_id;
    }

    private static function hasPendingTask(int $task_id): bool
    {
        global $DB;
        if ($task_id <= 0 || !$DB->tableExists('glpi_plugin_glpiinventory_taskjobs') || !$DB->tableExists('glpi_plugin_glpiinventory_taskjobstates')) {
            return false;
        }
        $iterator = $DB->request([
            'SELECT' => ['state.id'],
            'FROM' => 'glpi_plugin_glpiinventory_taskjobstates AS state',
            'LEFT JOIN' => [
                'glpi_plugin_glpiinventory_taskjobs AS job' => [
                    'ON' => ['job' => 'id', 'state' => 'plugin_glpiinventory_taskjobs_id'],
                ],
            ],
            'WHERE' => [
                'job.plugin_glpiinventory_tasks_id' => $task_id,
                'state.state' => [0, 1, 2, 6],
            ],
            'LIMIT' => 1,
        ]);
        return count($iterator) > 0;
    }
}
