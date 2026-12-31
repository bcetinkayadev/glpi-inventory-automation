<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

/**
 * GLPI Inventory module bridge. The unique method name keeps the core
 * networkinventory method untouched.
 */
class PluginFusinvopsautomationStaticmisc
{
    public static function task_methods(): array
    {
        if (!(new Plugin())->isActivated('glpiinventory') || !class_exists('PluginGlpiinventoryNetworkinventory')) {
            return [];
        }

        return [[
            'module'    => 'fusinvopsautomation',
            'classname' => PluginFusinvopsautomationOpsnetworkinventory::class,
            'method'    => PluginFusinvopsautomationProfile::METHOD_SNMP,
            'name'      => 'IT Operations - Özel varlık SNMP envanteri',
            'selection_type' => 'devices',
        ]];
    }

    /**
     * Return SNMP-compatible itemtypes: native devices plus custom asset
     * definitions whose Inventory main asset is GenericNetworkAsset or
     * GenericPrinterAsset.
     *
     * @return array<string,string>
     */
    public static function getSnmpAssetTypes(): array
    {
        $types = [];

        if (class_exists(NetworkEquipment::class)) {
            $types[NetworkEquipment::class] = 'network';
        }
        if (class_exists(Printer::class)) {
            $types[Printer::class] = 'printer';
        }

        $manager_class = 'Glpi\\Asset\\AssetDefinitionManager';
        $capacity_class = 'Glpi\\Asset\\Capacity\\IsInventoriableCapacity';
        $network_main = 'Glpi\\Inventory\\MainAsset\\GenericNetworkAsset';
        $printer_main = 'Glpi\\Inventory\\MainAsset\\GenericPrinterAsset';

        if (!class_exists($manager_class) || !class_exists($capacity_class)) {
            return $types;
        }

        try {
            $manager = $manager_class::getInstance();
            $definitions = $manager->getDefinitions(true);
            $capacity = new $capacity_class();
            foreach ($definitions as $definition) {
                if (!$definition->hasCapacityEnabled($capacity)) {
                    continue;
                }
                $configuration = $definition->getCapacityConfiguration($capacity_class);
                if ($configuration === null) {
                    continue;
                }
                $main_asset = $configuration->getValue('inventory_mainasset');
                $kind = match ($main_asset) {
                    $network_main => 'network',
                    $printer_main => 'printer',
                    default       => null,
                };
                $itemtype = $definition->getAssetClassName();
                if ($kind !== null && is_string($itemtype) && class_exists($itemtype)) {
                    $types[$itemtype] = $kind;
                }
            }
        } catch (Throwable $e) {
            Toolbox::logInFile('php-errors', '[fusinvopsautomation] Could not enumerate SNMP asset definitions: ' . $e->getMessage());
        }

        return $types;
    }

    public static function isSnmpItemtype(string $itemtype): bool
    {
        return array_key_exists($itemtype, self::getSnmpAssetTypes());
    }

    public static function isInventoryAssetItemtype(string $itemtype): bool
    {
        return array_key_exists($itemtype, self::getAllInventoryAssetTypes());
    }

    public static function isCustomAssetItemtype(string $itemtype): bool
    {
        return array_key_exists($itemtype, self::getAllCustomAssetTypes());
    }

    /** @return array<string,string> */
    public static function getAllCustomAssetTypes(): array
    {
        $types = [];
        $manager_class = 'Glpi\\Asset\\AssetDefinitionManager';
        if (!class_exists($manager_class)) {
            return $types;
        }
        try {
            $manager = $manager_class::getInstance();
            foreach ($manager->getDefinitions(true) as $definition) {
                $itemtype = $definition->getAssetClassName();
                if (is_string($itemtype) && class_exists($itemtype)) {
                    $types[$itemtype] = $itemtype::getTypeName(Session::getPluralNumber());
                }
            }
        } catch (Throwable $e) {
            Toolbox::logInFile('php-errors', '[fusinvopsautomation] Could not enumerate custom assets: ' . $e->getMessage());
        }
        return $types;
    }

    public static function isGenericInventoryItemtype(string $itemtype): bool
    {
        return self::isInventoryAssetItemtype($itemtype) && !self::isSnmpItemtype($itemtype);
    }

