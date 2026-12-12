<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$pageTitle  = 'Stock en tiempo real';
$activeMenu = 'stock';
$pdo = getDB();

$buscar   = trim($_GET['buscar']    ?? '');
$catId    = (int)($_GET['categoria'] ?? 0);
$estado   = trim($_GET['estado']    ?? '');
$exportar = trim($_GET['exportar']  ?? '');
$pagina   = max(1, (int)($_GET['pagina'] ?? 1));
$porPag   = 30;
$offset   = ($pagina - 1) * $porPag;

// Subquery que reemplaza vista_stock
$stockSub = "(SELECT p.id_producto, p.codigo, p.nombre,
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
    WHERE p.activo=1) vs";

// WHERE dinámico
$where  = ['vs.activo = 1'];
$params = [];
if ($buscar !== '') {
    $where[]  = '(vs.nombre LIKE ? OR vs.codigo LIKE ? OR vs.categoria LIKE ?)';
    $params[] = "%$buscar%"; $params[] = "%$buscar%"; $params[] = "%$buscar%";
}
if ($catId > 0) {
    $where[]  = 'vs.id_producto IN (SELECT id_producto FROM productos WHERE id_categoria = ?)';
    $params[] = $catId;
}
if ($estado === 'sin_stock') { $where[] = 'vs.stock_actual = 0'; }
elseif ($estado === 'bajo')  { $where[] = 'vs.stock_actual > 0 AND vs.stock_actual <= ' . STOCK_BAJO_LIMITE; }
elseif ($estado === 'optimo'){ $where[] = 'vs.stock_actual > ' . STOCK_BAJO_LIMITE; }
$whereSQL = 'WHERE ' . implode(' AND ', $where);

// EXPORTAR EXCEL
if ($exportar === 'excel') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) die('<p style="font-family:sans-serif;padding:20px;color:red">Ejecuta: composer install</p>');
    require $autoload;
    $stmt = $pdo->prepare("SELECT vs.categoria, vs.codigo, vs.nombre, vs.stock_inicial, vs.total_ingresos, vs.total_salidas, vs.stock_actual, vs.unidad_medida FROM $stockSub $whereSQL ORDER BY vs.categoria, vs.nombre");
    $stmt->execute($params);
    $datos = $stmt->fetchAll();
    $spread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sh = $spread->getActiveSheet(); $sh->setTitle('Stock CNP');
    $sh->mergeCells('A1:H1'); $sh->setCellValue('A1','CLUB NÁUTICO POSEIDÓN — Stock de Almacén');
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $sh->getStyle('A1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0f2a4a');
    $sh->getStyle('A1')->getFont()->getColor()->setRGB('FFFFFF');
    $sh->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $sh->mergeCells('A2:H2');
    $sh->setCellValue('A2','Generado el '.date('d/m/Y H:i').' — '.count($datos).' productos');
    $sh->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $headers = ['Categoría','Código Producto','Nombre Producto','Inv. Inicial','Total Ingresos','Total Salidas','Stock','U/Medida'];
    $cols = range('A','H');
    foreach ($headers as $i => $h) {
        $c = $cols[$i];
        $sh->setCellValue("{$c}3",$h);
        $sh->getStyle("{$c}3")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sh->getStyle("{$c}3")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('1a3d66');
    }
    $row=4; $alt=false;
    foreach ($datos as $r) {
        $bg=$alt?'f0f4f8':'ffffff';
        $sh->setCellValue("A{$row}",$r['categoria']); $sh->setCellValue("B{$row}",$r['codigo']);
        $sh->setCellValue("C{$row}",$r['nombre']); $sh->setCellValue("D{$row}",(float)$r['stock_inicial']);
        $sh->setCellValue("E{$row}",(float)$r['total_ingresos']); $sh->setCellValue("F{$row}",(float)$r['total_salidas']);
        $sh->setCellValue("G{$row}",(float)$r['stock_actual']); $sh->setCellValue("H{$row}",$r['unidad_medida']);
        $sv=(float)$r['stock_actual'];
        $sgb=$sv==0?'FDEAEA':($sv<=STOCK_BAJO_LIMITE?'FEF3E2':$bg);
        foreach(range('A','H') as $c) $sh->getStyle("{$c}{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($c==='G'?$sgb:$bg);
        $row++; $alt=!$alt;
    }
    $widths=['A'=>18,'B'=>20,'C'=>50,'D'=>13,'E'=>15,'F'=>14,'G'=>10,'H'=>11];
    foreach($widths as $c=>$w) $sh->getColumnDimension($c)->setWidth($w);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="CNP_Stock_'.date('Ymd_His').'.xlsx"');
    ob_end_clean();
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spread))->save('php://output');
    exit;
}

