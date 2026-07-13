<?php declare(strict_types=1);

$loaders = [
    dirname(__DIR__, 4) . '/vendor/autoload.php',
    dirname(__DIR__) . '/vendor/autoload.php',
];

foreach ($loaders as $loader) {
    if (is_file($loader)) {
        require_once $loader;
        break;
    }
}

// Plugin sources are not in the platform composer autoload until installed.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Frosh\\AI\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, \strlen($prefix)));
    $file = dirname(__DIR__) . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
