<?php
/**
 * IT Operations Envanter Otomasyonu
 * GLPI 12.x + GLPI Inventory module extension.
 */

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

define('PLUGIN_FUSINVOPSAUTOMATION_VERSION', '0.1.1');

define('PLUGIN_FUSINVOPSAUTOMATION_DIR', __DIR__);

function plugin_version_fusinvopsautomation(): array
{
    return [
        'name'         => 'IT Operations - Envanter Otomasyonu',
        'version'      => PLUGIN_FUSINVOPSAUTOMATION_VERSION,
        'author'       => 'bcetinkayadev',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/bcetinkayadev/glpi-inventory-automation',
        'requirements' => [
            'glpi' => [
                'min' => '12.0.0',
                'max' => '12.0.99',
            ],
        ],
    ];
}

function plugin_fusinvopsautomation_check_prerequisites(): bool
{
    return (new Plugin())->isActivated('glpiinventory');
}

function plugin_fusinvopsautomation_check_config($verbose = false): bool
{
    if (!(new Plugin())->isActivated('glpiinventory')) {
        if ($verbose) {
            echo 'GLPI Inventory eklentisi etkin olmalıdır.';
        }
        return false;
    }

    return true;
}

function plugin_init_fusinvopsautomation(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['fusinvopsautomation'] = true;

    require_once __DIR__ . '/inc/profile.class.php';
    require_once __DIR__ . '/inc/assettab.class.php';
    require_once __DIR__ . '/inc/menu.class.php';
    require_once __DIR__ . '/inc/staticmisc.class.php';
    if (class_exists('PluginGlpiinventoryNetworkinventory')) {
        require_once __DIR__ . '/inc/opsnetworkinventory.class.php';
    }
    require_once __DIR__ . '/inc/scheduler.class.php';

    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::MENU_TOADD]['fusinvopsautomation'] = [
        'plugins' => PluginFusinvopsautomationMenu::class,
    ];

    // Add the automation tab to common inventory item types.
    $asset_types = [
        Computer::class,
        NetworkEquipment::class,
        Printer::class,
        Monitor::class,
        Peripheral::class,
        Phone::class,
    ];

    foreach ([
        'Appliance',
        'PDU',
        'Enclosure',
        'Rack',
    ] as $optional_type) {
        if (class_exists($optional_type)) {
            $asset_types[] = $optional_type;
        }
    }

    // GLPI 12 custom asset definitions are generated as item classes.
    if (class_exists(Glpi\Asset\AssetDefinitionManager::class)) {
        try {
            $definitions = Glpi\Asset\AssetDefinitionManager::getInstance()->getDefinitions(true);
            foreach ($definitions as $definition) {
                $itemtype = $definition->getAssetClassName();
                if (is_string($itemtype) && class_exists($itemtype)) {
                    $asset_types[] = $itemtype;
                }
            }
        } catch (Throwable $e) {
            Toolbox::logInFile('php-errors', '[fusinvopsautomation] Asset definitions could not be loaded: ' . $e->getMessage());
        }
    }

    $asset_types = array_values(array_unique(array_filter($asset_types, 'class_exists')));
    Plugin::registerClass(PluginFusinvopsautomationAssetTab::class, [
        'addtabon' => $asset_types,
    ]);

    // Register the scheduler itemtype for GLPI automatic actions.
    Plugin::registerClass(PluginFusinvopsautomationScheduler::class);
}
