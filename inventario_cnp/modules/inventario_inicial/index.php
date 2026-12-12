<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/ml_detector.php';

requireLogin();

$pageTitle  = 'Inventario Inicial';
$activeMenu = 'inventario_inicial';
$pdo        = getDB();

// Handle Excel import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) {
        $_SESSION['msg'] = ['tipo'=>'danger','texto'=>'PhpSpreadsheet no instalado. Ejecuta: composer install'];
        header('Location: index.php'); exit;
    }
    require $autoload;

    $file = $_FILES['excel_file'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx','xls','csv'])) {
        $_SESSION['msg'] = ['tipo'=>'danger','texto'=>'Solo se permiten archivos Excel (.xlsx, .xls) o CSV.'];
        header('Location: index.php'); exit;
    }

    try {
        $reader     = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
        $spreadsheet = $reader->load($file['tmp_name']);

        // ── ML: Detect best sheet for inventario inicial ──
        $detected  = MLSheetDetector::detectar($spreadsheet, 'inventario_inicial');
        $sheet     = $detected['sheet'];
        $mlHoja    = $detected['nombre'];
        $mlConf    = $detected['confianza'];
        $mlRazon   = $detected['razon'];
        $rows      = $sheet->toArray();

        $importados = 0; $erroresImport = [];
        $user = currentUser();
        $fecha = $_POST['fecha_import'] ?? date('Y-m-d');

        // Skip header row
        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (empty($row[0]) && empty($row[1])) continue;

            $codigo  = trim($row[0] ?? '');
            $nombre  = trim($row[1] ?? '');
            $stock   = (float)($row[2] ?? 0);

            if ($codigo === '' && $nombre === '') continue;

            // Find product by codigo or nombre
            $prod = null;
            if ($codigo !== '') {
                $s = $pdo->prepare("SELECT id_producto FROM productos WHERE codigo=? AND activo=1");
                $s->execute([$codigo]);
                $prod = $s->fetchColumn();
            }
            if (!$prod && $nombre !== '') {
                $s = $pdo->prepare("SELECT id_producto FROM productos WHERE nombre=? AND activo=1");
                $s->execute([$nombre]);
                $prod = $s->fetchColumn();
            }

            if (!$prod) {
                $erroresImport[] = "Fila " . ($i+1) . ": producto '$codigo $nombre' no encontrado";
                continue;
            }

            // Check if already has inventario inicial
            $existing = $pdo->prepare("SELECT COUNT(*) FROM inventario_inicial WHERE id_producto=?");
            $existing->execute([$prod]);
            if ($existing->fetchColumn() > 0) {
                // Update existing
                $pdo->prepare("UPDATE inventario_inicial SET stock=?, fecha=? WHERE id_producto=?")
                    ->execute([$stock, $fecha, $prod]);
            } else {
                $pdo->prepare("INSERT INTO inventario_inicial (id_producto,fecha,stock,observacion,registrado_por) VALUES (?,?,?,'Importado desde Excel',?)")
                    ->execute([$prod, $fecha, $stock, $user['id']]);
            }
            $importados++;
        }

        $msg = "ML detectó hoja '$mlHoja' ($mlConf% confianza). Se importaron/actualizaron $importados registros.";
        if ($erroresImport) $msg .= ' ' . count($erroresImport) . ' no encontrados.';
        $_SESSION['msg'] = ['tipo'=>'success','texto'=>$msg];

    } catch (Exception $e) {
        $_SESSION['msg'] = ['tipo'=>'danger','texto'=>'Error al leer el archivo: ' . $e->getMessage()];
    }
    header('Location: index.php'); exit;
}

// Generate initial inventory from current stock
if (isset($_GET['generar'])) {
    $user  = currentUser();
    $fecha = date('Y-m-d');
    $count = 0;
    $prods = $pdo->query("SELECT id_producto FROM productos WHERE activo=1")->fetchAll();
    foreach ($prods as $p) {
        $ex = $pdo->prepare("SELECT COUNT(*) FROM inventario_inicial WHERE id_producto=?");
        $ex->execute([$p['id_producto']]);
        if ($ex->fetchColumn() == 0) {
            $pdo->prepare("INSERT INTO inventario_inicial (id_producto,fecha,stock,observacion,registrado_por) VALUES (?,?,0,'Generado automáticamente',?)")
                ->execute([$p['id_producto'], $fecha, $user['id']]);
            $count++;
        }
    }
    $_SESSION['msg'] = ['tipo'=>'success','texto'=>"Se generaron $count registros de inventario inicial en 0."];
    header('Location: index.php'); exit;
}

