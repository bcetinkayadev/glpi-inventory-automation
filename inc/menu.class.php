<?php

if (!defined('GLPI_ROOT')) {
    die('Direct access not allowed');
}

class PluginFusinvopsautomationMenu extends CommonGLPI
{
    public static function getMenuName($nb = 0)
    {
        return 'IT Operations';
    }

    public static function getMenuContent()
    {
        if (!Session::haveRight('config', READ)) {
            return false;
        }

        $base = (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/fusinvopsautomation');
        return [
            'title' => self::getMenuName(),
            'page'  => $base . '/front/index.php',
            'icon'  => 'ti ti-radar',
            'options' => [
                'automation' => [
                    'title' => 'Envanter Otomasyonu',
                    'page'  => $base . '/front/index.php',
                    'icon'  => 'ti ti-settings-automation',
                    'links' => [
                        'search' => $base . '/front/index.php',
                    ],
                ],
            ],
        ];
    }
}
