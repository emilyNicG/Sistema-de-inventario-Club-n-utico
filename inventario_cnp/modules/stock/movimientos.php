<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$pageTitle  = 'Consulta de movimientos';
$activeMenu = 'movimientos';
$pdo = getDB();

$buscar    = trim($_GET['buscar']     ?? '');
$tipo      = trim($_GET['tipo']       ?? '');
$catId     = (int)($_GET['categoria'] ?? 0);
$desde     = $_GET['desde']           ?? '';
$hasta     = $_GET['hasta']           ?? '';
$pedidoPor = trim($_GET['pedido_por'] ?? '');
$exportar  = trim($_GET['exportar']   ?? '');
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$porPag    = 40;
$offset    = ($pagina - 1) * $porPag;

$where  = ['1=1'];
$params = [];
if ($buscar !== '') {
    $where[]  = '(m.producto LIKE ? OR m.codigo LIKE ? OR m.detalle LIKE ?)';
    $params[] = "%$buscar%"; $params[] = "%$buscar%"; $params[] = "%$buscar%";
}
if ($tipo !== '')      { $where[] = 'm.tipo_movimiento = ?'; $params[] = $tipo; }
if ($catId > 0)        { $where[] = 'm.categoria = (SELECT nombre FROM categorias WHERE id_categoria=?)'; $params[] = $catId; }
if ($desde !== '')     { $where[] = 'm.fecha >= ?'; $params[] = $desde; }
if ($hasta !== '')     { $where[] = 'm.fecha <= ?'; $params[] = $hasta; }
if ($pedidoPor !== '') { $where[] = 'm.pedido_por LIKE ?'; $params[] = "%$pedidoPor%"; }
$whereSQL = 'WHERE ' . implode(' AND ', $where);

