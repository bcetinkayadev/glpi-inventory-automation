<?php

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('config', READ);

Html::header('IT Operations - Envanter Otomasyonu', '', 'plugins', PluginFusinvopsautomationMenu::class, 'automation');

/** @var DBmysql $DB */
global $DB;
$profiles = [];
$restriction = getEntitiesRestrictCriteria(PluginFusinvopsautomationProfile::TABLE);
$iterator = $DB->request([
    'FROM' => PluginFusinvopsautomationProfile::TABLE,
    'WHERE' => $restriction,
    'ORDER' => 'date_mod DESC',
    'LIMIT' => 500,
]);
foreach ($iterator as $row) {
    $profiles[] = $row;
}

$counts = ['total' => count($profiles), 'active' => 0, 'success' => 0, 'error' => 0, 'pending' => 0];
foreach ($profiles as $row) {
    if (!empty($row['is_active'])) {
        $counts['active']++;
    }
    $status = PluginFusinvopsautomationProfile::getStatusLabel($row);
    if ($status[0] === 'Başarılı') {
        $counts['success']++;
    } elseif ($status[0] === 'Hata' || $status[0] === 'İptal edildi') {
        $counts['error']++;
    } elseif ($status[0] === 'Hazırlandı' || $status[0] === 'Çalışıyor' || $status[0] === 'Ajan bekleniyor') {
        $counts['pending']++;
    }
}

$cards = [
    ['Tüm profiller', $counts['total'], 'ti-list-check'],
    ['Etkin otomasyon', $counts['active'], 'ti-player-play'],
    ['Başarılı son durum', $counts['success'], 'ti-circle-check'],
    ['Hata / iptal', $counts['error'], 'ti-alert-circle'],
    ['Bekleyen / çalışan', $counts['pending'], 'ti-hourglass'],
];

echo "<div class='container-fluid'>";
echo "<div class='d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4'><div><h2 class='mb-1'>Envanter Otomasyonu</h2><div class='text-muted'>Standart ve özel varlıkların tarama profilleri, durumları ve zamanlamaları.</div></div><span class='badge bg-primary fs-6'>IT Operations</span></div>";
echo "<div class='row g-3 mb-4'>";
foreach ($cards as [$label, $value, $icon]) {
    echo "<div class='col-6 col-md-4 col-xl'><div class='card h-100'><div class='card-body'><div class='d-flex justify-content-between align-items-start'><div><div class='text-muted small'>" . htmlescape($label) . "</div><div class='fs-2 fw-bold'>" . (int) $value . "</div></div><i class='ti " . htmlescape($icon) . " fs-2 text-muted'></i></div></div></div></div>";
}
echo "</div>";

echo "<div class='card'><div class='card-header d-flex justify-content-between align-items-center'><strong>Otomasyon profilleri</strong><span class='text-muted small'>İlk 500 profil</span></div><div class='table-responsive'><table class='table table-hover table-striped mb-0'><thead><tr><th>Varlık</th><th>Tarama yöntemi</th><th>Aracı</th><th>Durum</th><th>Son çalışma</th><th>Sonraki çalışma</th><th>Etkin</th><th>İşlem</th></tr></thead><tbody>";

if ($profiles === []) {
    echo "<tr><td colspan='8' class='text-center text-muted py-4'>Henüz otomasyon profili yok. Bir varlığın kartındaki Envanter Otomasyonu sekmesinden profil oluşturabilirsiniz.</td></tr>";
} else {
    foreach ($profiles as $profile) {
        $item = getItemForItemtype((string) $profile['itemtype']);
        $name = $profile['itemtype'] . ' #' . (int) $profile['items_id'];
        $url = '#';
        if ($item && $item->getFromDB((int) $profile['items_id'])) {
            $name = (string) ($item->fields['name'] ?? $name);
            $url = $item::getFormURLWithID((int) $profile['items_id']);
        }
        $agent_name = '—';
        if ((int) $profile['agents_id'] > 0) {
            $agent = new Agent();
            if ($agent->getFromDB((int) $profile['agents_id'])) {
                $agent_name = (string) ($agent->fields['name'] ?? ('Agent #' . $profile['agents_id']));
            }
        }
        [$status_text, $status_color] = PluginFusinvopsautomationProfile::getStatusLabel($profile);
        $method = match ($profile['scan_mode']) {
            'snmp' => 'SNMP Network Inventory',
            'agent' => 'GLPI Agent',
            default => 'Manuel',
        };

        echo '<tr>';
        echo '<td><a href="' . htmlescape($url) . '">' . htmlescape($name) . '</a><div class="text-muted small">' . htmlescape($profile['itemtype']) . ' #' . (int) $profile['items_id'] . '</div></td>';
        echo '<td>' . htmlescape($method) . '</td>';
        echo '<td>' . htmlescape($agent_name) . '</td>';
        echo '<td><span class="badge bg-' . htmlescape($status_color) . '">' . htmlescape($status_text) . '</span><div class="text-muted small">' . htmlescape((string) ($profile['last_message'] ?? '')) . '</div></td>';
        echo '<td>' . htmlescape((string) ($profile['last_run_at'] ?? '—')) . '</td>';
        echo '<td>' . htmlescape((string) ($profile['next_run_at'] ?? '—')) . '</td>';
        echo '<td>' . (!empty($profile['is_active']) ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Kapalı</span>') . '</td>';
        echo '<td><div class="d-flex gap-1 flex-wrap">';
        if ($profile['scan_mode'] === 'snmp' && (int) $profile['agents_id'] > 0) {
            echo '<form method="post" action="' . htmlescape(Plugin::getWebDir('fusinvopsautomation') . '/front/profile.form.php') . '" class="d-inline">';
            echo '<input type="hidden" name="_glpi_csrf_token" value="' . htmlescape(Session::getNewCSRFToken()) . '">';
            echo Html::hidden('action', ['value' => 'run_now']);
            echo Html::hidden('profile_id', ['value' => (int) $profile['id']]);
            echo Html::submit('Şimdi tara', ['name' => 'run_now', 'class' => 'btn btn-sm btn-success']);
            echo '</form>';
        }
        echo '<form method="post" action="' . htmlescape(Plugin::getWebDir('fusinvopsautomation') . '/front/profile.form.php') . '" class="d-inline">';
        echo '<input type="hidden" name="_glpi_csrf_token" value="' . htmlescape(Session::getNewCSRFToken()) . '">';
        echo Html::hidden('action', ['value' => 'toggle']);
        echo Html::hidden('profile_id', ['value' => (int) $profile['id']]);
        echo Html::submit(!empty($profile['is_active']) ? 'Duraklat' : 'Etkinleştir', ['name' => 'toggle', 'class' => 'btn btn-sm btn-outline-secondary']);
        echo '</form>';
        echo '</div></td>';
        echo '</tr>';
    }
}

echo "</tbody></table></div></div>";
echo "<div class='alert alert-info mt-3'><strong>Not:</strong> İlk sürümde gerçek görev kuyruğuna gönderilen otomatik tarama SNMP Network Inventory içindir. GLPI Agent profilleri bilgisayarın kendi envanter döngüsünü kullanır; eklenti henüz uzaktan zorla Agent taraması başlatmaz. IP aralıklarını keşfetme ve VMware ESX görevleri bu ilk sürümün dışında tutulmuştur.</div>";
echo "</div>";

Html::footer();
