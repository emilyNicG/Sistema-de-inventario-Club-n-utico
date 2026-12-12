<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();

$pageTitle  = 'Productos';
$activeMenu = 'productos';
$pdo        = getDB();

$buscar    = trim($_GET['buscar']    ?? '');
$catFiltro = (int)($_GET['categoria'] ?? 0);
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = 50; // 50 productos por página
$offset    = ($pagina - 1) * $porPagina;

$where  = ['p.activo = 1'];
$params = [];

if ($buscar !== '') {
    $where[]  = '(p.nombre LIKE ? OR p.codigo LIKE ?)';
    $params[] = "%$buscar%";
    $params[] = "%$buscar%";
}
if ($catFiltro > 0) {
    $where[]  = 'p.id_categoria = ?';
    $params[] = $catFiltro;
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM productos p $whereSQL");
$stmtTotal->execute($params);
$total     = (int)$stmtTotal->fetchColumn();
$totalPags = max(1, (int)ceil($total / $porPagina));

$stmt = $pdo->prepare(
    "SELECT p.id_producto, p.codigo, p.nombre, p.stock_min, p.stock_max, p.es_entero,
            c.nombre AS categoria, u.simbolo AS unidad
     FROM productos p
     JOIN categorias c ON p.id_categoria = c.id_categoria
     JOIN unidades_medida u ON p.id_unidad = u.id_unidad
     $whereSQL ORDER BY c.nombre, p.nombre
     LIMIT $porPagina OFFSET $offset"
);
$stmt->execute($params);
$productos = $stmt->fetchAll();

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

<!-- Filtros — automáticos sin botón de filtrar -->
<div class="card" style="margin-bottom:16px;padding:14px 18px">
  <form method="GET" id="frmFiltro" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:2;min-width:240px">
      <div class="form-label">Buscar producto o código</div>
      <div style="position:relative">
        <i class="ti ti-search" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px"></i>
        <input type="text" name="buscar" id="inputBuscar" value="<?= htmlspecialchars($buscar) ?>"
               class="form-control" style="padding-left:36px" placeholder="Escribe para buscar...">
      </div>
    </div>
    <div style="min-width:160px">
      <div class="form-label">Categoría</div>
      <select name="categoria" id="selectCat" class="form-control">
        <option value="">Todas las categorías</option>
        <?php foreach ($categorias as $cat): ?>
          <option value="<?= $cat['id_categoria'] ?>" <?= $catFiltro==$cat['id_categoria']?'selected':'' ?>>
            <?= htmlspecialchars($cat['nombre']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($buscar || $catFiltro): ?>
    <div style="align-self:flex-end">
      <a href="index.php" class="btn btn-secondary">Borrar filtrado</a>
    </div>
    <?php endif; ?>
    <?php if (in_array(currentUser()['rol'], ['Administrador','Almacenero'])): ?>
    <div style="margin-left:auto;align-self:flex-end">
      <a href="crear.php" class="btn btn-primary"><i class="ti ti-plus"></i> Nuevo producto</a>
      <a href="importar.php" class="btn btn-secondary" style="background:#1a3d66;border-color:#1a3d66;color:#fff"><i class="ti ti-upload"></i> Importar Excel</a>
    </div>
    <?php endif; ?>
  </form>
</div>

<!-- Tabla -->
<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-box" style="color:var(--accent)"></i>
    <span class="card-title">Catálogo de productos</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> productos</span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Nombre del producto</th>
          <th>Categoría</th>
          <th>U/Medida</th>
          <th style="text-align:right">Stock mín.</th>
          <th style="text-align:right">Stock máx.</th>
          <th style="width:100px">Acciones</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($productos)): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--text-muted);padding:36px">
            <i class="ti ti-mood-empty" style="font-size:26px;display:block;margin-bottom:8px"></i>
            No se encontraron productos
          </td></tr>
        <?php endif; ?>
        <?php foreach ($productos as $p): ?>
        <tr>
          <td style="font-weight:500">
            <?php if ($buscar !== '') {
              echo preg_replace('/('.preg_quote(htmlspecialchars($buscar),'/').')/i','<mark style="background:#fff3cd;border-radius:2px;padding:0 2px">$1</mark>',htmlspecialchars($p['nombre']));
            } else { echo htmlspecialchars($p['nombre']); } ?>
          </td>
          <td><span class="pill pill-blue" style="font-size:10px"><?= htmlspecialchars($p['categoria']) ?></span></td>
          <td style="color:var(--text-muted)"><?= htmlspecialchars($p['unidad']) ?></td>
          <td style="text-align:right;color:var(--amber)"><?= number_format((float)$p['stock_min'],0) ?></td>
          <td style="text-align:right;color:var(--green)"><?= number_format((float)$p['stock_max'],0) ?></td>
          <td>
            <div style="display:flex;gap:4px">
              <?php if (in_array(currentUser()['rol'],['Administrador','Almacenero'])): ?>
              <a href="editar.php?id=<?= $p['id_producto'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Editar"><i class="ti ti-edit"></i></a>
              <?php endif; ?>
              <?php if (currentUser()['rol']==='Administrador'): ?>
              <a href="eliminar.php?id=<?= $p['id_producto'] ?>"
                 class="btn btn-sm btn-icon btn-danger"
                 data-confirm="¿Eliminar '<?= htmlspecialchars($p['nombre']) ?>'?"
                 title="Eliminar"><i class="ti ti-trash"></i></a>
              <?php endif; ?>
            </div>
          </td>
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
// Búsqueda automática al escribir
let timer;
document.getElementById('inputBuscar').addEventListener('input', function() {
  clearTimeout(timer);
  timer = setTimeout(() => document.getElementById('frmFiltro').submit(), 400);
});
// Filtro categoría automático
document.getElementById('selectCat').addEventListener('change', function() {
  document.getElementById('frmFiltro').submit();
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
