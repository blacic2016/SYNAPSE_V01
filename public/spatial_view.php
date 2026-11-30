<?php
/**
 * SYNAPSE Spatial Global Frame Wrapper
 * Embeds standalone views (3DViewer, Informe Técnico Sonda) inside the global SYNAPSE frame.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/permissions_helper.php';

require_login();

$view = strtolower(trim($_GET['view'] ?? 'viewer_3d'));
$cliente = trim($_GET['cliente'] ?? '');
$room_id = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
$prefix = defined('PUBLIC_URL_PREFIX') ? PUBLIC_URL_PREFIX : '/public';

$iframe_src = '';
$page_title = 'SYNAPSE';
$hide_content_header = true;

if ($view === 'viewer_3d') {
    $page_title = 'Visor 3D Datacenter';
    $qs = ['spatial' => '1'];
    if ($cliente !== '') $qs['cliente'] = $cliente;
    if ($room_id > 0) $qs['room_id'] = $room_id;
    $iframe_src = $prefix . '/datacenter/viewer_3d.php?' . http_build_query($qs);
} elseif ($view === 'informesonda') {
    $page_title = 'Informe Técnico Ejecutivo Sonda';
    $qs = ['spatial' => '1'];
    if ($cliente !== '') $qs['cliente'] = $cliente;
    $iframe_src = $prefix . '/informesonda.php?' . http_build_query($qs);
} else {
    header("Location: $prefix/portmapping.php?tab=analisis&cliente=VILASECA");
    exit;
}

require_once __DIR__ . '/partials/header.php';
?>
<style>
  .sp-embedded-frame-wrap {
    width: 100%;
    height: calc(100vh - 102px);
    min-height: 620px;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid var(--sp-border-strong, #38465d);
    background: #1e2633;
    box-shadow: var(--sp-shadow, 0 14px 35px rgba(0,0,0,0.35));
  }
  .sp-embedded-frame {
    width: 100%;
    height: 100%;
    border: 0;
    display: block;
  }
</style>

<div class="sp-embedded-frame-wrap">
  <iframe src="<?php echo htmlspecialchars($iframe_src, ENT_QUOTES, 'UTF-8'); ?>"
          class="sp-embedded-frame"
          title="<?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?>"
          allowfullscreen></iframe>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
