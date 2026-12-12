<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador','Almacenero']);

$pageTitle  = 'Registrar stock inicial';
$activeMenu = 'inventario_inicial';
$pdo        = getDB();

if (isset($_GET['ajax_productos'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $s = $pdo->prepare(
        "SELECT p.id_producto, p.codigo, p.nombre, u.simbolo AS unidad
         FROM productos p JOIN unidades_medida u ON p.id_unidad=u.id_unidad
         WHERE p.activo=1 AND (p.nombre LIKE ? OR p.codigo LIKE ?)
         ORDER BY p.nombre LIMIT 15"
    );
    $s->execute(["%$q%","%$q%"]);
    echo json_encode($s->fetchAll());
    exit;
}

$errores = [];
$form    = ['id_producto'=>'','fecha'=>'2025-01-01','stock'=>'','observacion'=>'Inventario Inicial'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['id_producto']  = (int)($_POST['id_producto']  ?? 0);
    $form['fecha']        = trim($_POST['fecha']         ?? '');
    $form['stock']        = trim($_POST['stock']         ?? '');
    $form['observacion']  = trim($_POST['observacion']   ?? '');

    if ($form['id_producto'] === 0)          $errores[] = 'Selecciona un producto.';
    if ($form['fecha']       === '')          $errores[] = 'La fecha es obligatoria.';
    if ((float)$form['stock'] < 0)           $errores[] = 'El stock no puede ser negativo.';

    if (empty($errores)) {
        $user = currentUser();
        $pdo->prepare(
            "INSERT INTO inventario_inicial (id_producto, fecha, stock, observacion, registrado_por)
             VALUES (?,?,?,?,?)"
        )->execute([$form['id_producto'],$form['fecha'],(float)$form['stock'],$form['observacion']?:null,$user['id']]);
        registrarAuditoria('inventario_inicial', (int)$pdo->lastInsertId(), 'INSERT','','',$form['stock']);
        $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Stock inicial registrado correctamente.'];
        header('Location: index.php'); exit;
    }
}

include __DIR__ . '/../../includes/header.php';
?>
<div style="max-width:540px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
    <a href="index.php" class="btn btn-secondary btn-sm"><i class="ti ti-arrow-left"></i></a>
    <h2 style="font-size:15px;font-weight:600">Registrar stock inicial</h2>
  </div>
  <?php if ($errores): ?>
  <div class="alert alert-danger">
    <ul style="margin:0 0 0 16px"><?php foreach($errores as $e): ?><li><?=htmlspecialchars($e)?></li><?php endforeach;?></ul>
  </div>
  <?php endif; ?>
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-clipboard-list" style="color:var(--accent)"></i>
      <span class="card-title">Datos del stock inicial</span>
    </div>
    <div class="card-body">
      <form method="POST">
        <div class="form-group" style="position:relative">
          <label class="form-label">Producto <span style="color:var(--red)">*</span></label>
          <input type="text" id="productoSearch" class="form-control" placeholder="Busca por nombre o código..." autocomplete="off">
          <input type="hidden" name="id_producto" id="id_producto">
          <div id="productoResults" style="display:none;position:absolute;z-index:100;left:0;right:0;background:var(--surface);border:1px solid var(--border);border-top:none;border-radius:0 0 8px 8px;max-height:200px;overflow-y:auto;box-shadow:0 4px 12px rgba(0,0,0,.1)"></div>
          <div id="productoSel" style="display:none;margin-top:6px">
            <span class="pill pill-green" id="pillProd"></span>
            <button type="button" onclick="limpiar()" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:12px;margin-left:8px">✕ cambiar</button>
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Fecha <span style="color:var(--red)">*</span></label>
            <input type="date" name="fecha" class="form-control" value="<?=htmlspecialchars($form['fecha'])?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Stock inicial <span style="color:var(--red)">*</span></label>
            <input type="number" name="stock" class="form-control" value="<?=htmlspecialchars($form['stock'])?>" min="0" step="0.01" placeholder="0" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Observación</label>
          <input type="text" name="observacion" class="form-control" value="<?=htmlspecialchars($form['observacion'])?>">
        </div>
        <div style="display:flex;gap:10px;margin-top:8px">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar</button>
          <a href="index.php" class="btn btn-secondary">Cancelar</a>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
let t;
const inp=document.getElementById('productoSearch'),res=document.getElementById('productoResults'),hid=document.getElementById('id_producto'),sel=document.getElementById('productoSel'),pill=document.getElementById('pillProd');
inp.addEventListener('input',()=>{clearTimeout(t);const q=inp.value.trim();if(q.length<2){res.style.display='none';return;}t=setTimeout(async()=>{const d=await(await fetch(`crear.php?ajax_productos=1&q=${encodeURIComponent(q)}`)).json();res.innerHTML='';if(!d.length){res.innerHTML='<div style="padding:12px 14px;color:var(--text-muted);font-size:13px">Sin resultados</div>';}d.forEach(p=>{const div=document.createElement('div');div.style.cssText='padding:10px 14px;cursor:pointer;font-size:13px;border-bottom:1px solid var(--border)';div.innerHTML=`<strong>${p.nombre}</strong> <span style="color:var(--text-muted);font-size:11px">${p.codigo} · ${p.unidad}</span>`;div.addEventListener('click',()=>{hid.value=p.id_producto;pill.textContent=`${p.nombre} (${p.codigo})`;inp.style.display='none';res.style.display='none';sel.style.display='block';});res.appendChild(div);});res.style.display='block';},250);});
function limpiar(){hid.value='';inp.value='';inp.style.display='block';sel.style.display='none';inp.focus();}
document.addEventListener('click',e=>{if(!e.target.closest('#productoSearch')&&!e.target.closest('#productoResults'))res.style.display='none';});
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
