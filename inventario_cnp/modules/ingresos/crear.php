<?php
// modules/ingresos/crear.php — Registrar ingreso
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador', 'Almacenero']);

$pageTitle  = 'Registrar ingreso';
$activeMenu = 'ingresos';
$pdo        = getDB();

$errores = [];
$form    = ['id_producto'=>'','fecha'=>date('Y-m-d'),'cantidad'=>'','observacion'=>''];

// Búsqueda de productos vía AJAX
if (isset($_GET['ajax_productos'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $rows = $pdo->prepare(
        "SELECT id_producto, codigo, nombre, u.simbolo AS unidad, p.es_entero
         FROM productos p JOIN unidades_medida u ON p.id_unidad=u.id_unidad
         WHERE p.activo=1 AND (p.nombre LIKE ? OR p.codigo LIKE ?)
         ORDER BY p.nombre LIMIT 15"
    );
    $rows->execute(["%$q%","%$q%"]);
    echo json_encode($rows->fetchAll());
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['id_producto']  = (int)($_POST['id_producto']  ?? 0);
    $form['fecha']        = trim($_POST['fecha']         ?? '');
    $form['cantidad']     = trim($_POST['cantidad']      ?? '');
    $form['observacion']  = trim($_POST['observacion']   ?? '');

    if ($form['id_producto'] === 0)    $errores[] = 'Selecciona un producto.';
    if ($form['fecha']       === '')   $errores[] = 'La fecha es obligatoria.';
    if ($form['cantidad']    === '' || (float)$form['cantidad'] <= 0)
                                       $errores[] = 'La cantidad debe ser mayor a 0.';

    if (empty($errores)) {
        $user = currentUser();
        $pdo->prepare(
            "INSERT INTO ingresos (id_producto, fecha, cantidad, observacion, registrado_por)
             VALUES (?,?,?,?,?)"
        )->execute([
            $form['id_producto'], $form['fecha'],
            (float)$form['cantidad'],
            $form['observacion'] ?: null,
            $user['id']
        ]);
        // El trigger de MySQL registra la auditoría automáticamente

        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Ingreso registrado correctamente. El stock se actualizó.'];
        header('Location: index.php');
        exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<style>
input[type=number]{-moz-appearance:textfield}
input[type=number]::-webkit-outer-spin-button,input[type=number]::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
</style>
<div style="max-width:680px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Registrar ingreso</h2>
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
      <i class="ti ti-arrow-bar-to-down" style="color:var(--green)"></i>
      <span class="card-title">Datos del ingreso</span>
    </div>
    <div class="card-body">
      <form method="POST" id="frmIngreso">

        <!-- Buscador de producto -->
        <div class="form-group" style="position:relative">
          <label class="form-label">Producto <span style="color:var(--red)">*</span></label>
          <input type="text" id="productoSearch" class="form-control"
                 placeholder="Escribe nombre o código del producto..."
                 autocomplete="off">
          <input type="hidden" name="id_producto" id="id_producto" value="<?= $form['id_producto'] ?>">
          <div id="productoResults" style="
            display:none;position:absolute;z-index:100;left:0;right:0;
            background:var(--surface);border:1px solid var(--border);border-top:none;
            border-radius:0 0 8px 8px;max-height:220px;overflow-y:auto;box-shadow:0 4px 12px rgba(0,0,0,.1)">
          </div>
          <div id="productoSeleccionado" style="margin-top:6px;display:none">
            <span class="pill pill-green" id="pillProducto"></span>
            <button type="button" onclick="limpiarProducto()" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:12px;margin-left:8px">✕ cambiar</button>
          </div>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="fecha">Fecha <span style="color:var(--red)">*</span></label>
            <input type="date" id="fecha" name="fecha" class="form-control"
                   value="<?= htmlspecialchars($form['fecha']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="cantidad">
              Cantidad <span style="color:var(--red)">*</span>
              <span id="unidadLabel" style="color:var(--text-muted);font-weight:400"></span>
            </label>
            <input type="number" id="cantidad" name="cantidad" class="form-control"
                   value="<?= htmlspecialchars($form['cantidad']) ?>"
                   min="0.01" step="0.01" placeholder="0" required id="inputCantidad">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="observacion">Observación</label>
          <input type="text" id="observacion" name="observacion" class="form-control"
                 placeholder="Ej: Compra mensual, proveedor XYZ..."
                 value="<?= htmlspecialchars($form['observacion']) ?>">
        </div>

        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar ingreso</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>

      </form>
    </div>
  </div>
</div>

<script>
let searchTimer;
const input     = document.getElementById('productoSearch');
const results   = document.getElementById('productoResults');
const hiddenId  = document.getElementById('id_producto');
const selected  = document.getElementById('productoSeleccionado');
const pill      = document.getElementById('pillProducto');
const unidLabel = document.getElementById('unidadLabel');

input.addEventListener('input', () => {
  clearTimeout(searchTimer);
  const q = input.value.trim();
  if (q.length < 2) { results.style.display='none'; return; }
  searchTimer = setTimeout(async () => {
    const res  = await fetch(`crear.php?ajax_productos=1&q=${encodeURIComponent(q)}`);
    const data = await res.json();
    results.innerHTML = '';
    if (!data.length) {
      results.innerHTML = '<div style="padding:12px 14px;color:var(--text-muted);font-size:13px">Sin resultados</div>';
    }
    data.forEach(p => {
      const div = document.createElement('div');
      div.style.cssText = 'padding:10px 14px;cursor:pointer;font-size:13px;border-bottom:1px solid var(--border)';
      div.innerHTML = `<strong>${p.nombre}</strong> <span style="color:var(--text-muted);font-size:11px">${p.unidad}</span>`;
      div.addEventListener('click', () => seleccionar(p));
      div.addEventListener('mouseenter', () => div.style.background='var(--surface2)');
      div.addEventListener('mouseleave', () => div.style.background='');
      results.appendChild(div);
    });
    results.style.display = 'block';
  }, 250);
});

function seleccionar(p) {
  hiddenId.value   = p.id_producto;
  pill.textContent = p.nombre;
  unidLabel.textContent = `(${p.unidad})`;
  input.style.display    = 'none';
  results.style.display  = 'none';
  selected.style.display = 'block';
}

function limpiarProducto() {
  hiddenId.value         = '';
  input.value            = '';
  input.style.display    = 'block';
  selected.style.display = 'none';
  unidLabel.textContent  = '';
  input.focus();
}

document.addEventListener('click', e => {
  if (!e.target.closest('#productoSearch') && !e.target.closest('#productoResults'))
    results.style.display = 'none';
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
