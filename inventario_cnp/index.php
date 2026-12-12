<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pageTitle  = 'Dashboard';
$activeMenu = 'dashboard';
$pdo = getDB();

$stockSub = "(SELECT p.id_producto, p.codigo, p.nombre, c.nombre AS categoria, u.simbolo AS unidad_medida,
    COALESCE(p.stock_min,0) AS stock_min, COALESCE(p.stock_max,0) AS stock_max,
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

// ── KPIs ─────────────────────────────────────────────────────────────────
$totalProductos = $pdo->query("SELECT COUNT(*) FROM productos WHERE activo=1")->fetchColumn();
$totalConStock  = $pdo->query("SELECT COUNT(*) FROM $stockSub WHERE vs.stock_actual > 0")->fetchColumn();
$stockBajo      = $pdo->query("SELECT COUNT(*) FROM $stockSub WHERE vs.stock_actual > 0 AND vs.stock_actual <= ".STOCK_BAJO_LIMITE)->fetchColumn();
$sinStock       = $pdo->query("SELECT COUNT(*) FROM $stockSub WHERE vs.stock_actual = 0")->fetchColumn();

// ── ÚLTIMOS MOVIMIENTOS ───────────────────────────────────────────────────
$ultIngresos = $pdo->query(
    "SELECT i.fecha, p.nombre AS producto, c.nombre AS categoria, i.cantidad, u.simbolo AS unidad
     FROM ingresos i
     JOIN productos p ON i.id_producto=p.id_producto
     JOIN categorias c ON p.id_categoria=c.id_categoria
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     WHERE i.activo=1 ORDER BY i.fecha DESC, i.id_ingreso DESC LIMIT 3"
)->fetchAll();

$ultSalidas = $pdo->query(
    "SELECT s.fecha, p.nombre AS producto, c.nombre AS categoria, s.cantidad, u.simbolo AS unidad
     FROM salidas s
     JOIN productos p ON s.id_producto=p.id_producto
     JOIN categorias c ON p.id_categoria=c.id_categoria
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     WHERE s.activo=1 ORDER BY s.fecha DESC, s.id_salida DESC LIMIT 3"
)->fetchAll();

// ── STOCK POR CATEGORÍA ───────────────────────────────────────────────────
$stockCat = $pdo->query(
    "SELECT c.nombre AS categoria, COUNT(p.id_producto) AS total_productos,
            COALESCE(SUM(vs.stock_actual),0) AS total_stock,
            SUM(CASE WHEN vs.stock_actual=0 THEN 1 ELSE 0 END) AS sin_stock,
            SUM(CASE WHEN vs.stock_actual>0 AND vs.stock_actual<=".STOCK_BAJO_LIMITE." THEN 1 ELSE 0 END) AS bajo,
            COALESCE(SUM(vs.stock_min),0) AS total_min,
            COALESCE(SUM(vs.stock_max),0) AS total_max
     FROM categorias c
     LEFT JOIN productos p ON p.id_categoria=c.id_categoria AND p.activo=1
     LEFT JOIN $stockSub ON vs.id_producto=p.id_producto
     GROUP BY c.id_categoria, c.nombre ORDER BY total_productos DESC"
)->fetchAll();

// ── ALERTAS STOCK BAJO ────────────────────────────────────────────────────
$alertas = $pdo->query(
    "SELECT * FROM $stockSub
     WHERE vs.stock_actual <= ".STOCK_BAJO_LIMITE." AND vs.stock_actual > 0
     ORDER BY vs.stock_actual ASC LIMIT 6"
)->fetchAll();

