<?php
// ============================================================
//  Helper de autenticación y auditoría
// ============================================================

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

// ---------- Sesión ----------

function requireLogin(): void {
    if (empty($_SESSION['usuario_id'])) {
        header('Location: ' . BASE_URL . '/modules/auth/login.php');
        exit;
    }
}

function requireRole(array $roles): void {
    requireLogin();
    if (!in_array($_SESSION['rol'], $roles, true)) {
        http_response_code(403);
        die('Acceso denegado.');
    }
}

function isLoggedIn(): bool {
    return !empty($_SESSION['usuario_id']);
}

function currentUser(): array {
    return [
        'id'      => $_SESSION['usuario_id']  ?? 0,
        'nombre'  => $_SESSION['nombre']       ?? '',
        'usuario' => $_SESSION['usuario']      ?? '',
        'rol'     => $_SESSION['rol']          ?? '',
    ];
}

// ---------- Auditoría ----------

function registrarAuditoria(
    string $tabla,
    int    $idRegistro,
    string $accion,           // INSERT | UPDATE | DELETE
    string $campo     = '',
    string $valorAnt  = '',
    string $valorNuevo = ''
): void {
    $user = currentUser();
    if (!$user['id']) return;

    $ip  = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $pdo = getDB();
    $sql = "INSERT INTO auditoria
              (tabla_afectada, id_registro, accion, campo_modificado,
               valor_anterior, valor_nuevo, id_usuario, ip_usuario)
            VALUES (?,?,?,?,?,?,?,?)";
    $pdo->prepare($sql)->execute([
        $tabla, $idRegistro, $accion,
        $campo ?: null, $valorAnt ?: null, $valorNuevo ?: null,
        $user['id'], $ip
    ]);
}

// ---------- Papelera ----------

function enviarAPapelera(string $tabla, int $idRegistro, array $datos): void {
    $user = currentUser();
    $pdo  = getDB();
    $pdo->prepare(
        "INSERT INTO papelera (tabla_origen, id_registro, datos_json, eliminado_por)
         VALUES (?,?,?,?)"
    )->execute([$tabla, $idRegistro, json_encode($datos), $user['id']]);
}
