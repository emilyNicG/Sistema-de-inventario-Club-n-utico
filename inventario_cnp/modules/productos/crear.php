<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador','Almacenero']);

// ML: Sugerir stock mínimo y máximo basado en historial de salidas
if (isset($_GET['ml_sugerencia'])) {
    header('Content-Type: application/json');
    $nombre_buscar = trim($_GET['nombre'] ?? '');
    
    // Buscar productos similares por nombre
    $similares = $pdo->prepare(
        "SELECT p.id_producto FROM productos p
         WHERE p.nombre LIKE ? AND p.activo=1 LIMIT 5"
    );
    $similares->execute(["%$nombre_buscar%"]);
    $ids = $similares->fetchAll(\PDO::FETCH_COLUMN);
    
    if (empty($ids)) {
        // No similar products - use global average
        $avg = $pdo->query(
            "SELECT AVG(mens) FROM (
                SELECT id_producto, SUM(cantidad)/COUNT(DISTINCT DATE_FORMAT(fecha,'%Y-%m')) AS mens
                FROM salidas WHERE activo=1 AND fecha >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY id_producto
            ) t"
        )->fetchColumn();
        echo json_encode(['min'=>round($avg*1 ?? 5), 'max'=>round($avg*3 ?? 20), 'base'=>'promedio_global']);
        exit;
    }
    
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    
    // Average monthly consumption of similar products
    $stmt = $pdo->prepare(
        "SELECT 
            AVG(consumo_mensual) AS avg_mensual,
            MAX(consumo_mensual) AS max_mensual,
            MIN(consumo_mensual) AS min_mensual
         FROM (
             SELECT id_producto,
                    SUM(cantidad) / GREATEST(1, COUNT(DISTINCT DATE_FORMAT(fecha,'%Y-%m'))) AS consumo_mensual
             FROM salidas
             WHERE activo=1 
               AND id_producto IN ($placeholders)
               AND fecha >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY id_producto
         ) t"
    );
    $stmt->execute($ids);
    $stats = $stmt->fetch();
    
    $avg = (float)($stats['avg_mensual'] ?? 5);
    $max = (float)($stats['max_mensual'] ?? 20);
    
    $sugerido_min = max(1, round($avg * 0.8));   // 80% del promedio mensual
    $sugerido_max = max($sugerido_min + 1, round($max * 2.5)); // 2.5x el pico histórico
    
    echo json_encode([
        'min'  => $sugerido_min,
        'max'  => $sugerido_max,
        'base' => 'historial_salidas',
        'avg_mensual' => round($avg, 1),
        'max_mensual' => round($max, 1),
    ]);
    exit;
}


$pageTitle  = 'Nuevo producto';
$activeMenu = 'productos';
$pdo        = getDB();

$categorias = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$unidades   = $pdo->query("SELECT * FROM unidades_medida ORDER BY simbolo")->fetchAll();

