<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

class PluginFusinvopsautomationAssetTab extends CommonGLPI
{
    public static function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $id = (int) ($item->fields['id'] ?? 0);
        if ($id <= 0 || !self::isEligibleItem($item)) {
            return '';
        }
        $profile = PluginFusinvopsautomationProfile::getForAsset($item::class, $id);
        $count = $profile ? 1 : 0;
        return self::createTabEntry('Envanter Otomasyonu', $count, icon: 'ti ti-radar');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!self::isEligibleItem($item)) {
            return false;
        }

        self::showProfile($item);
        return true;
    }

    private static function isEligibleItem(CommonGLPI $item): bool
    {
        if (!method_exists($item, 'getTable') || !method_exists($item, 'getTypeName')) {
            return false;
        }
        return $item instanceof Computer
            || $item instanceof NetworkEquipment
            || $item instanceof Printer
            || $item instanceof Monitor
            || $item instanceof Peripheral
            || $item instanceof Phone
            || PluginFusinvopsautomationStaticmisc::isCustomAssetItemtype($item::class);
    }

    private static function showProfile(CommonGLPI $item): void
    {
        $itemtype = $item::class;
        $items_id = (int) $item->fields['id'];
        $profile = PluginFusinvopsautomationProfile::getForAsset($itemtype, $items_id);
        $snmp_supported = PluginFusinvopsautomationStaticmisc::isSnmpItemtype($itemtype);
        $is_computer = $item instanceof Computer;
        $default_mode = $snmp_supported ? 'snmp' : ($is_computer ? 'agent' : 'manual');

        $agents = PluginFusinvopsautomationStaticmisc::getAvailableAgents();
        $credentials = PluginFusinvopsautomationStaticmisc::getCredentialOptions();
        $status = $profile ? PluginFusinvopsautomationProfile::getStatusLabel($profile) : ['Henüz yapılandırılmadı', 'secondary'];
        $current_mode = $profile['scan_mode'] ?? $default_mode;
        $action_url = Plugin::getWebDir('fusinvopsautomation') . '/front/profile.form.php';
        $can_update = $item->can($items_id, UPDATE);

        echo "<div class='container-fluid'>";
        echo "<div class='d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3'>";
        echo "<div><h3 class='mb-1'>Envanter Otomasyonu</h3><p class='text-muted mb-0'>Bu varlık için tarama ve otomatik envanter profili.</p></div>";
        echo "<span class='badge bg-" . htmlescape($status[1]) . " fs-6'>" . htmlescape($status[0]) . "</span>";
        echo "</div>";

        if ($profile && !empty($profile['last_message'])) {
            echo "<div class='alert alert-info py-2'>" . htmlescape($profile['last_message']) . "</div>";
        }

        if (!$can_update) {
            echo "<div class='alert alert-warning'>Bu varlığın otomasyon ayarlarını görüntüleyebilirsiniz ancak değiştirme yetkiniz yok.</div>";
        }

        echo '<form method="post" action="' . htmlescape($action_url) . '" id="ops_automation_profile_form">';
        echo '<input type="hidden" name="_glpi_csrf_token" value="' . htmlescape(Session::getNewCSRFToken()) . '">';
        echo Html::hidden('action', ['value' => 'save']);
        echo Html::hidden('itemtype', ['value' => $itemtype]);
        echo Html::hidden('items_id', ['value' => $items_id]);
        echo "<div class='row g-3'>";

        echo "<div class='col-12 col-xl-6'><div class='card h-100'><div class='card-header fw-bold'>Tarama profili</div><div class='card-body'>";
        echo "<div class='form-check form-switch mb-3'>";
        echo Html::input('is_active', [
            'type'    => 'checkbox',
            'value'   => 1,
            'checked' => ($current_mode === 'snmp' && !empty($profile['is_active'])),
            'disabled' => !$snmp_supported,
            'class'   => 'form-check-input',
        ]);
        echo "<label class='form-check-label ms-2' for='is_active'>Otomatik taramayı etkinleştir</label></div>";

        echo "<label class='form-label' for='scan_mode'>Tarama yöntemi</label>";
        $modes = ['manual' => 'Yalnızca manuel takip'];
        if ($snmp_supported) {
            $modes = ['snmp' => 'SNMP Network Inventory'] + $modes;
        }
        if ($is_computer || PluginFusinvopsautomationStaticmisc::isGenericInventoryItemtype($itemtype)) {
            $modes = ['agent' => 'GLPI Agent envanteri'] + $modes;
        }
        echo Dropdown::showFromArray('scan_mode', $modes, [
            'value' => $current_mode,
            'display' => false,
            'width' => '100%',
        ]);
        echo "<div class='form-text mb-3'>SNMP yalnızca Ağ aygıtı/Yazıcı envanter kapasitesine sahip sınıflar içindir. Bilgisayar ve Generic varlıkların envanteri GLPI Agent üzerinden gelir.</div>";

        if ($snmp_supported && $current_mode === 'snmp') {
            if ($agents === []) {
                echo "<div class='alert alert-warning'>Network Inventory (SNMP) yeteneği açık bir GLPI Agent bulunamadı. GLPI Inventory → Agent modüllerinden en az bir ajanda Network inventory (SNMP) özelliğini etkinleştirin.</div>";
            }
            echo "<label class='form-label' for='agents_id'>Tarama aracısı</label>";
            echo Dropdown::showFromArray('agents_id', ['' => Dropdown::EMPTY_VALUE] + $agents, [
                'value' => (int) ($profile['agents_id'] ?? 0),
                'display' => false,
                'width' => '100%',
            ]);
            echo "<div class='form-text mb-3'>SNMP görevinde Network Inventory yeteneği olan ajan seçilmelidir.</div>";

            echo "<label class='form-label' for='snmpcredentials_id'>SNMP kimlik bilgisi</label>";
            echo Dropdown::showFromArray('snmpcredentials_id', ['' => Dropdown::EMPTY_VALUE] + $credentials, [
                'value' => (int) ($profile['snmpcredentials_id'] ?? ($item->fields['snmpcredentials_id'] ?? 0)),
                'display' => false,
                'width' => '100%',
            ]);
            echo "<div class='form-text mb-3'>Önce bu profildeki kimlik bilgisi kullanılır; boş bırakılırsa varlığın kendi SNMP kimliği kullanılır.</div>";

            echo "<label class='form-label' for='ip_override'>IP adresi (isteğe bağlı geçersiz kılma)</label>";
            echo Html::input('ip_override', [
                'value' => $profile['ip_override'] ?? '',
                'placeholder' => 'Örn. 192.0.2.15',
                'class' => 'form-control mb-3',
            ]);
        } elseif ($current_mode === 'agent') {
            echo "<div class='alert alert-info'>Bu varlığın envanteri GLPI Agent üzerinden gönderilir. Ajan, kendi envanter iletişim döngüsünde verisini GLPI'ye aktarır; bu sürüm uzaktan zorla Agent taraması başlatmaz.</div>";
        } else {
            echo "<div class='alert alert-secondary'>Bu profil manuel takip modunda. SNMP taraması için varlık tanımında Ağ aygıtı/Yazıcı envanter kapasitesi ve SNMP yöntemi seçilmelidir.</div>";
        }
        echo "</div></div></div>";

        echo "<div class='col-12 col-xl-6'><div class='card h-100'><div class='card-header fw-bold'>Zamanlama ve performans</div><div class='card-body'>";
        echo "<label class='form-label'>Tekrar aralığı</label><div class='row g-2 mb-3'><div class='col-5'>";
        echo Html::input('interval_count', [
            'type' => 'number', 'min' => 1, 'max' => 365,
            'value' => (int) ($profile['interval_count'] ?? 1),
            'class' => 'form-control',
        ]);
        echo "</div><div class='col-7'>";
        echo Dropdown::showFromArray('interval_unit', [
            'minutes' => 'Dakika', 'hours' => 'Saat', 'days' => 'Gün',
        ], ['value' => $profile['interval_unit'] ?? 'days', 'display' => false, 'width' => '100%']);
        echo "</div></div>";

        echo "<label class='form-label'>Zaman aşımı (saniye)</label>";
        echo Html::input('timeout_seconds', [
            'type' => 'number', 'min' => 1, 'max' => 120,
            'value' => (int) ($profile['timeout_seconds'] ?? 5),
            'class' => 'form-control mb-3',
        ]);
        echo "<label class='form-label'>SNMP sorgu thread sayısı</label>";
        echo Html::input('threads', [
            'type' => 'number', 'min' => 1, 'max' => 32,
            'value' => (int) ($profile['threads'] ?? 1),
            'class' => 'form-control mb-3',
        ]);
        echo "<label class='form-label'>Tekrar deneme sayısı</label>";
        echo Html::input('retry_count', [
            'type' => 'number', 'min' => 0, 'max' => 5,
            'value' => (int) ($profile['retry_count'] ?? 1),
            'class' => 'form-control mb-3',
        ]);
        echo "<div class='form-text'>Tekrar deneme sayısı sonraki sürüm için profil bilgisidir; bu sürümde otomatik tekrar deneme devrede değildir.</div>";
        echo "</div></div></div>";
        echo "</div>";

        echo "<div class='d-flex flex-wrap gap-2 mt-3'>";
        if ($can_update) {
            echo Html::submit('Profili kaydet', ['name' => 'save', 'class' => 'btn btn-primary']);
        }
        echo "<a class='btn btn-outline-secondary' href='" . htmlescape(Plugin::getWebDir('fusinvopsautomation') . '/front/index.php') . "'>Merkezi panele git</a>";
        echo '</form>';

        if ($profile && $can_update && $current_mode === 'snmp' && !empty($profile['agents_id'])) {
            echo '<form method="post" action="' . htmlescape($action_url) . '" id="ops_automation_run_form">';
            echo '<input type="hidden" name="_glpi_csrf_token" value="' . htmlescape(Session::getNewCSRFToken()) . '">';
            echo Html::hidden('action', ['value' => 'run_now']);
            echo Html::hidden('profile_id', ['value' => (int) $profile['id']]);
            echo Html::submit('Şimdi tara', ['name' => 'run_now', 'class' => 'btn btn-success']);
            echo '</form>';
        }

        echo "<div class='text-muted small mt-3'>";
        echo 'Son çalışma: ' . htmlescape($profile['last_run_at'] ?? 'Henüz yok');
        if (!empty($profile['next_run_at'])) {
            echo ' · Sonraki çalışma: ' . htmlescape($profile['next_run_at']);
        }
        echo "</div></div>";
    }
}
