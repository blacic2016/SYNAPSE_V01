<?php
/**
 * Datacenter Rooms Management - CMDB VILASECA / DCIM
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
$page_title = 'Datacenter - Cuartos y Salas';

// Filtro de Cliente (Multitenancy / Vilaseca)
$client_filter = trim($_GET['cliente'] ?? $_GET['client'] ?? '');
if (empty($client_filter) && !has_role('SUPER_ADMIN') && has_module_access('vilaseca')) {
    $client_filter = 'VILASECA';
}

// Manejo de formulario (Crear/Editar/Eliminar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $client = trim($_POST['client'] ?? $client_filter ?? 'VILASECA');
        $city = trim($_POST['city'] ?? '');
        $location = trim($_POST['location'] ?? $_POST['location_detail'] ?? '');
        $location_detail = $location;
        $width = (float)($_POST['width_meters'] ?? 6.0);
        $length = (float)($_POST['length_meters'] ?? 6.0);
        $floor_height = !empty($_POST['floor_height_meters']) ? (float)$_POST['floor_height_meters'] : null;
        
        if (empty($name) || empty($client)) {
            $_SESSION['flash_error'] = "Error: El Nombre del Cuarto y el Cliente son obligatorios.";
        } else {
            // Verificar duplicados de cuartos por cliente, sede y nombre
            $stmtCheck = $pdo->prepare("SELECT id FROM dc_rooms WHERE UPPER(TRIM(client)) = UPPER(TRIM(?)) AND UPPER(TRIM(COALESCE(location, ''))) = UPPER(TRIM(?)) AND UPPER(TRIM(name)) = UPPER(TRIM(?)) LIMIT 1");
            $stmtCheck->execute([$client, $location, $name]);
            if ($stmtCheck->fetch()) {
                $_SESSION['flash_error'] = "No se puede crear el cuarto: Ya existe una sala con el nombre '{$name}' en la sede '{$location}' para el cliente '{$client}'.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO dc_rooms (name, client, city, location, location_detail, width_meters, length_meters, floor_height_meters) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $client, $city, $location, $location_detail, $width, $length, $floor_height]);
                $_SESSION['flash_msg'] = "Cuarto '{$name}' creado exitosamente para el cliente {$client}.";
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $client = trim($_POST['client'] ?? $client_filter ?? 'VILASECA');
        $city = trim($_POST['city'] ?? '');
        $location = trim($_POST['location'] ?? $_POST['location_detail'] ?? '');
        $location_detail = $location;
        $width = (float)($_POST['width_meters'] ?? 6.0);
        $length = (float)($_POST['length_meters'] ?? 6.0);
        $floor_height = !empty($_POST['floor_height_meters']) ? (float)$_POST['floor_height_meters'] : null;
        
        if ($id > 0 && !empty($name) && !empty($client)) {
            $stmtCheck = $pdo->prepare("SELECT id FROM dc_rooms WHERE UPPER(TRIM(client)) = UPPER(TRIM(?)) AND UPPER(TRIM(COALESCE(location, ''))) = UPPER(TRIM(?)) AND UPPER(TRIM(name)) = UPPER(TRIM(?)) AND id != ? LIMIT 1");
            $stmtCheck->execute([$client, $location, $name, $id]);
            if ($stmtCheck->fetch()) {
                $_SESSION['flash_error'] = "No se puede actualizar: Ya existe otra sala con el nombre '{$name}' en la sede '{$location}' para el cliente '{$client}'.";
            } else {
                $stmt = $pdo->prepare("UPDATE dc_rooms SET name = ?, client = ?, city = ?, location = ?, location_detail = ?, width_meters = ?, length_meters = ?, floor_height_meters = ? WHERE id = ?");
                $stmt->execute([$name, $client, $city, $location, $location_detail, $width, $length, $floor_height, $id]);
                $_SESSION['flash_msg'] = "Cuarto '{$name}' actualizado exitosamente.";
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM dc_rooms WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['flash_msg'] = "Cuarto eliminado correctamente.";
            } catch (Exception $e) {
                $_SESSION['flash_error'] = "Error al eliminar cuarto: " . $e->getMessage();
            }
        }
    }
    
    $redirect = "rooms.php" . ($client_filter ? "?cliente=" . urlencode($client_filter) : "");
    header("Location: " . $redirect);
    exit;
}

// Cargar cuartos (filtrados por cliente si aplica)
$roomsQuery = "SELECT r.*, (SELECT COUNT(*) FROM dc_racks WHERE room_id = r.id) as rack_count 
               FROM dc_rooms r WHERE 1=1";
$params = [];
if (!empty($client_filter)) {
    $roomsQuery .= " AND (UPPER(r.client) = UPPER(?) OR r.client IS NULL OR r.client = '')";
    $params[] = $client_filter;
}
$roomsQuery .= " ORDER BY r.client ASC, r.name ASC";
$stmt = $pdo->prepare($roomsQuery);
$stmt->execute($params);
$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hide_content_header = true;
require_once __DIR__ . '/../partials/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs4@1.11.5/css/dataTables.bootstrap4.min.css">
<style>
    .dataTables_wrapper .dataTables_paginate .page-item.active .page-link {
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
                <i class="fas fa-door-open mr-2" style="color: var(--color-accent);"></i>Gestión de Salas y Cuartos de Datacenter
            </h4>
            <p class="text-muted small m-0">
                Definición dimensional de salas, piso falso elevado y cuadrícula de baldosas de 60x60 cm para planos 2D/3D (Norma TIA-942).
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
            <a href="racks.php<?php echo $client_filter ? '?cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-primary btn-sm font-weight-bold">
                <i class="fas fa-server mr-1"></i>Ver Racks / Gabinetes
            </a>
            <a href="viewer_3d.php<?php echo $client_filter ? '?cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-info btn-sm font-weight-bold shadow-xs">
                <i class="fas fa-cube mr-1"></i>3DViewer
            </a>
            <a href="analisis.php<?php echo $client_filter ? '?cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-primary btn-sm font-weight-bold">
                <i class="fas fa-chart-pie mr-1"></i>Análisis Capacidad DC
            </a>
            <button class="btn btn-primary btn-sm font-weight-bold shadow-xs" data-toggle="modal" data-target="#createRoomModal">
                <i class="fas fa-plus mr-1"></i> Crear Nuevo Cuarto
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
                    <small class="text-muted font-weight-bold">Filtros dinámicos en cascada: la selección de Ciudad acota las Sedes y Cuartos en tiempo real con paginación máxima de 20.</small>
                    <span class="badge badge-pill badge-info text-white font-weight-bold ml-1" id="rooms-active-filter-badge" style="display:none; font-size: 0.72rem;">Filtro activo</span>
                </div>
                <div>
                    <button type="button" class="btn btn-xs btn-outline-danger font-weight-bold px-2 py-1 shadow-xs" id="btn-reset-rooms-filters" onclick="resetRoomsFilters()">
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
                    <select id="room-filter-city" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todas las Ciudades</option>
                    </select>
                </div>

                <!-- 2. SEDE / UBICACIÓN -->
                <div class="col-md-3 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-map-marker-alt text-danger mr-1"></i> 2. Sede / Ubicación:
                    </label>
                    <select id="room-filter-location" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todas las Sedes</option>
                    </select>
                </div>

                <!-- 3. NOMBRE DEL CUARTO -->
                <div class="col-md-3 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-door-open text-primary mr-1"></i> 3. Nombre del Cuarto:
                    </label>
                    <select id="room-filter-name" class="custom-select custom-select-sm font-weight-bold border-secondary">
                        <option value="all">Todos los Cuartos</option>
                    </select>
                </div>

                <!-- 4. BÚSQUEDA RÁPIDA -->
                <div class="col-md-3 col-sm-6">
                    <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-search text-secondary mr-1"></i> 4. Búsqueda Rápida:
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="room-filter-search" class="form-control font-weight-bold border-secondary" placeholder="Buscar sala, sede, ciudad...">
                        <div class="input-group-append">
                            <button class="btn btn-outline-secondary" type="button" onclick="$('#room-filter-search').val('').trigger('input');" title="Limpiar texto">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TARJETA PRINCIPAL DE CUARTOS -->
    <div class="card card-outline card-primary shadow-xs" style="border-radius: 10px; overflow: hidden; border: 1px solid var(--border-grid);">
        <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
            <div class="font-weight-bold text-dark small">
                <i class="fas fa-list text-muted mr-1"></i>Salas Registradas (<span id="rooms-visible-count"><?php echo count($rooms); ?></span> de <?php echo count($rooms); ?>)
            </div>
        </div>

        <div class="card-body p-3 table-responsive">
            <table id="roomsTable" class="table table-striped table-hover table-bordered m-0" style="font-size: 0.85rem; width: 100%;">
                <thead class="bg-light">
                    <tr>
                        <th style="width: 50px;">ID</th>
                        <th>Cliente</th>
                        <th>Ciudad</th>
                        <th>Ubicación / Sede</th>
                        <th>Nombre del Cuarto</th>
                        <th>Dimensiones Físicas</th>
                        <th>Racks Asignados</th>
                        <th>Cálculo de Baldosas</th>
                        <th class="text-right pr-4 no-sort" style="width: 170px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rooms) > 0): ?>
                        <?php foreach ($rooms as $room): 
                            $w = $room['width_meters'] ?? 6;
                            $l = $room['length_meters'] ?? 6;
                            $ts = $room['tile_size'] ?? 0.6;
                            $tiles_x = floor($w / $ts);
                            $tiles_y = floor($l / $ts);
                            $total_tiles = $tiles_x * $tiles_y;
                            $rCity = trim($room['city'] ?: 'No asignada');
                            $rLoc = trim($room['location'] ?: $room['location_detail'] ?: 'General');
                            $rName = trim($room['name'] ?: '');
                        ?>
                            <tr data-city="<?php echo htmlspecialchars($rCity, ENT_QUOTES, 'UTF-8'); ?>" 
                                data-location="<?php echo htmlspecialchars($rLoc, ENT_QUOTES, 'UTF-8'); ?>" 
                                data-name="<?php echo htmlspecialchars($rName, ENT_QUOTES, 'UTF-8'); ?>">
                                <td class="font-weight-bold text-muted"><?php echo $room['id']; ?></td>
                                <td>
                                    <span class="badge badge-pill text-white font-weight-bold" style="background: var(--color-accent); font-size: 0.75rem;">
                                        <i class="fas fa-building mr-1"></i><?php echo htmlspecialchars($room['client'] ?: 'VILASECA'); ?>
                                    </span>
                                </td>
                                <td data-search="<?php echo htmlspecialchars($rCity, ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="badge badge-light border text-dark font-weight-bold">
                                        <i class="fas fa-city mr-1 text-info"></i><?php echo htmlspecialchars($rCity); ?>
                                    </span>
                                </td>
                                <td data-search="<?php echo htmlspecialchars($rLoc, ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="font-weight-bold text-primary">
                                        <i class="fas fa-map-marker-alt text-danger mr-1"></i><?php echo htmlspecialchars($rLoc); ?>
                                    </span>
                                </td>
                                <td data-search="<?php echo htmlspecialchars($rName, ENT_QUOTES, 'UTF-8'); ?>">
                                    <strong class="text-dark" style="font-size: 0.92rem;">
                                        <i class="fas fa-door-closed text-muted mr-1"></i><?php echo htmlspecialchars($rName); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span class="badge badge-light border"><?php echo htmlspecialchars($w); ?>m x <?php echo htmlspecialchars($l); ?>m</span>
                                </td>
                                <td>
                                    <a href="racks.php?room_id=<?php echo $room['id']; ?><?php echo $client_filter ? '&cliente=' . urlencode($client_filter) : ''; ?>" class="badge badge-info px-2 py-1 font-weight-bold" style="background: #0284C7;">
                                        <i class="fas fa-server mr-1"></i><?php echo $room['rack_count'] ?? 0; ?> Racks
                                    </a>
                                </td>
                                <td>
                                    <span class="badge border font-weight-bold" style="background: rgba(15, 118, 110, 0.08); color: var(--status-metric); border-color: var(--border-grid) !important;">
                                        <i class="fas fa-th mr-1"></i><?php echo $total_tiles; ?> baldosas <small>(60x60 cm)</small>
                                    </span>
                                </td>
                                <td class="text-right pr-4">
                                    <div class="btn-group btn-group-sm">
                                        <a href="viewer_3d.php?room_id=<?php echo $room['id']; ?><?php echo $client_filter ? '&cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-info font-weight-bold" title="Ver en 3DViewer">
                                            <i class="fas fa-cube"></i> 3D
                                        </a>
                                        <a href="floor_plan.php?room_id=<?php echo $room['id']; ?><?php echo $client_filter ? '&cliente=' . urlencode($client_filter) : ''; ?>" class="btn btn-outline-primary font-weight-bold" title="Ver Plano 2D">
                                            <i class="fas fa-th"></i> Plano 2D
                                        </a>
                                        <button type="button" class="btn btn-outline-secondary font-weight-bold" title="Editar" onclick='openEditModal(<?php echo htmlspecialchars(json_encode($room), ENT_QUOTES, "UTF-8"); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-outline-danger font-weight-bold" title="Eliminar" onclick="deleteRoom(<?php echo $room['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-5">
                                <i class="fas fa-door-open fa-3x mb-3 text-muted opacity-50 d-block"></i>
                                No se encontraron salas o cuartos registrados.<br>
                                <button class="btn btn-primary btn-sm font-weight-bold mt-3" data-toggle="modal" data-target="#createRoomModal">
                                    <i class="fas fa-plus mr-1"></i> Crear Primer Cuarto
                                </button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL CREAR CUARTO -->
<div class="modal fade" id="createRoomModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-plus mr-2"></i> Crear Nuevo Cuarto (Data Center Room)</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="modal-body p-4">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cliente <span class="text-danger">*</span></label>
                            <input type="text" name="client" class="form-control font-weight-bold text-uppercase" 
                                   value="<?php echo htmlspecialchars($client_filter ?: 'VILASECA'); ?>" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ciudad</label>
                            <input type="text" name="city" class="form-control" placeholder="Ej. Quito, Guayaquil">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ubicación / Sede</label>
                            <input type="text" name="location" class="form-control" placeholder="Ej. FADESA QUITO, SEMVRA QUITO">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Nombre del Cuarto / Sala <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control font-weight-bold" required placeholder="Ej. Datacenter Principal, Sala Servidores">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Ancho (m) <span class="text-danger">*</span></label>
                            <input type="number" step="0.1" name="width_meters" id="form_width" class="form-control font-weight-bold" required value="12.0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Largo (m) <span class="text-danger">*</span></label>
                            <input type="number" step="0.1" name="length_meters" id="form_length" class="form-control font-weight-bold" required value="8.0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Altura Piso Elevado (m)</label>
                            <input type="number" step="0.01" name="floor_height_meters" class="form-control" placeholder="Ej. 0.40">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm font-weight-bold" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm font-weight-bold px-3">
                        <i class="fas fa-save mr-1"></i> Guardar Cuarto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDITAR CUARTO -->
<div class="modal fade" id="editRoomModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-warning text-dark py-3">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-edit mr-2"></i> Editar Cuarto (Data Center Room)</h5>
                <button type="button" class="close text-dark" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body p-4">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Cliente <span class="text-danger">*</span></label>
                            <input type="text" name="client" id="edit_client" class="form-control font-weight-bold text-uppercase" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ciudad</label>
                            <input type="text" name="city" id="edit_city" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Ubicación / Sede</label>
                            <input type="text" name="location" id="edit_location" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-navy small">Nombre del Cuarto <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control font-weight-bold" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Ancho (m) <span class="text-danger">*</span></label>
                            <input type="number" step="0.1" name="width_meters" id="edit_width" class="form-control font-weight-bold" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Largo (m) <span class="text-danger">*</span></label>
                            <input type="number" step="0.1" name="length_meters" id="edit_length" class="form-control font-weight-bold" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold text-navy small">Altura Piso Elevado (m)</label>
                            <input type="number" step="0.01" name="floor_height_meters" id="edit_floor_height" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm font-weight-bold" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning btn-sm font-weight-bold px-3">
                        <i class="fas fa-save mr-1"></i> Actualizar Cuarto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function deleteRoom(id) {
        if(confirm('¿Seguro que deseas eliminar este cuarto? Los racks asociados podrían quedar huérfanos.')) {
            let form = document.createElement('form');
            form.method = 'POST';
            form.action = 'rooms.php<?php echo $client_filter ? "?cliente=" . urlencode($client_filter) : ""; ?>';
            
            let act = document.createElement('input');
            act.type = 'hidden';
            act.name = 'action';
            act.value = 'delete';
            form.appendChild(act);
            
            let idInp = document.createElement('input');
            idInp.type = 'hidden';
            idInp.name = 'id';
            idInp.value = id;
            form.appendChild(idInp);
            
            document.body.appendChild(form);
            form.submit();
        }
    }

    function openEditModal(room) {
        $("#edit_id").val(room.id);
        $("#edit_client").val(room.client || 'VILASECA');
        $("#edit_city").val(room.city || '');
        $("#edit_location").val(room.location || room.location_detail || '');
        $("#edit_name").val(room.name);
        $("#edit_width").val(room.width_meters);
        $("#edit_length").val(room.length_meters);
        $("#edit_floor_height").val(room.floor_height_meters || '');
        $("#editRoomModal").modal('show');
    }
</script>

<!-- DataTables JS & Bootstrap 4 -->
<script src="https://cdn.jsdelivr.net/npm/datatables.net@1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs4@1.11.5/js/dataTables.bootstrap4.min.js"></script>

<script>
// Datos base de salas para filtrado anidado en cascada
const ALL_ROOMS = <?php echo json_encode(array_map(function($r) {
    return [
        'id' => (int)$r['id'],
        'city' => trim($r['city'] ?: 'No asignada'),
        'location' => trim($r['location'] ?: $r['location_detail'] ?: 'General'),
        'name' => trim($r['name'] ?: '')
    ];
}, $rooms), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

let roomsTable = null;

// Filtro personalizado de DataTables para Rooms
$.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
    if (!settings.nTable || settings.nTable.id !== 'roomsTable') {
        return true;
    }
    const rowNode = settings.aoData[dataIndex] ? settings.aoData[dataIndex].nTr : null;
    if (!rowNode) return true;

    const $row = $(rowNode);
    const rowCity = ($row.attr('data-city') || '').trim().toUpperCase();
    const rowLoc = ($row.attr('data-location') || '').trim().toUpperCase();
    const rowName = ($row.attr('data-name') || '').trim().toUpperCase();

    const filterCity = ($('#room-filter-city').val() || 'all').trim().toUpperCase();
    const filterLoc = ($('#room-filter-location').val() || 'all').trim().toUpperCase();
    const filterName = ($('#room-filter-name').val() || 'all').trim().toUpperCase();

    if (filterCity !== 'ALL' && rowCity !== filterCity) {
        return false;
    }
    if (filterLoc !== 'ALL' && rowLoc !== filterLoc) {
        return false;
    }
    if (filterName !== 'ALL' && rowName !== filterName) {
        return false;
    }
    return true;
});

$(document).ready(function() {
    // 1. Inicializar DataTables con máximo 20 por página
    roomsTable = $('#roomsTable').DataTable({
        pageLength: 20,
        lengthMenu: [[10, 20], [10, "20 (Máximo)"]],
        order: [[4, 'asc']], // Ordenar por Nombre del Cuarto
        columnDefs: [
            { targets: 'no-sort', orderable: false, searchable: false }
        ],
        dom: "<'row mb-2 align-items-center'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-md-right'i>>" +
             "<'row'<'col-sm-12'tr>>" +
             "<'row mt-3 align-items-center'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7 d-flex justify-content-md-end'p>>",
        language: {
            lengthMenu: "Mostrar _MENU_ salas por página",
            info: "Mostrando _START_ a _END_ de _TOTAL_ salas",
            infoEmpty: "Mostrando 0 a 0 de 0 salas",
            infoFiltered: "(filtrado de un total de _MAX_ salas)",
            zeroRecords: "<div class='py-4 text-center text-muted'><i class='fas fa-search fa-2x mb-2 text-muted opacity-50 d-block'></i>No se encontraron salas con los filtros seleccionados.</div>",
            emptyTable: "<div class='py-4 text-center text-muted'><i class='fas fa-door-open fa-2x mb-2 text-muted opacity-50 d-block'></i>No hay salas registradas.</div>",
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
    initNestedRoomsFilters();

    // 3. Eventos de los filtros en cascada
    $('#room-filter-city').on('change', function() {
        const selectedCity = $(this).val();
        updateRoomsLocationDropdown(selectedCity);
        applyRoomsFilters();
    });

    $('#room-filter-location').on('change', function() {
        const selectedCity = $('#room-filter-city').val();
        const selectedLoc = $(this).val();
        updateRoomsNameDropdown(selectedCity, selectedLoc);
        applyRoomsFilters();
    });

    $('#room-filter-name').on('change', function() {
        applyRoomsFilters();
    });

    $('#room-filter-search').on('input keyup', function() {
        applyRoomsFilters();
    });

    // Contador y badge inicial
    updateFilterBadgeAndCount();
});

// Inicializar selects
function initNestedRoomsFilters() {
    const citiesMap = new Map();
    ALL_ROOMS.forEach(r => {
        const c = (r.city || '').trim();
        if (c) {
            const key = c.toUpperCase();
            if (!citiesMap.has(key)) {
                citiesMap.set(key, c);
            }
        }
    });

    const citySelect = $('#room-filter-city');
    citySelect.empty().append($('<option>').val('all').text('Todas las Ciudades (' + citiesMap.size + ')'));
    Array.from(citiesMap.values()).sort((a,b) => a.localeCompare(b)).forEach(c => {
        citySelect.append($('<option>').val(c).text(c));
    });

    updateRoomsLocationDropdown('all');
}

// Actualizar sedes según la ciudad seleccionada
function updateRoomsLocationDropdown(city) {
    const locMap = new Map();
    const cityUpper = (city || 'all').trim().toUpperCase();
    ALL_ROOMS.forEach(r => {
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

    const locSelect = $('#room-filter-location');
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

    updateRoomsNameDropdown(city, locSelect.val());
}

// Actualizar nombres de cuartos según ciudad y sede
function updateRoomsNameDropdown(city, location) {
    const nameMap = new Map();
    const cityUpper = (city || 'all').trim().toUpperCase();
    const locUpper = (location || 'all').trim().toUpperCase();
    ALL_ROOMS.forEach(r => {
        const matchCity = (cityUpper === 'ALL' || (r.city && r.city.trim().toUpperCase() === cityUpper));
        const matchLoc = (locUpper === 'ALL' || (r.location && r.location.trim().toUpperCase() === locUpper));
        if (matchCity && matchLoc && r.name) {
            const n = r.name.trim();
            const key = n.toUpperCase();
            if (!nameMap.has(key)) {
                nameMap.set(key, n);
            }
        }
    });

    const nameSelect = $('#room-filter-name');
    const currentName = nameSelect.val();
    nameSelect.empty().append($('<option>').val('all').text('Todos los Cuartos (' + nameMap.size + ')'));
    Array.from(nameMap.values()).sort((a,b) => a.localeCompare(b)).forEach(n => {
        nameSelect.append($('<option>').val(n).text(n));
    });

    if (currentName && nameMap.has(currentName.toUpperCase())) {
        nameSelect.val(currentName);
    } else {
        nameSelect.val('all');
    }
}

// Aplicar filtros a DataTables
function applyRoomsFilters() {
    if (!roomsTable) return;

    const searchVal = $('#room-filter-search').val().trim();
    roomsTable.search(searchVal);
    roomsTable.draw();

    updateFilterBadgeAndCount();
}

function updateFilterBadgeAndCount() {
    if (!roomsTable) return;
    const cityVal = $('#room-filter-city').val();
    const locVal = $('#room-filter-location').val();
    const nameVal = $('#room-filter-name').val();
    const searchVal = $('#room-filter-search').val().trim();

    const isFiltered = (cityVal !== 'all' || locVal !== 'all' || nameVal !== 'all' || searchVal !== '');
    $('#rooms-active-filter-badge').toggle(isFiltered);

    const info = roomsTable.page.info();
    $('#rooms-visible-count').text(info.recordsDisplay);
}

// Limpiar todos los filtros
function resetRoomsFilters() {
    $('#room-filter-city').val('all');
    updateRoomsLocationDropdown('all');
    $('#room-filter-search').val('');
    applyRoomsFilters();
}
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