// EXPORTAR EXCEL
if ($exportar === 'excel') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) {
        die('<p style="font-family:sans-serif;padding:20px;color:red">Ejecuta: <code>composer install</code></p>');
    }
    require $autoload;
    $stmt = $pdo->prepare("SELECT m.tipo_movimiento, m.fecha, m.categoria, m.codigo, m.producto, m.cantidad, m.unidad, m.pedido_por, m.detalle, m.registrado_por FROM (SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,
    c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m $whereSQL ORDER BY m.fecha DESC");
    $stmt->execute($params);
    $datos = $stmt->fetchAll();

    $spread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sh = $spread->getActiveSheet(); $sh->setTitle('Movimientos CNP');
    $sh->mergeCells('A1:L1'); $sh->setCellValue('A1','CLUB NÁUTICO POSEIDÓN — Movimientos');
    $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $sh->getStyle('A1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0f2a4a');
    $sh->getStyle('A1')->getFont()->getColor()->setRGB('FFFFFF');
    $sh->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $headers = ['Tipo','Año','Mes','Fecha','Categoría','Código','Nombre Producto','Cantidad','U/M','Pedido Por','Uso/Detalle','Registrado Por'];
    $cols = range('A','L');
    foreach ($headers as $i => $h) {
        $c = $cols[$i]; $sh->setCellValue("{$c}2",$h);
        $sh->getStyle("{$c}2")->getFont()->setBold(true);
        $sh->getStyle("{$c}2")->getFont()->getColor()->setRGB('FFFFFF');
        $sh->getStyle("{$c}2")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('1a3d66');
    }
    $row = 3; $alt = false;
    foreach ($datos as $r) {
        $esE = $r['tipo_movimiento']==='Ingreso';
        $bg = $esE ? ($alt?'e8f7f2':'f0faf6') : ($alt?'fdeaea':'fef5f5');
        $sh->setCellValue("A{$row}",$r['tipo_movimiento']);
        $sh->setCellValue("B{$row}",date('Y',strtotime($r['fecha'])));
        $sh->setCellValue("C{$row}",date('F',strtotime($r['fecha'])));
        $sh->setCellValue("D{$row}",date('d/m/Y',strtotime($r['fecha'])));
        $sh->setCellValue("E{$row}",$r['categoria']); $sh->setCellValue("F{$row}",$r['codigo']);
        $sh->setCellValue("G{$row}",$r['producto']); $sh->setCellValue("H{$row}",(float)$r['cantidad']);
        $sh->setCellValue("I{$row}",$r['unidad']); $sh->setCellValue("J{$row}",$r['pedido_por']??'');
        $sh->setCellValue("K{$row}",$r['detalle']??''); $sh->setCellValue("L{$row}",$r['registrado_por']??'');
        foreach(range('A','L') as $c) $sh->getStyle("{$c}{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
        $row++; $alt=!$alt;
    }
    $widths=['A'=>12,'B'=>8,'C'=>12,'D'=>12,'E'=>18,'F'=>22,'G'=>50,'H'=>12,'I'=>10,'J'=>18,'K'=>35,'L'=>16];
    foreach ($widths as $c=>$w) $sh->getColumnDimension($c)->setWidth($w);
    $filename='CNP_Movimientos_'.date('Ymd_His').'.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spread))->save('php://output');
    exit;
}

// EXPORTAR PDF
if ($exportar === 'pdf') {
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) die('<p style="font-family:sans-serif;padding:20px;color:red">Ejecuta: <code>composer install</code></p>');
    require $autoload;
    $stmt = $pdo->prepare("SELECT m.tipo_movimiento, m.fecha, m.categoria, m.codigo, m.producto, m.cantidad, m.unidad, m.pedido_por, m.detalle FROM (SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,
    c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m $whereSQL ORDER BY m.fecha DESC");
    $stmt->execute($params);
    $datos = $stmt->fetchAll();
    $pdf = new TCPDF('L','mm','A4',true,'UTF-8');
    $pdf->SetTitle('Movimientos'); $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
    $pdf->SetMargins(10,10,10); $pdf->AddPage();
    $pdf->SetFont('helvetica','B',13); $pdf->SetTextColor(15,42,74);
    $pdf->Cell(0,7,'CLUB NÁUTICO POSEIDÓN — Movimientos de Almacén',0,1,'C');
    $pdf->SetFont('helvetica','',8); $pdf->SetTextColor(107,124,147);
    $pdf->Cell(0,5,'Generado '.date('d/m/Y H:i').' — '.count($datos).' registros',0,1,'C'); $pdf->Ln(3);
    $pdf->SetFont('helvetica','B',7); $pdf->SetFillColor(15,42,74); $pdf->SetTextColor(255,255,255);
    $cols=[['Tipo',16],['Fecha',20],['Categoría',25],['Código',28],['Producto',72],['Cant.',14],['U/M',11],['Pedido por',26],['Uso/Detalle',55]];
    foreach ($cols as [$l,$w]) $pdf->Cell($w,6.5,$l,0,0,'C',true);
    $pdf->Ln(); $pdf->SetFont('helvetica','',6.8); $alt=false;
    foreach ($datos as $r) {
        $esE=$r['tipo_movimiento']==='Ingreso';
        if ($esE){$pdf->SetFillColor(232,247,242);$pdf->SetTextColor(26,158,110);}
        else{$pdf->SetFillColor(253,234,234);$pdf->SetTextColor(214,59,59);}
        $pdf->Cell(16,5.5,$r['tipo_movimiento'],0,0,'L',true);
        $pdf->SetTextColor(26,36,51);
        $pdf->SetFillColor($alt?($esE?232:253):($esE?240:254),$alt?($esE?247:234):($esE?250:240),$alt?($esE?242:234):($esE?246:240));
        $pdf->Cell(20,5.5,date('d/m/Y',strtotime($r['fecha'])),0,0,'C',true);
        $pdf->Cell(25,5.5,mb_strimwidth($r['categoria'],0,16,'…'),0,0,'L',true);
        $pdf->Cell(28,5.5,mb_strimwidth($r['codigo'],0,18,'…'),0,0,'L',true);
        $pdf->Cell(72,5.5,mb_strimwidth($r['producto'],0,48,'…'),0,0,'L',true);
        $pdf->Cell(14,5.5,number_format((float)$r['cantidad'],1),0,0,'R',true);
        $pdf->Cell(11,5.5,$r['unidad'],0,0,'C',true);
        $pdf->Cell(26,5.5,mb_strimwidth($r['pedido_por']??'—',0,17,'…'),0,0,'L',true);
        $pdf->Cell(55,5.5,mb_strimwidth($r['detalle']??'—',0,36,'…'),0,1,'L',true);
        $alt=!$alt;
    }
    $pdf->Output('CNP_Movimientos_'.date('Ymd').'.pdf','D');
    exit;
}

// Datos paginados
$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM (SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,
    c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m $whereSQL");
$stmtTotal->execute($params); $total=(int)$stmtTotal->fetchColumn();
$totalPags=(int)ceil($total/$porPag);

$stmt = $pdo->prepare("SELECT m.tipo_movimiento, m.fecha, m.categoria, m.codigo, m.producto, m.cantidad, m.unidad, m.pedido_por, m.detalle, m.registrado_por FROM (SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,
    c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m $whereSQL ORDER BY m.fecha DESC LIMIT $porPag OFFSET $offset");
$stmt->execute($params); $movimientos=$stmt->fetchAll();

$categorias=$pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();
$qsExport=http_build_query(array_filter(['buscar'=>$buscar,'tipo'=>$tipo,'categoria'=>$catId?:null,'desde'=>$desde,'hasta'=>$hasta,'pedido_por'=>$pedidoPor]));

$stmtTot2=$pdo->prepare("SELECT SUM(m.cantidad) as total_cant, m.tipo_movimiento FROM (SELECT 'Ingreso' AS tipo_movimiento,i.fecha,p.codigo,p.nombre AS producto,
    c.nombre AS categoria,i.cantidad,u.simbolo AS unidad,
    NULL AS pedido_por,i.observacion AS detalle,us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por=us.id_usuario
    WHERE i.activo=1
    UNION ALL
    SELECT 'Salida',s.fecha,p.codigo,p.nombre,
    c.nombre,s.cantidad,u.simbolo,
    s.pedido_por,s.uso,us.usuario
    FROM salidas s
    JOIN productos p ON s.id_producto=p.id_producto
    JOIN categorias c ON p.id_categoria=c.id_categoria
    JOIN unidades_medida u ON p.id_unidad=u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por=us.id_usuario
    WHERE s.activo=1) m $whereSQL GROUP BY m.tipo_movimiento");
$stmtTot2->execute($params); $totales=[];
foreach($stmtTot2->fetchAll() as $t) $totales[$t['tipo_movimiento']]=$t['total_cant'];

include __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="margin-bottom:16px;padding:16px 18px">
  <form method="GET" id="frmFiltro" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:2;min-width:240px">
      <div class="form-label">Buscar producto, código o uso</div>
      <div style="position:relative">
        <i class="ti ti-search" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px"></i>
        <input type="text" name="buscar" id="inputBuscar" value="<?= htmlspecialchars($buscar) ?>" class="form-control" style="padding-left:36px" placeholder="Nombre, código, destino...">
      </div>
    </div>
    <div style="min-width:120px">
      <div class="form-label">Tipo</div>
      <select name="tipo" class="form-control">
        <option value="">Todos</option>
        <option value="Ingreso" <?= $tipo==='Ingreso'?'selected':'' ?>>↓ Ingresos</option>
        <option value="Salida"  <?= $tipo==='Salida' ?'selected':'' ?>>↑ Salidas</option>
      </select>
    </div>
    <div style="min-width:140px">
      <div class="form-label">Categoría</div>
      <select name="categoria" class="form-control">
        <option value="">Todas</option>
        <?php foreach ($categorias as $cat): ?>
          <option value="<?= $cat['id_categoria'] ?>" <?= $catId==$cat['id_categoria']?'selected':'' ?>><?= htmlspecialchars($cat['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><div class="form-label">Desde</div><input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="form-control" style="width:138px"></div>
    <div><div class="form-label">Hasta</div><input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="form-control" style="width:138px"></div>
    <div style="min-width:120px">
      <div class="form-label">Pedido por</div>
      <input type="text" name="pedido_por" value="<?= htmlspecialchars($pedidoPor) ?>" class="form-control" placeholder="Ej: EGálvez...">
    </div>
    <div style="display:flex;gap:8px;align-self:flex-end;flex-wrap:wrap">
      <button type="submit" class="btn btn-secondary"><i class="ti ti-filter"></i> Filtrar</button>
      <?php if ($buscar||$catId||$tipo||$desde||$hasta||$pedidoPor): ?>
        <a href="movimientos.php" class="btn btn-secondary"><i class="ti ti-x"></i></a>
      <?php endif; ?>
    </div>
    <div style="width:1px;background:var(--border);align-self:stretch"></div>
    <div style="display:flex;gap:8px;align-self:flex-end">
      <a href="movimientos.php?exportar=excel&<?= $qsExport ?>" class="btn btn-primary" style="background:#1a7a42;border-color:#1a7a42">
        <i class="ti ti-file-spreadsheet"></i> Excel
      </a>
      <a href="movimientos.php?exportar=pdf&<?= $qsExport ?>" class="btn btn-primary" style="background:#c0392b;border-color:#c0392b">
        <i class="ti ti-file-type-pdf"></i> PDF
      </a>
    </div>
  </form>
</div>

<div style="display:flex;gap:12px;margin-bottom:14px;flex-wrap:wrap">
  <?php if (isset($totales['Ingreso'])): ?>
  <div style="background:var(--green-bg);border:1px solid #b2e6d4;border-radius:8px;padding:8px 16px;display:flex;align-items:center;gap:8px">
    <i class="ti ti-arrow-bar-to-down" style="color:var(--green);font-size:18px"></i>
    <div><div style="font-size:11px;color:var(--green);font-weight:500;text-transform:uppercase;letter-spacing:.5px">Total ingresos</div>
    <div style="font-size:17px;font-weight:700;color:var(--green)"><?= number_format($totales['Ingreso'],2) ?> uds.</div></div>
  </div>
  <?php endif; ?>
  <?php if (isset($totales['Salida'])): ?>
  <div style="background:var(--red-bg);border:1px solid #f5c0c0;border-radius:8px;padding:8px 16px;display:flex;align-items:center;gap:8px">
    <i class="ti ti-arrow-bar-up" style="color:var(--red);font-size:18px"></i>
    <div><div style="font-size:11px;color:var(--red);font-weight:500;text-transform:uppercase;letter-spacing:.5px">Total salidas</div>
    <div style="font-size:17px;font-weight:700;color:var(--red)"><?= number_format($totales['Salida'],2) ?> uds.</div></div>
  </div>
  <?php endif; ?>
  <div style="background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:8px 16px;display:flex;align-items:center;gap:8px">
    <i class="ti ti-list" style="color:var(--text-muted);font-size:18px"></i>
    <div><div style="font-size:11px;color:var(--text-muted);font-weight:500;text-transform:uppercase;letter-spacing:.5px">Total stock actual</div>
    <div style="font-size:17px;font-weight:700;color:var(--text)"><?= number_format($total) ?></div></div>
  </div>
</div>

<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-activity" style="color:var(--accent)"></i>
    <span class="card-title">Movimientos del almacén</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)">Pág <?= $pagina ?>/<?= max(1,$totalPags) ?></span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr><th>Fecha</th><th>Movimiento</th><th>Nombre Producto</th><th>Categoría</th><th style="text-align:right">Cantidad</th><th>U/M</th><th>Pedido por</th><th>Uso / Destino</th><th>Registrado por</th></tr>
      </thead>
      <tbody>
        <?php if (empty($movimientos)): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:40px">
            <i class="ti ti-mood-empty" style="font-size:28px;display:block;margin-bottom:8px"></i>
            No hay movimientos con esos filtros
          </td></tr>
        <?php endif; ?>
        <?php foreach ($movimientos as $m): $esE=$m['tipo_movimiento']==='Ingreso'; ?>
        <tr>
          <td style="font-size:12px;white-space:nowrap;color:var(--text-muted)"><?= date('d/m/Y',strtotime($m['fecha'])) ?></td>
          <td><span class="pill <?= $esE?'pill-green':'pill-red' ?>" style="font-size:11px">
            <i class="ti <?= $esE?'ti-arrow-bar-to-down':'ti-arrow-bar-up' ?>"></i> <?= $m['tipo_movimiento'] ?>
          </span></td>
          <td style="font-weight:500;max-width:200px">
            <?php if ($buscar!=='') { $safe=htmlspecialchars($m['producto']); echo preg_replace('/'.preg_quote(htmlspecialchars($buscar),'/').'\\b/i','<mark style="background:#fff3cd;border-radius:2px;padding:0 2px">$0</mark>',$safe); } else { echo htmlspecialchars($m['producto']); } ?>
          </td>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($m['categoria']) ?></span></td>
          <td style="text-align:right;font-weight:700;font-size:15px;color:<?= $esE?'var(--green)':'var(--red)' ?>"><?= number_format((float)$m['cantidad'],2) ?></td>
          <td style="color:var(--text-muted);font-size:12px"><?= htmlspecialchars($m['unidad']) ?></td>
          <td style="font-size:12px;font-weight:500"><?= htmlspecialchars($m['pedido_por']??'—') ?></td>
          <td style="font-size:11px;color:var(--text-muted);max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($m['detalle']??'—') ?></td>
          <td style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($m['registrado_por']??'—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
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
document.getElementById('inputBuscar').addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(()=>document.getElementById('frmFiltro').submit(),400);});
document.querySelector('select[name="tipo"]').addEventListener('change',()=>document.getElementById('frmFiltro').submit());
document.querySelector('select[name="categoria"]').addEventListener('change',()=>document.getElementById('frmFiltro').submit());
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