// ── PREDICCIÓN ML (Regresión Lineal en PHP) ───────────────────────────────
// Top 8 productos con más movimiento en salidas (últimos 6 meses)
$fechaCorte = date('Y-m-d', strtotime('-6 months'));
$topProductos = $pdo->prepare(
    "SELECT p.id_producto, p.nombre, c.nombre AS categoria, u.simbolo AS unidad,
            SUM(s.cantidad) AS total_salidas_6m,
            COUNT(s.id_salida) AS num_movimientos
     FROM salidas s
     JOIN productos p ON s.id_producto=p.id_producto
     JOIN categorias c ON p.id_categoria=c.id_categoria
     JOIN unidades_medida u ON p.id_unidad=u.id_unidad
     WHERE s.activo=1 AND s.fecha >= ?
     GROUP BY p.id_producto, p.nombre, c.nombre, u.simbolo
     ORDER BY total_salidas_6m DESC
     LIMIT 8"
);
$topProductos->execute([$fechaCorte]);
$topProductos = $topProductos->fetchAll();

// Para cada producto top, obtener salidas mes a mes y calcular regresión lineal
$predicciones = [];
foreach ($topProductos as $prod) {
    // Obtener salidas por mes (últimos 6 meses)
    $stmtMeses = $pdo->prepare(
        "SELECT DATE_FORMAT(fecha,'%Y-%m') AS mes, SUM(cantidad) AS total
         FROM salidas
         WHERE id_producto=? AND activo=1 AND fecha >= ?
         GROUP BY DATE_FORMAT(fecha,'%Y-%m')
         ORDER BY mes ASC"
    );
    $stmtMeses->execute([$prod['id_producto'], $fechaCorte]);
    $meses = $stmtMeses->fetchAll();

    if (count($meses) < 2) continue; // necesitamos al menos 2 puntos

    // Regresión lineal simple: y = a + b*x
    $n  = count($meses);
    $xs = range(1, $n);
    $ys = array_column($meses, 'total');

    $sumX  = array_sum($xs);
    $sumY  = array_sum($ys);
    $sumXY = 0; $sumX2 = 0;
    for ($i = 0; $i < $n; $i++) {
        $sumXY += $xs[$i] * $ys[$i];
        $sumX2 += $xs[$i] * $xs[$i];
    }

    $denom = ($n * $sumX2 - $sumX * $sumX);
    if ($denom == 0) continue;

    $b = ($n * $sumXY - $sumX * $sumY) / $denom;
    $a = ($sumY - $b * $sumX) / $n;

    // Predecir el próximo mes
    $prediccion = max(0, round($a + $b * ($n + 1)));

    // Stock actual
    $stockAct = (float)$pdo->prepare(
        "SELECT COALESCE(ini.s,0)+COALESCE(ing.s,0)-COALESCE(sal.s,0)
         FROM (SELECT 1) x
         LEFT JOIN (SELECT SUM(stock) AS s FROM inventario_inicial WHERE id_producto=?) ini ON 1=1
         LEFT JOIN (SELECT SUM(cantidad) AS s FROM ingresos WHERE id_producto=? AND activo=1) ing ON 1=1
         LEFT JOIN (SELECT SUM(cantidad) AS s FROM salidas WHERE id_producto=? AND activo=1) sal ON 1=1"
    )->execute([$prod['id_producto'],$prod['id_producto'],$prod['id_producto']]) ? 0 : 0;

    // Calcular stock actual con una query más simple
    $sq = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN tipo='ini' THEN cant ELSE 0 END),0)
              + COALESCE(SUM(CASE WHEN tipo='ing' THEN cant ELSE 0 END),0)
              - COALESCE(SUM(CASE WHEN tipo='sal' THEN cant ELSE 0 END),0) AS stock
         FROM (
           SELECT 'ini' AS tipo, stock AS cant FROM inventario_inicial WHERE id_producto=?
           UNION ALL
           SELECT 'ing', cantidad FROM ingresos WHERE id_producto=? AND activo=1
           UNION ALL
           SELECT 'sal', cantidad FROM salidas WHERE id_producto=? AND activo=1
         ) t"
    );
    $sq->execute([$prod['id_producto'],$prod['id_producto'],$prod['id_producto']]);
    $stockAct = (float)($sq->fetchColumn() ?? 0);

    // Tendencia
    $tendencia = $b > 0.5 ? 'sube' : ($b < -0.5 ? 'baja' : 'estable');

    // Alerta si stock actual < predicción
    $alerta = $stockAct < $prediccion;

    $predicciones[] = [
        'nombre'     => $prod['nombre'],
        'categoria'  => $prod['categoria'],
        'unidad'     => $prod['unidad'],
        'stock_act'  => $stockAct,
        'prediccion' => $prediccion,
        'tendencia'  => $tendencia,
        'alerta'     => $alerta,
        'meses'      => $meses,
        'b'          => round($b, 2),
    ];
}

