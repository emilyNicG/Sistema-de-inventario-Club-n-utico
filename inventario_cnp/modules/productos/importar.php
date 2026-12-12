<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/ml_detector.php';

requireLogin();
requireRole(['Administrador','Almacenero']);

$pageTitle  = 'Importar productos desde Excel';
$activeMenu = 'productos';
$pdo        = getDB();
$resultado  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) {
        $resultado = ['tipo'=>'error','mensaje'=>'PhpSpreadsheet no instalado en el servidor.'];
    } else {
        require $autoload;
        $file = $_FILES['excel_file'];
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx','xls','xlsm','csv'])) {
            $resultado = ['tipo'=>'error','mensaje'=>'Solo se permiten archivos .xlsx, .xls, .xlsm o .csv'];
        } else {
            try {
                $reader      = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($file['tmp_name']);

                // ── ML: Detect best sheet for productos ──
                $detected = MLSheetDetector::detectar($spreadsheet, 'productos');
                $sheet     = $detected['sheet'];
                $sheetName = $detected['nombre'];
                $confianza = $detected['confianza'];
                $razon     = $detected['razon'];

                $rows = $sheet->toArray(null, true, true, false);
                $user = currentUser();

                $importados   = 0;
                $actualizados = 0;
                $saltados     = 0;
                $errores      = [];

                // Find header row
                $dataStart = 0;
                foreach ($rows as $i => $row) {
                    $joined = strtolower(implode(' ', array_filter((array)$row, fn($v) => $v !== null)));
                    if (str_contains($joined,'codigo') || str_contains($joined,'código') ||
                        str_contains($joined,'producto') || str_contains($joined,'nombre')) {
                        $dataStart = $i + 1;
                        break;
                    }
                }

                foreach (array_slice($rows, $dataStart) as $row) {
                    $row = array_values((array)$row);
                    $vals = array_filter($row, fn($v) => $v !== null && trim((string)$v) !== '');
                    if (empty($vals)) { $saltados++; continue; }

                    // Detect column positions dynamically
                    $cat_name  = '';
                    $codigo    = '';
                    $nombre    = '';
                    $unidad    = 'Und';
                    $stock_min = 0;
                    $stock_max = 0;

                    // Format: Item | Categoría | Código | Nombre | Unidad
                    if (is_numeric($row[0] ?? '') && count($row) >= 4) {
                        $cat_name  = trim((string)($row[1] ?? ''));
                        $codigo    = trim((string)($row[2] ?? ''));
                        $nombre    = trim((string)($row[3] ?? ''));
                        $unidad    = trim((string)($row[4] ?? 'Und'));
                        $stock_min = (float)($row[5] ?? 0);
                        $stock_max = (float)($row[6] ?? 0);
                    }
                    // Format: Categoría | Código | Nombre | Unidad
                    elseif (!is_numeric($row[0] ?? '') && count($row) >= 3) {
                        $cat_name  = trim((string)($row[0] ?? ''));
                        $codigo    = trim((string)($row[1] ?? ''));
                        $nombre    = trim((string)($row[2] ?? ''));
                        $unidad    = trim((string)($row[3] ?? 'Und'));
                        $stock_min = (float)($row[4] ?? 0);
                        $stock_max = (float)($row[5] ?? 0);
                    }

                    if ($codigo === '' || $nombre === '') { $saltados++; continue; }

                    // Get or create categoria
                    $catQuery = $pdo->prepare("SELECT id_categoria FROM categorias WHERE nombre=?");
                    $catQuery->execute([$cat_name ?: 'General']);
                    $cat_id = $catQuery->fetchColumn();
                    if (!$cat_id && $cat_name) {
                        $pdo->prepare("INSERT INTO categorias (nombre,activa) VALUES (?,1)")->execute([$cat_name]);
                        $cat_id = $pdo->lastInsertId();
                    }
                    if (!$cat_id) $cat_id = 1;

                    // Get or create unidad
                    $uQuery = $pdo->prepare("SELECT id_unidad FROM unidades_medida WHERE simbolo=?");
                    $uQuery->execute([$unidad ?: 'Und']);
                    $unit_id = $uQuery->fetchColumn();
                    if (!$unit_id) {
                        $pdo->prepare("INSERT INTO unidades_medida (simbolo,descripcion) VALUES (?,?)")->execute([$unidad, $unidad]);
                        $unit_id = $pdo->lastInsertId();
                    }

                    // Insert or update
                    $exists = $pdo->prepare("SELECT id_producto FROM productos WHERE codigo=?");
                    $exists->execute([$codigo]);
                    $pid = $exists->fetchColumn();

                    if ($pid) {
                        $pdo->prepare("UPDATE productos SET nombre=?,id_categoria=?,id_unidad=?,stock_min=?,stock_max=? WHERE id_producto=?")
                            ->execute([$nombre,$cat_id,$unit_id,$stock_min,$stock_max,$pid]);
                        $actualizados++;
                    } else {
                        $pdo->prepare("INSERT INTO productos (codigo,nombre,id_categoria,id_unidad,stock_min,stock_max,activo,creado_por,creado_en) VALUES (?,?,?,?,?,?,1,?,NOW())")
                            ->execute([$codigo,$nombre,$cat_id,$unit_id,$stock_min,$stock_max,$user['id']]);
                        $importados++;
                    }
                }

                $resultado = [
                    'tipo'        => 'success',
                    'importados'  => $importados,
                    'actualizados'=> $actualizados,
                    'saltados'    => $saltados,
                    'errores'     => $errores,
                    'sheetName'   => $sheetName,
                    'confianza'   => $confianza,
                    'razon'       => $razon,
                ];

            } catch (Exception $e) {
                $resultado = ['tipo'=>'error','mensaje'=>$e->getMessage()];
            }
        }
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<div style="max-width:720px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Importar productos desde Excel</h2>
  </div>

  <?php if ($resultado): ?>
    <?php if ($resultado['tipo'] === 'success'): ?>
    <!-- ML detection result banner -->
    <div style="background:rgba(124,58,237,.08);border:1px solid rgba(124,58,237,.2);border-radius:10px;padding:12px 16px;margin-bottom:16px;display:flex;gap:10px;align-items:flex-start">
      <i class="ti ti-brain" style="color:#7c3aed;font-size:20px;flex-shrink:0;margin-top:2px"></i>
      <div>
        <div style="font-size:12px;font-weight:600;color:#7c3aed;margin-bottom:2px">ML — Detección automática de hoja</div>
        <div style="font-size:12px;color:var(--text)"><?= htmlspecialchars($resultado['razon']) ?></div>
        <div style="margin-top:6px;display:flex;gap:6px;align-items:center">
          <span style="font-size:11px;color:var(--text-muted)">Confianza:</span>
          <div style="background:var(--border);border-radius:20px;height:6px;width:120px">
            <div style="background:<?= $resultado['confianza']>=80?'var(--green)':($resultado['confianza']>=50?'var(--amber)':'var(--red)') ?>;height:6px;border-radius:20px;width:<?= $resultado['confianza'] ?>%"></div>
          </div>
          <span style="font-size:11px;font-weight:600;color:<?= $resultado['confianza']>=80?'var(--green)':($resultado['confianza']>=50?'var(--amber)':'var(--red)') ?>"><?= $resultado['confianza'] ?>%</span>
        </div>
      </div>
    </div>

    <div class="alert alert-success fade-up" style="margin-bottom:20px">
      <i class="ti ti-circle-check" style="font-size:20px"></i>
      <div>
        <div style="font-weight:600;margin-bottom:6px">¡Importación completada desde hoja "<?= htmlspecialchars($resultado['sheetName']) ?>"!</div>
        <div>✅ <strong><?= $resultado['importados'] ?></strong> productos nuevos creados</div>
        <div>🔄 <strong><?= $resultado['actualizados'] ?></strong> productos actualizados</div>
        <div style="color:var(--text-muted)">⏭ <?= $resultado['saltados'] ?> filas vacías ignoradas</div>
        <?php if (!empty($resultado['errores'])): ?>
          <div style="margin-top:6px;color:var(--red)">⚠ <?= count($resultado['errores']) ?> errores encontrados</div>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:flex;gap:10px;margin-bottom:20px">
      <a href="index.php" class="btn btn-primary"><i class="ti ti-box"></i> Ver productos</a>
      <a href="importar.php" class="btn btn-secondary"><i class="ti ti-upload"></i> Importar otro</a>
    </div>
    <?php else: ?>
    <div class="alert alert-danger fade-up" style="margin-bottom:20px">
      <i class="ti ti-alert-circle"></i> <?= htmlspecialchars($resultado['mensaje']) ?>
    </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- ML explanation card -->
  <div class="card fade-up" style="margin-bottom:16px;border:1px solid rgba(124,58,237,.2)">
    <div class="card-header" style="background:rgba(124,58,237,.06)">
      <i class="ti ti-brain" style="color:#7c3aed"></i>
      <span class="card-title" style="color:#7c3aed">Detección inteligente de hoja (Machine Learning)</span>
    </div>
    <div class="card-body" style="font-size:12px;color:var(--text-muted)">
      <i class="ti ti-sparkles" style="color:#7c3aed"></i>
      No necesitas preparar el archivo. El sistema <strong>analiza automáticamente</strong> todas las hojas del Excel,
      detecta cuál contiene los productos y extrae solo esa información. Puedes subir
      el mismo Excel completo en Productos, Inventario Inicial, Ingresos y Salidas —
      cada módulo jalará solo los datos que le corresponden.
    </div>
  </div>

  <!-- Format card -->
  <div class="card fade-up" style="margin-bottom:16px">
    <div class="card-header">
      <i class="ti ti-info-circle" style="color:var(--accent)"></i>
      <span class="card-title">Formato compatible</span>
    </div>
    <div class="card-body">
      <p style="font-size:12px;color:var(--text-muted);margin-bottom:10px">El sistema detecta automáticamente estos formatos:</p>
      <div class="tbl-wrap">
        <table style="font-size:12px">
          <thead><tr><th>Item</th><th>Categoría</th><th>Código</th><th>Nombre</th><th>U/M</th><th>Stock mín.</th><th>Stock máx.</th></tr></thead>
          <tbody>
            <tr><td style="color:var(--text-muted)">1</td><td>Limpieza</td><td>B220</td><td>BOLSAS BASURA 220L</td><td>Und</td><td>50</td><td>500</td></tr>
            <tr><td style="color:var(--text-muted)">2</td><td>Ferretería</td><td>768</td><td>CINTA DE EMBALAJE 2"</td><td>Und</td><td>10</td><td>100</td></tr>
          </tbody>
        </table>
      </div>
      <div style="margin-top:10px;font-size:11px;color:var(--text-muted)">
        <i class="ti ti-check" style="color:var(--green)"></i> Soporta .xlsx, .xls, .xlsm y .csv<br>
        <i class="ti ti-check" style="color:var(--green)"></i> Si la categoría o unidad no existe, se crea automáticamente<br>
        <i class="ti ti-check" style="color:var(--green)"></i> Si el código ya existe, el producto se actualiza sin duplicar
      </div>
    </div>
  </div>

  <!-- Upload form -->
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-upload" style="color:var(--accent)"></i>
      <span class="card-title">Subir archivo</span>
    </div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <div class="form-group">
          <label class="form-label">Archivo Excel (.xlsx, .xls, .xlsm, .csv)</label>
          <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls,.xlsm,.csv" required>
        </div>
        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary">
            <i class="ti ti-brain" style="color:#fff"></i> Importar con ML
          </button>
          <a href="plantilla_productos.php" class="btn btn-secondary">
            <i class="ti ti-download"></i> Descargar plantilla
          </a>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
