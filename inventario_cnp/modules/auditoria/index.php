<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pageTitle  = 'Auditoría';
$activeMenu = 'auditoria';
$pdo        = getDB();

$filtroAccion = trim($_GET['accion']  ?? '');
$filtroTabla  = trim($_GET['tabla']   ?? '');
$buscar       = trim($_GET['buscar']  ?? '');
$desde        = $_GET['desde']        ?? '';
$hasta        = $_GET['hasta']        ?? '';
$pagina       = max(1, (int)($_GET['pagina'] ?? 1));
$porPag       = 30;
$offset       = ($pagina - 1) * $porPag;

$where  = ['1=1'];
$params = [];

if ($filtroAccion !== '') { $where[] = 'a.accion = ?';            $params[] = $filtroAccion; }
if ($filtroTabla  !== '') { $where[] = 'a.tabla_afectada = ?';    $params[] = $filtroTabla; }
if ($desde        !== '') { $where[] = 'DATE(a.fecha_hora) >= ?'; $params[] = $desde; }
if ($hasta        !== '') { $where[] = 'DATE(a.fecha_hora) <= ?'; $params[] = $hasta; }
if ($buscar       !== '') {
    $where[]  = '(u.usuario LIKE ? OR a.valor_nuevo LIKE ? OR a.valor_anterior LIKE ?)';
    $params[] = "%$buscar%"; $params[] = "%$buscar%"; $params[] = "%$buscar%";
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM auditoria a LEFT JOIN usuarios u ON a.id_usuario=u.id_usuario $whereSQL");
$stmtTotal->execute($params);
$total     = (int)$stmtTotal->fetchColumn();
$totalPags = max(1,(int)ceil($total/$porPag));

$stmt = $pdo->prepare(
    "SELECT a.id_auditoria, a.tabla_afectada, a.id_registro, a.accion,
            a.campo_modificado, a.valor_anterior, a.valor_nuevo,
            a.fecha_hora, u.usuario
     FROM auditoria a
     LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
     $whereSQL
     ORDER BY a.fecha_hora DESC
     LIMIT $porPag OFFSET $offset"
);
$stmt->execute($params);
$registros = $stmt->fetchAll();

// Get product/record names
$nombres = [];
foreach ($registros as $r) {
    $key = $r['tabla_afectada'] . '_' . $r['id_registro'];
    if (isset($nombres[$key])) continue;
    $nombre = null;
    switch ($r['tabla_afectada']) {
        case 'productos':
            $s = $pdo->prepare("SELECT nombre FROM productos WHERE id_producto=?");
            $s->execute([$r['id_registro']]); $nombre = $s->fetchColumn(); break;
        case 'ingresos':
            $s = $pdo->prepare("SELECT p.nombre FROM ingresos i JOIN productos p ON i.id_producto=p.id_producto WHERE i.id_ingreso=?");
            $s->execute([$r['id_registro']]); $nombre = $s->fetchColumn(); break;
        case 'salidas':
            $s = $pdo->prepare("SELECT p.nombre FROM salidas s JOIN productos p ON s.id_producto=p.id_producto WHERE s.id_salida=?");
            $s->execute([$r['id_registro']]); $nombre = $s->fetchColumn(); break;
        case 'usuarios':
            $s = $pdo->prepare("SELECT usuario FROM usuarios WHERE id_usuario=?");
            $s->execute([$r['id_registro']]); $nombre = $s->fetchColumn(); break;
        case 'inventario_inicial':
            $s = $pdo->prepare("SELECT p.nombre FROM inventario_inicial ii JOIN productos p ON ii.id_producto=p.id_producto WHERE ii.id_inv_inicial=?");
            $s->execute([$r['id_registro']]); $nombre = $s->fetchColumn(); break;
    }
    $nombres[$key] = $nombre ?: ('Registro #' . $r['id_registro']);
}

$tablas    = $pdo->query("SELECT DISTINCT tabla_afectada FROM auditoria ORDER BY tabla_afectada")->fetchAll(PDO::FETCH_COLUMN);
$total_h   = $pdo->query("SELECT COUNT(*) FROM auditoria")->fetchColumn();
$qs        = http_build_query(array_filter(['buscar'=>$buscar,'accion'=>$filtroAccion,'tabla'=>$filtroTabla,'desde'=>$desde,'hasta'=>$hasta]));

include __DIR__ . '/../../includes/header.php';
?>

<!-- Filtros -->
<div class="card" style="margin-bottom:16px;padding:14px 18px">
  <form method="GET" id="frmAudit" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:2;min-width:200px">
      <div class="form-label">Buscar usuario o valor</div>
      <div style="position:relative">
        <i class="ti ti-search" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px"></i>
        <input type="text" name="buscar" id="inputBuscar" value="<?= htmlspecialchars($buscar) ?>"
               class="form-control" style="padding-left:36px" placeholder="Usuario, producto, valor...">
      </div>
    </div>
    <div style="min-width:130px">
      <div class="form-label">Acción</div>
      <select name="accion" class="form-control">
        <option value="">Todas las acciones</option>
        <option value="INSERT" <?= $filtroAccion==='INSERT'?'selected':'' ?>>Agregó</option>
        <option value="UPDATE" <?= $filtroAccion==='UPDATE'?'selected':'' ?>>Editó</option>
        <option value="DELETE" <?= $filtroAccion==='DELETE'?'selected':'' ?>>Eliminó</option>
      </select>
    </div>
    <div style="min-width:130px">
      <div class="form-label">Módulo</div>
      <select name="tabla" class="form-control">
        <option value="">Todos los módulos</option>
        <?php foreach ($tablas as $t): ?>
          <option value="<?= htmlspecialchars($t) ?>" <?= $filtroTabla===$t?'selected':'' ?>>
            <?= htmlspecialchars($t) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><div class="form-label">Desde</div><input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="form-control" style="width:138px"></div>
    <div><div class="form-label">Hasta</div><input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="form-control" style="width:138px"></div>
    <?php if ($buscar||$filtroAccion||$filtroTabla||$desde||$hasta): ?>
      <div style="align-self:flex-end"><a href="index.php" class="btn btn-secondary">Borrar filtrado</a></div>
    <?php endif; ?>
  </form>
</div>

<!-- Tabla -->
<div class="card fade-up">
  <div class="card-header">
    <i class="ti ti-history" style="color:var(--accent)"></i>
    <span class="card-title">Historial de auditoría</span>
    <div class="card-spacer"></div>
    <span style="font-size:12px;color:var(--text-muted)"><?= number_format($total) ?> de <?= number_format($total_h) ?> registros</span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Fecha</th>
          <th>Hora</th>
          <th>Usuario</th>
          <th>Acción</th>
          <th>Módulo</th>
          <th>Producto / Registro</th>
          <th>Campo editado</th>
          <th>Dato anterior</th>
          <th>Dato nuevo</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($registros)): ?>
          <tr><td colspan="9" style="text-align:center;color:var(--text-muted);padding:36px">
            <i class="ti ti-history" style="font-size:28px;display:block;margin-bottom:8px"></i>
            No hay registros de auditoría
          </td></tr>
        <?php endif; ?>
        <?php foreach ($registros as $r):
          $accionColor = match($r['accion']) {
            'INSERT' => 'pill-green',
            'UPDATE' => 'pill-amber',
            'DELETE' => 'pill-red',
            default  => 'pill-blue'
          };
          $accionLabel = match($r['accion']) {
            'INSERT' => 'Agregó',
            'UPDATE' => 'Editó',
            'DELETE' => 'Eliminó',
            default  => $r['accion']
          };
          $key    = $r['tabla_afectada'] . '_' . $r['id_registro'];
          $nombre = $nombres[$key] ?? ('Registro #' . $r['id_registro']);
          
          // Clean valor_nuevo - if it looks like a datetime don't show it for login
          $valNuevo = $r['valor_nuevo'] ?? '—';
          $valAntes = $r['valor_anterior'] ?? '—';
          if ($r['campo_modificado'] === 'login') {
              $valNuevo = 'Sesión iniciada';
              $valAntes = '—';
          }
        ?>
        <tr>
          <td style="font-size:12px;white-space:nowrap"><?= date('d/m/Y', strtotime($r['fecha_hora'])) ?></td>
          <td style="font-size:12px;white-space:nowrap;color:var(--text-muted)"><?= date('H:i:s', strtotime($r['fecha_hora'])) ?></td>
          <td style="font-size:12px;font-weight:500"><?= htmlspecialchars($r['usuario'] ?? '—') ?></td>
          <td><span class="pill <?= $accionColor ?>" style="font-size:11px"><?= $accionLabel ?></span></td>
          <td><span class="code" style="font-size:10px"><?= htmlspecialchars($r['tabla_afectada']) ?></span></td>
          <td style="font-size:12px;font-weight:500;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($nombre) ?>
          </td>
          <td style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($r['campo_modificado'] ?? '—') ?></td>
          <td style="font-size:11px;color:var(--red);max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($valAntes) ?>
          </td>
          <td style="font-size:11px;color:var(--green);max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($valNuevo) ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPags > 1): ?>
  <div style="padding:14px 18px;border-top:1px solid var(--border);display:flex;gap:5px;align-items:center;flex-wrap:wrap">
    <?php if ($pagina > 1): ?>
      <a href="?pagina=1&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Primera">«</a>
    <?php endif; ?>
    <?php if ($pagina > 10): ?>
      <a href="?pagina=<?= max(1,$pagina-10) ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" style="font-size:11px" title="-10 páginas">-10</a>
    <?php endif; ?>
    <?php if ($pagina > 1): ?>
      <a href="?pagina=<?= $pagina-1 ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Anterior">‹</a>
    <?php endif; ?>
    <span style="font-size:13px;padding:0 8px">Pág. <strong><?= $pagina ?></strong> / <strong><?= $totalPags ?></strong></span>
    <?php if ($pagina < $totalPags): ?>
      <a href="?pagina=<?= $pagina+1 ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Siguiente">›</a>
    <?php endif; ?>
    <?php if ($pagina + 10 <= $totalPags): ?>
      <a href="?pagina=<?= min($totalPags,$pagina+10) ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" style="font-size:11px" title="+10 páginas">+10</a>
    <?php endif; ?>
    <?php if ($pagina < $totalPags): ?>
      <a href="?pagina=<?= $totalPags ?>&<?= $qs ?>" class="btn btn-secondary btn-sm" title="Última">»</a>
    <?php endif; ?>
    <span style="font-size:11px;color:var(--text-muted);margin-left:4px"><?= number_format($total) ?> registros</span>
  </div>
  <?php endif; ?>
</div>

<script>
let timer;
document.getElementById('inputBuscar').addEventListener('input',function(){
  clearTimeout(timer);timer=setTimeout(()=>document.getElementById('frmAudit').submit(),400);
});
document.querySelectorAll('#frmAudit select').forEach(s=>s.addEventListener('change',()=>document.getElementById('frmAudit').submit()));
document.querySelectorAll('#frmAudit input[type="date"]').forEach(d=>d.addEventListener('change',()=>document.getElementById('frmAudit').submit()));
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
