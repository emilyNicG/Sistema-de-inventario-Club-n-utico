<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . '/index.php'); exit;
}

$msg   = '';
$tipo  = '';
$paso  = $_GET['paso'] ?? '1';
$token = $_GET['token'] ?? '';

// PASO 2: Verificar token y mostrar form nueva contraseña
if ($paso === '2' && $token) {
    $pdo  = getDB();
    $stmt = $pdo->prepare("SELECT id_usuario, nombre FROM usuarios WHERE token_reset=? AND token_expira > NOW() AND activo=1");
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    if (!$user) {
        $msg  = 'El enlace expiró o no es válido. Solicita uno nuevo.';
        $tipo = 'danger';
        $paso = '1';
    }
}

// PASO 2 POST: Cambiar contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['paso'] ?? '') === '2') {
    $token2  = trim($_POST['token']       ?? '');
    $pass1   = trim($_POST['nueva']       ?? '');
    $pass2   = trim($_POST['confirmar']   ?? '');
    $pdo     = getDB();

    $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE token_reset=? AND token_expira > NOW() AND activo=1");
    $stmt->execute([$token2]);
    $uid = $stmt->fetchColumn();

    if (!$uid) {
        $msg='El enlace expiró. Solicita uno nuevo.'; $tipo='danger'; $paso='1';
    } elseif (strlen($pass1) < 8) {
        $msg='La contraseña debe tener al menos 8 caracteres.'; $tipo='danger'; $paso='2'; $token=$token2;
    } elseif ($pass1 !== $pass2) {
        $msg='Las contraseñas no coinciden.'; $tipo='danger'; $paso='2'; $token=$token2;
    } else {
        $hash = password_hash($pass1, PASSWORD_BCRYPT);
        $pdo->prepare("UPDATE usuarios SET contrasena=?, token_reset=NULL, token_expira=NULL WHERE id_usuario=?")->execute([$hash, $uid]);
        $msg='¡Contraseña actualizada! Ya puedes iniciar sesión.'; $tipo='success'; $paso='done';
    }
}

// PASO 1 POST: Enviar email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['paso'] ?? '') === '1') {
    $email = trim($_POST['email'] ?? '');
    $pdo   = getDB();
    $stmt  = $pdo->prepare("SELECT id_usuario, nombre FROM usuarios WHERE email=? AND activo=1");
    $stmt->execute([$email]);
    $user  = $stmt->fetch();

    if ($user) {
        $token_val = bin2hex(random_bytes(32));
        $expira    = date('Y-m-d H:i:s', strtotime('+1 hour'));
        $pdo->prepare("UPDATE usuarios SET token_reset=?, token_expira=? WHERE id_usuario=?")->execute([$token_val, $expira, $user['id_usuario']]);
        $link = BASE_URL . '/modules/auth/recuperar.php?paso=2&token=' . $token_val;

        // Enviar email con PHPMailer o mail()
        $asunto  = 'Recuperación de contraseña — ' . APP_CLUB;
        $cuerpo  = "Hola {$user['nombre']},\n\n";
        $cuerpo .= "Recibimos una solicitud para cambiar tu contraseña en el Sistema de Inventario del " . APP_CLUB . ".\n\n";
        $cuerpo .= "Haz clic en el siguiente enlace (válido por 1 hora):\n$link\n\n";
        $cuerpo .= "Si no solicitaste esto, ignora este correo.\n\n";
        $cuerpo .= "— Sistema de Inventario, " . APP_CLUB;

        $headers  = "From: noreply@clubnauticaposeidon.great-site.net\r\n";
        $headers .= "Reply-To: noreply@clubnauticaposeidon.great-site.net\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();

        @mail($email, $asunto, $cuerpo, $headers);
    }
    // Siempre mostrar el mismo mensaje por seguridad
    $msg  = 'Si ese correo está registrado, recibirás un enlace en los próximos minutos. Revisa también tu carpeta de spam.';
    $tipo = 'success';
    $paso = 'enviado';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recuperar contraseña — <?= APP_CLUB ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    body{background:var(--navy)}
    .wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
      background-image:radial-gradient(circle at 20% 80%,rgba(46,127,193,.15) 0%,transparent 50%),
      radial-gradient(circle at 80% 20%,rgba(200,168,75,.08) 0%,transparent 40%)}
    .card-login{background:var(--surface);border-radius:16px;padding:38px 42px;width:100%;max-width:400px;
      box-shadow:0 24px 80px rgba(0,0,0,.35);animation:fadeUp .4s ease both}
    .logo{display:flex;flex-direction:column;align-items:center;margin-bottom:28px}
    .logo svg{width:52px;height:52px}
    .club{font-size:17px;font-weight:600;color:var(--navy);margin-top:10px;text-align:center;line-height:1.3}
    .sub{font-size:11px;color:var(--text-muted);margin-top:3px;text-align:center;text-transform:uppercase;letter-spacing:.4px}
    .divider{height:1px;background:var(--border);margin:0 0 24px}
    .input-icon-wrap{position:relative}
    .input-icon-wrap .ti{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-light);font-size:16px;pointer-events:none}
    .input-icon-wrap .form-control{padding-left:38px}
    .btn-primary{width:100%;justify-content:center;padding:11px;font-size:14px;margin-top:8px}
    .back{text-align:center;margin-top:18px;font-size:12px;color:var(--text-muted)}
    .back a{color:var(--accent);text-decoration:none;font-weight:500}
    .back a:hover{text-decoration:underline}
    .footer-text{text-align:center;font-size:11px;color:var(--text-light);margin-top:20px}
  </style>