// Ordenar: alertas primero
usort($predicciones, fn($a,$b) => $b['alerta'] <=> $a['alerta']);

include __DIR__ . '/includes/header.php';
?>

<!-- ═══════════════════ KPIs ═══════════════════ -->
<div class="kpi-row" style="margin-bottom:20px">
  <div class="kpi fade-up" style="--kpi-color:#2e7fc1">
    <div class="kpi-label">Productos registrados</div>
    <div class="kpi-value"><?= number_format($totalProductos) ?></div>
    <div class="kpi-sub">en el catálogo activo</div>
  </div>
  <div class="kpi fade-up" style="--kpi-color:#1a9e6e;animation-delay:.06s">
    <div class="kpi-label">Productos con stock</div>
    <div class="kpi-value"><?= number_format($totalConStock) ?></div>
    <div class="kpi-sub" style="color:var(--green)">stock actual &gt; 0</div>
  </div>
  <div class="kpi fade-up" style="--kpi-color:#c47c1a;animation-delay:.12s">
    <div class="kpi-label">Stock bajo (≤ <?= STOCK_BAJO_LIMITE ?>)</div>
    <div class="kpi-value"><?= number_format($stockBajo) ?></div>
    <div class="kpi-sub" style="color:var(--amber)">requieren atención</div>
  </div>
  <div class="kpi fade-up" style="--kpi-color:#d63b3b;animation-delay:.18s">
    <div class="kpi-label">Sin stock</div>
    <div class="kpi-value"><?= number_format($sinStock) ?></div>
    <div class="kpi-sub" style="color:var(--red)">stock = 0</div>
  </div>
</div>

