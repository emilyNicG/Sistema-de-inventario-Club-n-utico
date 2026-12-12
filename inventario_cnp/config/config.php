<?php
// ============================================================
//  Constantes globales de la aplicación
//  Club Náutico Poseidón — Sistema de Inventario
// ============================================================

define('APP_NAME',    'Sistema de Inventario');
define('APP_CLUB',    'Club Náutico Poseidón');
define('APP_VERSION', '1.0.0');

// BASE_URL automático — funciona en localhost Y en producción (hosting)
// No necesitas cambiar nada al subir el proyecto
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script   = $_SERVER['SCRIPT_NAME'] ?? '';

// Detecta la carpeta raíz del proyecto automáticamente
// Busca 'inventario_cnp' en la ruta y corta ahí
$parts    = explode('/', trim($script, '/'));
$root     = '';
foreach ($parts as $part) {
    $root .= '/' . $part;
    if ($part === 'inventario_cnp') break;
}
$root = rtrim($root, '/');

define('BASE_URL', $protocol . '://' . $host . $root);

// Límite de stock bajo (para alertas)
define('STOCK_BAJO_LIMITE', 5);

// Zona horaria (Perú)
date_default_timezone_set('America/Lima');

// Iniciar sesión si aún no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/queries.php';