// EXPORTAR PDF
if ($exportar === 'pdf') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) die('<p style="font-family:sans-serif;padding:20px;color:red">Ejecuta: composer install</p>');
    require $autoload;
    $stmt = $pdo->prepare("SELECT vs.categoria, vs.codigo, vs.nombre, vs.stock_inicial, vs.total_ingresos, vs.total_salidas, vs.stock_actual, vs.unidad_medida FROM $stockSub $whereSQL ORDER BY vs.categoria, vs.nombre");
    $stmt->execute($params);
    $datos = $stmt->fetchAll();
    ob_end_clean();
    $pdf = new TCPDF('L','mm','A4',true,'UTF-8');
    $pdf->SetTitle('Stock de Almacén'); $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
    $pdf->SetMargins(10,10,10); $pdf->AddPage();
    $pdf->SetFont('helvetica','B',14); $pdf->SetTextColor(15,42,74);
    $pdf->Cell(0,7,'CLUB NÁUTICO POSEIDÓN — Stock de Almacén',0,1,'C');
    $pdf->SetFont('helvetica','',8); $pdf->SetTextColor(107,124,147);
    $pdf->Cell(0,5,'Generado '.date('d/m/Y H:i').' — '.count($datos).' productos',0,1,'C'); $pdf->Ln(3);
    $pdf->SetFont('helvetica','B',7); $pdf->SetFillColor(15,42,74); $pdf->SetTextColor(255,255,255);
    $cols=[['Categoría',28],['Código',30],['Nombre',80],['Inv.Ini.',16],['Ingresos',18],['Salidas',16],['Stock',16],['U/M',12]];
    foreach($cols as [$l,$w]) $pdf->Cell($w,6.5,$l,0,0,'C',true);
    $pdf->Ln(); $pdf->SetFont('helvetica','',7); $alt=false;
    foreach($datos as $r) {
        $stock=(float)$r['stock_actual'];
        if($stock==0){$pdf->SetFillColor(253,234,234);$pdf->SetTextColor(214,59,59);}
        elseif($stock<=STOCK_BAJO_LIMITE){$pdf->SetFillColor(254,243,226);$pdf->SetTextColor(196,124,26);}
        else{$pdf->SetFillColor($alt?240:247,$alt?244:249,$alt?248:252);$pdf->SetTextColor(26,36,51);}
        $pdf->Cell(28,5.5,mb_strimwidth($r['categoria'],0,18,'…'),0,0,'L',true);
        $pdf->Cell(30,5.5,mb_strimwidth($r['codigo'],0,20,'…'),0,0,'L',true);
        $pdf->Cell(80,5.5,mb_strimwidth($r['nombre'],0,52,'…'),0,0,'L',true);
        $pdf->Cell(16,5.5,number_format((float)$r['stock_inicial'],1),0,0,'R',true);
        $pdf->Cell(18,5.5,'+'.number_format((float)$r['total_ingresos'],1),0,0,'R',true);
        $pdf->Cell(16,5.5,'−'.number_format((float)$r['total_salidas'],1),0,0,'R',true);
        $pdf->Cell(16,5.5,number_format($stock,1),0,0,'R',true);
        $pdf->Cell(12,5.5,$r['unidad_medida'],0,1,'C',true);
        $alt=!$alt;
    }
    $pdf->Output('CNP_Stock_'.date('Ymd').'.pdf','D');
    exit;
}

