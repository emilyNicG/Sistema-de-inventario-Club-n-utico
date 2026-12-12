<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pageTitle  = 'Papelera';
$activeMenu = 'papelera';
$pdo        = getDB();

// Restaurar sin stored procedures
if (isset($_GET['restaurar'])) {
    $idPapelera = (int)$_GET['restaurar'];
    $user       = currentUser();

    $stmt = $pdo->prepare("SELECT * FROM papelera WHERE id_papelera=? AND restaurado=0");
    $stmt->execute([$idPapelera]);
    $item = $stmt->fetch();

    if ($item) {
        $tabla = $item['tabla_origen'];
        $idReg = $item['id_registro'];

        if ($tabla === 'ingresos') {
            $pdo->prepare("UPDATE ingresos SET activo=1 WHERE id_ingreso=?")->execute([$idReg]);
        } elseif ($tabla === 'salidas') {
            $pdo->prepare("UPDATE salidas SET activo=1 WHERE id_salida=?")->execute([$idReg]);
        } elseif ($tabla === 'productos') {
            $pdo->prepare("UPDATE productos SET activo=1 WHERE id_producto=?")->execute([$idReg]);
        }

        $pdo->prepare(
            "UPDATE papelera SET restaurado=1, restaurado_por=?, restaurado_en=NOW() WHERE id_papelera=?"
        )->execute([$user['id'], $idPapelera]);

        registrarAuditoria($tabla, $idReg, 'UPDATE', 'activo (restaurado)', '0', '1');
        $_SESSION['msg'] = ['tipo'=>'success', 'texto'=>'Registro restaurado correctamente.'];
    } else {
        $_SESSION['msg'] = ['tipo'=>'danger', 'texto'=>'No se pudo restaurar el registro.'];
    }

    header('Location: index.php');
    exit;
}

$tablaFiltro = trim($_GET['tabla']  ?? '');
$soloActivos = ($_GET['estado']     ?? 'pendiente') === 'pendiente';
$pagina      = max(1, (int)($_GET['pagina'] ?? 1));
$porPag      = 25;
$offset      = ($pagina - 1) * $porPag;

$where  = $soloActivos ? ['p.restaurado = 0'] : ['1=1'];
$params = [];
if ($tablaFiltro !== '') { $where[] = 'p.tabla_origen = ?'; $params[] = $tablaFiltro; }

$whereSQL = 'WHERE ' . implode(' AND ', $where);
$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM papelera p $whereSQL");
$stmtTotal->execute($params);
$total     = (int)$stmtTotal->fetchColumn();
$totalPags = (int)ceil($total / $porPag);

$stmt = $pdo->prepare(
    "SELECT p.*, u1.usuario AS eliminado_por_user, u2.usuario AS restaurado_por_user
     FROM papelera p
     LEFT JOIN usuarios u1 ON p.eliminado_por  = u1.id_usuario
     LEFT JOIN usuarios u2 ON p.restaurado_por = u2.id_usuario
     $whereSQL ORDER BY p.eliminado_en DESC LIMIT $porPag OFFSET $offset"
);
$stmt->execute($params);
$items = $stmt->fetchAll();

$tablas      = $pdo->query("SELECT DISTINCT tabla_origen FROM papelera ORDER BY tabla_origen")->fetchAll(PDO::FETCH_COLUMN);
$pendientes  = $pdo->query("SELECT COUNT(*) FROM papelera WHERE restaurado=0")->fetchColumn();
$restaurados = $pdo->query("SELECT COUNT(*) FROM papelera WHERE restaurado=1")->fetchColumn();

$msg = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-<?= $msg['tipo']==='success'?'circle-check':'alert-circle' ?>"></i>
    <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<div style="display:flex;gap:14px;margin-bottom:20px;flex-wrap:wrap">
  <div class="card" style="flex:1;padding:16px 20px;display:flex;align-items:center;gap:14px">
    <div style="width:40px;height:40px;background:var(--red-bg);border-radius:10px;display:flex;align-items:center;justify-content:center">
      <i class="ti ti-trash" style="font-size:20px;color:var(--red)"></i>
    </div>
    <div>
      <div style="font-size:22px;font-weight:600"><?= $pendientes ?></div>
      <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px">Pendientes de restaurar</div>
    </div>
  </div>
  <div class="card" style="flex:1;padding:16px 20px;display:flex;align-items:center;gap:14px">
    <div style="width:40px;height:40px;background:var(--green-bg);border-radius:10px;display:flex;align-items:center;justify-content:center">
      <i class="ti ti-restore" style="font-size:20px;color:var(--green)"></i>
    </div>
    <div>
      <div style="font-size:22px;font-weight:600"><?= $restaurados ?></div>
      <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px">Ya restaurados</div>
    </div>
  </div>
