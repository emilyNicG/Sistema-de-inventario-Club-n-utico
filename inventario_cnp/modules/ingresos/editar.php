<?php
// modules/ingresos/editar.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador','Almacenero']);

$pageTitle  = 'Editar ingreso';
$activeMenu = 'ingresos';
$pdo        = getDB();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT i.*, p.nombre AS producto_nombre, p.codigo, u.simbolo AS unidad
     FROM ingresos i
     JOIN productos p ON i.id_producto=p.id_producto
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     WHERE i.id_ingreso=? AND i.activo=1"
);
$stmt->execute([$id]);
$ingreso = $stmt->fetch();
if (!$ingreso) { header('Location: index.php'); exit; }

$errores = [];
$form    = $ingreso;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['fecha']       = trim($_POST['fecha']       ?? '');
    $form['cantidad']    = trim($_POST['cantidad']    ?? '');
    $form['observacion'] = trim($_POST['observacion'] ?? '');

    if ($form['fecha'] === '')   $errores[] = 'La fecha es obligatoria.';
    if ((float)$form['cantidad'] <= 0) $errores[] = 'La cantidad debe ser mayor a 0.';

    if (empty($errores)) {
        $user = currentUser();
        // Auditar cambio de cantidad si cambió
        if ((float)$ingreso['cantidad'] !== (float)$form['cantidad']) {
            registrarAuditoria('ingresos', $id, 'UPDATE', 'cantidad', $ingreso['cantidad'], $form['cantidad']);
        }
        $pdo->prepare(
            "UPDATE ingresos SET fecha=?, cantidad=?, observacion=?, registrado_por=?
             WHERE id_ingreso=?"
        )->execute([
            $form['fecha'], (float)$form['cantidad'],
            $form['observacion'] ?: null,
            $user['id'], $id
        ]);

        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Ingreso actualizado correctamente.'];
        header('Location: index.php');
        exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<div style="max-width:520px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Editar ingreso #<?= $id ?></h2>
  </div>

  <?php if ($errores): ?>
  <div class="alert alert-danger">
    <?php foreach ($errores as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-edit" style="color:var(--accent)"></i>
      <span class="card-title">Modificar ingreso</span>
    </div>
    <div class="card-body">

      <!-- Producto (solo lectura en edición) -->
      <div class="form-group">
        <label class="form-label">Producto</label>
        <div style="padding:9px 12px;background:var(--surface2);border:1px solid var(--border);border-radius:8px;font-size:13px">
          <strong><?= htmlspecialchars($ingreso['producto_nombre']) ?></strong>
          <span class="code" style="margin-left:8px"><?= htmlspecialchars($ingreso['codigo']) ?></span>
        </div>
        <div style="font-size:11px;color:var(--text-muted);margin-top:4px">El producto no puede modificarse. Elimina y crea uno nuevo si es necesario.</div>
      </div>

      <form method="POST">
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="fecha">Fecha <span style="color:var(--red)">*</span></label>
            <input type="date" id="fecha" name="fecha" class="form-control"
                   value="<?= htmlspecialchars($form['fecha']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="cantidad">Cantidad (<?= htmlspecialchars($ingreso['unidad']) ?>) <span style="color:var(--red)">*</span></label>
            <input type="number" id="cantidad" name="cantidad" class="form-control"
                   value="<?= htmlspecialchars($form['cantidad']) ?>"
                   min="0.01" step="0.01" required style="-moz-appearance:textfield">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="observacion">Observación</label>
          <input type="text" id="observacion" name="observacion" class="form-control"
                 value="<?= htmlspecialchars($form['observacion'] ?? '') ?>">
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
