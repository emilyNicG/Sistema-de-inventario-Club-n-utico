<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador','Almacenero']);

$pageTitle  = 'Editar salida';
$activeMenu = 'salidas';
$pdo        = getDB();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT s.*, p.nombre AS producto_nombre, p.codigo, u.simbolo AS unidad
     FROM salidas s
     JOIN productos p ON s.id_producto=p.id_producto
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     WHERE s.id_salida=? AND s.activo=1"
);
$stmt->execute([$id]);
$salida = $stmt->fetch();
if (!$salida) { header('Location: index.php'); exit; }

$errores = [];
$form    = $salida;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['fecha']      = trim($_POST['fecha']      ?? '');
    $form['cantidad']   = trim($_POST['cantidad']   ?? '');
    $form['pedido_por'] = trim($_POST['pedido_por'] ?? '');
    $form['uso']        = trim($_POST['uso']        ?? '');

    if ($form['fecha'] === '')           $errores[] = 'La fecha es obligatoria.';
    if ((float)$form['cantidad'] <= 0)   $errores[] = 'La cantidad debe ser mayor a 0.';

    // Validar stock: stock actual + cantidad anterior - nueva cantidad >= 0
    if (empty($errores)) {
        $stockAct = (float)$pdo->prepare("SELECT stock_actual FROM (SELECT
    p.id_producto,
    COALESCE(ini.total_inicial,0)+COALESCE(ing.total_ingresos,0)-COALESCE(sal.total_salidas,0) AS stock_actual
    FROM productos p
    LEFT JOIN (SELECT id_producto,SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto=p.id_producto
    WHERE p.activo=1) vs WHERE vs.id_producto=?")->execute([$salida['id_producto']]) ? 0 : 0;
        $s2 = $pdo->prepare("SELECT stock_actual FROM (SELECT
    p.id_producto,
    COALESCE(ini.total_inicial,0)+COALESCE(ing.total_ingresos,0)-COALESCE(sal.total_salidas,0) AS stock_actual
    FROM productos p
    LEFT JOIN (SELECT id_producto,SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto=p.id_producto
    WHERE p.activo=1) vs WHERE vs.id_producto=?");
        $s2->execute([$salida['id_producto']]);
        $stockDisp = (float)($s2->fetchColumn() ?? 0) + (float)$salida['cantidad'];
        if ((float)$form['cantidad'] > $stockDisp) {
            $errores[] = "Stock insuficiente. Máximo permitido: {$stockDisp}.";
        }
    }

    if (empty($errores)) {
        $user = currentUser();
        if ((float)$salida['cantidad'] !== (float)$form['cantidad']) {
            registrarAuditoria('salidas', $id, 'UPDATE', 'cantidad', $salida['cantidad'], $form['cantidad']);
        }
        $pdo->prepare(
            "UPDATE salidas SET fecha=?, cantidad=?, pedido_por=?, uso=?, registrado_por=? WHERE id_salida=?"
        )->execute([$form['fecha'],(float)$form['cantidad'],$form['pedido_por']?:null,$form['uso']?:null,$user['id'],$id]);

        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Salida actualizada correctamente.'];
        header('Location: index.php'); exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>
<div style="max-width:520px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Editar salida #<?=$id?></h2>
  </div>
  <?php if ($errores): ?>
  <div class="alert alert-danger">
    <?php foreach($errores as $e): ?><div><?=htmlspecialchars($e)?></div><?php endforeach;?>
  </div>
  <?php endif; ?>
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-edit" style="color:var(--accent)"></i>
      <span class="card-title">Modificar salida</span>
    </div>
    <div class="card-body">
      <div class="form-group">
        <label class="form-label">Producto</label>
        <div style="padding:9px 12px;background:var(--surface2);border:1px solid var(--border);border-radius:8px;font-size:13px">
          <strong><?=htmlspecialchars($salida['producto_nombre'])?></strong>
        </div>
        <div style="font-size:11px;color:var(--text-muted);margin-top:4px">El producto no puede modificarse.</div>
      </div>
      <form method="POST">
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Fecha <span style="color:var(--red)">*</span></label>
            <input type="date" name="fecha" class="form-control" value="<?=htmlspecialchars($form['fecha'])?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Cantidad (<?=htmlspecialchars($salida['unidad'])?>) <span style="color:var(--red)">*</span></label>
            <input type="number" name="cantidad" class="form-control" value="<?=htmlspecialchars($form['cantidad'])?>" min="0.01" step="0.01" required style="-moz-appearance:textfield">
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Pedido por</label>
            <input type="text" name="pedido_por" class="form-control" value="<?=htmlspecialchars($form['pedido_por']??'')?>">
          </div>
          <div class="form-group">
            <label class="form-label">Uso / Destino</label>
            <input type="text" name="uso" class="form-control" value="<?=htmlspecialchars($form['uso']??'')?>">
          </div>
        </div>
        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar cambios</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
