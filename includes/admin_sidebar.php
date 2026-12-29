<?php
$adminPath = str_replace('\\', '/', parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '');
$adminPath = preg_replace('#^/smartmenu_qr/admin/#', '', $adminPath);
$adminItems = [
    ['Dashboard', '⌂', '/smartmenu_qr/admin/dashboard.php', 'dashboard.php'],
    ['Categorías', '▦', '/smartmenu_qr/admin/categorias/index.php', 'categorias/'],
    ['Productos', '◈', '/smartmenu_qr/admin/productos/index.php', 'productos/'],
    ['Mesas y QR', '▤', '/smartmenu_qr/admin/mesas/index.php', 'mesas/'],
    ['Pedidos', '▣', '/smartmenu_qr/admin/pedidos/index.php', 'pedidos/'],
    ['Solicitudes', '◎', '/smartmenu_qr/admin/solicitudes/index.php', 'solicitudes/'],
    ['Notificaciones', '◉', '/smartmenu_qr/admin/notificaciones/index.php', 'notificaciones/'],
    ['Cuentas', '◇', '/smartmenu_qr/admin/cuentas/index.php', 'cuentas/'],
];
$adminUser = $_SESSION['usuario']['nombre'] ?? 'Administrador';
?>
<div class="admin-shell">
<aside class="admin-sidebar" id="adminSidebar">
  <a class="admin-brand" href="/smartmenu_qr/admin/dashboard.php">
    <span class="admin-brand-mark">S</span>
    <span class="admin-brand-copy"><strong>SmartMenu</strong><small>QR · Administración</small></span>
  </a>
  <div class="admin-nav-caption">MENÚ PRINCIPAL</div>
  <nav class="admin-nav" aria-label="Navegación administrativa">
    <?php foreach ($adminItems as $item):
      $active = ($item[0] === 'Dashboard' && basename($adminPath) === 'dashboard.php')
        || ($item[0] !== 'Dashboard' && strpos($adminPath, $item[3]) === 0);
    ?>
      <a href="<?= htmlspecialchars($item[2], ENT_QUOTES, 'UTF-8') ?>" class="<?= $active ? 'active' : '' ?>">
        <span class="admin-nav-icon"><?= htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="admin-nav-label"><?= htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8') ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="admin-sidebar-bottom">
    <div class="admin-user"><span class="admin-avatar">A</span><span class="admin-user-copy"><strong><?= htmlspecialchars($adminUser, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrador</small></span></div>
    <a class="admin-logout" href="/smartmenu_qr/admin/logout.php">↪ <span>Cerrar sesión</span></a>
  </div>
</aside>
<div class="admin-main">
  <div class="admin-mobilebar">
    <button type="button" class="admin-menu-toggle" aria-label="Abrir menú" onclick="document.getElementById('adminSidebar').classList.toggle('open')">☰</button>
    <strong>SmartMenu QR</strong>
  </div>
