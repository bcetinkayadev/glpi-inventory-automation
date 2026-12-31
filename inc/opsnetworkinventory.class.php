<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

/**
 * Custom SNMP job runner for native and custom network/printer assets.
 * It emits the same SNMPQUERY payload consumed by GLPI Agent's NetInventory
 * task, while keeping GLPI Inventory's built-in networkinventory method intact.
 */
class PluginFusinvopsautomationOpsnetworkinventory extends PluginGlpiinventoryNetworkinventory
{
    public function run($jobstate): array
    {
        $state_id = (int) ($jobstate->fields['id'] ?? 0);
        $itemtype = (string) ($jobstate->fields['itemtype'] ?? '');
        $items_id = (int) ($jobstate->fields['items_id'] ?? 0);
        $agent_id = (int) ($jobstate->fields['agents_id'] ?? 0);
        $profile = PluginFusinvopsautomationProfile::getForAsset($itemtype, $items_id);

        if (!$profile) {
            return $this->finishWithError($jobstate, 'Bu varlık için Envanter Otomasyonu profili bulunamadı.');
        }

        if (!PluginFusinvopsautomationStaticmisc::isSnmpItemtype($itemtype)) {
            return $this->finishWithError($jobstate, 'Bu varlık sınıfı SNMP envanteri için etkin değil.');
        }

        $asset = getItemForItemtype($itemtype);
        if (!$asset || !$asset->getFromDB($items_id)) {
            return $this->finishWithError($jobstate, 'Hedef varlık kaydı bulunamadı.');
        }

        $agent = new Agent();
        if (!$agent->getFromDB($agent_id)) {
            return $this->finishWithError($jobstate, 'Görevi çalıştıracak GLPI Agent kaydı bulunamadı.');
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
            return $this->finishWithError($jobstate, 'Geçerli IPv4 adresi bulunamadı. Varlığın Ağ Bağlantı Noktaları bölümüne IPv4 ekleyin veya profilde IP geçersiz kılma alanını doldurun.');
        }

        $credential_id = (int) ($profile['snmpcredentials_id'] ?? 0);
        if ($credential_id <= 0 && isset($asset->fields['snmpcredentials_id'])) {
            $credential_id = (int) $asset->fields['snmpcredentials_id'];
        }
        $credential = new SNMPCredential();
        if ($credential_id <= 0 || !$credential->getFromDB($credential_id)) {
            return $this->finishWithError($jobstate, 'SNMP kimlik bilgisi seçilmemiş veya bulunamıyor. Envanter Otomasyonu profilinden bir SNMP kimliği seçin.');
        }

        $item_kinds = PluginFusinvopsautomationStaticmisc::getSnmpAssetTypes();
        $kind = $item_kinds[$itemtype] ?? 'network';
        $type = ($kind === 'printer') ? 'PRINTER' : 'NETWORKING';

        $threads = max(1, (int) ($profile['threads'] ?? 1));
        $timeout = max(1, (int) ($profile['timeout_seconds'] ?? 5));
        $param_attrs = [
            'THREADS_QUERY' => $threads,
            'TIMEOUT'       => $timeout,
            'PID'           => $state_id,
        ];
        $device_attrs = [
            'TYPE'        => $type,
            'ID'          => $items_id,
            'IP'          => $ip,
            'AUTHSNMP_ID' => $credential_id,
        ];

        $state = new PluginGlpiinventoryTaskjobstate();
        $state->changeStatus($state_id, PluginGlpiinventoryTaskjobstate::SERVER_HAS_SENT_DATA);

        $log = new PluginGlpiinventoryTaskjoblog();
        $log->addTaskjoblog(
            $state_id,
            0,
            Agent::class,
            '1',
            'IT Operations SNMP: ' . $ip . ' / ' . $threads . ' thread / ' . $timeout . ' sn'
        );

        $toolbox = new PluginGlpiinventoryToolbox();
        $auth_node = $toolbox->addAuth($credential_id);
        $auth_nodes = [];
        if (is_array($auth_node) && $auth_node !== []) {
            $auth_nodes[] = $auth_node;
        }

        PluginFusinvopsautomationProfile::updateStatus((int) $profile['id'], 'running', 'SNMP sorgusu ajana gönderildi.');

        return [
            'OPTION' => [
                'NAME'   => 'SNMPQUERY',
                'PARAM'  => [
                    'content'    => '',
                    'attributes' => $param_attrs,
                ],
                'DEVICE' => [
                    'content'    => '',
                    'attributes' => $device_attrs,
                ],
            ] + $auth_nodes,
        ];
    }

    private function finishWithError($jobstate, string $message): array
    {
        $state_id = (int) ($jobstate->fields['id'] ?? 0);
        $items_id = (int) ($jobstate->fields['items_id'] ?? 0);
        $itemtype = (string) ($jobstate->fields['itemtype'] ?? '');

        $state = new PluginGlpiinventoryTaskjobstate();
        $state->changeStatusFinish($state_id, $items_id, $itemtype, 1, $message);

        $profile = PluginFusinvopsautomationProfile::getForAsset($itemtype, $items_id);
        if ($profile) {
            PluginFusinvopsautomationProfile::updateStatus((int) $profile['id'], 'error', $message);
        }

        return [];
    }
}
