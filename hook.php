<?php
/**
 * Installation and removal hooks for IT Operations Envanter Otomasyonu.
 */

function plugin_fusinvopsautomation_install(): bool
{
    require_once __DIR__ . '/inc/profile.class.php';
    require_once __DIR__ . '/inc/scheduler.class.php';

    if (!PluginFusinvopsautomationProfile::install()) {
        return false;
    }

    $cron = new CronTask();
    if (!$cron->getFromDBbyName(PluginFusinvopsautomationScheduler::class, 'dispatchDue')) {
        CronTask::register(
            PluginFusinvopsautomationScheduler::class,
            'dispatchDue',
            60,
            ['mode' => CronTask::MODE_EXTERNAL, 'logs_lifetime' => 30]
        );
    }

    return true;
}

function plugin_fusinvopsautomation_uninstall(): bool
{
    global $DB;

    // Remove this plugin's external cron action before dropping its profile table.
    $cron = new CronTask();
    if ($cron->getFromDBbyName(PluginFusinvopsautomationScheduler::class, 'dispatchDue')) {
        $cron->delete(['id' => (int) $cron->fields['id']], true);
    }

    foreach ([PluginFusinvopsautomationProfile::TABLE] as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }

    return true;
}
