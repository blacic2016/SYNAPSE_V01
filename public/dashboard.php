<?php
/**
 * Dashboard Simplificado y Contenido - CMDB VILASECA
 * Ubicación: /var/www/html/VILASECA/CMDBPRnew/public/dashboard.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/zabbix_api.php';

require_login(); 

$pdo = getPDO();
$page_title = 'Dashboard General - Resumen General';

if (!$pdo) {
    die("Error crítico: No se pudo conectar a la base de datos.");
}

$tables = listSheetTables();
$total_sheets = count($tables);

// 1. Estadísticas Globales Simplificadas
$total_items = 0;
$monitored = 0;
$table_data = [];

foreach ($tables as $t) {
    $cols = getTableColumns($t);
    $hasZabbix = in_array('zabbix_host_id', $cols);
    
    $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $total_items += $count;
    
    $table_monitored = 0;
    if ($hasZabbix) {
        $table_monitored = $pdo->query("SELECT COUNT(*) FROM `$t` WHERE zabbix_host_id IS NOT NULL")->fetchColumn();
        $monitored += $table_monitored;
    }

    $table_data[] = [
        'id' => $t,
        'name' => ucfirst(str_replace('sheet_', '', $t)),
        'count' => $count,
        'monitored' => $table_monitored
    ];
}

// 2. Monitoreo Vivo
$problems_by_severity = [];
try {
    $res_triggers = call_zabbix_api('trigger.get', [
        'output' => ['priority'],
        'only_true' => 1,
        'monitored' => 1
    ]);
    if (!isset($res_triggers['error'])) {
        $severities = [
            2 => ['name' => 'Advertencia',   'count' => 0, 'bg' => 'warning'],
            3 => ['name' => 'Promedio',      'count' => 0, 'bg' => 'orange'],
            4 => ['name' => 'Alta',          'count' => 0, 'bg' => 'danger'],
            5 => ['name' => 'Desastre',      'count' => 0, 'bg' => 'maroon']
        ];
        foreach ($res_triggers['result'] as $trigger) {
            $p = (int)$trigger['priority'];
            if (isset($severities[$p])) $severities[$p]['count']++;
        }
        $problems_by_severity = $severities;
    }
} catch (Exception $e) {}

// 3. Recientes
$recentImports = $pdo->query("SELECT filename, sheet_name, added_count, created_at 
                              FROM import_logs 
                              ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

// 4. Datos de Infraestructura & Mapeos Vilaseca (con Ciudad) para Dashboard Principal
$vilasecaStats = [
    'total_surveys' => 0,
    'total_cities'  => 0,
    'total_locs'    => 0,
    'total_racks'   => 0,
    'cities_list'   => []
];
$vilasecaRecords = [];

try {
    $hasSurveysTable = (bool)$pdo->query("SHOW TABLES LIKE 'manual_portmap_surveys'")->fetchColumn();
    if ($hasSurveysTable) {
        $stmtVl = $pdo->query("
            SELECT 
                id, 
                COALESCE(NULLIF(client, ''), 'VILASECA') as client,
                COALESCE(NULLIF(ciudad, ''), 'Guayaquil') as ciudad,
                COALESCE(NULLIF(location, ''), 'No asignada') as location,
                COALESCE(NULLIF(area, ''), 'General') as area,
                COALESCE(NULLIF(rack, ''), '-') as rack,
                COALESCE(NULLIF(device_name, ''), '-') as device_name,
                COALESCE(NULLIF(ip_address, ''), '-') as ip_address,
                COALESCE(ports_count, 0) as ports_count,
                COALESCE(NULLIF(device_type, ''), 'SWITCH') as device_type,
                created_at
            FROM manual_portmap_surveys
            ORDER BY id DESC
        ");
        $vilasecaRecords = $stmtVl->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($vilasecaRecords)) {
            $vilasecaStats['total_surveys'] = count($vilasecaRecords);
            $citiesArr = array_unique(array_filter(array_column($vilasecaRecords, 'ciudad')));
            $locsArr   = array_unique(array_filter(array_column($vilasecaRecords, 'location')));
            $racksArr  = array_unique(array_filter(array_column($vilasecaRecords, 'rack')));
            $vilasecaStats['total_cities'] = count($citiesArr);
            $vilasecaStats['total_locs']   = count($locsArr);
            $vilasecaStats['total_racks']  = count($racksArr);
            $vilasecaStats['cities_list']  = array_values($citiesArr);
        }
    }
} catch (Exception $e) {}

require_once __DIR__ . '/partials/header.php'; 
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
<style>
    .minimal-card { border-radius: 10px; border: 1px solid #eee; background: #fff; box-shadow: 0 4px 6px rgba(0,0,0,0.02); }
    .table-sm td, .table-sm th { font-size: 0.85rem; padding: 10px; }
    .badge-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-right: 5px; }
    .summary-box { padding: 20px; text-align: center; border-right: 1px solid #eee; }
    .summary-box:last-child { border-right: none; }
</style>

<div class="container-fluid pt-4">
    
    <!-- Spatial Mode Executive Bento Hero (visible only in Spatial Mode) -->
    <div class="spatial-only-block">
        <div class="sp-bento-grid">
            <div class="sp-bento-hero">
                <div class="sp-bento-eyebrow"><i class="fas fa-bolt"></i> SYNAPSE SPATIAL COMMAND</div>
                <div class="sp-bento-title">Centro de Comando de Infraestructura</div>
                <div class="sp-bento-sub">
                    Visualización ejecutiva en tiempo real de activos CMDB, Datacenter 3D, conectividad Portmapping y monitoreo Zabbix.
                </div>
                <div class="sp-quick-actions">
                    <a href="datacenter/viewer_3d.php" class="sp-action-tile"><i class="fas fa-cube"></i> Visor 3D Datacenter</a>
                    <a href="portmapping.php" class="sp-action-tile"><i class="fas fa-network-wired"></i> Portmapping</a>
                    <a href="ci_list.php" class="sp-action-tile"><i class="fas fa-sitemap"></i> Inventario CMDB</a>
                    <a href="informesonda.php?cliente=VILASECA" class="sp-action-tile"><i class="fas fa-file-invoice"></i> Informe Ejecutivo</a>
                    <button type="button" class="sp-action-tile" data-sp-open-cmd style="cursor:pointer;"><i class="fas fa-search"></i> Buscar (Ctrl+K)</button>
                </div>
            </div>
            <div class="sp-bento-side">
                <a href="clientes/vilaseca/index.php" class="sp-ws-card">
                    <span class="sp-ws-card-tag">Cliente · Manage</span>
                    <div class="sp-ws-card-name">Vilaseca</div>
                    <small style="color:var(--sp-text-muted);"><?php echo (int)$vilasecaStats['total_racks']; ?> racks · <?php echo (int)$vilasecaStats['total_surveys']; ?> equipos</small>
                </a>
                <a href="femsa/index.php" class="sp-ws-card">
                    <span class="sp-ws-card-tag">Cliente · Operación</span>
                    <div class="sp-ws-card-name">FEMSA</div>
                    <small style="color:var(--sp-text-muted);">Gestión y entregables</small>
                </a>
                <a href="cmdb_sonda/dashboard.php" class="sp-ws-card">
                    <span class="sp-ws-card-tag">BI · Autónomo</span>
                    <div class="sp-ws-card-name">CMDB SONDA</div>
                    <small style="color:var(--sp-text-muted);">Analítica e inventario</small>
                </a>
                <a href="monitoreo.php" class="sp-ws-card">
                    <span class="sp-ws-card-tag">Tiempo Real</span>
                    <div class="sp-ws-card-name">Monitoreo ZBX</div>
                    <small style="color:var(--sp-text-muted);"><?php echo number_format($monitored); ?> monitoreados</small>
                </a>
            </div>
        </div>
    </div>

    <!-- Fila 1: Resumen Numérico -->
    <div class="minimal-card mb-4 animate__animated animate__fadeIn">
        <div class="row no-gutters">
            <div class="col-md-3 summary-box">
                <h6 class="text-muted text-uppercase small">Categorías</h6>
                <h3 class="font-weight-bold"><?php echo $total_sheets; ?></h3>
            </div>
            <div class="col-md-3 summary-box">
                <h6 class="text-muted text-uppercase small">Total Activos</h6>
                <h3 class="font-weight-bold text-primary"><?php echo number_format($total_items); ?></h3>
            </div>
            <div class="col-md-3 summary-box">
                <h6 class="text-muted text-uppercase small">Monitoreados</h6>
                <h3 class="font-weight-bold text-success"><?php echo number_format($monitored); ?></h3>
            </div>
            <div class="col-md-3 summary-box text-danger">
                <h6 class="text-muted text-uppercase small">Alertas Activas</h6>
                <h3 class="font-weight-bold"><?php echo array_sum(array_column($problems_by_severity, 'count')); ?></h3>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Columna Izquierda: Tabla General de Inventario -->
        <div class="col-lg-8">
            <div class="minimal-card animate__animated animate__fadeInLeft mb-4">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 font-weight-bold text-dark">Inventario por Categoría</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="pl-4">Nombre de la Tabla</th>
                                    <th class="text-center">Total Filas</th>
                                    <th class="text-center">Monitoreados</th>
                                    <th class="text-right pr-4">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($table_data as $row): ?>
                                    <tr>
                                        <td class="pl-4 font-weight-bold text-primary">
                                            <i class="fas fa-table mr-2 opacity-5"></i><?php echo $row['name']; ?>
                                        </td>
                                        <td class="text-center"><?php echo number_format($row['count']); ?></td>
                                        <td class="text-center">
                                            <?php if ($row['monitored'] > 0): ?>
                                                <span class="badge badge-success px-2"><?php echo $row['monitored']; ?></span>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right pr-4">
                                            <a href="cmdb.php?name=<?php echo $row['id']; ?>" class="btn btn-xs btn-outline-primary shadow-sm">Ver Datos</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Columna Derecha: Alertas y Fallos -->
        <div class="col-lg-4">
            <div class="minimal-card animate__animated animate__fadeInRight mb-4">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 font-weight-bold text-danger"><i class="fas fa-bell mr-2"></i>Monitoreo Crítico</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (empty(array_filter($problems_by_severity, function($x){return $x['count'] > 0;}))): ?>
                        <div class="p-5 text-center text-success">
                            <i class="fas fa-check-circle fa-3x mb-3"></i>
                            <p class="font-weight-bold">Servicios Operativos</p>
                            <small class="text-muted">No se detectan alertas pendientes.</small>
                        </div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($problems_by_severity as $sev): if($sev['count'] == 0) continue; ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center py-3">
                                    <span><span class="badge-dot bg-<?php echo $sev['bg']; ?>"></span> <?php echo $sev['name']; ?></span>
                                    <span class="font-weight-bold"><?php echo $row['count']; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="p-3">
                            <a href="problems.php" class="btn btn-sm btn-block btn-danger">Ir al Dashboard Zabbix</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Mini Tabla de Cargas -->
            <div class="minimal-card animate__animated animate__fadeInUp">
                <div class="card-header bg-white py-2">
                    <h6 class="mb-0 font-weight-bold small">Cargas Recientes</h6>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <tbody>
                            <?php foreach ($recentImports as $ri): ?>
                                <tr>
                                    <td class="small pl-3"><?php echo htmlspecialchars(substr($ri['filename'], 0, 20)); ?>...</td>
                                    <td class="text-right pr-3"><span class="badge badge-light text-muted">+<?php echo $ri['added_count']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Fila 3: Módulo de Infraestructura & Portmapping Vilaseca con Filtros Concatenados -->
    <?php if ($vilasecaStats['total_surveys'] > 0): ?>
    <div class="minimal-card mb-5 animate__animated animate__fadeInUp shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-1 font-weight-bold text-dark d-flex align-items-center">
                    <i class="fas fa-network-wired text-primary mr-2"></i> Infraestructura & Portmapping Vilaseca
                    <span class="badge badge-primary ml-2 px-2 py-1" style="font-size: 0.75rem;">Filtros Concatenados Activos</span>
                </h5>
                <p class="text-muted small mb-0">
                    Navegación jerárquica: <strong>Cliente ➔ Ciudad ➔ Localidad / Sede ➔ Área</strong> para análisis granular de levantamientos y cableado estructurado.
                </p>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="clientes/vilaseca/index.php" class="btn btn-sm btn-primary shadow-sm mr-2">
                    <i class="fas fa-chart-line mr-1"></i> Dashboard Vilaseca 360°
                </a>
                <a href="datacenter/viewer_3d.php?cliente=VILASECA" class="btn btn-sm btn-dark shadow-sm mr-2">
                    <i class="fas fa-cube mr-1"></i> Visor 3D Datacenter
                </a>
                <a href="portmapping.php" class="btn btn-sm btn-outline-secondary shadow-sm">
                    <i class="fas fa-file-excel mr-1"></i> Asistente de Mapeo
                </a>
            </div>
        </div>

        <!-- Métricas Rápidas Vilaseca -->
        <div class="row no-gutters bg-light border-bottom text-center">
            <div class="col-6 col-md-3 py-3 border-right">
                <span class="text-muted small text-uppercase font-weight-bold">Total Levantamientos</span>
                <h4 class="font-weight-bold text-primary mb-0"><?php echo number_format($vilasecaStats['total_surveys']); ?></h4>
            </div>
            <div class="col-6 col-md-3 py-3 border-right">
                <span class="text-muted small text-uppercase font-weight-bold">Ciudades</span>
                <h4 class="font-weight-bold text-info mb-0"><?php echo $vilasecaStats['total_cities']; ?></h4>
                <div class="small text-muted mt-1" style="font-size:0.75rem;">
                    <?php echo implode(' · ', array_slice($vilasecaStats['cities_list'], 0, 4)); ?><?php echo count($vilasecaStats['cities_list']) > 4 ? '...' : ''; ?>
                </div>
            </div>
            <div class="col-6 col-md-3 py-3 border-right">
                <span class="text-muted small text-uppercase font-weight-bold">Sedes / Localidades</span>
                <h4 class="font-weight-bold text-dark mb-0"><?php echo $vilasecaStats['total_locs']; ?></h4>
            </div>
            <div class="col-6 col-md-3 py-3">
                <span class="text-muted small text-uppercase font-weight-bold">Racks Mapeados</span>
                <h4 class="font-weight-bold text-success mb-0"><?php echo $vilasecaStats['total_racks']; ?></h4>
            </div>
        </div>

        <div class="card-body p-4">
            <!-- Barra de Filtros Concatenados -->
            <div class="p-3 mb-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                <div class="row align-items-end">
                    <!-- 1. Cliente -->
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="small text-uppercase font-weight-bold text-muted mb-1 d-flex align-items-center">
                            <i class="fas fa-building text-primary mr-1"></i> 1. Cliente
                        </label>
                        <select id="vldash-filter-client" class="form-control form-control-sm">
                            <option value="all">Todos los Clientes</option>
                        </select>
                    </div>

                    <!-- 2. Ciudad -->
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="small text-uppercase font-weight-bold text-muted mb-1 d-flex align-items-center">
                            <i class="fas fa-map-marker-alt text-danger mr-1"></i> 2. Ciudad
                        </label>
                        <select id="vldash-filter-city" class="form-control form-control-sm font-weight-bold">
                            <option value="all">Todas las Ciudades</option>
                        </select>
                    </div>

                    <!-- 3. Localidad / Sede -->
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="small text-uppercase font-weight-bold text-muted mb-1 d-flex align-items-center">
                            <i class="fas fa-warehouse text-info mr-1"></i> 3. Localidad / Sede
                        </label>
                        <select id="vldash-filter-loc" class="form-control form-control-sm">
                            <option value="all">Todas las Sedes</option>
                        </select>
                    </div>

                    <!-- 4. Área -->
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="small text-uppercase font-weight-bold text-muted mb-1 d-flex align-items-center">
                            <i class="fas fa-th-large text-warning mr-1"></i> 4. Área
                        </label>
                        <select id="vldash-filter-area" class="form-control form-control-sm">
                            <option value="all">Todas las Áreas</option>
                        </select>
                    </div>

                    <!-- Buscador Libre -->
                    <div class="col-md-2 col-sm-8 mb-2">
                        <label class="small text-uppercase font-weight-bold text-muted mb-1">
                            <i class="fas fa-search text-muted mr-1"></i> Buscar
                        </label>
                        <input type="text" id="vldash-filter-search" class="form-control form-control-sm" placeholder="Rack, equipo, IP...">
                    </div>

                    <!-- Botón Reset -->
                    <div class="col-md-1 col-sm-4 mb-2 text-right">
                        <button type="button" id="vldash-filter-reset" class="btn btn-sm btn-outline-secondary btn-block" title="Restablecer filtros">
                            <i class="fas fa-undo"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                    <span class="small text-muted" id="vldash-filter-count">
                        Mostrando <strong class="text-dark" id="vldash-visible-count"><?php echo count($vilasecaRecords); ?></strong> de <?php echo count($vilasecaRecords); ?> registros
                    </span>
                    <span class="small text-muted font-italic" id="vldash-active-path">
                        Filtro activo: Todas las Ciudades
                    </span>
                </div>
            </div>

            <!-- Tabla de Datos Vilaseca -->
            <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                <table class="table table-sm table-hover mb-0" id="vldash-main-table">
                    <thead class="bg-light sticky-top" style="z-index: 2;">
                        <tr>
                            <th style="width: 50px;" class="text-center">#</th>
                            <th style="width: 110px;">Cliente</th>
                            <th style="width: 120px;">Ciudad</th>
                            <th>Localidad / Sede</th>
                            <th>Área</th>
                            <th>Rack</th>
                            <th>Dispositivo / IP</th>
                            <th style="width: 80px;" class="text-center">Puertos</th>
                            <th style="width: 100px;" class="text-center">Tipo</th>
                            <th style="width: 80px;" class="text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="vldash-table-body">
                        <!-- Filas renderizadas dinámicamente por JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Script de Filtros Concatenados para Vilaseca -->
    <script>
    (function(){
        const allVilasecaData = <?php echo json_encode($vilasecaRecords, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS); ?> || [];

        const selClient = $('#vldash-filter-client');
        const selCity   = $('#vldash-filter-city');
        const selLoc    = $('#vldash-filter-loc');
        const selArea   = $('#vldash-filter-area');
        const inpSearch = $('#vldash-filter-search');

        // Inicializar dropdown de Clientes
        function initClients() {
            const clients = Array.from(new Set(allVilasecaData.map(r => r.client).filter(Boolean))).sort();
            selClient.empty().append('<option value="all">Todos los Clientes</option>');
            clients.forEach(c => selClient.append($('<option>').val(c).text(c)));
            if (clients.includes('VILASECA')) {
                selClient.val('VILASECA');
            }
        }

        // Cascada de Dropdowns
        function updateCascadingDropdowns() {
            const currentClient = selClient.val();
            const currentCity   = selCity.val();
            const currentLoc    = selLoc.val();
            const currentArea   = selArea.val();

            // 1. Filtrar por Cliente para obtener Ciudades disponibles
            let clientSubset = allVilasecaData;
            if (currentClient && currentClient !== 'all') {
                clientSubset = clientSubset.filter(r => (r.client || '').toUpperCase() === currentClient.toUpperCase());
            }

            const availCities = Array.from(new Set(clientSubset.map(r => r.ciudad).filter(Boolean))).sort();
            selCity.empty().append('<option value="all">Todas las Ciudades (' + availCities.length + ')</option>');
            availCities.forEach(c => selCity.append($('<option>').val(c).text(c)));
            if (availCities.includes(currentCity)) {
                selCity.val(currentCity);
            } else {
                selCity.val('all');
            }

            // 2. Filtrar por Ciudad para obtener Localidades disponibles
            let citySubset = clientSubset;
            const activeCity = selCity.val();
            if (activeCity && activeCity !== 'all') {
                citySubset = citySubset.filter(r => (r.ciudad || '').toUpperCase() === activeCity.toUpperCase());
            }

            const availLocs = Array.from(new Set(citySubset.map(r => r.location).filter(Boolean))).sort();
            selLoc.empty().append('<option value="all">Todas las Sedes (' + availLocs.length + ')</option>');
            availLocs.forEach(l => selLoc.append($('<option>').val(l).text(l)));
            if (availLocs.includes(currentLoc)) {
                selLoc.val(currentLoc);
            } else {
                selLoc.val('all');
            }

            // 3. Filtrar por Localidad para obtener Áreas disponibles
            let locSubset = citySubset;
            const activeLoc = selLoc.val();
            if (activeLoc && activeLoc !== 'all') {
                locSubset = locSubset.filter(r => (r.location || '').toUpperCase() === activeLoc.toUpperCase());
            }

            const availAreas = Array.from(new Set(locSubset.map(r => r.area).filter(Boolean))).sort();
            selArea.empty().append('<option value="all">Todas las Áreas (' + availAreas.length + ')</option>');
            availAreas.forEach(a => selArea.append($('<option>').val(a).text(a)));
            if (availAreas.includes(currentArea)) {
                selArea.val(currentArea);
            } else {
                selArea.val('all');
            }
        }

        // Renderizar tabla según filtros activos
        function renderVilasecaTable() {
            const fClient = selClient.val();
            const fCity   = selCity.val();
            const fLoc    = selLoc.val();
            const fArea   = selArea.val();
            const fSearch = (inpSearch.val() || '').trim().toLowerCase();

            const filtered = allVilasecaData.filter(r => {
                if (fClient && fClient !== 'all' && (r.client || '').toUpperCase() !== fClient.toUpperCase()) return false;
                if (fCity && fCity !== 'all' && (r.ciudad || '').toUpperCase() !== fCity.toUpperCase()) return false;
                if (fLoc && fLoc !== 'all' && (r.location || '').toUpperCase() !== fLoc.toUpperCase()) return false;
                if (fArea && fArea !== 'all' && (r.area || '').toUpperCase() !== fArea.toUpperCase()) return false;

                if (fSearch) {
                    const rowText = `${r.ciudad} ${r.location} ${r.area} ${r.rack} ${r.device_name} ${r.ip_address} ${r.device_type}`.toLowerCase();
                    if (!rowText.includes(fSearch)) return false;
                }
                return true;
            });

            // Actualizar contadores
            $('#vldash-visible-count').text(filtered.length);
            const pathParts = [];
            if (fClient && fClient !== 'all') pathParts.push(fClient);
            if (fCity && fCity !== 'all') pathParts.push(fCity);
            if (fLoc && fLoc !== 'all') pathParts.push(fLoc);
            if (fArea && fArea !== 'all') pathParts.push(fArea);
            $('#vldash-active-path').text(pathParts.length ? 'Ruta: ' + pathParts.join(' ➔ ') : 'Mostrando todo el inventario');

            const tbody = $('#vldash-table-body');
            tbody.empty();

            if (filtered.length === 0) {
                tbody.append(`
                    <tr>
                        <td colspan="10" class="text-center py-4 text-muted">
                            <i class="fas fa-inbox fa-2x mb-2 d-block opacity-5"></i>
                            No se encontraron registros para los filtros seleccionados.
                        </td>
                    </tr>
                `);
                return;
            }

            // Limitar a los primeros 100 resultados para máxima fluidez
            const toShow = filtered.slice(0, 100);
            toShow.forEach((r, idx) => {
                const tr = $('<tr>');
                tr.append(`<td class="text-center text-muted small">${r.id}</td>`);
                tr.append(`<td><span class="badge badge-light border text-dark font-weight-bold">${escapeHtml(r.client)}</span></td>`);
                tr.append(`<td><span class="badge badge-primary px-2">${escapeHtml(r.ciudad)}</span></td>`);
                tr.append(`<td class="font-weight-bold text-dark">${escapeHtml(r.location)}</td>`);
                tr.append(`<td><span class="badge badge-secondary px-2">${escapeHtml(r.area)}</span></td>`);
                tr.append(`<td>
                    <a href="datacenter/racks.php?cliente=VILASECA&search=${encodeURIComponent(r.rack)}" class="badge badge-light border text-dark font-weight-bold" title="Ver rack en Datacenter">
                        <i class="fas fa-server text-muted mr-1"></i>${escapeHtml(r.rack)}
                    </a>
                </td>`);
                tr.append(`<td>
                    <a href="portmapping.php?cliente=VILASECA&survey_id=${r.id}" class="text-primary font-weight-bold" title="Abrir Mapeo de ${escapeHtml(r.device_name)}">
                        <i class="fas fa-network-wired mr-1"></i>${escapeHtml(r.device_name)}
                    </a>
                    ${r.ip_address && r.ip_address !== '-' ? `<br><small class="text-muted font-monospace">${escapeHtml(r.ip_address)}</small>` : ''}
                </td>`);
                tr.append(`<td class="text-center font-weight-bold text-primary">${escapeHtml(r.ports_count)}</td>`);
                
                let badgeClass = 'badge-info';
                if ((r.device_type || '').toUpperCase() === 'SWITCH') badgeClass = 'badge-success';
                if ((r.device_type || '').toUpperCase() === 'ROUTER') badgeClass = 'badge-primary';
                if ((r.device_type || '').toUpperCase() === 'FIREWALL') badgeClass = 'badge-danger';
                tr.append(`<td class="text-center"><span class="badge ${badgeClass} px-2">${escapeHtml(r.device_type)}</span></td>`);
                
                tr.append(`<td class="text-right">
                    <a href="portmapping.php?cliente=VILASECA&survey_id=${r.id}" class="btn btn-xs btn-outline-primary" title="Abrir Mapeo de ${escapeHtml(r.device_name)}">
                        <i class="fas fa-network-wired"></i>
                    </a>
                </td>`);
                tbody.append(tr);
            });

            if (filtered.length > 100) {
                tbody.append(`
                    <tr>
                        <td colspan="10" class="text-center py-2 bg-light text-muted small">
                            Mostrando los primeros 100 resultados de ${filtered.length}. Usa los filtros para acotar la búsqueda.
                        </td>
                    </tr>
                `);
            }
        }

        function escapeHtml(str) {
            if (!str) return '';
            return $('<div>').text(str).html();
        }

        // Listeners
        selClient.on('change', function() {
            selCity.val('all');
            selLoc.val('all');
            selArea.val('all');
            updateCascadingDropdowns();
            renderVilasecaTable();
        });

        selCity.on('change', function() {
            selLoc.val('all');
            selArea.val('all');
            updateCascadingDropdowns();
            renderVilasecaTable();
        });

        selLoc.on('change', function() {
            selArea.val('all');
            updateCascadingDropdowns();
            renderVilasecaTable();
        });

        selArea.on('change', function() {
            renderVilasecaTable();
        });

        inpSearch.on('input', function() {
            renderVilasecaTable();
        });

        $('#vldash-filter-reset').on('click', function() {
            initClients();
            selCity.val('all');
            selLoc.val('all');
            selArea.val('all');
            inpSearch.val('');
            updateCascadingDropdowns();
            renderVilasecaTable();
        });

        // Inicialización
        initClients();
        updateCascadingDropdowns();
        renderVilasecaTable();
    })();
    </script>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>