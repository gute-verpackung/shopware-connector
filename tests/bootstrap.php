<?php declare(strict_types=1);

/*
 * Die Tests laufen ohne Shopware-Kernel. Shopware selbst (fuer PHPUnit,
 * DAL-Klassen und Test-Stubs) kommt aus der Installation, in der das Plugin
 * liegt (custom/plugins/GvSupplierConnector), oder aus SHOPWARE_ROOT.
 */
if (!class_exists(Shopware\Core\Kernel::class)) {
    $shopwareRoot = getenv('SHOPWARE_ROOT') ?: dirname(__DIR__, 4);
    require $shopwareRoot . '/vendor/autoload.php';
}

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'GuteVerpackung\\SupplierConnector\\Tests\\' => __DIR__ . '/',
        'GuteVerpackung\\SupplierConnector\\' => __DIR__ . '/../src/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
