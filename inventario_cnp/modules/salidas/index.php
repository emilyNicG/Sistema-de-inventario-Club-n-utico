<?php
// modules/salidas/index.php — Listado de salidas
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
if ($_SESSION['rol'] === 'Consulta') { header('Location: ' . BASE_URL . '/index.php'); exit; }

$pageTitle  = 'Salidas';
$activeMenu = 'salidas';
$pdo        = getDB();

$buscar    = trim($_GET['buscar']    ?? '');
$catFiltro = (int)($_GET['categoria'] ?? 0);
$desde     = $_GET['desde'] ?? '';
$hasta     = $_GET['hasta'] ?? '';
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = 25;
$offset    = ($pagina - 1) * $porPagina;

$where  = ['s.activo = 1'];
$params = [];

if ($buscar !== '') {
    $where[]  = '(p.nombre LIKE ? OR p.codigo LIKE ? OR s.pedido_por LIKE ?)';
    $params[] = "%$buscar%"; $params[] = "%$buscar%"; $params[] = "%$buscar%";
}
if ($catFiltro > 0) { $where[] = 'c.id_categoria = ?'; $params[] = $catFiltro; }
if ($desde !== '')  { $where[] = 's.fecha >= ?'; $params[] = $desde; }
if ($hasta !== '')  { $where[] = 's.fecha <= ?'; $params[] = $hasta; }

$whereSQL  = 'WHERE ' . implode(' AND ', $where);
$stmtTotal = $pdo->prepare(
    "SELECT COUNT(*) FROM salidas s
     JOIN productos p ON s.id_producto=p.id_producto
     JOIN categorias c ON p.id_categoria=c.id_categoria
     $whereSQL"
);
$stmtTotal->execute($params);
$total     = (int)$stmtTotal->fetchColumn();
$totalPags = (int)ceil($total / $porPagina);

$stmt = $pdo->prepare(
    "SELECT s.id_salida, s.fecha, s.cantidad, s.pedido_por, s.uso,
            p.nombre AS producto, p.codigo,
            c.nombre AS categoria,
            u.simbolo AS unidad,
            us.usuario AS registrado_por
     FROM salidas s
     JOIN productos       p  ON s.id_producto    = p.id_producto
     JOIN categorias      c  ON p.id_categoria   = c.id_categoria
     JOIN unidades_medida u  ON p.id_unidad      = u.id_unidad
     LEFT JOIN usuarios   us ON s.registrado_por = us.id_usuario
     $whereSQL
     ORDER BY s.fecha DESC, s.id_salida DESC
     LIMIT $porPagina OFFSET $offset"
);
$stmt->execute($params);
$salidas = $stmt->fetchAll();

$categorias = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();

$msg = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-circle-check"></i> <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<!-- Toolbar -->
<div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;flex-wrap:wrap">
  <form method="GET" id="frmSal" style="display:flex;gap:8px;flex:1;flex-wrap:wrap">
    <div class="topbar-search" style="min-width:200px;flex:1">
      <i class="ti ti-search topbar-icon"></i>
      <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
             placeholder="Buscar producto, código o solicitante...">
    </div>
    <select name="categoria" class="form-control" style="width:150px">
      <option value="">Categorías</option>
      <?php foreach ($categorias as $cat): ?>
        <option value="<?= $cat['id_categoria'] ?>" <?= $catFiltro==$cat['id_categoria']?'selected':'' ?>>
          <?= htmlspecialchars($cat['nombre']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="form-control" style="width:140px">
    <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="form-control" style="width:140px">
    <button type="submit" class="btn btn-secondary"><i class="ti ti-filter"></i> Filtrar</button>
    <?php if ($buscar||$catFiltro||$desde||$hasta): ?>
      <a href="index.php" class="btn btn-secondary"><i class="ti ti-x"></i></a>
    <?php endif; ?>
  </form>
  <?php if (in_array($user['rol'],['Administrador','Almacenero'])): ?>
  <a href="crear.php" class="btn btn-primary"><i class="ti ti-plus"></i> Registrar salida</a>
  <?php endif; ?>
</div>

<!-- Tabla -->
<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-arrow-bar-up" style="color:var(--red)"></i>
    <span class="card-title">Registro de salidas</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> registro<?= $total!==1?'s':'' ?></span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Fecha</th>
          <th>Producto</th>
          <th>Categoría</th>
          <th style="text-align:right">Cantidad</th>
          <th>U/M</th>
          <th>Pedido por</th>
          <th>Uso / Destino</th>
          <?php if (in_array($user['rol'],['Administrador','Almacenero'])): ?>
          <th style="width:90px">Acciones</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($salidas)): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:32px">
            <i class="ti ti-mood-empty" style="font-size:24px;display:block;margin-bottom:8px"></i>
            No hay salidas registradas
          </td></tr>
        <?php endif; ?>
        <?php foreach ($salidas as $sal): ?>
        <tr>
          <td style="white-space:nowrap"><?= date('d/m/Y', strtotime($sal['fecha'])) ?></td>
          <td>
            <strong><?= htmlspecialchars($sal['producto']) ?></strong><br>
            <span class="code"><?= htmlspecialchars($sal['codigo']) ?></span>
          </td>
          <td><span class="pill pill-blue"><?= htmlspecialchars($sal['categoria']) ?></span></td>
          <td style="text-align:right;font-weight:600;color:var(--red)">
            −<?= number_format($sal['cantidad'],2) ?>
          </td>
          <td style="color:var(--text-muted);font-size:12px"><?= htmlspecialchars($sal['unidad']) ?></td>
          <td>
            <span style="font-size:12px;font-weight:500">
              <?= htmlspecialchars($sal['pedido_por'] ?? '—') ?>
            </span>
          </td>
          <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--text-muted);font-size:12px">
            <?= htmlspecialchars($sal['uso'] ?? '—') ?>
          </td>
          <?php if (in_array($user['rol'],['Administrador','Almacenero'])): ?>
          <td>
            <div style="display:flex;gap:4px">
              <a href="editar.php?id=<?= $sal['id_salida'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Editar">
                <i class="ti ti-edit"></i>
              </a>
              <?php if ($user['rol']==='Administrador'): ?>
              <a href="eliminar.php?id=<?= $sal['id_salida'] ?>"
                 class="btn btn-danger btn-sm btn-icon"
                 data-confirm="¿Eliminar esta salida? Se moverá a la papelera y el stock será ajustado."
                 title="Eliminar">
                <i class="ti ti-trash"></i>
              </a>
              <?php endif; ?>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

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
let timerS;
document.querySelectorAll('#frmSal select').forEach(s=>s.addEventListener('change',()=>document.getElementById('frmSal').submit()));
const inputS=document.querySelector('#frmSal input[type="text"],#frmSal input[name="buscar"]');
if(inputS) inputS.addEventListener('input',()=>{clearTimeout(timerS);timerS=setTimeout(()=>document.getElementById('frmSal').submit(),400);});
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
