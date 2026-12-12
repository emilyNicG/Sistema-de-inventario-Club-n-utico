<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$pageTitle  = 'Reportes';
$activeMenu = 'reportes';
$pdo = getDB();

$exportar = $_GET['exportar'] ?? '';
$tipo     = $_GET['tipo']     ?? 'stock';
$desde    = $_GET['desde']    ?? date('Y-m-01');
$hasta    = $_GET['hasta']    ?? date('Y-m-d');
$catId    = (int)($_GET['categoria'] ?? 0);

$stockSub = "(SELECT p.id_producto, p.codigo, p.nombre, c.nombre AS categoria,
    u.simbolo AS unidad_medida,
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
    WHERE p.activo=1) vs";

$movSub = "(SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m";

function obtenerDatos(PDO $pdo, string $tipo, string $desde, string $hasta, int $catId, string $stockSub, string $movSub): array {
    if ($tipo === 'stock') {
        $where = ['vs.activo=1'];
        $params = [];
        if ($catId) { $where[] = 'vs.id_producto IN (SELECT id_producto FROM productos WHERE id_categoria=?)'; $params[] = $catId; }
        $w = 'WHERE ' . implode(' AND ', $where);
        $s = $pdo->prepare("SELECT vs.codigo, vs.nombre, vs.categoria, vs.stock_inicial, vs.total_ingresos, vs.total_salidas, vs.stock_actual, vs.unidad_medida FROM $stockSub $w ORDER BY vs.categoria, vs.nombre");
        $s->execute($params); return $s->fetchAll();
    }
    if ($tipo === 'movimientos') {
        $where = ['m.fecha BETWEEN ? AND ?']; $params = [$desde, $hasta];
        if ($catId) { $where[] = 'm.categoria IN (SELECT nombre FROM categorias WHERE id_categoria=?)'; $params[] = $catId; }
        $w = 'WHERE ' . implode(' AND ', $where);
        $s = $pdo->prepare("SELECT m.tipo_movimiento, m.fecha, m.codigo, m.producto, m.categoria, m.cantidad, m.unidad, m.pedido_por, m.detalle, m.registrado_por FROM $movSub $w ORDER BY m.fecha DESC");
        $s->execute($params); return $s->fetchAll();
    }
    if ($tipo === 'stock_bajo') {
        $s = $pdo->query("SELECT vs.codigo, vs.nombre, vs.categoria, vs.stock_actual, vs.unidad_medida FROM $stockSub WHERE vs.activo=1 HAVING vs.stock_actual<=5 ORDER BY vs.stock_actual ASC");
        return $s->fetchAll();
    }
    return [];
}

if ($exportar === 'excel') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) { $_SESSION['msg']=['tipo'=>'danger','texto'=>'Ejecuta: composer install']; header('Location: index.php'); exit; }
    require $autoload;
    $datos = obtenerDatos($pdo,$tipo,$desde,$hasta,$catId,$stockSub,$movSub);
    $spread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sh = $spread->getActiveSheet(); $sh->setTitle('Reporte');
    $sh->mergeCells('A1:J1'); $sh->setCellValue('A1', APP_CLUB . ' — Reporte de ' . ucfirst(str_replace('_',' ',$tipo)));
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('FFFFFF');
    $sh->getStyle('A1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0f2a4a');
    $sh->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $sh->mergeCells('A2:J2'); $sh->setCellValue('A2','Generado el '.date('d/m/Y H:i').' — '.count($datos).' registros');
    $sh->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $headers = match($tipo) {
        'stock'       => ['Categoría','Nombre','Inv. Inicial','Total Ingresos','Total Salidas','Stock Actual','U/M'],
        'movimientos' => ['Tipo','Fecha','Código','Producto','Categoría','Cantidad','U/M','Pedido Por','Detalle','Registrado Por'],
        'stock_bajo'  => ['Categoría','Nombre','Stock Actual','U/M'],
        default       => [],
    };
    $cols = range('A', chr(ord('A')+count($headers)-1));
    foreach ($headers as $i => $h) {
        $c=$cols[$i]; $sh->setCellValue("{$c}3",$h);
        $sh->getStyle("{$c}3")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sh->getStyle("{$c}3")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('1a3d66');
        $sh->getStyle("{$c}3")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    }
    $row=4; $alt=false;
    foreach ($datos as $fila) {
        $bg=$alt?'f0f4f8':'ffffff';
        $values = match($tipo) {
            'stock'       => [$fila['categoria'],$fila['nombre'],(float)$fila['stock_inicial'],(float)$fila['total_ingresos'],(float)$fila['total_salidas'],(float)$fila['stock_actual'],$fila['unidad_medida']],
            'movimientos' => [$fila['tipo_movimiento'],date('d/m/Y',strtotime($fila['fecha'])),$fila['codigo'],$fila['producto'],$fila['categoria'],(float)$fila['cantidad'],$fila['unidad'],$fila['pedido_por']??'',$fila['detalle']??'',$fila['registrado_por']??''],
            'stock_bajo'  => [$fila['categoria'],$fila['nombre'],(float)$fila['stock_actual'],$fila['unidad_medida']],
            default       => [],
        };
        foreach ($values as $i => $v) {
            $c=$cols[$i]; $sh->setCellValue("{$c}{$row}",$v);
            $sh->getStyle("{$c}{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
        }
        $row++; $alt=!$alt;
    }
    foreach ($cols as $c) $sh->getColumnDimension($c)->setAutoSize(true);
    ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="CNP_Reporte_'.$tipo.'_'.date('Ymd_His').'.xlsx"');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spread))->save('php://output');
    exit;
}

