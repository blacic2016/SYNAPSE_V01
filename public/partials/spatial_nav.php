<?php
/**
 * SYNAPSE Spatial Command — Floating Navigation, Mega-Panels & Ctrl+K Palette
 * Respects all existing role & module permissions.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/permissions_helper.php';

$sp_user = current_user();
$sp_prefix = defined('PUBLIC_URL_PREFIX') ? PUBLIC_URL_PREFIX : '/public';
$sp_script = $_SERVER['SCRIPT_NAME'] ?? '';
$sp_cur = basename($sp_script);
$sp_tab = strtolower($_GET['tab'] ?? '');
$sp_view = strtolower($_GET['view'] ?? '');

$sp_is_admin = has_role('SUPER_ADMIN');
$sp_can = function(string $mod) use ($sp_is_admin): bool {
    return $sp_is_admin || has_module_access($mod);
};

// Build Domain Catalog (Exact requested order & grouping)
$sp_domains = [
    'dashboard' => [
        'label' => 'Dashboard',
        'icon'  => 'fas fa-chart-pie',
        'items' => []
    ],
    'cmdb_v' => [
        'label' => 'CMDB-V',
        'icon'  => 'fas fa-database',
        'items' => []
    ],
    'dcim' => [
        'label' => 'Datacenter & 3D',
        'icon'  => 'fas fa-server',
        'items' => []
    ],
    'portmapping' => [
        'label' => 'Portmapping',
        'icon'  => 'fas fa-network-wired',
        'items' => []
    ],
    'diagramas' => [
        'label' => 'Diagramas',
        'icon'  => 'fas fa-project-diagram',
        'items' => []
    ],
    'ops' => [
        'label' => 'Operación',
        'icon'  => 'fas fa-heartbeat',
        'items' => []
    ],
    'control' => [
        'label' => 'Entregables & Control',
        'icon'  => 'fas fa-sliders-h',
        'items' => []
    ],
];

// 1. Dashboard (Centro Vilaseca como pantalla inicial)
if ($sp_can('clientes') || $sp_can('vilaseca')) {
    $sp_domains['dashboard']['items'][] = ['title' => 'Centro Vilaseca', 'desc' => 'Panel ejecutivo de gestión Vilaseca', 'url' => "$sp_prefix/clientes/vilaseca/index.php", 'icon' => 'fas fa-building', 'match' => '/clientes/vilaseca/'];
}
if ($sp_can('dashboard')) {
    $sp_domains['dashboard']['items'][] = ['title' => 'Dashboard General', 'desc' => 'Resumen global de infraestructura', 'url' => "$sp_prefix/dashboard.php", 'icon' => 'fas fa-tachometer-alt', 'match' => 'dashboard.php'];
}
if ($sp_can('novaiops_dashboard')) {
    $sp_domains['dashboard']['items'][] = ['title' => 'NovaIOPS', 'desc' => 'Analítica operativa y métricas', 'url' => "$sp_prefix/novaiops_dashboard.php", 'icon' => 'fas fa-chart-line', 'match' => 'novaiops_dashboard.php'];
}
if ($sp_can('actividades')) {
    $sp_domains['dashboard']['items'][] = ['title' => 'Actividades', 'desc' => 'Seguimiento de tareas y entregables', 'url' => "$sp_prefix/actividades/index.php", 'icon' => 'fas fa-tasks', 'match' => '/actividades/'];
}
if ($sp_can('project')) {
    $sp_domains['dashboard']['items'][] = ['title' => 'Proyectos', 'desc' => 'Portafolio y cronogramas', 'url' => "$sp_prefix/project.php", 'icon' => 'fas fa-briefcase', 'match' => 'project.php'];
}

// 1B. CMDB-V (Inventario Unificado Activos/Pasivos + Zabbix bajo demanda)
if ($sp_can('vilaseca') || $sp_can('clientes') || $sp_can('portmapping') || $sp_is_admin) {
    $sp_domains['cmdb_v']['items'][] = ['title' => 'CMDB-V · Inventario Unificado', 'desc' => 'Equipos Activos/Pasivos, Portmapping, Racks, Fotos y Zabbix', 'url' => "$sp_prefix/cmdb_v.php?cliente=VILASECA", 'icon' => 'fas fa-database', 'match' => 'cmdb_v.php'];
}

// 3. Datacenter & 3D (Diseño 2D + Visor 3D dentro del marco global)
if ($sp_can('datacenter') || $sp_can('vilaseca')) {
    $sp_domains['dcim']['items'][] = ['title' => 'Cuartos / Salas', 'desc' => 'Distribución de salas y piso técnico', 'url' => "$sp_prefix/datacenter/rooms.php", 'icon' => 'fas fa-door-open', 'match' => 'rooms.php'];
    $sp_domains['dcim']['items'][] = ['title' => 'Racks & Gabinetes', 'desc' => 'Elevaciones U, energía y ocupación', 'url' => "$sp_prefix/datacenter/racks.php", 'icon' => 'fas fa-server', 'match' => 'racks.php'];
    $sp_domains['dcim']['items'][] = ['title' => 'Datacenter Diseño 2D', 'desc' => 'Plano de piso técnico y distribución 2D', 'url' => "$sp_prefix/datacenter/floor_plan.php?cliente=VILASECA", 'icon' => 'fas fa-th-large', 'match' => 'floor_plan.php'];
    $sp_domains['dcim']['items'][] = ['title' => 'Visor 3D Datacenter', 'desc' => 'Recorrido 3D dentro del marco SYNAPSE', 'url' => "$sp_prefix/spatial_view.php?view=viewer_3d", 'icon' => 'fas fa-cube', 'match' => 'view=viewer_3d'];
    $sp_domains['dcim']['items'][] = ['title' => 'Análisis Disponibilidad', 'desc' => 'Salud, capacidad y validación TIA-942', 'url' => "$sp_prefix/datacenter/analisis.php", 'icon' => 'fas fa-heartbeat', 'match' => 'analisis.php'];
}
if ($sp_can('distribrack')) {
    $sp_domains['dcim']['items'][] = ['title' => 'Galería de Imágenes', 'desc' => 'Evidencia fotográfica de racks', 'url' => "$sp_prefix/distribrack.php", 'icon' => 'fas fa-images', 'match' => 'distribrack.php'];
}

// 4. Portmapping (Orden exacto: 1. Portmapping Registros, 2. Mapa de Puertos CMDB, 3. Asistente de Mapeo)
if ($sp_can('portmapping') || $sp_can('vilaseca')) {
    $sp_domains['portmapping']['items'][] = ['title' => 'Portmapping Registros', 'desc' => 'Levantamiento y matriz de puertos', 'url' => "$sp_prefix/portmapping.php?tab=registros", 'icon' => 'fas fa-layer-group', 'match' => 'tab=registros'];
    $sp_domains['portmapping']['items'][] = ['title' => 'Mapa de Puertos CMDB', 'desc' => 'Equipos y trazabilidad de puertos', 'url' => "$sp_prefix/portmapping.php?tab=equipos", 'icon' => 'fas fa-server', 'match' => 'tab=equipos'];
    $sp_domains['portmapping']['items'][] = ['title' => 'Asistente de Mapeo', 'desc' => 'Wizard guiado de conectividad', 'url' => "$sp_prefix/portmapping.php?tab=asistente", 'icon' => 'fas fa-magic', 'match' => 'tab=asistente'];
}

// 5. Diagramas (Orden exacto: 1. Modelos Visio, 2. Topología, 3. Flujos Mermaid, 4. Procesos BPMN)
if ($sp_can('diagrams') || $sp_can('vilaseca')) {
    $sp_domains['diagramas']['items'][] = ['title' => 'Modelos Visio', 'desc' => 'Diagramas de red y arquitectura (VSDX)', 'url' => "$sp_prefix/visio.php", 'icon' => 'fas fa-sitemap', 'match' => 'visio.php'];
}
if ($sp_can('topology') || $sp_can('vilaseca')) {
    $sp_domains['diagramas']['items'][] = ['title' => 'Topología', 'desc' => 'Mapa vivo de conexiones y relaciones', 'url' => "$sp_prefix/topology.php", 'icon' => 'fas fa-globe', 'match' => 'topology.php'];
    $sp_domains['diagramas']['items'][] = ['title' => 'Topología de Conexiones', 'desc' => 'Análisis de enlaces físicos y VLANs', 'url' => "$sp_prefix/analisis_conexiones.php?cliente=VILASECA", 'icon' => 'fas fa-bezier-curve', 'match' => 'analisis_conexiones.php'];
    $sp_domains['diagramas']['items'][] = ['title' => 'Topología 3D', 'desc' => 'Visualización tridimensional de red', 'url' => "$sp_prefix/topology_3d.php", 'icon' => 'fas fa-cubes', 'match' => 'topology_3d.php'];
}
if ($sp_can('diagrams')) {
    $sp_domains['diagramas']['items'][] = ['title' => 'Flujos (Mermaid)', 'desc' => 'Diagramas de flujo interactivos', 'url' => "$sp_prefix/flujos.php", 'icon' => 'fas fa-stream', 'match' => 'flujos.php'];
    $sp_domains['diagramas']['items'][] = ['title' => 'Procesos (BPMN)', 'desc' => 'Modelado de procesos de negocio', 'url' => "$sp_prefix/bpmn.php", 'icon' => 'fas fa-project-diagram', 'match' => 'bpmn.php'];
}

// 6. Operación
if ($sp_can('monitoreo')) {
    $sp_domains['ops']['items'][] = ['title' => 'Zabbix Dashboard', 'desc' => 'Monitoreo y alertas en tiempo real', 'url' => "$sp_prefix/monitoreo.php", 'icon' => 'fas fa-chart-line', 'match' => 'monitoreo.php'];
    $sp_domains['ops']['items'][] = ['title' => 'Kanban Zabbix', 'desc' => 'Gestión visual de incidentes', 'url' => "$sp_prefix/kanbanzabbix/index.php", 'icon' => 'fas fa-columns', 'match' => '/kanbanzabbix/'];
    $sp_domains['ops']['items'][] = ['title' => 'Equipos & Interfaces', 'desc' => 'Hosts Zabbix y puertos monitoreados', 'url' => "$sp_prefix/zabbix_hosts.php", 'icon' => 'fas fa-hdd', 'match' => 'zabbix_hosts.php'];
    $sp_domains['ops']['items'][] = ['title' => 'Costos & Storage', 'desc' => 'Consumo, capacidad y proyección', 'url' => "$sp_prefix/costos/dashboard.php", 'icon' => 'fas fa-coins', 'match' => '/costos/'];
}
if ($sp_can('snmp')) {
    $sp_domains['ops']['items'][] = ['title' => 'Módulo SNMP & MIBs', 'desc' => 'Escaneo, SNMP Builder y repositorio MIB', 'url' => "$sp_prefix/snmp_management.php", 'icon' => 'fas fa-network-wired', 'match' => 'snmp_management.php'];
}
if ($sp_can('log_analysis')) {
    $sp_domains['ops']['items'][] = ['title' => 'Análisis de Logs', 'desc' => 'Inspección y correlación de eventos', 'url' => "$sp_prefix/log_analysis.php", 'icon' => 'fas fa-terminal', 'match' => 'log_analysis.php'];
}
if ($sp_can('aranda')) {
    $sp_domains['ops']['items'][] = ['title' => 'Aranda API', 'desc' => 'Integración ITSM y tickets', 'url' => "$sp_prefix/aranda.php", 'icon' => 'fas fa-plug', 'match' => 'aranda.php'];
}
if ($sp_can('gitlab')) {
    $sp_domains['ops']['items'][] = ['title' => 'GitLab', 'desc' => 'Repositorios y automatización', 'url' => "$sp_prefix/plugins/gitlab/index.php", 'icon' => 'fab fa-gitlab', 'match' => '/plugins/gitlab/'];
}

// 7. Entregables & Control (Informe Técnico e Informes Ejecutivos dentro del marco global)
if ($sp_can('portmapping') || $sp_can('vilaseca') || $sp_can('reports')) {
    $sp_domains['control']['items'][] = ['title' => 'Informe Técnico', 'desc' => 'Configurador de informe PDF y carátula', 'url' => "$sp_prefix/portmapping.php?tab=informe&cliente=VILASECA", 'icon' => 'fas fa-file-alt', 'match' => 'tab=informe'];
    $sp_domains['control']['items'][] = ['title' => 'Informe Ejecutivo Sonda', 'desc' => 'Auditoría oficial dentro del marco SYNAPSE', 'url' => "$sp_prefix/spatial_view.php?view=informesonda&cliente=VILASECA", 'icon' => 'fas fa-file-signature', 'match' => 'view=informesonda'];
}
if ($sp_can('reports')) {
    $sp_domains['control']['items'][] = ['title' => 'Informes Ejecutivos', 'desc' => 'Centro de reportes y entregables', 'url' => "$sp_prefix/reports_list.php", 'icon' => 'fas fa-file-invoice', 'match' => 'reports_list.php'];
}
if ($sp_can('cotizador')) {
    $sp_domains['control']['items'][] = ['title' => 'Cotizador', 'desc' => 'Configurador y diseño de propuestas', 'url' => "$sp_prefix/cotizador/index.php?tab=configurador", 'icon' => 'fas fa-calculator', 'match' => '/cotizador/'];
}
if ($sp_can('password')) {
    $sp_domains['control']['items'][] = ['title' => 'Bóveda PASSWORD', 'desc' => 'Gestión segura de credenciales', 'url' => "$sp_prefix/password.php", 'icon' => 'fas fa-key', 'match' => 'password.php'];
}
if ($sp_is_admin || has_module_access('user_management')) {
    $sp_domains['control']['items'][] = ['title' => 'Gestión Usuarios', 'desc' => 'Roles, permisos y accesos', 'url' => "$sp_prefix/user_management.php", 'icon' => 'fas fa-users-cog', 'match' => 'user_management.php'];
}
if ($sp_is_admin || has_module_access('system_health')) {
    $sp_domains['control']['items'][] = ['title' => 'Salud & Módulos', 'desc' => 'Diagnóstico y módulos activados', 'url' => "$sp_prefix/system_health.php", 'icon' => 'fas fa-shield-alt', 'match' => 'system_health.php'];
}

// Helper to detect active item / domain
$sp_match_item = function(string $match) use ($sp_script, $sp_cur, $sp_tab, $sp_view): bool {
    if (strpos($match, 'tab=') === 0) {
        $wanted = substr($match, 4);
        if ($sp_cur !== 'portmapping.php') return false;
        if ($wanted === 'registros' && ($sp_tab === '' || $sp_tab === 'registros')) return true;
        return $sp_tab === $wanted;
    }
    if (strpos($match, 'view=') === 0) {
        return $sp_cur === 'spatial_view.php' && $sp_view === substr($match, 5);
    }
    return (strpos($sp_script, $match) !== false || $sp_cur === $match);
};

$sp_flat_routes = [];
$sp_active_domain = '';
foreach ($sp_domains as $dKey => $dInfo) {
    foreach ($dInfo['items'] as $item) {
        if ($sp_active_domain === '' && $sp_match_item($item['match'])) {
            $sp_active_domain = $dKey;
        }
        $sp_flat_routes[] = [
            'title'  => $item['title'],
            'desc'   => $item['desc'],
            'url'    => $item['url'],
            'icon'   => $item['icon'],
            'domain' => $dInfo['label'],
        ];
    }
}
?>

<!-- SYNAPSE SPATIAL COMMAND SHELL -->
<div id="synapse-spatial-shell">
  <header class="sp-command-bar">
    <!-- Brand + Workspace Switcher -->
    <div class="sp-brand-group">
      <a href="<?php echo $sp_prefix; ?>/clientes/vilaseca/index.php" class="sp-brand-link">
        <img src="<?php echo $sp_prefix; ?>/logo/logo_white.png" alt="SYNAPSE" class="sp-brand-logo">
        <span class="sp-brand-title">SYNAPSE</span>
      </a>
      <div class="sp-ws-wrapper" title="Cambiar contexto de cliente">
        <select id="sp-workspace-select" class="sp-ws-select">
          <option value="global" data-url="<?php echo $sp_prefix; ?>/clientes/vilaseca/index.php">Global</option>
          <?php if ($sp_can('clientes') || $sp_can('vilaseca')): ?>
            <option value="vilaseca" data-url="<?php echo $sp_prefix; ?>/clientes/vilaseca/index.php">Vilaseca</option>
          <?php endif; ?>
          <?php if ($sp_can('femsa')): ?>
            <option value="femsa" data-url="<?php echo $sp_prefix; ?>/femsa/index.php">FEMSA</option>
          <?php endif; ?>
          <?php if ($sp_can('clientes')): ?>
            <option value="sonda" data-url="<?php echo $sp_prefix; ?>/clientes/sonda/iin/disponibilidad.php">SONDA</option>
            <option value="gpf" data-url="<?php echo $sp_prefix; ?>/clientes/gpf/index.php">GPF</option>
          <?php endif; ?>
        </select>
        <i class="fas fa-chevron-down sp-ws-caret"></i>
      </div>
    </div>

    <!-- Center Domain Pills -->
    <nav class="sp-domains" aria-label="Dominios SYNAPSE">
      <?php foreach ($sp_domains as $dKey => $dInfo): ?>
        <?php if (empty($dInfo['items'])) continue; ?>
        <button type="button"
                class="sp-domain-btn <?php echo $sp_active_domain === $dKey ? 'is-active' : ''; ?>"
                data-panel="sp-panel-<?php echo $dKey; ?>">
          <i class="<?php echo $dInfo['icon']; ?>"></i>
          <span><?php echo htmlspecialchars($dInfo['label']); ?></span>
        </button>
      <?php endforeach; ?>
    </nav>

    <!-- Right Controls -->
    <div class="sp-actions">
      <button type="button" class="sp-cmd-trigger" data-sp-open-cmd title="Buscar módulos, equipos, IPs o CIs">
        <i class="fas fa-search"></i>
        <span class="d-none d-xl-inline">Buscar...</span>
        <span class="sp-kbd">Ctrl K</span>
      </button>

      <button type="button" class="sp-icon-btn" id="sp-theme-toggle" title="Alternar Modo Oscuro (Gris) / Modo Claro (Blanco)">
        <i class="fas fa-sun"></i>
      </button>

      <button type="button" class="sp-mode-switch-btn" data-synapse-toggle-mode title="Volver a la presentación clásica">
        <i class="fas fa-exchange-alt"></i>
        <span class="d-none d-md-inline">Vista Clásica</span>
      </button>

      <a href="<?php echo $sp_prefix; ?>/logout.php" class="sp-icon-btn" title="Cerrar sesión (<?php echo htmlspecialchars($sp_user['username'] ?? 'Usuario'); ?>)">
        <i class="fas fa-sign-out-alt"></i>
      </a>
    </div>
  </header>

  <!-- Mega-Panels for each Domain -->
  <?php foreach ($sp_domains as $dKey => $dInfo): ?>
    <?php if (empty($dInfo['items'])) continue; ?>
    <div class="sp-megapanel" id="sp-panel-<?php echo $dKey; ?>">
      <div class="sp-mega-header">
        <div class="sp-mega-title">
          <i class="<?php echo $dInfo['icon']; ?>" style="color: var(--sp-accent);"></i>
          <?php echo htmlspecialchars($dInfo['label']); ?>
        </div>
        <span style="font-size: 0.74rem; color: var(--sp-text-muted);"><?php echo count($dInfo['items']); ?> accesos disponibles</span>
      </div>
      <div class="sp-mega-grid">
        <?php foreach ($dInfo['items'] as $item): ?>
          <?php $isCurrent = $sp_match_item($item['match']); ?>
          <a href="<?php echo $item['url']; ?>" class="sp-mega-card <?php echo $isCurrent ? 'is-current' : ''; ?>">
            <div class="sp-mega-icon"><i class="<?php echo $item['icon']; ?>"></i></div>
            <div>
              <div class="sp-mega-card-title"><?php echo htmlspecialchars($item['title']); ?></div>
              <div class="sp-mega-card-desc"><?php echo htmlspecialchars($item['desc']); ?></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Command Palette Modal (Ctrl+K) -->
<div id="synapse-cmd-modal" role="dialog" aria-modal="true" aria-label="Paleta de Comandos SYNAPSE">
  <div class="sp-cmd-box">
    <div class="sp-cmd-input-row">
      <i class="fas fa-terminal"></i>
      <input type="text" id="sp-cmd-input" placeholder="Ir a módulo, buscar IP, host, puerto o CI..." autocomplete="off">
      <span class="sp-kbd">ESC</span>
    </div>
    <div id="sp-cmd-results"></div>
  </div>
</div>

<script>
  window.SYNAPSE_PUBLIC_PREFIX = <?php echo json_encode($sp_prefix); ?>;
  window.SYNAPSE_SPATIAL_ROUTES = <?php echo json_encode($sp_flat_routes, JSON_UNESCAPED_UNICODE); ?>;
</script>
