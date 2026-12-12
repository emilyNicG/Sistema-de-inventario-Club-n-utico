<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();
requireRole(['Administrador']);

$pageTitle  = 'Usuarios';
$activeMenu = 'usuarios';
$pdo        = getDB();

// Toggle activo/inactivo
if (isset($_GET['toggle'])) {
    $uid    = (int)$_GET['toggle'];
    $actual = $pdo->prepare("SELECT activo FROM usuarios WHERE id_usuario=?");
    $actual->execute([$uid]); $activo = (int)$actual->fetchColumn();
    $nuevo  = $activo ? 0 : 1;
    $pdo->prepare("UPDATE usuarios SET activo=? WHERE id_usuario=?")->execute([$nuevo,$uid]);
    registrarAuditoria('usuarios',$uid,'UPDATE','activo',$activo,$nuevo);
    $_SESSION['msg'] = ['tipo'=>'success','texto'=>'Estado del usuario actualizado.'];
    header('Location: index.php'); exit;
}

$roles   = $pdo->query("SELECT * FROM roles ORDER BY id_rol")->fetchAll();
$errores = [];
$formEdit = null;

if (isset($_GET['editar'])) {
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario=?");
    $stmt->execute([(int)$_GET['editar']]);
    $formEdit = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion     = $_POST['accion']      ?? 'crear';
    $uid        = (int)($_POST['uid']   ?? 0);
    $nombre     = trim($_POST['nombre']     ?? '');
    $apellido   = trim($_POST['apellido']   ?? '');
    $email      = trim($_POST['email']      ?? '');
    $usuario    = trim($_POST['usuario']    ?? '');
    $contrasena = trim($_POST['contrasena'] ?? '');
    $id_rol     = (int)($_POST['id_rol']    ?? 0);

    if ($nombre   === '') $errores[] = 'El nombre es obligatorio.';
    if ($apellido === '') $errores[] = 'El apellido es obligatorio.';
    if ($usuario  === '') $errores[] = 'El nombre de usuario es obligatorio.';
    if ($email    === '') $errores[] = 'El correo electrónico es obligatorio.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo no tiene un formato válido.';
    if ($id_rol   === 0)  $errores[] = 'Selecciona un rol.';
    if ($accion === 'crear' && $contrasena === '') $errores[] = 'La contraseña es obligatoria.';
    if ($contrasena !== '' && strlen($contrasena) < 8) $errores[] = 'La contraseña debe tener al menos 8 caracteres.';

    if (empty($errores)) {
        $dup = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE usuario=? AND id_usuario != ?");
        $dup->execute([$usuario,$uid]);
        if ($dup->fetchColumn() > 0) $errores[] = 'Ese nombre de usuario ya existe.';
        $dupEmail = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE email=? AND id_usuario != ?");
        $dupEmail->execute([$email,$uid]);
        if ($dupEmail->fetchColumn() > 0) $errores[] = 'Ese correo ya está registrado en otro usuario.';
    }

    if (empty($errores)) {
        $userAct = currentUser();
        if ($accion === 'crear') {
            $hash = password_hash($contrasena, PASSWORD_BCRYPT);
            $pdo->prepare(
                "INSERT INTO usuarios (nombre,apellido,email,usuario,contrasena,id_rol) VALUES (?,?,?,?,?,?)"
            )->execute([$nombre,$apellido,$email,$usuario,$hash,$id_rol]);
            $newId = (int)$pdo->lastInsertId();
            registrarAuditoria('usuarios',$newId,'INSERT','','',$usuario);
            $_SESSION['msg'] = ['tipo'=>'success','texto'=>"Usuario '{$usuario}' creado correctamente."];
        } else {
            $sets  = "nombre=?,apellido=?,email=?,usuario=?,id_rol=?";
            $vals  = [$nombre,$apellido,$email,$usuario,$id_rol];
            if ($contrasena !== '') { $sets .= ",contrasena=?"; $vals[] = password_hash($contrasena,PASSWORD_BCRYPT); }
            $vals[] = $uid;
            $pdo->prepare("UPDATE usuarios SET $sets WHERE id_usuario=?")->execute($vals);
            registrarAuditoria('usuarios',$uid,'UPDATE','perfil','',$usuario);
            $_SESSION['msg'] = ['tipo'=>'success','texto'=>"Usuario '{$usuario}' actualizado."];
        }
        header('Location: index.php'); exit;
    }
}

$usuarios = $pdo->query(
    "SELECT u.*, r.nombre_rol FROM usuarios u JOIN roles r ON u.id_rol=r.id_rol ORDER BY u.nombre"
)->fetchAll();

$msg = $_SESSION['msg'] ?? null; unset($_SESSION['msg']);
include __DIR__ . '/../../includes/header.php';
?>

<?php if ($msg): ?>
  <div class="alert alert-<?= $msg['tipo'] ?> fade-up" data-auto-close>
    <i class="ti ti-circle-check"></i> <?= htmlspecialchars($msg['texto']) ?>
  </div>
<?php endif; ?>