</head>
<body>
<div class="wrap">
  <div class="card-login">
    <div class="logo">
      <svg viewBox="0 0 60 60" fill="none">
        <rect width="60" height="60" rx="14" fill="#0f2a4a"/>
        <path d="M30 10 C30 10 18 30 18 42 L42 42 Z" fill="rgba(255,255,255,0.9)"/>
        <path d="M31 13 C31 13 41 27 43 42 L31 42 Z" fill="#c8a84b" opacity=".75"/>
        <path d="M14 45 Q19 42 30 45 Q41 48 46 45" stroke="rgba(255,255,255,0.6)" stroke-width="2" fill="none" stroke-linecap="round"/>
      </svg>
      <div class="club">Club Náutico<br>Poseidón</div>
      <div class="sub">Recuperar contraseña</div>
    </div>
    <div class="divider"></div>

    <?php if ($msg): ?>
      <div class="alert alert-<?= $tipo ?>" style="margin-bottom:18px">
        <i class="ti ti-<?= $tipo==='success'?'circle-check':'alert-circle' ?>"></i> <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <?php if ($paso === '1' || $paso === 'enviado'): ?>
      <?php if ($paso !== 'enviado'): ?>
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:18px;line-height:1.5">
        Ingresa tu correo electrónico y te enviaremos un enlace para restablecer tu contraseña.
      </p>
      <form method="POST">
        <input type="hidden" name="paso" value="1">
        <div class="form-group">
          <label class="form-label">Correo electrónico</label>
          <div class="input-icon-wrap">
            <i class="ti ti-mail"></i>
            <input type="email" name="email" class="form-control" placeholder="tu@correo.com" required autofocus>
          </div>
        </div>
        <button type="submit" class="btn btn-primary"><i class="ti ti-send"></i> Enviar enlace</button>
      </form>
      <?php endif; ?>

    <?php elseif ($paso === '2' && $token): ?>
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:18px">
        Ingresa tu nueva contraseña.
      </p>
      <form method="POST">
        <input type="hidden" name="paso" value="2">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <div class="form-group">
          <label class="form-label">Nueva contraseña</label>
          <div class="input-icon-wrap">
            <i class="ti ti-lock"></i>
            <input type="password" name="nueva" id="nueva" class="form-control" style="padding-right:38px" placeholder="Mínimo 8 caracteres" required>
            <button type="button" onclick="togglePass('nueva','eye1')" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:16px"><i class="ti ti-eye" id="eye1"></i></button>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Confirmar contraseña</label>
          <div class="input-icon-wrap">
            <i class="ti ti-lock-check"></i>
            <input type="password" name="confirmar" id="confirmar" class="form-control" style="padding-right:38px" placeholder="Repite la contraseña" required>
            <button type="button" onclick="togglePass('confirmar','eye2')" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:16px"><i class="ti ti-eye" id="eye2"></i></button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Guardar nueva contraseña</button>
      </form>

    <?php elseif ($paso === 'done'): ?>
      <div style="text-align:center;padding:10px 0">
        <i class="ti ti-circle-check" style="font-size:48px;color:var(--green);display:block;margin-bottom:12px"></i>
        <a href="<?= BASE_URL ?>/modules/auth/login.php" class="btn btn-primary"><i class="ti ti-login"></i> Ir al login</a>
      </div>
    <?php endif; ?>

    <div class="back"><a href="<?= BASE_URL ?>/modules/auth/login.php">← Volver al inicio de sesión</a></div>
    <div class="footer-text">© <?= date('Y') ?> <?= APP_CLUB ?> · v<?= APP_VERSION ?></div>
  </div>
</div>
<script>
function togglePass(id, iconId) {
  const input = document.getElementById(id);
  const icon  = document.getElementById(iconId);
  if (input.type==='password') { input.type='text'; icon.className='ti ti-eye-off'; }
  else { input.type='password'; icon.className='ti ti-eye'; }
}
</script>
</body>
</html>
