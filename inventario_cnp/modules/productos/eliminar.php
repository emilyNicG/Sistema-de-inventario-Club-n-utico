<?php
// modules/productos/eliminar.php — Eliminación lógica con papelera
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$stmt = $pdo->prepare("SELECT * FROM productos WHERE id_producto=? AND activo=1");
$stmt->execute([$id]);
$producto = $stmt->fetch();
if (!$producto) { header('Location: index.php'); exit; }

// Guardar snapshot en papelera
enviarAPapelera('productos', $id, $producto);

// Marcar como inactivo (eliminación lógica)
$pdo->prepare("UPDATE productos SET activo=0 WHERE id_producto=?")->execute([$id]);

// Auditoría
registrarAuditoria('productos', $id, 'DELETE', 'activo', '1', '0');

$_SESSION['msg'] = ['tipo'=>'success','texto'=>'Producto eliminado y enviado a la papelera. Puede restaurarse desde Papelera.'];
header('Location: index.php');
exit;
