<?php

use Glpi\Exception\HttpException;

if (!defined('GLPI_ROOT')) { http_response_code(404); exit; }

Session::checkLoginUser();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$action = (string) ($_POST['action'] ?? '');

try {
    switch ($action) {
        case 'save':
            $itemtype = (string) ($_POST['itemtype'] ?? '');
            $items_id = (int) ($_POST['items_id'] ?? 0);
            $item = getItemForItemtype($itemtype);
            if (!$item || !$item->getFromDB($items_id) || !$item->can($items_id, UPDATE)) {
                throw new RuntimeException('Bu varlığı düzenleme yetkiniz yok.');
            }
            PluginFusinvopsautomationProfile::save($_POST);
            Session::addMessageAfterRedirect('Envanter otomasyonu profili kaydedildi.', true, INFO);
            Html::redirect($item::getFormURLWithID($items_id));
            break;

        case 'run_now':
            Session::checkRight(PluginGlpiinventoryTask::$rightname, CREATE);
            $profile = PluginFusinvopsautomationProfile::getById((int) ($_POST['profile_id'] ?? 0));
            if (!$profile) {
                throw new RuntimeException('Otomasyon profili bulunamadı.');
            }
            $item = getItemForItemtype((string) $profile['itemtype']);
            if (!$item || !$item->getFromDB((int) $profile['items_id']) || !$item->can((int) $profile['items_id'], UPDATE)) {
                throw new RuntimeException('Bu varlık için tarama başlatma yetkiniz yok.');
            }
            $task_id = PluginFusinvopsautomationScheduler::dispatchProfile($profile, true);
            Session::addMessageAfterRedirect('Tarama GLPI Inventory kuyruğuna eklendi. Görev #' . $task_id, true, INFO);
            Html::redirect($item::getFormURLWithID((int) $profile['items_id']));
            break;

        case 'toggle':
            Session::checkRight('config', UPDATE);
            global $DB;
            $profile = PluginFusinvopsautomationProfile::getById((int) ($_POST['profile_id'] ?? 0));
            if (!$profile) {
                throw new RuntimeException('Otomasyon profili bulunamadı.');
            }
            $activate = empty($profile['is_active']);
            $DB->update(PluginFusinvopsautomationProfile::TABLE, [
                'is_active' => $activate ? 1 : 0,
                'next_run_at' => ($activate && $profile['scan_mode'] === 'snmp') ? date('Y-m-d H:i:s') : null,
                'last_status' => $activate ? $profile['last_status'] : 'paused',
                'date_mod' => date('Y-m-d H:i:s'),
            ], ['id' => (int) $profile['id']]);
            Session::addMessageAfterRedirect($activate ? 'Otomasyon etkinleştirildi.' : 'Otomasyon duraklatıldı.', true, INFO);
            Html::redirect((($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/fusinvopsautomation') . '/front/index.php');
            break;

        default:
            throw new RuntimeException('Geçersiz işlem.');
    }
} catch (Throwable $e) {
    Session::addMessageAfterRedirect($e->getMessage(), false, ERROR);
    if (!empty($_POST['itemtype']) && !empty($_POST['items_id'])) {
        $item = getItemForItemtype((string) $_POST['itemtype']);
        if ($item) {
            Html::redirect($item::getFormURLWithID((int) $_POST['items_id']));
        }
    }
    Html::redirect((($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/fusinvopsautomation') . '/front/index.php');
}