// Filters
$buscar   = trim($_GET['buscar']    ?? '');
$catId    = (int)($_GET['categoria'] ?? 0);
$pagina   = max(1, (int)($_GET['pagina'] ?? 1));
$porPag   = 30;
$offset   = ($pagina - 1) * $porPag;

$where  = ['1=1'];
$params = [];
if ($buscar !== '') {
    $where[]  = '(p.nombre LIKE ? OR p.codigo LIKE ?)';
    $params[] = "%$buscar%"; $params[] = "%$buscar%";
}
if ($catId > 0) {
    $where[]  = 'p.id_categoria = ?';
    $params[] = $catId;
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM inventario_inicial ii JOIN productos p ON ii.id_producto=p.id_producto $whereSQL");
$stmtTotal->execute($params);
$total     = (int)$stmtTotal->fetchColumn();
$totalPags = max(1,(int)ceil($total/$porPag));

$stmt = $pdo->prepare(
    "SELECT ii.id_inv_inicial, ii.fecha, ii.stock, ii.observacion,
            p.nombre AS producto, c.nombre AS categoria, u.simbolo AS unidad,
            us.usuario AS registrado_por
     FROM inventario_inicial ii
     JOIN productos p ON ii.id_producto=p.id_producto
     JOIN categorias c ON p.id_categoria=c.id_categoria
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     LEFT JOIN usuarios us ON ii.registrado_por=us.id_usuario
     $whereSQL
     ORDER BY c.nombre, p.nombre
     LIMIT $porPag OFFSET $offset"
);
$stmt->execute($params);
$registros = $stmt->fetchAll();

$categorias  = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$totalStock  = $pdo->query("SELECT COALESCE(SUM(stock),0) FROM inventario_inicial")->fetchColumn();
$totalProds  = $pdo->query("SELECT COUNT(DISTINCT id_producto) FROM inventario_inicial")->fetchColumn();

$msg = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-circle-check"></i> <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<!-- KPIs -->
<div style="display:flex;gap:14px;margin-bottom:20px;flex-wrap:wrap">
  <div class="kpi fade-up" style="--kpi-color:#2e7fc1;flex:1">
    <div class="kpi-label">Productos con inv. inicial</div>
    <div class="kpi-value"><?= number_format($totalProds) ?></div>
    <div class="kpi-sub">registrados al inicio</div>
  </div>
  <div class="kpi fade-up" style="--kpi-color:#1a9e6e;flex:1;animation-delay:.07s">
    <div class="kpi-label">Total unidades iniciales</div>
    <div class="kpi-value"><?= number_format((float)$totalStock,0) ?></div>
    <div class="kpi-sub">suma de todos los stocks</div>
  </div>
</div>

<!-- Acciones: importar Excel + generar -->
<?php if (in_array(currentUser()['rol'],['Administrador','Almacenero'])): ?>
<div class="grid-2" style="margin-bottom:16px">
  <!-- Importar Excel -->
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-file-spreadsheet" style="color:#1a7a42"></i>
      <span class="card-title">Importar desde Excel</span>
    </div>
    <div class="card-body">
      <p style="font-size:12px;color:var(--text-muted);margin-bottom:12px">
        El archivo debe tener columnas: <strong>Código | Nombre | Stock</strong> (fila 1 = encabezado).
      </p>
      <form method="POST" enctype="multipart/form-data">
        <div class="form-group">
          <label class="form-label">Fecha del inventario</label>
          <input type="date" name="fecha_import" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Archivo Excel (.xlsx, .xls)</label>
          <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls,.csv" required>
        </div>
        <button type="submit" class="btn btn-primary" style="background:#1a7a42;border-color:#1a7a42">
          <i class="ti ti-upload"></i> Importar
        </button>
      </form>
    </div>
  </div>
  <!-- Generar automático -->
  <div class="card fade-up" style="animation-delay:.08s">
    <div class="card-header">
      <i class="ti ti-wand" style="color:var(--accent)"></i>
      <span class="card-title">Generar inventario inicial</span>
    </div>
    <div class="card-body">
      <p style="font-size:12px;color:var(--text-muted);margin-bottom:16px">
        Genera automáticamente un registro de inventario inicial en <strong>0</strong> para todos los productos que aún no tienen stock inicial registrado.
      </p>
      <a href="?generar=1"
         class="btn btn-secondary"
         onclick="return confirm('¿Generar inventario inicial en 0 para todos los productos sin registro? Esta acción no puede deshacerse.')">
        <i class="ti ti-wand"></i> Generar en 0
      </a>
      <div style="margin-top:8px">
        <a href="crear.php" class="btn btn-primary">
          <i class="ti ti-plus"></i> Registrar uno por uno
        </a>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Filtros -->
<div class="card" style="margin-bottom:16px;padding:14px 18px">
  <form method="GET" id="frmFiltro" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:2;min-width:240px">
      <div class="form-label">Buscar producto</div>
      <div style="position:relative">
        <i class="ti ti-search" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px"></i>
        <input type="text" name="buscar" id="inputBuscar" value="<?= htmlspecialchars($buscar) ?>"
               class="form-control" style="padding-left:36px" placeholder="Nombre o código...">
      </div>
    </div>
    <div style="min-width:160px">
      <div class="form-label">Categoría</div>
      <select name="categoria" id="selectCat" class="form-control">
        <option value="">Todas</option>
        <?php foreach ($categorias as $cat): ?>
          <option value="<?= $cat['id_categoria'] ?>" <?= $catId==$cat['id_categoria']?'selected':'' ?>>
            <?= htmlspecialchars($cat['nombre']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($buscar||$catId): ?>
    <div style="align-self:flex-end"><a href="index.php" class="btn btn-secondary">Borrar filtrado</a></div>
    <?php endif; ?>
  </form>
</div>

<!-- Tabla -->
<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-clipboard-list" style="color:var(--accent)"></i>
    <span class="card-title">Registros de inventario inicial</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> registros</span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr><th>Fecha</th><th>Nombre del producto</th><th>Categoría</th><th style="text-align:right">Stock inicial</th><th>U/M</th><th>Registrado por</th></tr>
      </thead>
      <tbody>
        <?php if (empty($registros)): ?>
          <tr><td colspan="6" style="text-align:center;padding:36px;color:var(--text-muted)">
            <i class="ti ti-clipboard-list" style="font-size:28px;display:block;margin-bottom:8px"></i>
            No hay registros de inventario inicial
          </td></tr>
        <?php endif; ?>
        <?php foreach ($registros as $r): ?>
        <tr>
          <td style="font-size:12px;white-space:nowrap"><?= date('d/m/Y',strtotime($r['fecha'])) ?></td>
          <td style="font-weight:500"><?= htmlspecialchars($r['producto']) ?></td>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($r['categoria']) ?></span></td>
          <td style="text-align:right;font-weight:700;color:var(--accent)"><?= number_format((float)$r['stock'],2) ?></td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($r['unidad']) ?></td>
          <td style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($r['registrado_por']??'—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <!-- Paginación con flechas -->
  <?php if ($totalPags > 1): ?>
    <?php if ($totalPags > 1): ?>
  <div style="padding:14px 18px;border-top:1px solid var(--border);display:flex;gap:5px;align-items:center;flex-wrap:wrap">
    <?php
    $qs = isset($qsPage) ? $qsPage : (isset($qs) ? $qs : http_build_query(array_filter(['buscar'=>$buscar??'','categoria'=>$catFiltro??($catId??null)])));
    ?>
    <?php if ($pagina > 1): ?>
      <a href="?pagina=1&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Primera">«</a>
    <?php endif; ?>
    <?php if ($pagina > 10): ?>
      <a href="?pagina=<?= max(1,$pagina-10) ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="-10 páginas" style="font-size:11px">-10</a>
    <?php endif; ?>
    <?php if ($pagina > 1): ?>
      <a href="?pagina=<?= $pagina-1 ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Anterior">‹</a>
    <?php endif; ?>
    <span style="font-size:13px;padding:0 8px;color:var(--text)">Pág. <strong><?= $pagina ?></strong> / <strong><?= $totalPags ?></strong></span>
    <?php if ($pagina < $totalPags): ?>
      <a href="?pagina=<?= $pagina+1 ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Siguiente">›</a>
    <?php endif; ?>
    <?php if ($pagina + 10 <= $totalPags): ?>
      <a href="?pagina=<?= min($totalPags,$pagina+10) ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="+10 páginas" style="font-size:11px">+10</a>
    <?php endif; ?>
    <?php if ($pagina < $totalPags): ?>
      <a href="?pagina=<?= $totalPags ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Última">»</a>
    <?php endif; ?>
    <span style="font-size:11px;color:var(--text-muted);margin-left:4px"><?= number_format($total) ?> registros</span>
  </div>
  <?php endif; ?><?php endif; ?>
</div>

<script>
let timer;
document.getElementById('inputBuscar').addEventListener('input',function(){
  clearTimeout(timer);timer=setTimeout(()=>document.getElementById('frmFiltro').submit(),400);
});
document.getElementById('selectCat').addEventListener('change',()=>document.getElementById('frmFiltro').submit());
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
