<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pageTitle  = 'Categorías y Unidades';
$activeMenu = 'categorias';
$pdo        = getDB();

$errores = [];
$msg     = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'nueva_categoria') {
        $nombre = trim($_POST['nombre_cat'] ?? '');
        if ($nombre === '') {
            $errores[] = 'El nombre de la categoría es obligatorio.';
        } else {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM categorias WHERE nombre=?");
            $dup->execute([$nombre]);
            if ($dup->fetchColumn() > 0) {
                $errores[] = "La categoría '$nombre' ya existe.";
            } else {
                $pdo->prepare("INSERT INTO categorias (nombre, activa) VALUES (?,1)")->execute([$nombre]);
                $_SESSION['msg'] = ['tipo'=>'success','texto'=>"Categoría '$nombre' creada correctamente."];
                header('Location: index.php'); exit;
            }
        }
    }

    if ($accion === 'nueva_unidad') {
        $simbolo = trim($_POST['simbolo'] ?? '');
        $desc    = trim($_POST['descripcion'] ?? '');
        if ($simbolo === '') {
            $errores[] = 'El símbolo de la unidad es obligatorio.';
        } else {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM unidades_medida WHERE simbolo=?");
            $dup->execute([$simbolo]);
            if ($dup->fetchColumn() > 0) {
                $errores[] = "La unidad '$simbolo' ya existe.";
            } else {
                $pdo->prepare("INSERT INTO unidades_medida (simbolo, descripcion) VALUES (?,?)")->execute([$simbolo, $desc ?: null]);
                $_SESSION['msg'] = ['tipo'=>'success','texto'=>"Unidad '$simbolo' creada correctamente."];
                header('Location: index.php'); exit;
            }
        }
    }

    if ($accion === 'toggle_categoria') {
        $id     = (int)($_POST['id'] ?? 0);
        $activa = (int)($_POST['activa'] ?? 0);
        $pdo->prepare("UPDATE categorias SET activa=? WHERE id_categoria=?")->execute([$activa ? 0 : 1, $id]);
        header('Location: index.php'); exit;
    }
}

$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$unidades   = $pdo->query("SELECT * FROM unidades_medida ORDER BY simbolo")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-circle-check"></i> <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<?php if ($errores): ?>
  <div class="alert alert-danger fade-up">
    <?php foreach($errores as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="grid-2" style="align-items:start">

  <!-- CATEGORÍAS -->
  <div>
    <div class="card fade-up" style="margin-bottom:16px">
      <div class="card-header">
        <i class="ti ti-tag" style="color:var(--accent)"></i>
        <span class="card-title">Nueva categoría</span>
      </div>
      <div class="card-body">
        <form method="POST" style="display:flex;gap:10px;align-items:flex-end">
          <input type="hidden" name="accion" value="nueva_categoria">
          <div class="form-group" style="flex:1;margin-bottom:0">
            <label class="form-label">Nombre de la categoría</label>
            <input type="text" name="nombre_cat" class="form-control" placeholder="Ej: Plomería, Electricidad..." required>
          </div>
          <button type="submit" class="btn btn-primary"><i class="ti ti-plus"></i> Agregar</button>
        </form>
      </div>
    </div>

    <div class="card fade-up">
      <div class="card-header">
        <i class="ti ti-list" style="color:var(--accent)"></i>
        <span class="card-title">Categorías registradas</span>
        <div class="card-spacer"></div>
        <span style="font-size:12px;color:var(--text-muted)"><?= count($categorias) ?> categorías</span>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr><th>Nombre</th><th>Estado</th><th style="width:80px">Acción</th></tr></thead>
          <tbody>
            <?php foreach ($categorias as $cat): ?>
            <tr>
              <td style="font-weight:500"><?= htmlspecialchars($cat['nombre']) ?></td>
              <td>
                <span class="pill <?= $cat['activa']?'pill-green':'pill-red' ?>">
                  <?= $cat['activa']?'Activa':'Inactiva' ?>
                </span>
              </td>
              <td>
                <form method="POST" style="display:inline">
                  <input type="hidden" name="accion" value="toggle_categoria">
                  <input type="hidden" name="id" value="<?= $cat['id_categoria'] ?>">
                  <input type="hidden" name="activa" value="<?= $cat['activa'] ?>">
                  <button type="submit" class="btn btn-sm btn-secondary" title="<?= $cat['activa']?'Desactivar':'Activar' ?>">
                    <i class="ti <?= $cat['activa']?'ti-eye-off':'ti-eye' ?>"></i>
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- UNIDADES DE MEDIDA -->
  <div>
    <div class="card fade-up" style="margin-bottom:16px">
      <div class="card-header">
        <i class="ti ti-ruler" style="color:var(--accent)"></i>
        <span class="card-title">Nueva unidad de medida</span>
      </div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="accion" value="nueva_unidad">
          <div class="grid-2">
            <div class="form-group">
              <label class="form-label">Símbolo <span style="color:var(--red)">*</span></label>
              <input type="text" name="simbolo" class="form-control" placeholder="Ej: Kg, Lt, Mt..." required>
            </div>
            <div class="form-group">
              <label class="form-label">Descripción</label>
              <input type="text" name="descripcion" class="form-control" placeholder="Ej: Kilogramo, Litro...">
            </div>
          </div>
          <button type="submit" class="btn btn-primary"><i class="ti ti-plus"></i> Agregar unidad</button>
        </form>
      </div>
    </div>

    <div class="card fade-up">
      <div class="card-header">
        <i class="ti ti-list" style="color:var(--accent)"></i>
        <span class="card-title">Unidades registradas</span>
        <div class="card-spacer"></div>
        <span style="font-size:12px;color:var(--text-muted)"><?= count($unidades) ?> unidades</span>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead><tr><th>Símbolo</th><th>Descripción</th></tr></thead>
          <tbody>
            <?php foreach ($unidades as $u): ?>
            <tr>
              <td><span class="code"><?= htmlspecialchars($u['simbolo']) ?></span></td>
              <td style="color:var(--text-muted)"><?= htmlspecialchars($u['descripcion'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