// KPIs
$kpi = $pdo->query("SELECT
    COUNT(*) AS total,
    COALESCE(SUM(stock_actual),0) AS total_stock,
    SUM(CASE WHEN stock_actual=0 THEN 1 ELSE 0 END) AS sin_stock,
    SUM(CASE WHEN stock_actual>0 AND stock_actual<=".STOCK_BAJO_LIMITE." THEN 1 ELSE 0 END) AS bajo,
    SUM(CASE WHEN stock_actual>".STOCK_BAJO_LIMITE." THEN 1 ELSE 0 END) AS optimo
    FROM $stockSub WHERE activo=1")->fetch();

// Total para paginación
$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM $stockSub $whereSQL");
$stmtTotal->execute($params);
$total = (int)$stmtTotal->fetchColumn();
$totalPags = (int)ceil($total / $porPag);

// Datos paginados
$stmt = $pdo->prepare("SELECT vs.categoria, vs.codigo, vs.nombre, vs.stock_inicial, vs.total_ingresos, vs.total_salidas, vs.stock_actual, vs.unidad_medida FROM $stockSub $whereSQL ORDER BY vs.categoria, vs.nombre LIMIT $porPag OFFSET $offset");
$stmt->execute($params);
$stocks = $stmt->fetchAll();

$categorias = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$qsExport = http_build_query(array_filter(['buscar'=>$buscar,'categoria'=>$catId?:null,'estado'=>$estado]));

include __DIR__ . '/../../includes/header.php';
?>

<div class="kpi-row" style="margin-bottom:20px">
  <div class="kpi" style="--kpi-color:#2e7fc1;cursor:pointer" onclick="document.getElementById('selectEstado').value='';document.getElementById('frmFiltro').submit()">
    <div class="kpi-label">Productos con stock</div>
    <div class="kpi-value"><?= number_format($kpi['total']) ?></div>
    <div class="kpi-sub">tienen stock actual &gt; 0</div>
  </div>
  <div class="kpi" style="--kpi-color:#1a9e6e;cursor:pointer" onclick="document.getElementById('selectEstado').value='optimo';document.getElementById('frmFiltro').submit()">
    <div class="kpi-label">Stock óptimo</div>
    <div class="kpi-value"><?= number_format($kpi['optimo']) ?></div>
    <div class="kpi-sub" style="color:var(--green)">productos activos</div>
  </div>
  <div class="kpi" style="--kpi-color:#c47c1a;cursor:pointer" onclick="document.getElementById('selectEstado').value='bajo';document.getElementById('frmFiltro').submit()">
    <div class="kpi-label">Stock bajo</div>
    <div class="kpi-value"><?= number_format($kpi['bajo']) ?></div>
    <div class="kpi-sub" style="color:var(--amber)">pocas unidades</div>
  </div>
  <div class="kpi" style="--kpi-color:#d63b3b;cursor:pointer" onclick="document.getElementById('selectEstado').value='sin_stock';document.getElementById('frmFiltro').submit()">
    <div class="kpi-label">Sin stock</div>
    <div class="kpi-value"><?= number_format($kpi['sin_stock']) ?></div>
    <div class="kpi-sub" style="color:var(--red)">Stock = 0</div>
  </div>
</div>

<div class="card" style="margin-bottom:16px;padding:16px 18px">
  <form method="GET" id="frmFiltro" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:2;min-width:240px">
      <div class="form-label">Buscar producto o código</div>
      <div style="position:relative">
        <i class="ti ti-search" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px"></i>
        <input type="text" name="buscar" id="inputBuscar" value="<?= htmlspecialchars($buscar) ?>" class="form-control" style="padding-left:36px" placeholder="Nombre del producto, código...">
      </div>
    </div>
    <div style="min-width:160px">
      <div class="form-label">Categoría</div>
      <select name="categoria" class="form-control">
        <option value="">Todas las categorías</option>
        <?php foreach ($categorias as $cat): ?>
          <option value="<?= $cat['id_categoria'] ?>" <?= $catId==$cat['id_categoria']?'selected':'' ?>><?= htmlspecialchars($cat['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="min-width:140px">
      <div class="form-label">Estado</div>
      <select name="estado" class="form-control" id="selectEstado">
        <option value="" <?= $estado===''?'selected':'' ?>>Todos</option>
        <option value="optimo" <?= $estado==='optimo'?'selected':'' ?>>✓ Óptimo</option>
        <option value="bajo" <?= $estado==='bajo'?'selected':'' ?>>⚠ Stock bajo</option>
        <option value="sin_stock" <?= $estado==='sin_stock'?'selected':'' ?>>✕ Sin stock</option>
      </select>
    </div>
    <div style="display:flex;gap:8px;align-self:flex-end;flex-wrap:wrap">
      <button type="submit" class="btn btn-secondary"><i class="ti ti-filter"></i> Filtrar</button>
      <?php if ($buscar||$catId||$estado): ?><a href="index.php" class="btn btn-secondary"><i class="ti ti-x"></i></a><?php endif; ?>
    </div>
    <div style="width:1px;background:var(--border);align-self:stretch"></div>
    <div style="display:flex;gap:8px;align-self:flex-end">
      <a href="?exportar=excel&<?= $qsExport ?>" class="btn btn-primary" style="background:#1a7a42;border-color:#1a7a42">
        <i class="ti ti-file-spreadsheet"></i> Excel 
      </a>
      <a href="?exportar=pdf&<?= $qsExport ?>" class="btn btn-primary" style="background:#c0392b;border-color:#c0392b">
        <i class="ti ti-file-type-pdf"></i> PDF 
      </a>
    </div>
  </form>
</div>

<?php if ($buscar||$catId||$estado): ?>
<div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap">
  <span style="font-size:12px;color:var(--text-muted)">Filtros activos:</span>
  <?php if ($buscar): ?><span class="pill pill-blue">🔍 "<?= htmlspecialchars($buscar) ?>"</span><?php endif; ?>
  <?php if ($estado): ?><span class="pill <?= $estado==='optimo'?'pill-green':($estado==='bajo'?'pill-amber':'pill-red') ?>"><?= $estado==='optimo'?'✓ Óptimo':($estado==='bajo'?'⚠ Bajo':'✕ Sin stock') ?></span><?php endif; ?>
  <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> resultado<?= $total!==1?'s':'' ?></span>
</div>
<?php endif; ?>

<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-table" style="color:var(--accent)"></i>
    <span class="card-title">Consulta de almacén</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)">Pág <?= $pagina ?>/<?= max(1,$totalPags) ?></span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Categoría</th><th>Nombre Producto</th>
          <th style="text-align:right">Inv. Inicial</th><th style="text-align:right">Total Ingresos</th>
          <th style="text-align:right">Total Salidas</th><th style="text-align:right">Stock</th>
          <th>U/Medida</th><th>Estado</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($stocks)): ?>
          <tr><td colspan="9" style="text-align:center;color:var(--text-muted);padding:40px">
            <i class="ti ti-mood-empty" style="font-size:28px;display:block;margin-bottom:8px"></i>
            No se encontraron productos
          </td></tr>
        <?php endif; ?>
        <?php foreach ($stocks as $r):
          $s=(float)$r['stock_actual'];
          if($s==0){$rb='var(--red-bg)';$sc='var(--red)';$pill='pill-red';$lb='Sin stock';}
          elseif($s<=STOCK_BAJO_LIMITE){$rb='var(--amber-bg)';$sc='var(--amber)';$pill='pill-amber';$lb='Stock bajo';}
          else{$rb='';$sc='var(--green)';$pill='pill-green';$lb='Con Stock';}
        ?>
        <tr style="background:<?= $rb ?>">
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($r['categoria']) ?></span></td>
          <td style="font-weight:500">
            <?php if ($buscar!=='') { echo preg_replace('/'.preg_quote(htmlspecialchars($buscar),'/').'\\b/i','<mark style="background:#fff3cd;border-radius:2px;padding:0 2px">$0</mark>',htmlspecialchars($r['nombre'])); } else { echo htmlspecialchars($r['nombre']); } ?>
          </td>
          <td style="text-align:right;color:var(--text-muted)"><?= number_format((float)$r['stock_inicial'],2) ?></td>
          <td style="text-align:right;color:var(--green);font-weight:500">+<?= number_format((float)$r['total_ingresos'],2) ?></td>
          <td style="text-align:right;color:var(--red);font-weight:500">−<?= number_format((float)$r['total_salidas'],2) ?></td>
          <td style="text-align:right;font-weight:700;font-size:15px;color:<?= $sc ?>"><?= number_format($s,2) ?></td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($r['unidad_medida']) ?></td>
          <td><span class="pill <?= $pill ?>"><?= $lb ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if (!empty($stocks)): ?>
      <tfoot>
        <tr style="background:var(--surface2);font-weight:600">
          <td colspan="3" style="padding:10px 14px;font-size:12px;color:var(--text-muted)">Totales (página actual)</td>
          <td style="text-align:right;padding:10px 14px"><?= number_format(array_sum(array_column($stocks,'stock_inicial')),2) ?></td>
          <td style="text-align:right;padding:10px 14px;color:var(--green)">+<?= number_format(array_sum(array_column($stocks,'total_ingresos')),2) ?></td>
          <td style="text-align:right;padding:10px 14px;color:var(--red)">−<?= number_format(array_sum(array_column($stocks,'total_salidas')),2) ?></td>
          <td style="text-align:right;padding:10px 14px;font-size:15px"><?= number_format(array_sum(array_column($stocks,'stock_actual')),2) ?></td>
          <td colspan="1"></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <?php if ($totalPags>1): ?>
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
  clearTimeout(timer);
  timer=setTimeout(()=>document.getElementById('frmFiltro').submit(),400);
});
document.getElementById('selectEstado').addEventListener('change',function(){
  document.getElementById('frmFiltro').submit();
});
// Auto submit on categoria change
const catSel = document.querySelector('select[name="categoria"]');
if(catSel) catSel.addEventListener('change',()=>document.getElementById('frmFiltro').submit());
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
