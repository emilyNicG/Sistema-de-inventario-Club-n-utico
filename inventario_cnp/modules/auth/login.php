<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . '/index.php'); exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario    = trim($_POST['usuario']    ?? '');
    $contrasena = trim($_POST['contrasena'] ?? '');

    if ($usuario === '' || $contrasena === '') {
        $error = 'Por favor completa todos los campos.';
    } else {
        $pdo  = getDB();
        $stmt = $pdo->prepare(
            "SELECT u.id_usuario, u.nombre, u.apellido, u.usuario,
                    u.contrasena, u.activo, r.nombre_rol
             FROM usuarios u
             JOIN roles r ON u.id_rol = r.id_rol
             WHERE u.usuario = ? LIMIT 1"
        );
        $stmt->execute([$usuario]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'Usuario o contraseña incorrectos.';
        } elseif (!$user['activo']) {
            $error = 'Tu cuenta está desactivada. Contacta al administrador.';
        } elseif (!password_verify($contrasena, $user['contrasena'])) {
            $error = 'Usuario o contraseña incorrectos.';
        } else {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = $user['id_usuario'];
            $_SESSION['nombre']     = $user['nombre'] . ' ' . $user['apellido'];
            $_SESSION['usuario']    = $user['usuario'];
            $_SESSION['rol']        = $user['nombre_rol'];
            require_once __DIR__ . '/../../includes/auth.php';
            registrarAuditoria('usuarios', $user['id_usuario'], 'INSERT', 'login', '', date('Y-m-d H:i:s'));
            header('Location: ' . BASE_URL . '/index.php'); exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Iniciar sesión — <?= APP_CLUB ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    body{background:var(--navy)}
    .login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
      background-image:radial-gradient(circle at 20% 80%,rgba(46,127,193,.15) 0%,transparent 50%),
      radial-gradient(circle at 80% 20%,rgba(200,168,75,.08) 0%,transparent 40%)}
    .login-card{background:var(--surface);border-radius:16px;padding:40px 42px;width:100%;max-width:400px;
      box-shadow:0 24px 80px rgba(0,0,0,.35);animation:fadeUp .4s ease both}
    .login-logo{display:flex;flex-direction:column;align-items:center;margin-bottom:28px}
    .login-logo img{width:100px;height:auto;object-fit:contain}
    .login-sub{font-size:12px;color:var(--text-muted);margin-top:8px;text-align:center;
      letter-spacing:.4px;text-transform:uppercase}
    .divider{height:1px;background:var(--border);margin:0 0 28px}
    .input-icon-wrap{position:relative}
    .input-icon-wrap .ti-user,
    .input-icon-wrap .ti-lock{position:absolute;left:12px;top:50%;transform:translateY(-50%);
      color:var(--text-light);font-size:16px;pointer-events:none}
    .input-icon-wrap .form-control{padding-left:38px;padding-right:38px}
    .eye-btn{position:absolute;right:10px;top:50%;transform:translateY(-50%);
      background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:16px;padding:0;z-index:2}
    .eye-btn:hover{color:var(--text)}
    .btn-primary{width:100%;justify-content:center;padding:11px;font-size:14px;margin-top:8px}
    .forgot{text-align:right;margin-top:6px}
    .forgot a{font-size:12px;color:var(--accent);text-decoration:none}
    .forgot a:hover{text-decoration:underline}
    .footer-text{text-align:center;font-size:11px;color:var(--text-light);margin-top:24px}
  </style>

    <style>
    @media (max-width: 480px) {
      .login-card { padding: 28px 20px !important; margin: 0 8px; }
      .login-logo img { width: 80px !important; }
      .form-control { font-size: 16px !important; }
      .btn-primary { padding: 13px !important; font-size: 15px !important; }
    }
    </style>
</head>
<body>
<div class="login-wrap">
  <div class="login-card">

    <!-- Logo real del Club -->
    <div class="login-logo">
      <img src="<?= BASE_URL ?>/assets/img/logo-poseidon.jpg"
           alt="Club Náutico Poseidón"
           onerror="this.style.display='none';document.getElementById('logo-fallback').style.display='flex'">
      <!-- Fallback SVG si no carga la imagen -->
      <div id="logo-fallback" style="display:none;flex-direction:column;align-items:center">
        <svg viewBox="0 0 60 60" fill="none" style="width:60px;height:60px">
          <rect width="60" height="60" rx="14" fill="#0f2a4a"/>
          <path d="M30 10 C30 10 18 30 18 42 L42 42 Z" fill="rgba(255,255,255,0.9)"/>
          <path d="M31 13 C31 13 41 27 43 42 L31 42 Z" fill="#c8a84b" opacity=".75"/>
          <path d="M14 45 Q19 42 30 45 Q41 48 46 45" stroke="rgba(255,255,255,0.6)" stroke-width="2" fill="none" stroke-linecap="round"/>
        </svg>
      </div>
      <div class="login-sub">Control de inventario</div>
    </div>

    <div class="divider"></div>

    <?php if ($error): ?>
      <div class="alert alert-danger" style="margin-bottom:18px">
        <i class="ti ti-alert-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <div class="form-group">
        <label class="form-label" for="usuario">Usuario</label>
        <div class="input-icon-wrap">
          <i class="ti ti-user"></i>
          <input type="text" id="usuario" name="usuario" class="form-control"
                 placeholder="Ingresa tu usuario"
                 value="<?= htmlspecialchars($_POST['usuario'] ?? '') ?>"
                 required autofocus>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="contrasena">Contraseña</label>
        <div class="input-icon-wrap">
          <i class="ti ti-lock"></i>
          <input type="password" id="contrasena" name="contrasena" class="form-control"
                 placeholder="Ingresa tu contraseña" required>
          <button type="button" class="eye-btn" onclick="togglePass()" id="eyeBtn">
            <i class="ti ti-eye" id="eyeIcon"></i>
          </button>
        </div>
        <div class="forgot">
          <a href="<?= BASE_URL ?>/modules/auth/recuperar.php">¿Olvidaste tu contraseña?</a>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">
        <i class="ti ti-login"></i> Ingresar al sistema
      </button>
    </form>

    <div class="footer-text">© <?= date('Y') ?> <?= APP_CLUB ?> · v<?= APP_VERSION ?></div>
  </div>
</div>
<script>
function togglePass() {
  const input = document.getElementById('contrasena');
  const icon  = document.getElementById('eyeIcon');
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'ti ti-eye-off';
  } else {
    input.type = 'password';
    icon.className = 'ti ti-eye';
  }
}
</script>
</body>
</html>
