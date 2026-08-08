<?php

/**
 * bootstrap.php
 *
 * Punto de entrada unico del modulo de mensajeria de correo.
 * Registra el autoloader PSR-4 del namespace App\Correo\ y carga
 * las variables de entorno si vlucas/phpdotenv esta disponible.
 *
 * Uso:
 *   require_once __DIR__ . '/bootstrap.php';
 *
 * Compatible con PHP >= 7.4
 */

// 1. Autoloader de Composer (necesario para PHPMailer).
$rutasVendor = [
    __DIR__ . '/vendor/autoload.php',        // el modulo tiene su propio vendor
    __DIR__ . '/../../../vendor/autoload.php', // vendor del proyecto contenedor
];

foreach ($rutasVendor as $rutaVendor) {
    if (file_exists($rutaVendor)) {
        require_once $rutaVendor;
        break;
    }
}

if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
    throw new RuntimeException(
        'PHPMailer no esta disponible. Ejecuta "composer require phpmailer/phpmailer:^6.10" ' .
        'en el proyecto o dentro de esta carpeta.'
    );
}

// 2. Autoloader PSR-4 propio: App\Correo\ => src/
spl_autoload_register(function ($clase) {
    $prefijo = 'App\\Correo\\';
    $baseDir = __DIR__ . '/src/';

    $len = strlen($prefijo);
    if (strncmp($prefijo, $clase, $len) !== 0) {
        return;
    }

    $relativa = substr($clase, $len);
    $archivo = $baseDir . str_replace('\\', '/', $relativa) . '.php';

    if (file_exists($archivo)) {
        require_once $archivo;
    }
});

// 3. Variables de entorno (opcional: solo si se usa el proveedor ENV).
if (class_exists('Dotenv\\Dotenv')) {
    $rutasEnv = [__DIR__, __DIR__ . '/../../../init'];
    foreach ($rutasEnv as $rutaEnv) {
        if (file_exists($rutaEnv . '/.env')) {
            $dotenv = Dotenv\Dotenv::createImmutable($rutaEnv);
            $dotenv->safeLoad();
            break;
        }
    }
} elseif (file_exists(__DIR__ . '/.env')) {
    // Sin vlucas/phpdotenv instalado: parser minimo propio, solo KEY=VALUE.
    foreach (file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || strpos($linea, '#') === 0 || strpos($linea, '=') === false) {
            continue;
        }
        [$clave, $valor] = explode('=', $linea, 2);
        $clave = trim($clave);
        $valor = trim($valor);
        if ($clave !== '' && getenv($clave) === false) {
            putenv("{$clave}={$valor}");
            $_ENV[$clave] = $valor;
        }
    }
}