$errores = [];
$form    = ['codigo'=>'','nombre'=>'','id_categoria'=>'','id_unidad'=>'','stock_min'=>'0','stock_max'=>'0','es_entero'=>0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificación buscó primero
    $confirmo = $_POST['confirmo_busqueda'] ?? '';
    if ($confirmo !== 'si') {
        include __DIR__ . '/../../includes/header.php';
        ?>
        <div style="max-width:480px;margin:40px auto">
          <div class="card" style="padding:32px;text-align:center">
            <i class="ti ti-search" style="font-size:48px;color:var(--accent);display:block;margin-bottom:16px"></i>
            <h3 style="font-size:16px;font-weight:600;margin-bottom:10px">¿Ya buscó el producto en la base de datos?</h3>
            <p style="font-size:13px;color:var(--text-muted);margin-bottom:24px">
              Por favor busque el producto antes de crearlo para evitar duplicados.
            </p>
            <div style="display:flex;gap:12px;justify-content:center">
              <form method="POST">
                <?php foreach ($_POST as $k=>$v): ?>
                  <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars(is_array($v)?implode(',',$v):$v) ?>">
                <?php endforeach; ?>
                <input type="hidden" name="confirmo_busqueda" value="si">
                <button type="submit" class="btn btn-primary">Sí, ya busqué — Guardar producto</button>
              </form>
              <a href="index.php" class="btn btn-secondary">No, ir a buscar</a>
            </div>
          </div>
        </div>
        <?php
        include __DIR__ . '/../../includes/footer.php';
        exit;
    }

    $form['codigo']       = trim($_POST['codigo']       ?? '');
    $form['nombre']       = trim($_POST['nombre']       ?? '');
    $form['id_categoria'] = (int)($_POST['id_categoria'] ?? 0);
    $form['id_unidad']    = (int)($_POST['id_unidad']    ?? 0);
    $form['stock_min']    = max(0,(float)($_POST['stock_min'] ?? 0));
    $form['stock_max']    = max(0,(float)($_POST['stock_max'] ?? 0));
    $form['es_entero']    = isset($_POST['es_entero']) ? 1 : 0;

    if ($form['codigo']       === '') $errores[] = 'El código es obligatorio.';
    if ($form['nombre']       === '') $errores[] = 'El nombre es obligatorio.';
    if ($form['id_categoria'] === 0)  $errores[] = 'Selecciona una categoría.';
    if ($form['id_unidad']    === 0)  $errores[] = 'Selecciona una unidad de medida.';

    if (empty($errores)) {
        $dup = $pdo->prepare("SELECT COUNT(*) FROM productos WHERE codigo = ?");
        $dup->execute([$form['codigo']]);
        if ($dup->fetchColumn() > 0) $errores[] = 'Ya existe un producto con ese código.';
    }

    if (empty($errores)) {
        $user = currentUser();
        $pdo->prepare(
            "INSERT INTO productos (codigo,nombre,id_categoria,id_unidad,stock_min,stock_max,es_entero,creado_por)
             VALUES (?,?,?,?,?,?,?,?)"
        )->execute([
            $form['codigo'], $form['nombre'],
            $form['id_categoria'], $form['id_unidad'],
            $form['stock_min'], $form['stock_max'],
            $form['es_entero'], $user['id']
        ]);
        $newId = (int)$pdo->lastInsertId();
        registrarAuditoria('productos',$newId,'INSERT','','',$form['nombre']);
        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Producto creado correctamente.'];
        header('Location: index.php'); exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<div style="max-width:560px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Nuevo producto</h2>
  </div>
  <?php if ($errores): ?>
  <div class="alert alert-danger">
    <ul style="margin:0 0 0 16px"><?php foreach($errores as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach;?></ul>
  </div>
  <?php endif; ?>
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-box" style="color:var(--accent)"></i>
      <span class="card-title">Datos del producto</span>
    </div>
    <div class="card-body">
      <form method="POST">
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Código <span style="color:var(--red)">*</span></label>
            <input type="text" name="codigo" class="form-control" placeholder="Ej: JARD108 o 7751731001837"
                   value="<?= htmlspecialchars($form['codigo']) ?>" required>
            <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Puede ser alfanumérico. Debe ser único.</div>
          </div>
          <div class="form-group">
            <label class="form-label">Nombre del producto <span style="color:var(--red)">*</span></label>
            <input type="text" name="nombre" class="form-control" placeholder="Ej: ABRAZADERA INOX 304 1&quot;"
                   value="<?= htmlspecialchars($form['nombre']) ?>" required>
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Categoría <span style="color:var(--red)">*</span></label>
            <select name="id_categoria" class="form-control" required>
              <option value="">— Seleccionar —</option>
              <?php foreach ($categorias as $c): ?>
                <option value="<?= $c['id_categoria'] ?>" <?= $form['id_categoria']==$c['id_categoria']?'selected':'' ?>>
                  <?= htmlspecialchars($c['nombre']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Unidad de medida <span style="color:var(--red)">*</span></label>
            <select name="id_unidad" class="form-control" required>
              <option value="">— Seleccionar —</option>
              <?php foreach ($unidades as $u): ?>
                <option value="<?= $u['id_unidad'] ?>" <?= $form['id_unidad']==$u['id_unidad']?'selected':'' ?>>
                  <?= htmlspecialchars($u['simbolo']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
                <div class="form-group">
          <label class="form-label">Stock mínimo</label>
          <div style="display:flex;gap:8px;align-items:center">
            <input type="number" name="stock_min" id="stock_min" class="form-control" value="<?= $form['stock_min'] ?>" min="0" step="1" placeholder="0">
            <button type="button" onclick="mlSugerir()" class="btn btn-secondary" style="white-space:nowrap;font-size:12px" title="Sugerencia con Machine Learning">
              <i class="ti ti-brain" style="color:#7c3aed"></i> Sugerir
            </button>
          </div>
          <div id="mlMsg" style="display:none;margin-top:6px;padding:8px 10px;background:rgba(124,58,237,.08);border:1px solid rgba(124,58,237,.2);border-radius:8px;font-size:11px;color:#7c3aed">
            <i class="ti ti-brain"></i> <span id="mlMsgText"></span>
          </div>
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Ej: bolsas = 50, tornillos = 10</div>
        </div>
        <div class="form-group">
          <label class="form-label">Stock máximo</label>
          <input type="number" name="stock_max" id="stock_max" class="form-control" value="<?= $form['stock_max'] ?>" min="0" step="1" placeholder="0">
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Ej: tornillos = 1000</div>
        </div>
          <div class="form-group">
            <label class="form-label">Stock máximo</label>
            <input type="number" name="stock_max" class="form-control" value="<?= $form['stock_max'] ?>" min="0" step="1" placeholder="0">
            <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Ej: tornillos = 1000</div>
          </div>
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
            <input type="checkbox" name="es_entero" value="1" <?= $form['es_entero']?'checked':'' ?> style="width:16px;height:16px">
            <span class="form-label" style="margin:0">Solo números enteros (sin decimales)</span>
          </label>
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Marcar si el producto no se puede fraccionar (ej: bolsas, tornillos)</div>
        </div>
        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar producto</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>


<script>
async function mlSugerir() {
  const nombre = document.querySelector('input[name="nombre"]')?.value?.trim();
  if (!nombre || nombre.length < 3) {
    alert('Ingresa primero el nombre del producto para obtener una sugerencia.');
    return;
  }
  const btn = event.currentTarget;
  btn.innerHTML = '<i class="ti ti-loader" style="animation:spin .6s linear infinite"></i>';
  btn.disabled = true;
  try {
    const res  = await fetch(`crear.php?ml_sugerencia=1&nombre=${encodeURIComponent(nombre)}`);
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