if ($exportar === 'pdf') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) { $_SESSION['msg']=['tipo'=>'danger','texto'=>'Ejecuta: composer install']; header('Location: index.php'); exit; }
    require $autoload;
    $datos = obtenerDatos($pdo,$tipo,$desde,$hasta,$catId,$stockSub,$movSub);
    ob_end_clean();
    $pdf = new TCPDF('L','mm','A4',true,'UTF-8');
    $pdf->SetTitle('Reporte '.$tipo); $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
    $pdf->SetMargins(12,12,12); $pdf->AddPage();
    $pdf->SetFont('helvetica','B',14); $pdf->SetTextColor(15,42,74);
    $pdf->Cell(0,8,APP_CLUB,0,1,'C');
    $pdf->SetFont('helvetica','',9); $pdf->SetTextColor(107,124,147);
    $pdf->Cell(0,5,'Reporte de '.ucfirst(str_replace('_',' ',$tipo)).' · Generado '.date('d/m/Y H:i'),0,1,'C');
    $pdf->Ln(4);
    $colsDef = match($tipo) {
        'stock'       => [['Código',28],['Nombre',70],['Categoría',28],['Ing.',18],['Sal.',18],['Stock',20],['U/M',14]],
        'movimientos' => [['Tipo',18],['Fecha',20],['Producto',55],['Categoría',28],['Cant.',16],['U/M',12],['Pedido por',28],['Detalle',50]],
        'stock_bajo'  => [['Código',35],['Nombre',100],['Categoría',40],['Stock',25],['U/M',20]],
        default       => [],
    };
    $pdf->SetFont('helvetica','B',8); $pdf->SetFillColor(15,42,74); $pdf->SetTextColor(255,255,255);
    foreach ($colsDef as [$l,$w]) $pdf->Cell($w,7,$l,0,0,'C',true);
    $pdf->Ln(); $pdf->SetFont('helvetica','',7.5); $alt=false;
    foreach ($datos as $fila) {
        $pdf->SetFillColor($alt?240:247,$alt?244:249,$alt?248:252); $pdf->SetTextColor(26,36,51);
        $vals = match($tipo) {
            'stock'       => [$fila['codigo'],$fila['nombre'],$fila['categoria'],(float)$fila['total_ingresos'],(float)$fila['total_salidas'],(float)$fila['stock_actual'],$fila['unidad_medida']],
            'movimientos' => [$fila['tipo_movimiento'],date('d/m/Y',strtotime($fila['fecha'])),$fila['producto'],$fila['categoria'],(float)$fila['cantidad'],$fila['unidad'],$fila['pedido_por']??'—',$fila['detalle']??'—'],
            'stock_bajo'  => [$fila['categoria'],$fila['nombre'],(float)$fila['stock_actual'],$fila['unidad_medida']],
            default       => [],
        };
        foreach (array_values($colsDef) as $i => [$label,$w]) {
            $v=$vals[$i]??'';
            $pdf->Cell($w,6,is_string($v)?mb_strimwidth($v,0,(int)($w/2.5),'…'):$v,0,0,'L',true);
        }
        $pdf->Ln(); $alt=!$alt;
    }
    $pdf->Output('CNP_Reporte_'.$tipo.'_'.date('Ymd').'.pdf','D');
    exit;
}