</div>

<div style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;align-items:flex-end">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap">
    <div>
      <div class="form-label">Tabla</div>
      <select name="tabla" class="form-control" style="width:150px">
        <option value="">Todas</option>
        <?php foreach ($tablas as $t): ?>
          <option value="<?= htmlspecialchars($t) ?>" <?= $tablaFiltro===$t?'selected':'' ?>><?= htmlspecialchars($t) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <input type="hidden" name="estado" value="<?= $soloActivos?'pendiente':'todos' ?>">
    <div style="align-self:flex-end">
      <button type="submit" class="btn btn-secondary"><i class="ti ti-filter"></i> Filtrar</button>
    </div>
  </form>
  <div style="margin-left:auto;display:flex;gap:8px">
    <a href="?estado=pendiente&tabla=<?= urlencode($tablaFiltro) ?>" class="btn btn-sm <?= $soloActivos?'btn-primary':'btn-secondary' ?>">Solo pendientes</a>
    <a href="?estado=todos&tabla=<?= urlencode($tablaFiltro) ?>" class="btn btn-sm <?= !$soloActivos?'btn-primary':'btn-secondary' ?>">Ver todos</a>
  </div>
</div>

<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-trash" style="color:var(--red)"></i>
    <span class="card-title">Registros eliminados</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> registro<?= $total!==1?'s':'' ?></span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead><tr>
        <th>Tabla</th>
        <th>Producto / Nombre</th>
        <th>Eliminado por</th>
        <th>Fecha</th>
        <th>Hora</th>
        <th>Estado → Acción</th>
      </tr></thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:32px">
            <i class="ti ti-mood-happy" style="font-size:28px;display:block;margin-bottom:8px"></i>
            La papelera está vacía
          </td></tr>
        <?php endif; ?>
        <?php foreach ($items as $item):
          $datos   = json_decode($item['datos_json'], true);
          $resumen = $datos['nombre'] ?? $datos['codigo'] ?? "ID #{$item['id_registro']}";
          if (isset($datos['id_producto']) && isset($datos['cantidad'])) {
              $resumen = "Cantidad: {$datos['cantidad']} · Fecha: {$datos['fecha']}";
          }
        ?>
        <tr style="<?= $item['restaurado']?'opacity:.55':'' ?>">
          <td><span class="code"><?= htmlspecialchars($item['tabla_origen']) ?></span></td>
          
          <td style="max-width:200px">
            <div style="font-size:12px;font-weight:500"><?= htmlspecialchars($resumen) ?></div>
            <button onclick="toggleJson(<?= $item['id_papelera'] ?>)" style="background:none;border:none;color:var(--accent);font-size:11px;cursor:pointer;padding:0;margin-top:2px">Ver datos ↓</button>
            <pre id="json-<?= $item['id_papelera'] ?>" style="display:none;margin-top:6px;font-size:10px;background:var(--bg);padding:8px;border-radius:6px;overflow-x:auto;max-width:300px"><?= htmlspecialchars(json_encode($datos, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
          </td>
          <td style="font-size:12px"><?= htmlspecialchars($item['eliminado_por_user'] ?? '—') ?></td>
          <td style="font-size:12px"><?= date('d/m/Y', strtotime($item['eliminado_en'])) ?></td>
          <td style="font-size:12px"><?= date('H:i', strtotime($item['eliminado_en'])) ?></td>
          <td>
            <?php if ($item['restaurado']): ?>
              <span class="pill pill-green" style="font-size:10px">Restaurado</span>
              <div style="font-size:10px;color:var(--text-muted);margin-top:2px">
                por <?= htmlspecialchars($item['restaurado_por_user'] ?? '—') ?><br>
                <?= date('d/m/Y H:i', strtotime($item['restaurado_en'])) ?>
              </div>
            <?php else: ?>
              
            <?php endif; ?>
          </td>
          <td>
            <?php if (!$item['restaurado']): ?>
              <a href="?restaurar=<?= $item['id_papelera'] ?>" class="btn btn-secondary btn-sm"
                 data-confirm="¿Restaurar este registro? Volverá a estar activo en el sistema.">
                <i class="ti ti-restore"></i> Restaurar
              </a>
            <?php else: ?>
              <span style="font-size:11px;color:var(--text-muted)">—</span>
            <?php endif; ?>
          </td>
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
function toggleJson(id) {
  const el = document.getElementById('json-' + id);
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
