<?php
requireLogin();
$user = currentUser();
$rol  = $user['rol'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? APP_NAME) ?> — <?= APP_CLUB ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
</head>
<body>
<div class="layout">
  <!-- Hamburger button (mobile only) -->
  <button class="hamburger" id="hamburgerBtn" aria-label="Abrir menú">
    <i class="ti ti-menu-2"></i>
  </button>

  <!-- Overlay (mobile only) -->
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <aside class="sidebar" id="sidebar">
    <div class="brand" style="flex-direction:column;align-items:center;text-align:center;padding:14px 14px 10px">
      <img src="<?= BASE_URL ?>/assets/img/logo-poseidon-blanco.png"
           alt="Club Náutico Poseidón"
           style="width:130px;height:auto;object-fit:contain;margin-bottom:0px"
           onerror="this.style.display='none'">
      <div class="brand-sub" style="color:rgba(255,255,255,.45);font-size:10px;letter-spacing:.8px;text-transform:uppercase;margin-top:-4px">
        Sistema de almacén
      </div>
    </div>

    <nav class="nav">

      <!-- ── PRINCIPAL ─────────────────────────────────────────────── -->
      <?php // PRINCIPAL: todos los roles ?>
      <div class="nav-section">
        <div class="nav-label">Principal</div>
        <a href="<?= BASE_URL ?>/index.php" class="nav-item <?= ($activeMenu==='dashboard')?'active':'' ?>">
          <i class="ti ti-layout-dashboard nav-icon"></i> Dashboard
        </a>
        <a href="<?= BASE_URL ?>/modules/productos/index.php" class="nav-item <?= ($activeMenu==='productos')?'active':'' ?>">
          <i class="ti ti-box nav-icon"></i> Productos
        </a>
        <?php if (in_array($rol, ['Administrador','Almacenero'])): ?>
        <a href="<?= BASE_URL ?>/modules/inventario_inicial/index.php" class="nav-item <?= ($activeMenu==='inventario_inicial')?'active':'' ?>">
          <i class="ti ti-clipboard-list nav-icon"></i> Inv. inicial
        </a>
        <?php endif; ?>
      </div>

      <!-- ── MOVIMIENTOS — solo Almacenero ─────────────────────────── -->
      <?php if (in_array($rol, ['Administrador','Almacenero'])): ?>
      <div class="nav-section">
        <div class="nav-label">Movimientos</div>
        <a href="<?= BASE_URL ?>/modules/ingresos/index.php" class="nav-item <?= ($activeMenu==='ingresos')?'active':'' ?>">
          <i class="ti ti-arrow-bar-to-down nav-icon"></i> Ingresos
        </a>
        <a href="<?= BASE_URL ?>/modules/salidas/index.php" class="nav-item <?= ($activeMenu==='salidas')?'active':'' ?>">
          <i class="ti ti-arrow-bar-up nav-icon"></i> Salidas
        </a>
      </div>
      <?php endif; ?>

      <!-- ── CONSULTAS — todos los roles ───────────────────────────── -->
      <div class="nav-section">
        <div class="nav-label">Consultas</div>
        <a href="<?= BASE_URL ?>/modules/stock/index.php" class="nav-item <?= ($activeMenu==='stock')?'active':'' ?>">
          <i class="ti ti-chart-bar nav-icon"></i> Stock en tiempo real
        </a>
        <a href="<?= BASE_URL ?>/modules/stock/movimientos.php" class="nav-item <?= ($activeMenu==='movimientos')?'active':'' ?>">
          <i class="ti ti-arrows-exchange nav-icon"></i> Consulta movimientos
        </a>
        <a href="<?= BASE_URL ?>/modules/reportes/index.php" class="nav-item <?= ($activeMenu==='reportes')?'active':'' ?>">
          <i class="ti ti-file-analytics nav-icon"></i> Reportes
        </a>
      </div>

      <!-- ── CONTROL — solo Administrador ─────────────────────────── -->
      <?php if ($rol === 'Administrador'): ?>
      <div class="nav-section">
        <div class="nav-label">Control</div>
        <a href="<?= BASE_URL ?>/modules/categorias/index.php" class="nav-item <?= ($activeMenu==='categorias')?'active':'' ?>">
          <i class="ti ti-tags nav-icon"></i> Categorías y Unidades
        </a>
        <a href="<?= BASE_URL ?>/modules/auditoria/index.php" class="nav-item <?= ($activeMenu==='auditoria')?'active':'' ?>">
          <i class="ti ti-history nav-icon"></i> Auditoría
        </a>
        <a href="<?= BASE_URL ?>/modules/papelera/index.php" class="nav-item <?= ($activeMenu==='papelera')?'active':'' ?>">
          <i class="ti ti-trash nav-icon"></i> Papelera
        </a>
        <a href="<?= BASE_URL ?>/modules/usuarios/index.php" class="nav-item <?= ($activeMenu==='usuarios')?'active':'' ?>">
          <i class="ti ti-users nav-icon"></i> Usuarios
        </a>
      </div>
      <?php endif; ?>

    </nav>

    <div class="sidebar-footer">
      <div class="user-row">
        <div class="avatar"><?= strtoupper(substr($user['nombre'],0,1)) ?></div>
        <div class="user-info">
          <div class="user-name"><?= htmlspecialchars($user['nombre']) ?></div>
          <div class="user-role"><?= htmlspecialchars($rol) ?></div>
        </div>
        <a href="<?= BASE_URL ?>/modules/auth/logout.php" title="Cerrar sesión">
          <i class="ti ti-logout" style="color:rgba(255,255,255,0.3);font-size:16px"></i>
        </a>
      </div>
    </div>
  </aside>

  <div class="main">
    <div class="topbar">
      <div>
        <div class="page-title"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></div>
        <div class="page-breadcrumb"><?= APP_CLUB ?> · <?= date('d/m/Y') ?></div>
      </div>
    </div>
    <div class="content">
