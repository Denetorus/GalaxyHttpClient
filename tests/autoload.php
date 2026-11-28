<?php
declare(strict_types=1);

if (in_array('--installed', $argv, true)) {

    if (!isset($argv[1]) || !is_file($argv[1])) {
        throw new RuntimeException('Installed mode requires an explicit consumer autoload file.');
    }
    require $argv[1];
    return;

}

if (is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
    require dirname(__DIR__) . '/vendor/autoload.php';
}

if (isset($argv[1])) {
    require $argv[1];
}

spl_autoload_register(static function (string $class): void {

    $prefix = 'Galaxy\\HttpClient\\';
    if (str_starts_with($class, $prefix)) {

        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }

    }

}, true, true);
