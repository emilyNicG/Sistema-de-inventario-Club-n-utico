<?php
// modules/salidas/eliminar.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM salidas WHERE id_salida=? AND activo=1");
$stmt->execute([$id]);
$salida = $stmt->fetch();
if (!$salida) { header('Location: index.php'); exit; }

enviarAPapelera('salidas', $id, $salida);
$pdo->prepare("UPDATE salidas SET activo=0 WHERE id_salida=?")->execute([$id]);
registrarAuditoria('salidas', $id, 'DELETE', 'activo', '1', '0');

$_SESSION['msg'] = ['tipo'=>'success','texto'=>'Salida eliminada y enviada a la papelera. El stock fue revertido.'];
header('Location: index.php');
exit;