$preview    = obtenerDatos($pdo,$tipo,$desde,$hasta,$catId,$stockSub,$movSub);
$categorias = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$msg = $_SESSION['msg'] ?? null; unset($_SESSION['msg']);

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-alert-circle"></i> <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<div class="card fade-up" style="margin-bottom:20px">
  <div class="card-header">
    <i class="ti ti-settings" style="color:var(--accent)"></i>
    <span class="card-title">Configurar reporte</span>
  </div>
  <div class="card-body">
    <form method="GET" style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end">
      <div class="form-group" style="margin-bottom:0;min-width:200px">
        <label class="form-label">Tipo de reporte</label>
        <select name="tipo" id="tipoSelect" class="form-control" >
          <option value="stock"       <?= $tipo==='stock'      ?'selected':'' ?>>Stock actual completo</option>
          <option value="stock_cero"  <?= $tipo==='stock_cero' ?'selected':'' ?>>1 — Productos con stock en 0</option>
          <option value="stock_bajo"  <?= $tipo==='stock_bajo' ?'selected':'' ?>>2 — Productos con stock bajo</option>
          <option value="stock_positivo" <?= $tipo==='stock_positivo'?'selected':'' ?>>3 — Productos con stock diferente a 0</option>
          <option value="stock_maximo" <?= $tipo==='stock_maximo'?'selected':'' ?>>4 — Productos en stock máximo</option>
        </select>
      </div>
      <div id="fechasWrap" style="display:flex;gap:10px;flex-wrap:wrap">
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Desde</label>
          <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="form-control" style="width:145px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Hasta</label>
          <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="form-control" style="width:145px">
        </div>
      </div>
      <div class="form-group" style="margin-bottom:0;min-width:160px">
        <label class="form-label">Categoría</label>
        <select name="categoria" class="form-control">
          <option value="">Todas</option>
          <?php foreach ($categorias as $cat): ?>
            <option value="<?= $cat['id_categoria'] ?>" <?= $catId==$cat['id_categoria']?'selected':'' ?>><?= htmlspecialchars($cat['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:flex;gap:8px;align-self:flex-end;flex-wrap:wrap">
        <button type="submit" class="btn btn-secondary" style="align-self:flex-end"><i class="ti ti-eye"></i> Vista previa</button>
        <a href="?exportar=excel&tipo=<?= urlencode($tipo) ?>&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&categoria=<?= $catId ?>"
           class="btn btn-primary" style="background:#1a7a42;border-color:#1a7a42">
          <i class="ti ti-file-spreadsheet"></i> Excel
        </a>
        <a href="?exportar=pdf&tipo=<?= urlencode($tipo) ?>&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&categoria=<?= $catId ?>"
           class="btn btn-primary" style="background:#c0392b;border-color:#c0392b">
          <i class="ti ti-file-type-pdf"></i> PDF
        </a>
      </div>
    </form>
  </div>
</div>

<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-table" style="color:var(--accent)"></i>
    <span class="card-title">Vista previa — <?= ucfirst(str_replace('_',' ',$tipo)) ?></span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= count($preview) ?> registros</span>
  </div>
  <div class="tbl-wrap">
    <table>
      <?php if (in_array($tipo,['stock','stock_bajo'])): ?>
      <thead><tr><th>Categoría</th><th>Nombre del producto</th><th>Inv. Inicial</th><th>Total Ingresos</th><th>Total Salidas</th><th>Stock Actual</th><th>U/M</th></tr></thead>
      <tbody>
        <?php foreach ($preview as $r): $s=(float)$r['stock_actual']; $cl=$s==0?'var(--red)':($s<=STOCK_BAJO_LIMITE?'var(--amber)':'var(--text)'); ?>
        <tr>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($r['categoria']) ?></span></td>
          <td><?= htmlspecialchars($r['nombre']) ?></td>
          <td style="color:var(--text-muted)"><?= number_format((float)$r['stock_inicial'],2) ?></td>
          <td style="color:var(--green);font-weight:500">+<?= number_format((float)$r['total_ingresos'],2) ?></td>
          <td style="color:var(--red);font-weight:500">−<?= number_format((float)$r['total_salidas'],2) ?></td>
          <td style="font-weight:700;color:<?= $cl ?>"><?= number_format($s,2) ?></td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($r['unidad_medida']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php elseif ($tipo==='movimientos'): ?>
      <thead><tr><th>Categoría</th><th>Fecha</th><th>Tipo</th><th>Producto</th><th>Cantidad</th><th>U/M</th><th>Pedido por</th><th>Detalle</th></tr></thead>
      <tbody>
        <?php foreach ($preview as $r): $esE=$r['tipo_movimiento']==='Ingreso'; ?>
        <tr>
          <td><span class="pill <?= $esE?'pill-green':'pill-red' ?>"><?= $r['tipo_movimiento'] ?></span></td>
          <td style="white-space:nowrap;font-size:12px"><?= date('d/m/Y',strtotime($r['fecha'])) ?></td>
          <td><?= htmlspecialchars($r['producto']) ?></td>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($r['categoria']) ?></span></td>
          <td style="font-weight:600;color:<?= $esE?'var(--green)':'var(--red)' ?>"><?= $r['cantidad'] ?></td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($r['unidad']) ?></td>
          <td style="font-size:12px"><?= htmlspecialchars($r['pedido_por']??'—') ?></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($r['detalle']??'—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php endif; ?>
    </table>
  </div>
</div>



<script>
document.querySelectorAll('form select,form input[type="date"]').forEach(el=>{
  el.addEventListener('change',function(){
    document.getElementById('loadingSpinner').classList.add('show');
    this.closest('form').submit();
  });
});
document.querySelectorAll('a[href*="exportar"]').forEach(a=>{
  a.addEventListener('click',()=>document.getElementById('loadingSpinner').classList.add('show'));
});
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