<!-- ═══════════════════ CATEGORÍAS + MOVIMIENTOS ═══════════════════ -->
<div class="grid-2" style="margin-bottom:20px">

  <!-- Stock por categoría con stock mín/máx -->
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-list-details" style="color:var(--accent)"></i>
      <span class="card-title">Stock por categoría</span>
      <div class="card-spacer"></div>
      <a href="modules/stock/index.php" class="card-action">Ver todo →</a>
    </div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr><th>Categoría</th><th>Productos</th><th style="text-align:right">Stock mín.</th><th style="text-align:right">Stock máx.</th><th>Estado</th></tr>
        </thead>
        <tbody>
          <?php foreach ($stockCat as $cat): ?>
          <tr>
            <td><strong><?= htmlspecialchars($cat['categoria']) ?></strong></td>
            <td style="color:var(--text-muted)"><?= $cat['total_productos'] ?></td>
            <td style="text-align:right;color:var(--amber)"><?= number_format((float)$cat['total_min'],0) ?></td>
            <td style="text-align:right;color:var(--green)"><?= number_format((float)$cat['total_max'],0) ?></td>
            <td>
              <?php if ($cat['sin_stock'] > 0): ?>
                <span class="pill pill-red"><?= $cat['sin_stock'] ?> sin stock</span>
              <?php elseif ($cat['bajo'] > 0): ?>
                <span class="pill pill-amber"><?= $cat['bajo'] ?> bajo stock</span>
              <?php else: ?>
                <span class="pill pill-green">Con stock</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Últimos 3 ingresos + últimas 3 salidas -->
  <div class="card fade-up" style="animation-delay:.08s">
    <div class="card-header">
      <i class="ti ti-activity" style="color:var(--accent)"></i>
      <span class="card-title">Movimientos recientes</span>
      <div class="card-spacer"></div>
      <a href="modules/ingresos/index.php" class="card-action">Ver todo →</a>
    </div>
    <!-- Ingresos -->
    <div style="padding:8px 18px 2px;font-size:10px;font-weight:700;color:var(--green);text-transform:uppercase;letter-spacing:.8px">
      <i class="ti ti-arrow-bar-to-down" style="font-size:12px"></i> Últimos ingresos
    </div>
    <?php foreach ($ultIngresos as $mov): ?>
    <div style="display:flex;align-items:center;gap:10px;padding:7px 18px;border-bottom:1px solid var(--border)">
      <div style="width:26px;height:26px;border-radius:7px;background:var(--green-bg);color:var(--green);display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:12px">
        <i class="ti ti-arrow-bar-to-down"></i>
      </div>
      <div style="flex:1;min-width:0">
        <div style="font-size:12px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($mov['producto']) ?></div>
        <div style="font-size:10px;color:var(--text-muted)"><?= htmlspecialchars($mov['categoria']) ?> · <?= date('d/m/Y',strtotime($mov['fecha'])) ?></div>
      </div>
      <div style="font-size:13px;font-weight:700;color:var(--green);white-space:nowrap">+<?= number_format((float)$mov['cantidad'],0) ?> <?= htmlspecialchars($mov['unidad']) ?></div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($ultIngresos)): ?>
      <div style="padding:10px 18px;font-size:12px;color:var(--text-muted)">Sin ingresos registrados</div>
    <?php endif; ?>
    <!-- Salidas -->
    <div style="padding:10px 18px 2px;font-size:10px;font-weight:700;color:var(--red);text-transform:uppercase;letter-spacing:.8px;border-top:1px solid var(--border);margin-top:4px">
      <i class="ti ti-arrow-bar-up" style="font-size:12px"></i> Últimas salidas
    </div>
    <?php foreach ($ultSalidas as $mov): ?>
    <div style="display:flex;align-items:center;gap:10px;padding:7px 18px;border-bottom:1px solid var(--border)">
      <div style="width:26px;height:26px;border-radius:7px;background:var(--red-bg);color:var(--red);display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:12px">
        <i class="ti ti-arrow-bar-up"></i>
      </div>
      <div style="flex:1;min-width:0">
        <div style="font-size:12px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($mov['producto']) ?></div>
        <div style="font-size:10px;color:var(--text-muted)"><?= htmlspecialchars($mov['categoria']) ?> · <?= date('d/m/Y',strtotime($mov['fecha'])) ?></div>
      </div>
      <div style="font-size:13px;font-weight:700;color:var(--red);white-space:nowrap">-<?= number_format((float)$mov['cantidad'],0) ?> <?= htmlspecialchars($mov['unidad']) ?></div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($ultSalidas)): ?>
      <div style="padding:10px 18px;font-size:12px;color:var(--text-muted)">Sin salidas registradas</div>
    <?php endif; ?>
  </div>
</div>

