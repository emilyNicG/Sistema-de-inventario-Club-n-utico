<?php
// modules/productos/editar.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador', 'Almacenero']);

$pageTitle  = 'Editar producto';
$activeMenu = 'productos';
$pdo        = getDB();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$producto = $pdo->prepare("SELECT * FROM productos WHERE id_producto=? AND activo=1");
$producto->execute([$id]);
$producto = $producto->fetch();
if (!$producto) { header('Location: index.php'); exit; }

$categorias = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$unidades   = $pdo->query("SELECT * FROM unidades_medida ORDER BY simbolo")->fetchAll();

$errores = [];
$form    = $producto; // Pre-fill with existing values

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['codigo']       = trim($_POST['codigo']       ?? '');
    $form['nombre']       = trim($_POST['nombre']       ?? '');
    $form['id_categoria'] = (int)($_POST['id_categoria'] ?? 0);
    $form['id_unidad']    = (int)($_POST['id_unidad']    ?? 0);

    if ($form['codigo']       === '') $errores[] = 'El código es obligatorio.';
    if ($form['nombre']       === '') $errores[] = 'El nombre es obligatorio.';
    if ($form['id_categoria'] === 0)  $errores[] = 'Selecciona una categoría.';
    if ($form['id_unidad']    === 0)  $errores[] = 'Selecciona una unidad de medida.';

    // Código único (excluyendo el actual)
    if (empty($errores)) {
        $dup = $pdo->prepare("SELECT COUNT(*) FROM productos WHERE codigo=? AND id_producto != ?");
        $dup->execute([$form['codigo'], $id]);
        if ($dup->fetchColumn() > 0) $errores[] = 'Ya existe otro producto con ese código.';
    }

    if (empty($errores)) {
        $user = currentUser();
        // Auditar cambios campo a campo
        foreach (['nombre','codigo'] as $campo) {
            if ($producto[$campo] !== $form[$campo]) {
                registrarAuditoria('productos', $id, 'UPDATE', $campo, $producto[$campo], $form[$campo]);
            }
        }
        $pdo->prepare(
            "UPDATE productos SET codigo=?, nombre=?, id_categoria=?, id_unidad=?, creado_por=?
             WHERE id_producto=?"
        )->execute([
            $form['codigo'], $form['nombre'],
            $form['id_categoria'], $form['id_unidad'],
            $user['id'], $id
        ]);

        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Producto actualizado correctamente.'];
        header('Location: index.php');
        exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<div style="max-width:560px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Editar producto</h2>
  </div>

  <?php if ($errores): ?>
  <div class="alert alert-danger">
    <i class="ti ti-alert-circle"></i>
    <ul style="margin:6px 0 0 18px">
      <?php foreach ($errores as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-edit" style="color:var(--accent)"></i>
      <span class="card-title">Modificar datos</span>
      <div class="card-spacer"></div>
      <span class="code">ID #<?= $id ?></span>
    </div>
    <div class="card-body">
      <form method="POST">

        <div class="form-group">
          <label class="form-label" for="codigo">Código <span style="color:var(--red)">*</span></label>
          <input type="text" id="codigo" name="codigo" class="form-control"
                 value="<?= htmlspecialchars($form['codigo']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="nombre">Nombre del producto <span style="color:var(--red)">*</span></label>
          <input type="text" id="nombre" name="nombre" class="form-control"
                 value="<?= htmlspecialchars($form['nombre']) ?>" required>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="id_categoria">Categoría <span style="color:var(--red)">*</span></label>
            <select id="id_categoria" name="id_categoria" class="form-control" required>
              <?php foreach ($categorias as $cat): ?>
                <option value="<?= $cat['id_categoria'] ?>"
                  <?= $form['id_categoria'] == $cat['id_categoria'] ? 'selected':'' ?>>
                  <?= htmlspecialchars($cat['nombre']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="id_unidad">Unidad de medida <span style="color:var(--red)">*</span></label>
            <select id="id_unidad" name="id_unidad" class="form-control" required>
              <?php foreach ($unidades as $u): ?>
                <option value="<?= $u['id_unidad'] ?>"
                  <?= $form['id_unidad'] == $u['id_unidad'] ? 'selected':'' ?>>
                  <?= htmlspecialchars($u['simbolo']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid-2">
          <div class="form-group">
          <label class="form-label">Stock mínimo</label>
          <div style="display:flex;gap:8px;align-items:center">
            <input type="number" name="stock_min" id="stock_min" class="form-control" value="<?= $form['stock_min'] ?>" min="0" step="1" placeholder="0">
            <button type="button" onclick="mlSugerir()" class="btn btn-secondary" style="white-space:nowrap;font-size:12px">
              <i class="ti ti-brain" style="color:#7c3aed"></i> Sugerir ML
            </button>
          </div>
          <div id="mlMsg" style="display:none;margin-top:6px;padding:8px 10px;background:rgba(124,58,237,.08);border:1px solid rgba(124,58,237,.2);border-radius:8px;font-size:11px;color:#7c3aed">
            <i class="ti ti-brain"></i> <span id="mlMsgText"></span>
          </div>" min="0" step="1" placeholder="0" style="-moz-appearance:textfield">
          </div>
          <div class="form-group">
            <label class="form-label">Stock máximo</label>
            <input type="number" name="stock_max" class="form-control" value="<?= $form['stock_max'] ?>" min="0" step="1" placeholder="0" style="-moz-appearance:textfield">
          </div>
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
            <input type="checkbox" name="es_entero" value="1" <?= ($form['es_entero']??0)?'checked':'' ?> style="width:16px;height:16px">
            <span class="form-label" style="margin:0">Solo números enteros (sin decimales)</span>
          </label>
        </div>
        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar cambios</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
async function mlSugerir() {
  const nombre = document.querySelector('input[name="nombre"]')?.value?.trim() || document.querySelector('.card-title')?.textContent?.trim();
  if (!nombre || nombre.length < 3) {
    alert('Ingresa primero el nombre del producto para obtener una sugerencia.');
    return;
  }
  const btn = event.currentTarget;
  btn.innerHTML = '<i class="ti ti-loader" style="animation:spin .6s linear infinite"></i>';
  btn.disabled = true;
  try {
    const res  = await fetch(`editar.php?ml_sugerencia=1&nombre=${encodeURIComponent(nombre)}`);
    const data = await res.json();
    document.getElementById('stock_min').value = data.min;
    document.getElementById('stock_max').value = data.max;
    const msg = document.getElementById('mlMsg');
    const txt = document.getElementById('mlMsgText');
    msg.style.display = 'block';
    if (data.base === 'historial_salidas') {
      txt.textContent = `Sugerencia ML: mín=${data.min}, máx=${data.max} (promedio mensual de salidas: ${data.avg_mensual} uds., pico: ${data.max_mensual} uds.)`;
    } else {
      txt.textContent = `Sugerencia ML basada en promedio global: mín=${data.min}, máx=${data.max}. Ajusta según el producto.`;
    }
  } catch(e) {
    alert('No se pudo obtener sugerencia. Inténtalo de nuevo.');
  } finally {
    btn.innerHTML = '<i class="ti ti-brain" style="color:#7c3aed"></i> Sugerir';
    btn.disabled = false;
  }
}
@keyframes spin { to { transform: rotate(360deg); } }
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
