<?php
declare(strict_types=1);

$root = dirname(__DIR__);
define('GLPI_ROOT', $root);
function check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new LogicException($message);
    }
}

require $root . '/inc/profile.class.php';
foreach ([['minutes', 5, 300], ['hours', 2, 7200], ['days', 3, 259200], ['days', 0, 86400]] as [$unit, $count, $expected]) {
    $value = PluginFusinvopsautomationProfile::secondsFromInterval(['interval_count' => $count, 'interval_unit' => $unit]);
    check($value === $expected, 'Dispatch interval');
}
check(PluginFusinvopsautomationProfile::secondsFromInterval([]) === 86400, 'Default interval');
echo "Checks passed.\n";
