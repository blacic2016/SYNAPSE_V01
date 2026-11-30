<?php
/**
 * Datacenter Racks Management - CMDB VILASECA / DCIM
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_once __DIR__ . '/../../src/db.php';
require_once __DIR__ . '/../../src/permissions_helper.php';

require_login();
if (!has_role('SUPER_ADMIN') && !has_module_access('datacenter') && !has_module_access('vilaseca')) {
    header("Location: " . PUBLIC_URL_PREFIX . "/dashboard.php");
    exit();
}

$pdo = getPDO();
$page_title = 'Datacenter - Racks / Gabinetes';

// Filtro de Cliente (Multitenancy / Vilaseca)
$client_filter = trim($_GET['cliente'] ?? $_GET['client'] ?? '');
if (empty($client_filter) && !has_role('SUPER_ADMIN') && has_module_access('vilaseca')) {
    $client_filter = 'VILASECA';
}

$room_filter = (int)($_GET['room_id'] ?? 0);
$city_filter = trim($_GET['city'] ?? '');
$location_filter = trim($_GET['location'] ?? '');

// Manejo de formulario (Crear/Editar/Eliminar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create') {
        $client = trim($_POST['client'] ?? $client_filter ?? 'VILASECA');
        $city = trim($_POST['city'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $room_id = (int)($_POST['room_id'] ?? 0);
        $total_u = (int)($_POST['total_u'] ?? 42);
        $numbering_dir = $_POST['numbering_dir'] ?? 'DOWN';
        $description = trim($_POST['description'] ?? '');
        
        // 1. VALIDACIÓN DE CAMPOS OBLIGATORIOS (Cliente, Ciudad, Ubicación, Nombre)
        if (empty($client) || empty($city) || empty($location) || empty($name)) {
            $_SESSION['flash_error'] = "Error: Para crear el rack son OBLIGATORIOS: Cliente, Ciudad, Ubicación y Nombre del Rack.";
        } else {
            // 2. REGLA DE UNICIDAD / PREVENCIÓN DE DUPLICADOS:
            // "no se cree esque pertenezcan al mismo ciudad , mims aubicaicon y minsmo nombre"
            $stmtCheck = $pdo->prepare("SELECT id, name FROM dc_racks 
                                         WHERE UPPER(TRIM(client)) = UPPER(TRIM(?)) 
                                           AND UPPER(TRIM(city)) = UPPER(TRIM(?)) 
                                           AND UPPER(TRIM(location)) = UPPER(TRIM(?)) 
                                           AND UPPER(TRIM(name)) = UPPER(TRIM(?)) 
                                         LIMIT 1");
            $stmtCheck->execute([$client, $city, $location, $name]);
            $existingRack = $stmtCheck->fetch();

            if ($existingRack) {
                $_SESSION['flash_error'] = "No se puede crear el rack: Ya existe un rack con el nombre '{$name}' en la ciudad '{$city}' y ubicación '{$location}' para el cliente '{$client}'.";
            } else {
                $roomIdVal = ($room_id > 0) ? $room_id : null;
                $stmt = $pdo->prepare("INSERT INTO dc_racks (name, room_id, client, city, location, total_u, numbering_dir, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $roomIdVal, $client, $city, $location, $total_u, $numbering_dir, $description]);
                $_SESSION['flash_msg'] = "Rack '{$name}' creado exitosamente para {$client} en {$city} - {$location}.";
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $client = trim($_POST['client'] ?? $client_filter ?? 'VILASECA');
        $city = trim($_POST['city'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $room_id = (int)($_POST['room_id'] ?? 0);
        $total_u = (int)($_POST['total_u'] ?? 42);
        $numbering_dir = $_POST['numbering_dir'] ?? 'DOWN';
        $description = trim($_POST['description'] ?? '');
        
        if ($id > 0) {
            if (empty($client) || empty($city) || empty($location) || empty($name)) {
                $_SESSION['flash_error'] = "Error: Cliente, Ciudad, Ubicación y Nombre del Rack son campos obligatorios.";
            } else {
                // Validación de duplicados para actualización
                $stmtCheck = $pdo->prepare("SELECT id FROM dc_racks 
                                             WHERE UPPER(TRIM(client)) = UPPER(TRIM(?)) 
                                               AND UPPER(TRIM(city)) = UPPER(TRIM(?)) 
                                               AND UPPER(TRIM(location)) = UPPER(TRIM(?)) 
                                               AND UPPER(TRIM(name)) = UPPER(TRIM(?)) 
                                               AND id != ? 
                                             LIMIT 1");
                $stmtCheck->execute([$client, $city, $location, $name, $id]);
                if ($stmtCheck->fetch()) {
                    $_SESSION['flash_error'] = "No se puede actualizar: Ya existe otro rack con el nombre '{$name}' en la ciudad '{$city}' y ubicación '{$location}' para el cliente '{$client}'.";
                } else {
                    $roomIdVal = ($room_id > 0) ? $room_id : null;
                    $stmt = $pdo->prepare("UPDATE dc_racks SET name=?, room_id=?, client=?, city=?, location=?, total_u=?, numbering_dir=?, description=? WHERE id=?");
                    $stmt->execute([$name, $roomIdVal, $client, $city, $location, $total_u, $numbering_dir, $description, $id]);
                    $_SESSION['flash_msg'] = "Rack '{$name}' actualizado exitosamente.";
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $pdo->beginTransaction();

                // 1. Limpiar archivos fisicos de fotografias del rack
                $stmtPhotos = $pdo->prepare("SELECT photos_json FROM dc_racks WHERE id = ?");
                $stmtPhotos->execute([$id]);
                $photosRaw = $stmtPhotos->fetchColumn();
                if ($photosRaw) {
                    $photos = json_decode($photosRaw, true) ?: [];
                    foreach ($photos as $p) {
                        $pUrl = $p['url'] ?? '';
                        if (!empty($pUrl)) {
                            $filePath = dirname(__DIR__, 2) . '/' . ltrim($pUrl, '/');
                            if (file_exists($filePath) && strpos($filePath, 'storage/uploads/racks/') !== false) {
                                @unlink($filePath);
                            }
                        }
                    }
                }

                // 2. Eliminar dispositivos asociados en cascada para evitar error de clave foranea
                $stmtDevs = $pdo->prepare("DELETE FROM dc_rack_devices WHERE rack_id = ?");
                $stmtDevs->execute([$id]);

                // 3. Eliminar el rack
                $stmt = $pdo->prepare("DELETE FROM dc_racks WHERE id = ?");
                $stmt->execute([$id]);

                $pdo->commit();
                $_SESSION['flash_msg'] = "Rack y sus dispositivos asociados eliminados correctamente.";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_SESSION['flash_error'] = "Error al eliminar rack: " . $e->getMessage();
            }
        }
    }
    
    $redirectUrl = "racks.php";
    $qParams = [];
    if ($client_filter) $qParams[] = "cliente=" . urlencode($client_filter);
    if ($room_filter) $qParams[] = "room_id=" . urlencode((string)$room_filter);
    if (!empty($qParams)) $redirectUrl .= "?" . implode("&", $qParams);

    header("Location: " . $redirectUrl);
    exit;
}

// Cargar Cuartos disponibles (filtrados por cliente si aplica)
$roomsQuery = "SELECT id, name, location, location_detail, client, city FROM dc_rooms WHERE 1=1";
$roomsParams = [];
if (!empty($client_filter)) {
    $roomsQuery .= " AND (UPPER(client) = UPPER(?) OR client IS NULL OR client = '')";
    $roomsParams[] = $client_filter;
}
$roomsQuery .= " ORDER BY name ASC";
$stmtRooms = $pdo->prepare($roomsQuery);
$stmtRooms->execute($roomsParams);
$rooms = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

// Cargar ciudades conocidas para autocompletado y filtros (incluyendo dc_rooms, dc_racks y ci_instances)
$cities1 = [];
$cities2 = [];
$cities3 = [];
try {
    $cities1 = $pdo->query("SELECT DISTINCT TRIM(city) FROM dc_racks WHERE city IS NOT NULL AND TRIM(city) != ''")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
try {
    $cities2 = $pdo->query("SELECT DISTINCT TRIM(city) FROM dc_rooms WHERE city IS NOT NULL AND TRIM(city) != ''")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
try {
    $cities3 = $pdo->query("SELECT DISTINCT TRIM(i.hostname) FROM ci_instances i JOIN ci_categories c ON i.category_id = c.id WHERE c.name = 'Ciudad' AND i.hostname IS NOT NULL AND TRIM(i.hostname) != ''")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
$cityMap = [];
foreach (array_merge($cities2, $cities1, $cities3) as $cVal) {
    $cClean = trim((string)$cVal);
    if ($cClean === '') continue;
    $cKey = mb_strtoupper($cClean, 'UTF-8');
    if (!isset($cityMap[$cKey])) $cityMap[$cKey] = $cClean;
}
$knownCities = array_values($cityMap);
sort($knownCities, SORT_NATURAL | SORT_FLAG_CASE);
if (empty($knownCities)) {
    $knownCities = ['Quito', 'Guayaquil', 'Cuenca', 'Daule', 'Amaguaña'];
}

// Cargar ubicaciones conocidas para autocompletado (separado para evitar error 1271 de colaciones MySQL)
$locs1 = [];
$locs2 = [];
try {
    $sqlLocsSurveys = "SELECT DISTINCT location FROM manual_portmap_surveys WHERE location IS NOT NULL AND location != ''";
    if (!empty($client_filter)) {
        $stmtLocs = $pdo->prepare($sqlLocsSurveys . " AND UPPER(client) LIKE ?");
        $stmtLocs->execute(['%' . strtoupper($client_filter) . '%']);
        $locs1 = $stmtLocs->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $locs1 = $pdo->query($sqlLocsSurveys)->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (Exception $e) {}
try {
    $locs2 = $pdo->query("SELECT DISTINCT location FROM dc_racks WHERE location IS NOT NULL AND location != ''")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
$knownLocations = array_values(array_unique(array_filter(array_merge($locs1, $locs2))));
sort($knownLocations, SORT_NATURAL | SORT_FLAG_CASE);
if (empty($knownLocations)) {
    $knownLocations = ['FADESA QUITO', 'SEMVRA QUITO AMAGUAÑA', 'DATACENTER PRINCIPAL'];
}

// Cargar Clientes conocidos
$knownClients = ['VILASECA', 'BANCO PICHINCHA', 'CLARO', 'SONDA INTERNO'];
try {
    $dbClients = $pdo->query("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(attributes_json, '$.client')) as cl FROM ci_instances WHERE attributes_json IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($dbClients as $dbc) {
        if (!empty($dbc) && !in_array(strtoupper($dbc), $knownClients)) $knownClients[] = strtoupper($dbc);
    }
} catch (Exception $e) {}

// Cargar Racks aplicando filtros de cliente, cuarto, etc.
$query = "SELECT r.*, rm.name as room_name, 
                 (SELECT COUNT(*) FROM dc_rack_devices rd WHERE rd.rack_id = r.id) as device_count 
          FROM dc_racks r 
          LEFT JOIN dc_rooms rm ON r.room_id = rm.id
          WHERE 1=1";
$params = [];

if (!empty($client_filter)) {
    $query .= " AND (UPPER(r.client) LIKE UPPER(?) OR UPPER(rm.client) LIKE UPPER(?))";
    $params[] = '%' . $client_filter . '%';
    $params[] = '%' . $client_filter . '%';
}

if ($room_filter > 0) {
    $query .= " AND r.room_id = ?";
    $params[] = $room_filter;
}

if (!empty($city_filter)) {
    $query .= " AND UPPER(r.city) = UPPER(?)";
    $params[] = $city_filter;
}

if (!empty($location_filter)) {
    $query .= " AND UPPER(r.location) = UPPER(?)";
    $params[] = $location_filter;
}

$query .= " ORDER BY r.client ASC, r.city ASC, r.location ASC, rm.name ASC, r.name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$racks = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hide_content_header = true;
require_once __DIR__ . '/../partials/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs4@1.11.5/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="css/rack_infographic.css?v=<?php echo filemtime(__DIR__ . '/css/rack_infographic.css'); ?>">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
    /* Estilos personalizados para DataTables en Racks */
    .dataTables_wrapper .dataTables_filter {
        text-align: right;
        margin-bottom: 0.5rem;
    }
    .dataTables_wrapper .dataTables_filter label {
        font-weight: 600;
        color: #495057;
        margin-bottom: 0;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .dataTables_wrapper .dataTables_filter input {
        border-radius: 6px;
        border: 1px solid #ced4da;
        padding: 5px 12px;
        font-size: 0.875rem;
        width: 260px !important;
        background-color: #fff;
        transition: all 0.2s ease-in-out;
    }
    .dataTables_wrapper .dataTables_filter input:focus {
        border-color: var(--color-accent, #1E40AF);
        box-shadow: 0 0 0 0.2rem rgba(30, 64, 175, 0.2);
        outline: none;
    }
    .dataTables_wrapper .dataTables_length {
        margin-bottom: 0.5rem;
    }
    .dataTables_wrapper .dataTables_length label {
        font-weight: 500;
        color: #495057;
        margin-bottom: 0;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .dataTables_wrapper .dataTables_length select {
        border-radius: 6px;
        border: 1px solid #ced4da;
        padding: 4px 8px;
        font-size: 0.875rem;
    }
    table.dataTable thead th {
        vertical-align: middle !important;
        user-select: none;
    }
    table.dataTable thead th:not(.no-sort) {
        cursor: pointer;
    }
    table.dataTable thead th:not(.no-sort):hover {
        background-color: #f1f3f5 !important;
    }
    .dataTables_wrapper .dataTables_info {
        font-size: 0.85rem;
        color: #6c757d;
        padding-top: 0.75rem;
    }
    .dataTables_wrapper .dataTables_paginate {
        padding-top: 0.5rem;
    }
    .dataTables_wrapper .pagination .page-item .page-link {
        font-size: 0.85rem;
        font-weight: 500;
    }
    .dataTables_wrapper .pagination .page-item.active .page-link {
        background-color: var(--color-accent, #1E40AF);
        border-color: var(--color-accent, #1E40AF);
        color: #ffffff !important;
    }
</style>

<div class="container-fluid pt-4">
    <!-- MENSAJES FLASH -->
    <?php if (isset($_SESSION['flash_msg'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            <i class="fas fa-check-circle mr-1"></i> <?php echo htmlspecialchars($_SESSION['flash_msg']); unset($_SESSION['flash_msg']); ?>
            <button type="button" class="close" data-dismiss="alert">&times;</button>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm">
            <i class="fas fa-exclamation-triangle mr-1"></i> <?php echo htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?>
            <button type="button" class="close" data-dismiss="alert">&times;</button>
        </div>
    <?php endif; ?>

    <!-- HEADER DE MÓDULO -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap: 12px;">
        <div>
            <h4 class="font-weight-bold m-0" style="color: var(--text-color);">
                <i class="fas fa-server mr-2" style="color: var(--color-accent);"></i>Gestión de Racks / Gabinetes de Datacenter
            </h4>
            <p class="text-muted small m-0">
                Administración de bastidores físicos, asignación geográfica por ciudad y ubicación, y mapeo de unidades U.
            </p>
        </div>
        <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
            <?php if (!empty($client_filter)): ?>
                <span class="badge badge-pill text-white font-weight-bold px-3 py-2 shadow-xs" style="background: var(--color-accent); font-size: 0.84rem;">
                    <i class="fas fa-building mr-1"></i>Cliente: <?php echo htmlspecialchars($client_filter); ?>
                </span>
                <?php if (strtoupper($client_filter) === 'VILASECA'): ?>
                    <a href="<?php echo PUBLIC_URL_PREFIX; ?>/clientes/vilaseca/index.php" class="btn btn-outline-secondary btn-sm font-weight-bold">
                        <i class="fas fa-arrow-left mr-1"></i>Centro Vilaseca
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="viewer_3d.php<?php echo $client_filter ? '?cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-info btn-sm font-weight-bold shadow-xs">
                <i class="fas fa-cube mr-1"></i> 3DViewer
            </a>
            <button class="btn btn-primary btn-sm font-weight-bold shadow-xs" data-toggle="modal" data-target="#createRackModal">
                <i class="fas fa-plus mr-1"></i> Crear Nuevo Rack
            </button>
        </div>
    </div>

    <!-- TARJETA DE FILTROS ANIDADOS EN CASCADA -->
    <div class="card border shadow-xs mb-3" style="border-radius: 10px; border-left: 4px solid var(--color-accent) !important; background: var(--bg-surface); border-color: var(--border-grid);">
        <div class="card-body p-3" style="background: var(--bg-canvas);">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap" style="gap: 8px;">
                <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                    <span class="badge badge-pill text-white px-2 py-1 font-weight-bold" style="background: var(--sonda-navy, #0F172A); font-size: 0.72rem; letter-spacing: 0.5px;">
                        <i class="fas fa-sliders-h mr-1" style="color: var(--color-accent);"></i>FILTROS ANIDADOS
                    </span>
                    <small class="text-muted font-weight-bold">Filtros dinámicos en cascada: la selección de Ciudad acota Sedes, Salas y Bastidores en tiempo real con paginación máxima de 20.</small>
                    <span class="badge badge-pill badge-info text-white font-weight-bold ml-1" id="racks-active-filter-badge" style="display:none; font-size: 0.72rem;">Filtro activo</span>
                </div>
                <div>
                    <button type="button" class="btn btn-xs btn-outline-danger font-weight-bold px-2 py-1 shadow-xs" id="btn-reset-racks-filters" onclick="resetRacksFilters()">
                        <i class="fas fa-undo-alt mr-1"></i> Limpiar Filtros
                    </button>
                </div>
            </div>
            <div class="row align-items-center" style="row-gap: 10px;">
                <!-- 1. CIUDAD -->
                <div class="col-md-3 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-city text-info mr-1"></i> 1. Ciudad:
                    </label>
                    <select id="rack-filter-city" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todas las Ciudades</option>
                    </select>
                </div>

                <!-- 2. SEDE / UBICACIÓN -->
                <div class="col-md-3 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-map-marker-alt text-danger mr-1"></i> 2. Sede / Ubicación:
                    </label>
                    <select id="rack-filter-location" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todas las Sedes</option>
                    </select>
                </div>

                <!-- 3. CUARTO / SALA -->
                <div class="col-md-2 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-door-open text-primary mr-1"></i> 3. Sala / Cuarto:
                    </label>
                    <select id="rack-filter-room" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todas las Salas</option>
                    </select>
                </div>

                <!-- 4. RACK / BASTIDOR -->
                <div class="col-md-2 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-server text-warning mr-1"></i> 4. Rack:
                    </label>
                    <select id="rack-filter-name" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todos los Racks</option>
                    </select>
                </div>

                <!-- 5. BÚSQUEDA RÁPIDA -->
                <div class="col-md-2 col-sm-12">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-search text-secondary mr-1"></i> 5. Búsqueda:
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="rack-filter-search" class="form-control font-weight-bold border-secondary" placeholder="Buscar...">
                        <div class="input-group-append">
                            <button class="btn btn-outline-secondary" type="button" onclick="$('#rack-filter-search').val('').trigger('input');" title="Limpiar">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TARJETA PRINCIPAL -->
    <div class="card card-outline card-primary shadow-xs" style="border-radius: 10px; overflow: hidden; border: 1px solid var(--border-grid);">
        <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                <span class="font-weight-bold text-dark small"><i class="fas fa-filter text-muted mr-1"></i>Filtros:</span>
                
                <?php if ($room_filter): ?>
                    <span class="badge badge-info px-2 py-1 font-weight-bold" style="background: #0284C7;">
                        Cuarto ID: <?php echo $room_filter; ?>
                        <a href="racks.php<?php echo $client_filter ? '?cliente=' . urlencode($client_filter) : ''; ?>" class="text-white ml-1">&times;</a>
                    </span>
                <?php endif; ?>

                <?php if (!empty($client_filter)): ?>
                    <span class="badge badge-pill text-white px-2 py-1 font-weight-bold" style="background: var(--color-accent);">
                        Cliente: <?php echo htmlspecialchars($client_filter); ?>
                        <?php if (has_role('SUPER_ADMIN')): ?>
                            <a href="racks.php" class="text-white ml-1">&times;</a>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="text-muted small">
                Racks listados: <strong><span id="racks-visible-count"><?php echo count($racks); ?></span> de <?php echo count($racks); ?></strong>
            </div>
        </div>

        <div class="card-body p-3">
            <div class="table-responsive">
                <table id="racksTable" class="table table-striped table-hover table-bordered m-0" style="font-size: 0.85rem; width: 100%;">
                    <thead class="bg-light">
                        <tr>
                            <th style="width: 50px;">ID</th>
                            <th>Cliente</th>
                            <th>Ciudad</th>
                            <th>Ubicación</th>
                            <th>Cuarto / Sala</th>
                            <th>Nombre Rack</th>
                            <th style="width: 110px;">Capacidad (U)</th>
                            <th style="width: 100px;">Equipos</th>
                            <th style="width: 220px;" class="text-center no-sort">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($racks as $rack): 
                            $rkCity = trim($rack['city'] ?: 'No asignada');
                            $rkLoc = trim($rack['location'] ?: 'General');
                            $rkRoom = trim($rack['room_name'] ?? 'Sin Cuarto');
                            $rkName = trim($rack['name'] ?? '');
                        ?>
                            <tr data-city="<?php echo htmlspecialchars($rkCity, ENT_QUOTES, 'UTF-8'); ?>"
                                data-location="<?php echo htmlspecialchars($rkLoc, ENT_QUOTES, 'UTF-8'); ?>"
                                data-room="<?php echo htmlspecialchars($rkRoom, ENT_QUOTES, 'UTF-8'); ?>"
                                data-name="<?php echo htmlspecialchars($rkName, ENT_QUOTES, 'UTF-8'); ?>">
                                <td class="font-weight-bold text-muted" data-order="<?php echo (int)$rack['id']; ?>"><?php echo $rack['id']; ?></td>
                                <td data-order="<?php echo htmlspecialchars($rack['client'] ?: 'VILASECA'); ?>">
                                    <span class="badge badge-warning text-dark font-weight-bold">
                                        <i class="fas fa-building mr-1"></i><?php echo htmlspecialchars($rack['client'] ?: 'VILASECA'); ?>
                                    </span>
                                </td>
                                <td data-order="<?php echo htmlspecialchars($rack['city'] ?: ''); ?>">
                                    <span class="badge badge-light border text-dark font-weight-bold">
                                        <i class="fas fa-city mr-1 text-info"></i><?php echo htmlspecialchars($rack['city'] ?: 'No asignada'); ?>
                                    </span>
                                </td>
                                <td data-order="<?php echo htmlspecialchars($rack['location'] ?: ''); ?>">
                                    <span class="font-weight-bold text-primary">
                                        <i class="fas fa-map-marker-alt mr-1 text-danger"></i><?php echo htmlspecialchars($rack['location'] ?: 'General'); ?>
                                    </span>
                                </td>
                                <td data-order="<?php echo htmlspecialchars($rack['room_name'] ?? ''); ?>">
                                    <span class="badge badge-info">
                                        <i class="fas fa-door-open mr-1"></i><?php echo htmlspecialchars($rack['room_name'] ?? 'Sin Cuarto'); ?>
                                    </span>
                                </td>
                                <td data-order="<?php echo htmlspecialchars($rack['name']); ?>">
                                    <strong class="text-navy" style="font-size: 0.92rem;">
                                        <i class="fas fa-server text-muted mr-1"></i><?php echo htmlspecialchars($rack['name']); ?>
                                    </strong>
                                    <?php if (!empty($rack['description'])): ?>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars($rack['description']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td data-order="<?php echo (int)$rack['total_u']; ?>">
                                    <span class="badge badge-dark"><?php echo htmlspecialchars($rack['total_u']); ?>U</span>
                                    <small class="d-block text-muted">
                                        <i class="fas fa-arrow-<?php echo ($rack['numbering_dir'] ?? 'DOWN') === 'UP' ? 'down' : 'up'; ?>"></i>
                                        <?php echo ($rack['numbering_dir'] ?? 'DOWN') === 'UP' ? 'U1 Arriba' : 'U1 Abajo'; ?>
                                    </small>
                                </td>
                                <td data-order="<?php echo (int)$rack['device_count']; ?>">
                                    <span class="badge badge-success px-2 py-1">
                                        <i class="fas fa-microchip mr-1"></i><?php echo $rack['device_count']; ?> equipos
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-primary font-weight-bold" title="Ver Diagrama Infográfico (Solo Lectura)" onclick="openRackView(<?php echo $rack['id']; ?>)">
                                            <i class="fas fa-eye mr-1"></i> View
                                        </button>
                                        <a href="viewer_3d.php?room_id=<?php echo $rack['room_id']; ?>&rack_id=<?php echo $rack['id']; ?><?php echo $client_filter ? '&cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-info font-weight-bold" title="Ver en 3DViewer">
                                            <i class="fas fa-cube"></i>
                                        </a>
                                        <a href="rack_builder.php?id=<?php echo $rack['id']; ?><?php echo $client_filter ? '&cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-secondary font-weight-bold" title="Abrir Rack Builder 2D">
                                            <i class="fas fa-cubes"></i>
                                        </a>
                                        <button type="button" class="btn btn-info font-weight-bold btn-edit-rack" title="Editar Propiedades" data-id="<?php echo (int)$rack['id']; ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-danger font-weight-bold btn-delete-rack" title="Eliminar Rack" data-id="<?php echo (int)$rack['id']; ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- DATALISTS PARA AUTOCOMPLETADO DE CIUDADES Y UBICACIONES -->
<datalist id="list_cities">
    <?php foreach ($knownCities as $kc): ?>
        <option value="<?php echo htmlspecialchars($kc); ?>">
    <?php endforeach; ?>
</datalist>

<datalist id="list_locations">
    <?php foreach ($knownLocations as $kl): ?>
        <option value="<?php echo htmlspecialchars($kl); ?>">
    <?php endforeach; ?>
</datalist>

<!-- MODAL CREAR RACK -->
<div class="modal fade" id="createRackModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title font-weight-bold">
                    <i class="fas fa-plus-circle mr-2"></i> Crear Nuevo Rack / Gabinete
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <i class="fas fa-info-circle mr-1"></i> Para garantizar la integridad técnica y prevenir duplicados, <strong>Cliente, Ciudad, Ubicación y Nombre del Rack son obligatorios</strong>. No se permite crear dos racks con el mismo nombre en la misma ciudad y ubicación.
                    </div>

                    <div class="row">
                        <!-- CLIENTE (OBLIGATORIO) -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cliente <span class="text-danger">*</span></label>
                            <input type="text" name="client" class="form-control font-weight-bold text-uppercase" 
                                   value="<?php echo htmlspecialchars($client_filter ?: 'VILASECA'); ?>" 
                                   required placeholder="Ej. VILASECA">
                            <small class="text-muted">Asigna este rack al cliente específico.</small>
                        </div>

                        <!-- CIUDAD (OBLIGATORIO) -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ciudad <span class="text-danger">*</span></label>
                            <input type="text" name="city" id="create_city" list="list_cities" class="form-control font-weight-bold" 
                                   required placeholder="Ej. Quito, Guayaquil...">
                            <small class="text-muted">Ciudad física donde se ubica el bastidor.</small>
                        </div>

                        <!-- UBICACIÓN (OBLIGATORIO) -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ubicación / Sede <span class="text-danger">*</span></label>
                            <input type="text" name="location" id="create_location" list="list_locations" class="form-control font-weight-bold" 
                                   required placeholder="Ej. FADESA QUITO, SEMVRA QUITO...">
                            <small class="text-muted">Edificio, planta o sede técnica.</small>
                        </div>

                        <!-- NOMBRE DEL RACK (OBLIGATORIO) -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Nombre del Rack <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control font-weight-bold" 
                                   required placeholder="Ej. RACK 01, R01, Gabinete Core">
                            <small class="text-muted">Identificador único dentro de la sede.</small>
                        </div>

                        <!-- CUARTO / SALA (ROOM) -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cuarto / Sala (Opcional)</label>
                            <select name="room_id" id="create_room_id" class="form-control font-weight-bold">
                                <option value="0">-- Sin Asignar a Sala --</option>
                            </select>
                            <small class="text-muted text-info"><i class="fas fa-info-circle mr-1"></i>Solo se listan salas de la Ciudad y Sede elegidas.</small>
                        </div>

                        <!-- CAPACIDAD EN U -->
                        <div class="col-md-3 form-group">
                            <label class="font-weight-bold text-navy small">Capacidad (U) <span class="text-danger">*</span></label>
                            <input type="number" name="total_u" class="form-control font-weight-bold" value="42" min="1" max="100" required>
                        </div>

                        <!-- DIRECCIÓN DE NUMERACIÓN -->
                        <div class="col-md-3 form-group">
                            <label class="font-weight-bold text-navy small">Numeración U1</label>
                            <select name="numbering_dir" class="form-control">
                                <option value="DOWN">Abajo (U1 inferior)</option>
                                <option value="UP">Arriba (U1 superior)</option>
                            </select>
                        </div>

                        <!-- DESCRIPCIÓN -->
                        <div class="col-md-12 form-group mb-0">
                            <label class="font-weight-bold text-navy small">Descripción / Notas</label>
                            <textarea name="description" class="form-control" rows="2" placeholder="Propósito del rack, equipos principales, etc."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm font-weight-bold" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm font-weight-bold px-3">
                        <i class="fas fa-save mr-1"></i> Guardar Rack
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDITAR RACK -->
<div class="modal fade" id="editRackModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-info text-white py-3">
                <h5 class="modal-title font-weight-bold">
                    <i class="fas fa-edit mr-2"></i> Editar Propiedades del Rack
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_rack_id">
                <div class="modal-body p-4">
                    <div class="row">
                        <!-- CLIENTE -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cliente <span class="text-danger">*</span></label>
                            <input type="text" name="client" id="edit_client" class="form-control font-weight-bold text-uppercase" required>
                        </div>

                        <!-- CIUDAD -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ciudad <span class="text-danger">*</span></label>
                            <input type="text" name="city" id="edit_city" list="list_cities" class="form-control font-weight-bold" required>
                        </div>

                        <!-- UBICACIÓN -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ubicación / Sede <span class="text-danger">*</span></label>
                            <input type="text" name="location" id="edit_location" list="list_locations" class="form-control font-weight-bold" required>
                        </div>

                        <!-- NOMBRE -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Nombre del Rack <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control font-weight-bold" required>
                        </div>

                        <!-- CUARTO -->
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cuarto / Sala</label>
                            <select name="room_id" id="edit_room_id" class="form-control font-weight-bold">
                                <option value="0">-- Sin Asignar a Sala --</option>
                                <?php foreach ($rooms as $rm): ?>
                                    <option value="<?php echo $rm['id']; ?>">
                                        <?php echo htmlspecialchars($rm['name'] . ($rm['location'] ? ' (' . $rm['location'] . ')' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- CAPACIDAD U -->
                        <div class="col-md-3 form-group">
                            <label class="font-weight-bold text-navy small">Capacidad (U) <span class="text-danger">*</span></label>
                            <input type="number" name="total_u" id="edit_total_u" class="form-control font-weight-bold" min="1" max="100" required>
                        </div>

                        <!-- NUMERACIÓN -->
                        <div class="col-md-3 form-group">
                            <label class="font-weight-bold text-navy small">Numeración U1</label>
                            <select name="numbering_dir" id="edit_numbering_dir" class="form-control">
                                <option value="DOWN">Abajo (U1 inferior)</option>
                                <option value="UP">Arriba (U1 superior)</option>
                            </select>
                        </div>

                        <!-- DESCRIPCIÓN -->
                        <div class="col-md-12 form-group mb-0">
                            <label class="font-weight-bold text-navy small">Descripción / Notas</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm font-weight-bold" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold px-3">
                        <i class="fas fa-save mr-1"></i> Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function deleteRack(id, name, $row) {
        if (!$row || !$row.length) {
            $row = $(`tr[data-id="${id}"]`);
        }
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: '¿Eliminar Rack?',
                html: `¿Estás seguro de que deseas eliminar el bastidor <strong>${$('<div>').text(name).html()}</strong>?<br><small class="text-danger mt-2 d-block"><i class="fas fa-exclamation-triangle mr-1"></i>Se eliminarán también los equipos y asignaciones dentro de este rack.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash mr-1"></i> Sí, eliminar',
                cancelButtonText: 'Cancelar',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    return fetch('api.php?action=delete_rack', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `id=${encodeURIComponent(id)}`
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP ${response.status}`);
                        }
                        return response.json();
                    })
                    .then(data => {
                        if (!data.success) {
                            throw new Error(data.message || 'No se pudo eliminar el rack.');
                        }
                        return data;
                    })
                    .catch(error => {
                        Swal.showValidationMessage(`Error: ${error.message}`);
                    });
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        icon: 'success',
                        title: '¡Eliminado!',
                        text: `El rack "${name}" ha sido eliminado exitosamente.`,
                        timer: 1800,
                        showConfirmButton: false
                    });

                    // Remover fila de la tabla en vivo sin recargar
                    if (racksTable && $row && $row.length) {
                        racksTable.row($row).remove().draw(false);
                        updateRacksFilterBadgeAndCount();
                    } else {
                        setTimeout(() => window.location.reload(), 1200);
                    }
                }
            });
        } else {
            if (confirm(`¿Estás seguro de que deseas eliminar el rack "${name}"? Se perderán las asignaciones de equipos dentro del bastidor.`)) {
                let form = document.createElement('form');
                form.method = 'POST';
                form.action = 'racks.php<?php echo $client_filter ? "?cliente=" . urlencode($client_filter) : ""; ?>';
                let act = document.createElement('input'); act.type = 'hidden'; act.name = 'action'; act.value = 'delete'; form.appendChild(act);
                let idInp = document.createElement('input'); idInp.type = 'hidden'; idInp.name = 'id'; idInp.value = id; form.appendChild(idInp);
                document.body.appendChild(form);
                form.submit();
            }
        }
    }

    const RACKS_DATA_MAP = <?php 
        $rMap = [];
        foreach ($racks as $rItem) {
            $rMap[(int)$rItem['id']] = $rItem;
        }
        echo json_encode($rMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    ?> || {};

    const ALL_MODAL_ROOMS = <?php echo json_encode(array_map(function($rm) {
        return [
            'id' => (int)($rm['id'] ?? 0),
            'name' => trim(($rm['name'] ?? '') ?: ''),
            'city' => trim(($rm['city'] ?? '') ?: 'No asignada'),
            'location' => trim(($rm['location'] ?? '') ?: (($rm['location_detail'] ?? '') ?: 'General'))
        ];
    }, $rooms), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    function filterModalRooms(modalPrefix, city, location, selectedRoomId) {
        const selectElem = $(`#${modalPrefix}_room_id`);
        if (!selectElem.length) return;
        selectElem.empty();
        selectElem.append($('<option>').val(0).text('-- Sin Asignar a Sala --'));

        const cityUpper = (city || '').trim().toUpperCase();
        const locUpper = (location || '').trim().toUpperCase();

        const matching = ALL_MODAL_ROOMS.filter(rm => {
            const matchCity = !cityUpper || (rm.city && rm.city.trim().toUpperCase() === cityUpper);
            const matchLoc = !locUpper || (rm.location && rm.location.trim().toUpperCase() === locUpper);
            return matchCity && matchLoc;
        }).sort((a,b) => a.name.localeCompare(b.name));

        matching.forEach(rm => {
            selectElem.append($('<option>').val(rm.id).text(`${rm.name} (${rm.location})`));
        });

        if (selectedRoomId > 0 && matching.some(m => m.id == selectedRoomId)) {
            selectElem.val(selectedRoomId);
        } else {
            selectElem.val(0);
        }
    }

    function editRack(rack) {
        if (!rack) return;
        $("#edit_rack_id").val(rack.id);
        $("#edit_client").val(rack.client || 'VILASECA');
        $("#edit_city").val(rack.city || '');
        $("#edit_location").val(rack.location || '');
        $("#edit_name").val(rack.name || '');
        filterModalRooms('edit', rack.city, rack.location, rack.room_id || 0);
        $("#edit_total_u").val(rack.total_u || 42);
        $("#edit_numbering_dir").val(rack.numbering_dir || 'DOWN');
        $("#edit_description").val(rack.description || '');
        $("#editRackModal").modal('show');
    }

    // Delegación de eventos sobre la tabla para asegurar funcionamiento en cualquier página de DataTables
    $(document).on('click', '.btn-edit-rack', function(e) {
        e.preventDefault();
        const rId = $(this).data('id');
        const rackObj = RACKS_DATA_MAP[rId];
        if (rackObj) {
            editRack(rackObj);
        } else {
            console.error('Rack no encontrado para edición:', rId);
        }
    });

    $(document).on('click', '.btn-delete-rack', function(e) {
        e.preventDefault();
        const btn = $(this);
        const rId = btn.data('id');
        const rackObj = RACKS_DATA_MAP[rId];
        const rName = rackObj ? rackObj.name : (btn.attr('data-name') || 'Rack');
        deleteRack(rId, rName, btn.closest('tr'));
    });
</script>

<?php require_once __DIR__ . '/partials/rack_infographic_modal.php'; ?>

<!-- DataTables JS & Bootstrap 4 integration -->
<script src="https://cdn.jsdelivr.net/npm/datatables.net@1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs4@1.11.5/js/dataTables.bootstrap4.min.js"></script>

<script>
// Datos base de racks para filtrado anidado en cascada
const ALL_RACKS = <?php echo json_encode(array_map(function($r) {
    return [
        'id' => (int)$r['id'],
        'city' => trim($r['city'] ?: 'No asignada'),
        'location' => trim($r['location'] ?: 'General'),
        'room_name' => trim($r['room_name'] ?: 'Sin Cuarto'),
        'name' => trim($r['name'] ?: '')
    ];
}, $racks), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

let racksTable = null;

// Filtro personalizado de DataTables para Racks
$.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
    if (!settings.nTable || settings.nTable.id !== 'racksTable') {
        return true;
    }
    const rowNode = settings.aoData[dataIndex] ? settings.aoData[dataIndex].nTr : null;
    if (!rowNode) return true;

    const $row = $(rowNode);
    const rowCity = ($row.attr('data-city') || '').trim().toUpperCase();
    const rowLoc = ($row.attr('data-location') || '').trim().toUpperCase();
    const rowRoom = ($row.attr('data-room') || '').trim().toUpperCase();
    const rowName = ($row.attr('data-name') || '').trim().toUpperCase();

    const filterCity = ($('#rack-filter-city').val() || 'all').trim().toUpperCase();
    const filterLoc = ($('#rack-filter-location').val() || 'all').trim().toUpperCase();
    const filterRoom = ($('#rack-filter-room').val() || 'all').trim().toUpperCase();
    const filterName = ($('#rack-filter-name').val() || 'all').trim().toUpperCase();

    if (filterCity !== 'ALL' && rowCity !== filterCity) {
        return false;
    }
    if (filterLoc !== 'ALL' && rowLoc !== filterLoc) {
        return false;
    }
    if (filterRoom !== 'ALL' && rowRoom !== filterRoom) {
        return false;
    }
    if (filterName !== 'ALL' && rowName !== filterName) {
        return false;
    }
    return true;
});

$(document).ready(function() {
    // 1. Inicializar DataTables con paginación máxima de 20
    racksTable = $('#racksTable').DataTable({
        pageLength: 20,
        lengthMenu: [[10, 20], [10, "20 (Máximo)"]],
        order: [[5, 'asc']], // Ordenar por Nombre de Rack ascendente por defecto
        columnDefs: [
            { targets: 'no-sort', orderable: false, searchable: false }
        ],
        dom: "<'row mb-2 align-items-center'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-md-right'i>>" +
             "<'row'<'col-sm-12'tr>>" +
             "<'row mt-3 align-items-center'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7 d-flex justify-content-md-end'p>>",
        language: {
            lengthMenu: "Mostrar _MENU_ racks por página",
            info: "Mostrando _START_ a _END_ de _TOTAL_ racks",
            infoEmpty: "Mostrando 0 a 0 de 0 racks",
            infoFiltered: "(filtrado de un total de _MAX_ racks)",
            zeroRecords: "<div class='py-4 text-center text-muted'><i class='fas fa-search fa-2x mb-2 text-muted opacity-50 d-block'></i>No se encontraron racks que coincidan con la búsqueda.</div>",
            emptyTable: "<div class='py-4 text-center text-muted'><i class='fas fa-server fa-2x mb-2 text-muted opacity-50 d-block'></i>No hay racks registrados en el sistema.</div>",
            paginate: {
                first: '<i class="fas fa-angle-double-left"></i>',
                previous: '<i class="fas fa-chevron-left"></i> Anterior',
                next: 'Siguiente <i class="fas fa-chevron-right"></i>',
                last: '<i class="fas fa-angle-double-right"></i>'
            }
        },
        autoWidth: false
    });

    // 2. Poblar opciones iniciales de los filtros anidados
    initNestedRacksFilters();

    // 3. Eventos en cascada
    $('#rack-filter-city').on('change', function() {
        const selectedCity = $(this).val();
        updateRacksLocationDropdown(selectedCity);
        applyRacksFilters();
    });

    $('#rack-filter-location').on('change', function() {
        const selectedCity = $('#rack-filter-city').val();
        const selectedLoc = $(this).val();
        updateRacksRoomDropdown(selectedCity, selectedLoc);
        applyRacksFilters();
    });

    $('#rack-filter-room').on('change', function() {
        const selectedCity = $('#rack-filter-city').val();
        const selectedLoc = $('#rack-filter-location').val();
        const selectedRoom = $(this).val();
        updateRacksNameDropdown(selectedCity, selectedLoc, selectedRoom);
        applyRacksFilters();
    });

    $('#rack-filter-name').on('change', function() {
        applyRacksFilters();
    });

    $('#rack-filter-search').on('input keyup', function() {
        applyRacksFilters();
    });

    // Filtro dinámico de salas en modales para prevenir mezclar racks de distintas localidades
    $('#create_city, #create_location').on('input change blur', function() {
        filterModalRooms('create', $('#create_city').val(), $('#create_location').val(), $('#create_room_id').val());
    });
    $('#createRackModal').on('show.bs.modal', function() {
        filterModalRooms('create', $('#create_city').val(), $('#create_location').val(), 0);
    });

    $('#edit_city, #edit_location').on('input change blur', function() {
        filterModalRooms('edit', $('#edit_city').val(), $('#edit_location').val(), $('#edit_room_id').val());
    });

    // Detección automática de rack específico desde la URL (?id=, ?rack_id= o ?search=)
    const urlParams = new URLSearchParams(window.location.search);
    const targetRackId = parseInt(urlParams.get('id') || urlParams.get('rack_id') || 0);
    const targetSearch = (urlParams.get('search') || '').trim();

    if (targetSearch !== '') {
        $('#rack-filter-search').val(targetSearch);
        applyRacksFilters();
    } else if (targetRackId > 0) {
        const foundRack = ALL_RACKS.find(r => parseInt(r.id) === targetRackId);
        if (foundRack && foundRack.name) {
            $('#rack-filter-search').val(foundRack.name);
            applyRacksFilters();
        }
    }

    if (targetRackId > 0) {
        // Abrir automáticamente la vista infográfica del rack específico
        setTimeout(function() {
            if (typeof openRackView === 'function') {
                openRackView(targetRackId);
            }
        }, 300);
    }

    // Contador y badge inicial
    updateRacksFilterBadgeAndCount();
});

// Inicializar selects
function initNestedRacksFilters() {
    const citiesMap = new Map();
    ALL_RACKS.forEach(r => {
        const c = (r.city || '').trim();
        if (c) {
            const key = c.toUpperCase();
            if (!citiesMap.has(key)) {
                citiesMap.set(key, c);
            }
        }
    });

    const citySelect = $('#rack-filter-city');
    citySelect.empty().append($('<option>').val('all').text('Todas las Ciudades (' + citiesMap.size + ')'));
    Array.from(citiesMap.values()).sort((a,b) => a.localeCompare(b)).forEach(c => {
        citySelect.append($('<option>').val(c).text(c));
    });

    updateRacksLocationDropdown('all');
}

// Actualizar sedes según la ciudad seleccionada
function updateRacksLocationDropdown(city) {
    const locMap = new Map();
    const cityUpper = (city || 'all').trim().toUpperCase();
    ALL_RACKS.forEach(r => {
        if (cityUpper === 'ALL' || (r.city && r.city.trim().toUpperCase() === cityUpper)) {
            const l = (r.location || '').trim();
            if (l) {
                const key = l.toUpperCase();
                if (!locMap.has(key)) {
                    locMap.set(key, l);
                }
            }
        }
    });

    const locSelect = $('#rack-filter-location');
    const currentLoc = locSelect.val();
    locSelect.empty().append($('<option>').val('all').text('Todas las Sedes (' + locMap.size + ')'));
    Array.from(locMap.values()).sort((a,b) => a.localeCompare(b)).forEach(l => {
        locSelect.append($('<option>').val(l).text(l));
    });

    if (currentLoc && locMap.has(currentLoc.toUpperCase())) {
        locSelect.val(currentLoc);
    } else {
        locSelect.val('all');
    }

    updateRacksRoomDropdown(city, locSelect.val());
}

// Actualizar salas según ciudad y sede
function updateRacksRoomDropdown(city, location) {
    const roomMap = new Map();
    const cityUpper = (city || 'all').trim().toUpperCase();
    const locUpper = (location || 'all').trim().toUpperCase();
    ALL_RACKS.forEach(r => {
        const matchCity = (cityUpper === 'ALL' || (r.city && r.city.trim().toUpperCase() === cityUpper));
        const matchLoc = (locUpper === 'ALL' || (r.location && r.location.trim().toUpperCase() === locUpper));
        if (matchCity && matchLoc && r.room_name) {
            const rm = r.room_name.trim();
            const key = rm.toUpperCase();
            if (!roomMap.has(key)) {
                roomMap.set(key, rm);
            }
        }
    });

    const roomSelect = $('#rack-filter-room');
    const currentRoom = roomSelect.val();
    roomSelect.empty().append($('<option>').val('all').text('Todas las Salas (' + roomMap.size + ')'));
    Array.from(roomMap.values()).sort((a,b) => a.localeCompare(b)).forEach(rm => {
        roomSelect.append($('<option>').val(rm).text(rm));
    });

    if (currentRoom && roomMap.has(currentRoom.toUpperCase())) {
        roomSelect.val(currentRoom);
    } else {
        roomSelect.val('all');
    }

    updateRacksNameDropdown(city, location, roomSelect.val());
}

// Actualizar racks según ciudad, sede y sala
function updateRacksNameDropdown(city, location, room) {
    const nameMap = new Map();
    const cityUpper = (city || 'all').trim().toUpperCase();
    const locUpper = (location || 'all').trim().toUpperCase();
    const roomUpper = (room || 'all').trim().toUpperCase();
    ALL_RACKS.forEach(r => {
        const matchCity = (cityUpper === 'ALL' || (r.city && r.city.trim().toUpperCase() === cityUpper));
        const matchLoc = (locUpper === 'ALL' || (r.location && r.location.trim().toUpperCase() === locUpper));
        const matchRoom = (roomUpper === 'ALL' || (r.room_name && r.room_name.trim().toUpperCase() === roomUpper));
        if (matchCity && matchLoc && matchRoom && r.name) {
            const n = r.name.trim();
            const key = n.toUpperCase();
            if (!nameMap.has(key)) {
                nameMap.set(key, n);
            }
        }
    });

    const nameSelect = $('#rack-filter-name');
    const currentName = nameSelect.val();
    nameSelect.empty().append($('<option>').val('all').text('Todos los Racks (' + nameMap.size + ')'));
    Array.from(nameMap.values()).sort((a,b) => a.localeCompare(b)).forEach(n => {
        nameSelect.append($('<option>').val(n).text(n));
    });

    if (currentName && nameMap.has(currentName.toUpperCase())) {
        nameSelect.val(currentName);
    } else {
        nameSelect.val('all');
    }
}

// Aplicar filtros anidados en DataTables
function applyRacksFilters() {
    if (!racksTable) return;

    const searchVal = $('#rack-filter-search').val().trim();
    racksTable.search(searchVal);
    racksTable.draw();

    updateRacksFilterBadgeAndCount();
}

function updateRacksFilterBadgeAndCount() {
    if (!racksTable) return;
    const cityVal = $('#rack-filter-city').val();
    const locVal = $('#rack-filter-location').val();
    const roomVal = $('#rack-filter-room').val();
    const nameVal = $('#rack-filter-name').val();
    const searchVal = $('#rack-filter-search').val().trim();

    const isFiltered = (cityVal !== 'all' || locVal !== 'all' || roomVal !== 'all' || nameVal !== 'all' || searchVal !== '');
    $('#racks-active-filter-badge').toggle(isFiltered);

    const info = racksTable.page.info();
    $('#racks-visible-count').text(info.recordsDisplay);
}

// Limpiar filtros
function resetRacksFilters() {
    $('#rack-filter-city').val('all');
    updateRacksLocationDropdown('all');
    $('#rack-filter-location').val('all');
    updateRacksRoomDropdown('all', 'all');
    $('#rack-filter-room').val('all');
    updateRacksNameDropdown('all', 'all', 'all');
    $('#rack-filter-name').val('all');
    $('#rack-filter-search').val('');

    // Limpiar estado DataTables
    if (racksTable) {
        racksTable.search('').draw();
    }

    // Limpiar parámetros residuales de URL (room_id, id, rack_id, search) sin recargar
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        let hadFilters = false;
        ['room_id', 'id', 'rack_id', 'search'].forEach(p => {
            if (url.searchParams.has(p)) {
                url.searchParams.delete(p);
                hadFilters = true;
            }
        });
        if (hadFilters) {
            window.history.replaceState({}, document.title, url.pathname + (url.searchParams.toString() ? '?' + url.searchParams.toString() : ''));
        }
    }

    applyRacksFilters();
}
</script>

<script src="js/rack_infographic.js?v=<?php echo filemtime(__DIR__ . '/js/rack_infographic.js'); ?>"></script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
