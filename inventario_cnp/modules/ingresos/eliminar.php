<?php
// modules/ingresos/eliminar.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM ingresos WHERE id_ingreso=? AND activo=1");
$stmt->execute([$id]);
$ingreso = $stmt->fetch();
if (!$ingreso) { header('Location: index.php'); exit; }

enviarAPapelera('ingresos', $id, $ingreso);
$pdo->prepare("UPDATE ingresos SET activo=0 WHERE id_ingreso=?")->execute([$id]);
registrarAuditoria('ingresos', $id, 'DELETE', 'activo', '1', '0');

$_SESSION['msg'] = ['tipo'=>'success','texto'=>'Ingreso eliminado y enviado a la papelera. El stock fue ajustado.'];
header('Location: index.php');
exit;