    /** @return array<int,string> */
    public static function getAvailableAgents(): array
    {
        $agents = [];
        if (class_exists('PluginGlpiinventoryAgentmodule')) {
            try {
                $module = new PluginGlpiinventoryAgentmodule();
                $available = $module->getAgentsCanDo('NETWORKINVENTORY');
                foreach ($available as $id => $data) {
                    $agents[(int) $id] = (string) ($data['name'] ?? ('Agent #' . $id));
                }
                asort($agents, SORT_NATURAL | SORT_FLAG_CASE);
            } catch (Throwable $e) {
                Toolbox::logInFile('php-errors', '[fusinvopsautomation] Agent list: ' . $e->getMessage());
            }
        }
        return $agents;
    }

    /** @return array<int,string> */
    public static function getCredentialOptions(): array
    {
        $options = [];
        if (!class_exists('SNMPCredential')) {
            return $options;
        }
        $credential = new SNMPCredential();
        $criteria = getEntitiesRestrictCriteria(SNMPCredential::getTable());
        foreach ($credential->find($criteria, ['name ASC']) as $row) {
            $options[(int) $row['id']] = (string) $row['name'];
        }
        return $options;
    }

    public static function getAllInventoryAssetTypes(): array
    {
        $types = [];
        $manager_class = 'Glpi\\Asset\\AssetDefinitionManager';
        $capacity_class = 'Glpi\\Asset\\Capacity\\IsInventoriableCapacity';
        if (!class_exists($manager_class) || !class_exists($capacity_class)) {
            return $types;
        }
        try {
            $manager = $manager_class::getInstance();
            $capacity = new $capacity_class();
            foreach ($manager->getDefinitions(true) as $definition) {
                if ($definition->hasCapacityEnabled($capacity)) {
                    $itemtype = $definition->getAssetClassName();
                    if (is_string($itemtype) && class_exists($itemtype)) {
                        $types[$itemtype] = $itemtype::getTypeName(Session::getPluralNumber());
                    }
                }
            }
        } catch (Throwable $e) {
            Toolbox::logInFile('php-errors', '[fusinvopsautomation] Could not enumerate inventory asset definitions: ' . $e->getMessage());
        }
        return $types;
    }

    public static function task_definitiontype_opsnetworkinventory(array $itemtypes): array
    {
        foreach (self::getSnmpAssetTypes() as $itemtype => $kind) {
            if (!isset($itemtypes[$itemtype])) {
                $itemtypes[$itemtype] = $itemtype::getTypeName(Session::getPluralNumber());
            }
        }
        return $itemtypes;
    }

    public static function task_actiontype_opsnetworkinventory(array $itemtypes): array
    {
        $itemtypes[Agent::class] = Agent::getTypeName();
        return $itemtypes;
    }

    public static function task_actionselection_Agent_opsnetworkinventory(): string
    {
        $agents = self::getAvailableAgents();
        asort($agents, SORT_NATURAL | SORT_FLAG_CASE);
        return Dropdown::showFromArray('actionselectiontoadd', ['' => Dropdown::EMPTY_VALUE] + $agents);
    }

    public static function task_action_opsnetworkinventory(): array
    {
        return [Agent::class];
    }

    public static function task_selection_type_opsnetworkinventory(string $itemtype): string
    {
        return self::isSnmpItemtype($itemtype) ? 'devices' : '';
    }

    /**
     * GLPI Inventory calls dynamically named selection methods for target itemtypes.
     */
    public static function __callStatic(string $name, array $arguments)
    {
        $prefix = 'task_definitionselection_';
        $suffix = '_opsnetworkinventory';
        if (!str_starts_with($name, $prefix) || !str_ends_with($name, $suffix)) {
            return '';
        }

        $itemtype = substr($name, strlen($prefix), -strlen($suffix));
        if (!self::isSnmpItemtype($itemtype)) {
            return '';
        }

        return Dropdown::show($itemtype, [
            'entity'      => $_SESSION['glpiactive_entity'] ?? 0,
            'entity_sons' => 1,
            'name'        => 'definitionselectiontoadd',
        ]);
    }
}

/**
 * GLPI Inventory's task creation form calls this global callback.
 */
function plugin_fusinvopsautomation_task_selection_type_opsnetworkinventory(string $itemtype): string
{
    return PluginFusinvopsautomationStaticmisc::task_selection_type_opsnetworkinventory($itemtype);
}
