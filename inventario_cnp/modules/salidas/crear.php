<?php
// modules/salidas/crear.php — Registrar salida
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador', 'Almacenero']);

$pageTitle  = 'Registrar salida';
$activeMenu = 'salidas';
$pdo        = getDB();

$errores = [];
$form    = ['id_producto'=>'','fecha'=>date('Y-m-d'),'cantidad'=>'','pedido_por'=>'','uso'=>''];

// AJAX búsqueda de productos con stock disponible
if (isset($_GET['ajax_productos'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $rows = $pdo->prepare(
        "SELECT vs.id_producto, vs.codigo, vs.nombre, vs.unidad_medida AS unidad, vs.stock_actual
         FROM (SELECT
    p.id_producto, p.codigo, p.nombre,
    c.nombre AS categoria, u.simbolo AS unidad_medida,
    COALESCE(ini.total_inicial,0) AS stock_inicial,
    COALESCE(ing.total_ingresos,0) AS total_ingresos,
    COALESCE(sal.total_salidas,0) AS total_salidas,
    COALESCE(ini.total_inicial,0)+COALESCE(ing.total_ingresos,0)-COALESCE(sal.total_salidas,0) AS stock_actual,
    p.activo
    FROM productos p
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN (SELECT id_producto,SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto=p.id_producto
    WHERE p.activo=1) vs
         WHERE vs.stock_actual > 0 AND (vs.nombre LIKE ? OR vs.codigo LIKE ?)
         ORDER BY vs.nombre LIMIT 15"
    );
    $rows->execute(["%$q%","%$q%"]);
    echo json_encode($rows->fetchAll());
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['id_producto'] = (int)($_POST['id_producto'] ?? 0);
    $form['fecha']       = trim($_POST['fecha']        ?? '');
    $form['cantidad']    = trim($_POST['cantidad']     ?? '');
    $form['pedido_por']  = trim($_POST['pedido_por']   ?? '');
    $form['uso']         = trim($_POST['uso']          ?? '');

    if ($form['id_producto'] === 0)       $errores[] = 'Selecciona un producto.';
    if ($form['fecha']       === '')       $errores[] = 'La fecha es obligatoria.';
    if ((float)$form['cantidad'] <= 0)    $errores[] = 'La cantidad debe ser mayor a 0.';

    // Validar stock suficiente
    if (empty($errores)) {
        $stockStmt = $pdo->prepare("SELECT stock_actual FROM (SELECT
    p.id_producto,
    COALESCE(ini.total_inicial,0)+COALESCE(ing.total_ingresos,0)-COALESCE(sal.total_salidas,0) AS stock_actual
    FROM productos p
    LEFT JOIN (SELECT id_producto,SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto=p.id_producto
    LEFT JOIN (SELECT id_producto,SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto=p.id_producto
    WHERE p.activo=1) vs WHERE vs.id_producto=?");
        $stockStmt->execute([$form['id_producto']]);
        $stockDisp = (float)($stockStmt->fetchColumn() ?? 0);
        if ((float)$form['cantidad'] > $stockDisp) {
            $errores[] = "Stock insuficiente. Stock disponible: {$stockDisp}.";
        }
    }

    if (empty($errores)) {
        $user = currentUser();
        $pdo->prepare(
            "INSERT INTO salidas (id_producto, fecha, cantidad, pedido_por, uso, registrado_por)
             VALUES (?,?,?,?,?,?)"
        )->execute([
            $form['id_producto'], $form['fecha'],
            (float)$form['cantidad'],
            $form['pedido_por'] ?: null,
            $form['uso']        ?: null,
            $user['id']
        ]);

        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Salida registrada correctamente. El stock fue descontado.'];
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
    <h2 style="font-size:15px;font-weight:600">Registrar salida</h2>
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
      <i class="ti ti-arrow-bar-up" style="color:var(--red)"></i>
      <span class="card-title">Datos de la salida</span>
    </div>
    <div class="card-body">
      <form method="POST" id="frmSalida">

        <!-- Buscador producto con stock -->
        <div class="form-group" style="position:relative">
          <label class="form-label">Producto <span style="color:var(--red)">*</span>
            <span style="color:var(--text-muted);font-weight:400;font-size:11px">(solo productos con stock disponible)</span>
          </label>
          <input type="text" id="productoSearch" class="form-control"
                 placeholder="Escribe nombre o código..." autocomplete="off">
          <input type="hidden" name="id_producto" id="id_producto" value="<?= $form['id_producto'] ?>">
          <div id="productoResults" style="
            display:none;position:absolute;z-index:100;left:0;right:0;
            background:var(--surface);border:1px solid var(--border);border-top:none;
            border-radius:0 0 8px 8px;max-height:220px;overflow-y:auto;box-shadow:0 4px 12px rgba(0,0,0,.1)">
          </div>
          <div id="productoSeleccionado" style="margin-top:6px;display:none">
            <span class="pill pill-green" id="pillProducto"></span>
            <span id="stockDisp" style="font-size:11px;color:var(--text-muted);margin-left:8px"></span>
            <button type="button" onclick="limpiarProducto()" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:12px;margin-left:6px">✕ cambiar</button>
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

        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="pedido_por">Pedido por</label>
            <input type="text" id="pedido_por" name="pedido_por" class="form-control"
                   placeholder="Ej: EGálvez, JCapcha..."
                   value="<?= htmlspecialchars($form['pedido_por']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="uso">Uso / Destino</label>
            <input type="text" id="uso" name="uso" class="form-control"
                   placeholder="Ej: taller de mantenimiento, piscina..."
                   value="<?= htmlspecialchars($form['uso']) ?>">
          </div>
        </div>

        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar salida</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
let timer;
const input     = document.getElementById('productoSearch');
const results   = document.getElementById('productoResults');
const hiddenId  = document.getElementById('id_producto');
const selected  = document.getElementById('productoSeleccionado');
const pill      = document.getElementById('pillProducto');
const stockDisp = document.getElementById('stockDisp');
const unidLabel = document.getElementById('unidadLabel');
const cantInput = document.getElementById('cantidad');

input.addEventListener('input', () => {
  clearTimeout(timer);
  const q = input.value.trim();
  if (q.length < 2) { results.style.display='none'; return; }
  timer = setTimeout(async () => {
    const res  = await fetch(`crear.php?ajax_productos=1&q=${encodeURIComponent(q)}`);
    const data = await res.json();
    results.innerHTML = '';
    if (!data.length) {
      results.innerHTML = '<div style="padding:12px 14px;color:var(--text-muted);font-size:13px">Sin resultados con stock disponible</div>';
    }
    data.forEach(p => {
      const div = document.createElement('div');
      div.style.cssText = 'padding:10px 14px;cursor:pointer;font-size:13px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center';
      div.innerHTML = `
        <div><strong>${p.nombre}</strong> <span style="color:var(--text-muted);font-size:11px">${p.codigo}</span></div>
        <span class="pill pill-green" style="font-size:11px">Stock: ${p.stock_actual} ${p.unidad}</span>
      `;
      div.addEventListener('click', () => seleccionar(p));
      div.addEventListener('mouseenter', () => div.style.background='var(--surface2)');
      div.addEventListener('mouseleave', () => div.style.background='');
      results.appendChild(div);
    });
    results.style.display = 'block';
  }, 250);
});

function seleccionar(p) {
  hiddenId.value        = p.id_producto;
  pill.textContent      = `${p.nombre} (${p.codigo})`;
  stockDisp.textContent = `Stock disponible: ${p.stock_actual} ${p.unidad}`;
  unidLabel.textContent = `(${p.unidad})`;
  cantInput.max         = p.stock_actual;
  input.style.display   = 'none';
  results.style.display = 'none';
  selected.style.display= 'block';
}

function limpiarProducto() {
  hiddenId.value          = '';
  input.value             = '';
  cantInput.removeAttribute('max');
  input.style.display     = 'block';
  selected.style.display  = 'none';
  unidLabel.textContent   = '';
  stockDisp.textContent   = '';
  input.focus();
}

document.addEventListener('click', e => {
  if (!e.target.closest('#productoSearch') && !e.target.closest('#productoResults'))
    results.style.display = 'none';
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