<!-- ═══════════════════ ALERTAS STOCK BAJO ═══════════════════ -->
<?php if (!empty($alertas)): ?>
<div class="card fade-up" style="margin-bottom:20px;animation-delay:.12s">
  <div class="card-header">
    <i class="ti ti-alert-triangle" style="color:var(--amber)"></i>
    <span class="card-title">Alertas de stock bajo</span>
    <div class="card-spacer"></div>
    <a href="modules/stock/index.php?estado=bajo" class="card-action">Ver todos →</a>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead><tr><th>Producto registrado</th><th>Categoría</th><th style="text-align:right">Stock actual</th><th>U/Medida</th></tr></thead>
      <tbody>
        <?php foreach ($alertas as $a): ?>
        <tr>
          <td style="font-weight:500"><?= htmlspecialchars($a['nombre']) ?></td>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($a['categoria']) ?></span></td>
          <td style="text-align:right">
            <span class="pill <?= (float)$a['stock_actual']==0?'pill-red':'pill-amber' ?>">
              <?= number_format((float)$a['stock_actual'],2) ?>
            </span>
          </td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($a['unidad_medida']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- ═══════════════════ PREDICCIÓN ML ═══════════════════ -->
<?php if (!empty($predicciones)): ?>
<div class="card fade-up" style="animation-delay:.18s">
  <div class="card-header">
    <i class="ti ti-brain" style="color:#7c3aed"></i>
    <span class="card-title" style="color:#7c3aed">Predicción de demanda — Machine Learning</span>
    <div class="card-spacer"></div>
    <span style="font-size:11px;color:var(--text-muted);background:var(--surface2);padding:3px 8px;border-radius:20px;border:1px solid var(--border)">
      Regresión lineal · últimos 6 meses
    </span>
  </div>
  <div style="padding:10px 18px 6px;font-size:12px;color:var(--text-muted);border-bottom:1px solid var(--border);background:linear-gradient(135deg,rgba(124,58,237,.04),transparent)">
    <i class="ti ti-info-circle" style="color:#7c3aed"></i>
    Proyección del consumo estimado para el <strong>próximo mes</strong> basado en el historial de salidas de los 8 productos con mayor movimiento.
    <span style="color:#d63b3b;font-weight:500"> ⚠ Alerta</span> cuando el stock actual no cubrirá la demanda proyectada.
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Producto</th>
          <th>Categoría</th>
          <th style="text-align:right">Stock actual</th>
          <th style="text-align:right">Demanda estimada</th>
          <th style="text-align:center">Tendencia</th>
          <th style="text-align:center">Estado</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($predicciones as $p): ?>
        <tr style="<?= $p['alerta'] ? 'background:rgba(214,59,59,.04)' : '' ?>">
          <td style="font-weight:500;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($p['nombre']) ?>
          </td>
          <td>
            <span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($p['categoria']) ?></span>
          </td>
          <td style="text-align:right;font-weight:700;color:<?= $p['stock_act']>0?'var(--green)':'var(--red)' ?>">
            <?= number_format($p['stock_act'],0) ?> <span style="font-size:10px;color:var(--text-muted)"><?= htmlspecialchars($p['unidad']) ?></span>
          </td>
          <td style="text-align:right;font-weight:700;color:#7c3aed">
            <?= number_format($p['prediccion'],0) ?> <span style="font-size:10px;color:var(--text-muted)"><?= htmlspecialchars($p['unidad']) ?></span>
          </td>
          <td style="text-align:center">
            <?php if ($p['tendencia']==='sube'): ?>
              <span style="color:var(--green);font-size:13px" title="Consumo en aumento"><i class="ti ti-trending-up"></i> Sube</span>
            <?php elseif ($p['tendencia']==='baja'): ?>
              <span style="color:var(--red);font-size:13px" title="Consumo en descenso"><i class="ti ti-trending-down"></i> Baja</span>
            <?php else: ?>
              <span style="color:var(--text-muted);font-size:13px" title="Consumo estable"><i class="ti ti-minus"></i> Estable</span>
            <?php endif; ?>
          </td>
          <td style="text-align:center">
            <?php if ($p['alerta']): ?>
              <span class="pill pill-red" style="font-size:10px"><i class="ti ti-alert-circle"></i> Comprar pronto</span>
            <?php else: ?>
              <span class="pill pill-green" style="font-size:10px"><i class="ti ti-circle-check"></i> Suficiente</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="padding:10px 18px;border-top:1px solid var(--border);font-size:11px;color:var(--text-muted);display:flex;align-items:center;gap:6px">
    <i class="ti ti-brain" style="color:#7c3aed;font-size:14px"></i>
    Modelo: Regresión Lineal Simple (PHP) ·
    <span style="color:#d63b3b"><i class="ti ti-alert-circle"></i> Comprar pronto</span> = stock actual menor a la demanda proyectada del próximo mes
  </div>
</div>
<?php else: ?>
<div class="card fade-up" style="padding:24px 18px;text-align:center;animation-delay:.18s">
  <i class="ti ti-brain" style="font-size:32px;color:#7c3aed;display:block;margin-bottom:10px"></i>
  <div style="font-size:14px;font-weight:600;color:#7c3aed;margin-bottom:6px">Predicción de demanda — Machine Learning</div>
  <div style="font-size:13px;color:var(--text-muted)">Se necesitan al menos 2 meses de historial de salidas para generar predicciones.</div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