<div class="grid-2" style="align-items:start">

  <!-- Lista de usuarios -->
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-users" style="color:var(--accent)"></i>
      <span class="card-title">Usuarios del sistema</span>
      <div class="card-spacer"></div>
      <span style="font-size:12px;color:var(--text-muted)"><?= count($usuarios) ?> usuarios</span>
    </div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr><th>Usuario</th><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th style="width:100px">Acciones</th></tr>
        </thead>
        <tbody>
          <?php foreach ($usuarios as $u): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:28px;height:28px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-size:11px;font-weight:600;flex-shrink:0">
                  <?= strtoupper(substr($u['nombre'],0,1)) ?>
                </div>
                <strong><?= htmlspecialchars($u['usuario']) ?></strong>
              </div>
            </td>
            <td style="font-size:13px"><?= htmlspecialchars($u['nombre'].' '.$u['apellido']) ?></td>
            <td style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($u['email'] ?? '—') ?></td>
            <td>
              <?php $rc = match($u['nombre_rol']) { 'Administrador'=>'pill-red','Almacenero'=>'pill-amber',default=>'pill-blue' }; ?>
              <span class="pill <?= $rc ?>" style="font-size:11px"><?= htmlspecialchars($u['nombre_rol']) ?></span>
            </td>
            <td><span class="pill <?= $u['activo']?'pill-green':'pill-red' ?>"><?= $u['activo']?'Activo':'Inactivo' ?></span></td>
            <td>
              <div style="display:flex;gap:4px">
                <a href="?editar=<?= $u['id_usuario'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Editar"><i class="ti ti-edit"></i></a>
                <?php if ($u['id_usuario'] !== (int)currentUser()['id']): ?>
                <a href="?toggle=<?= $u['id_usuario'] ?>"
                   class="btn btn-sm btn-icon <?= $u['activo']?'btn-danger':'btn-secondary' ?>"
                   data-confirm="<?= $u['activo']?'¿Desactivar':'¿Activar' ?> al usuario '<?= htmlspecialchars($u['usuario']) ?>'?"
                   title="<?= $u['activo']?'Desactivar':'Activar' ?>">
                  <i class="ti <?= $u['activo']?'ti-lock':'ti-lock-open' ?>"></i>
                </a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Formulario crear/editar -->
  <div class="card fade-up">
    <div class="card-header">
      <i class="ti ti-<?= $formEdit?'edit':'user-plus' ?>" style="color:var(--accent)"></i>
      <span class="card-title"><?= $formEdit?'Editar usuario':'Nuevo usuario' ?></span>
      <?php if ($formEdit): ?>
        <div class="card-spacer"></div>
        <a href="index.php" class="card-action">+ Crear nuevo</a>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <?php if ($errores): ?>
      <div class="alert alert-danger" style="margin-bottom:16px">
        <ul style="margin:0 0 0 16px"><?php foreach($errores as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach;?></ul>
      </div>
      <?php endif; ?>

      <form method="POST">
        <input type="hidden" name="accion" value="<?= $formEdit?'editar':'crear' ?>">
        <input type="hidden" name="uid"    value="<?= $formEdit?$formEdit['id_usuario']:0 ?>">

        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Nombre <span style="color:var(--red)">*</span></label>
            <input type="text" name="nombre" class="form-control" required
                   value="<?= htmlspecialchars($formEdit['nombre'] ?? $_POST['nombre'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Apellido <span style="color:var(--red)">*</span></label>
            <input type="text" name="apellido" class="form-control" required
                   value="<?= htmlspecialchars($formEdit['apellido'] ?? $_POST['apellido'] ?? '') ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Correo electrónico <span style="color:var(--red)">*</span></label>
          <div style="position:relative">
            <i class="ti ti-mail" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:15px;pointer-events:none"></i>
            <input type="email" name="email" class="form-control" style="padding-left:36px"
                   placeholder="correo@ejemplo.com" required
                   value="<?= htmlspecialchars($formEdit['email'] ?? $_POST['email'] ?? '') ?>">
          </div>
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Se usará para recuperar la contraseña.</div>
        </div>

        <div class="form-group">
          <label class="form-label">Usuario (login) <span style="color:var(--red)">*</span></label>
          <input type="text" name="usuario" class="form-control" required autocomplete="off"
                 value="<?= htmlspecialchars($formEdit['usuario'] ?? $_POST['usuario'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">
            Contraseña <?= $formEdit?'<span style="color:var(--text-muted);font-weight:400;font-size:11px">(dejar vacío para no cambiar)</span>':'<span style="color:var(--red)">*</span>' ?>
          </label>
          <input type="password" name="contrasena" class="form-control" autocomplete="new-password"
                 placeholder="Mínimo 8 caracteres" <?= $formEdit?'':'required' ?>>
        </div>

        <div class="form-group">
          <label class="form-label">Rol <span style="color:var(--red)">*</span></label>
          <select name="id_rol" class="form-control" required>
            <option value="">— Seleccionar —</option>
            <?php foreach ($roles as $r): ?>
              <option value="<?= $r['id_rol'] ?>"
                <?= ($formEdit['id_rol']??$_POST['id_rol']??0)==$r['id_rol']?'selected':'' ?>>
                <?= htmlspecialchars($r['nombre_rol']) ?> — <?= htmlspecialchars($r['descripcion']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:12px;margin-bottom:16px;font-size:12px;color:var(--text-muted)">
          <strong style="color:var(--text)">Roles del sistema:</strong><br>
          <b>Administrador</b> — acceso total, usuarios, auditoría y papelera<br>
          <b>Almacenero</b> — registra ingresos, salidas y consulta stock<br>
          <b>Consulta</b> — solo lectura: dashboard, stock y reportes (sin modificar)
        </div>

        <div style="display:flex;gap:10px">
          <button type="submit" class="btn btn-primary">
            <i class="ti ti-device-floppy"></i> <?= $formEdit?'Guardar cambios':'Crear usuario' ?>
          </button>
          <?php if ($formEdit): ?><a href="index.php" class="btn btn-secondary">Cancelar</a><?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
