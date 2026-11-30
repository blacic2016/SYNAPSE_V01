<?php
/**
 * SYNAPSE - INFORME TÉCNICO OFICIAL DE AUDITORÍA SONDA
 * Generador Avanzado por Localidad / Sede & Constructor Modular (Builder)
 * Estructura de Auditoría Formal (8 Puntos Exactos):
 *  01. Antecedentes, Alcance y Ubicación Geográfica de la Sede
 *  02. Distribución Espacial de Racks en Sala Técnica (Modelado Isométrico 3D / Piso Técnico)
 *  03. Inventario Maestro Consolidado de Equipos Activos
 *  04. Distribución Detallada en los Racks (Hoja Individual por Gabinete, Front & Rear)
 *  05. Portmapping Detallado y Matriz Traza por Dispositivo
 *  06. Diagrama de Conexiones Físicas de Cableado (Motor Visio Blueprint Idéntico a analisis_conexiones.php)
 *  07. Diagrama de Conexiones Lógicas y Segmentación por VLANs
 *  08. Matriz Maestra de Redes / VLANs, Puertos Usados, Hallazgos y Conformidad (Firmas)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/helpers.php';

if (!current_user_id() && php_sapi_name() !== 'cli') {
    header('Location: login.php');
    exit;
}

$pdo = getPDO();

function val_or_na($val, $default = 'N/A') {
    if ($val === null) return $default;
    $v = trim((string)$val);
    if ($v === '' || $v === '-' || strtolower($v) === 'null' || strtolower($v) === 'none' || strtolower($v) === 'undefined' || strtolower($v) === 'sin ip') {
        return $default;
    }
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

/**
 * Renderizador de Bastidor Infográfico en PHP idéntico a racks.php
 * Genera el HTML directo de cada unidad (UR), rieles, ranuras vacías y carátulas de equipos
 */
function render_rack_cabinet_html($rack_info, $devices, $side = 'front') {
    $total_u = max(1, (int)($rack_info['total_u'] ?? 19));
    $numbering_dir = strtoupper(trim($rack_info['numbering_dir'] ?? 'DOWN'));
    $rk_id = (int)$rack_info['id'];

    $u_order = [];
    if ($numbering_dir === 'UP') {
        for ($u = 1; $u <= $total_u; $u++) $u_order[] = $u;
    } else {
        for ($u = $total_u; $u >= 1; $u--) $u_order[] = $u;
    }

    $dev_by_start = [];
    $occupied = [];
    $pdu_left = null;
    $pdu_right = null;

    foreach ($devices as $dev) {
        $dev_side = $dev['orientation'] ?? 'front';
        $details = is_array($dev['details'] ?? null) ? $dev['details'] : (json_decode($dev['details_json'] ?? '{}', true) ?: []);
        $depth = $details['depth'] ?? 'full';

        $is_vis = false;
        if ($depth === 'full') {
            $is_vis = true;
        } else {
            if ($side === 'front' && ($dev_side === 'front' || $dev_side === 'both')) $is_vis = true;
            if ($side === 'rear' && ($dev_side === 'rear' || $dev_side === 'both')) $is_vis = true;
        }
        if (!$is_vis) continue;

        $mounting = $details['mounting'] ?? '';
        $is_vert = ($mounting === 'vertical_left' || $mounting === 'vertical_right' || !empty($details['is_vertical']));
        if ($is_vert) {
            if ($mounting === 'vertical_right') $pdu_right = $dev;
            else $pdu_left = $dev;
            continue;
        }

        $st = (int)$dev['start_u'];
        $hu = max(1, (int)($dev['height_u'] ?? 1));
        $anchor = ($numbering_dir === 'DOWN') ? ($st + $hu - 1) : $st;
        $dev_by_start[$anchor] = $dev;

        for ($u = $st; $u < ($st + $hu); $u++) {
            $occupied[$u] = $dev;
        }
    }

    $slot_h = 28;
    if ($total_u > 36) $slot_h = 16;
    elseif ($total_u > 24) $slot_h = 19;
    elseif ($total_u > 16) $slot_h = 22;
    elseif ($total_u > 8) $slot_h = 26;
    else $slot_h = 32;

    $rails_l_html = '';
    $rails_r_html = '';
    $slots_html = '';

    foreach ($u_order as $u) {
        $rails_l_html .= "<div class=\"rail-unit-slot\" style=\"height:{$slot_h}px;\">{$u}<span class=\"rack-bolt\"></span></div>";
        $rails_r_html .= "<div class=\"rail-unit-slot\" style=\"height:{$slot_h}px;\">{$u}<span class=\"rack-bolt\"></span></div>";

        if (isset($dev_by_start[$u])) {
            $dev = $dev_by_start[$u];
            $hu = max(1, (int)($dev['height_u'] ?? 1));
            $dev_h = $hu * $slot_h;
            $d_name = htmlspecialchars($dev['name'] ?? 'Equipo');
            $details = is_array($dev['details'] ?? null) ? $dev['details'] : (json_decode($dev['details_json'] ?? '{}', true) ?: []);
            $serial = htmlspecialchars($details['serial_number'] ?? '');
            $make = htmlspecialchars($details['make'] ?? '');
            $model = htmlspecialchars($details['model'] ?? '');

            $d_name_l = strtolower($d_name . ' ' . $model . ' ' . ($details['type'] ?? ''));
            $cat = 'other';
            if (strpos($d_name_l, 'patch') !== false || strpos($d_name_l, 'ppa') !== false || strpos($d_name_l, 'ppc') !== false) $cat = 'patch_panel';
            elseif (strpos($d_name_l, 'organizador') !== false || strpos($d_name_l, 'ordenador') !== false) $cat = 'organizer';
            elseif (strpos($d_name_l, 'switch') !== false || strpos($d_name_l, 'catalyst') !== false || strpos($d_name_l, 'hp a5120') !== false || strpos($d_name_l, 'v1910') !== false) $cat = 'switch';
            elseif (strpos($d_name_l, 'firewall') !== false || strpos($d_name_l, 'fortinet') !== false || strpos($d_name_l, 'fortigate') !== false) $cat = 'firewall';
            elseif (strpos($d_name_l, 'router') !== false || strpos($d_name_l, 'cisco 881') !== false) $cat = 'router';
            elseif (strpos($d_name_l, 'bandeja') !== false || strpos($d_name_l, 'odf') !== false || strpos($d_name_l, 'fibra') !== false) $cat = 'shelf';
            elseif (strpos($d_name_l, 'server') !== false || strpos($d_name_l, 'servidor') !== false || strpos($d_name_l, 'proliant') !== false) $cat = 'server';
            elseif (strpos($d_name_l, 'ups') !== false || strpos($d_name_l, 'smart-ups') !== false) $cat = 'ups';
            elseif (strpos($d_name_l, 'pdu') !== false || strpos($d_name_l, 'regleta') !== false || strpos($d_name_l, 'multitoma') !== false) $cat = 'pdu';

            $face_content = '';
            if ($side === 'front') {
                if ($cat === 'patch_panel') {
                    $face_content = "<div class=\"appliance-face face-patch-panel\" style=\"height:{$dev_h}px;\">
                        <div class=\"pp-label-box\"><span class=\"pp-title\">{$d_name}</span><span class=\"pp-tag\">CAT6 &bull; 24P</span></div>
                        <div class=\"pp-ports-matrix\">
                            <div class=\"pp-port-group\">" . str_repeat('<div class="pp-rj45"></div>', 6) . "</div>
                            <div class=\"pp-port-group\">" . str_repeat('<div class="pp-rj45"></div>', 6) . "</div>
                            <div class=\"pp-port-group\">" . str_repeat('<div class="pp-rj45"></div>', 6) . "</div>
                            <div class=\"pp-port-group\">" . str_repeat('<div class="pp-rj45"></div>', 6) . "</div>
                        </div>
                    </div>";
                } elseif ($cat === 'switch') {
                    $sn_tag = $serial ? "<span class=\"sw-sn\">S/N: {$serial}</span>" : '';
                    $face_content = "<div class=\"appliance-face face-switch\" style=\"height:{$dev_h}px;\">
                        <div class=\"sw-info\"><span class=\"sw-model\">{$d_name}</span>{$sn_tag}</div>
                        <div class=\"sw-ports-block\">
                            <div class=\"sw-port-grid\">" . str_repeat('<div class="sw-port-item"><span class="sw-led"></span></div>', 8) . "</div>
                            <div class=\"sw-port-grid\">" . str_repeat('<div class="sw-port-item"><span class="sw-led"></span></div>', 8) . "</div>
                            <div class=\"sw-sfp\"><div class=\"sw-sfp-cage\" title=\"SFP 1\"></div><div class=\"sw-sfp-cage\" title=\"SFP 2\"></div></div>
                        </div>
                    </div>";
                } elseif ($cat === 'shelf') {
                    $face_content = "<div class=\"appliance-face face-shelf\" style=\"height:{$dev_h}px;\">
                        <span class=\"shelf-label\">{$d_name}</span>
                        <div class=\"shelf-perforations\" style=\"display:flex; gap:6px; opacity:0.6;\">
                            <span style=\"width:10px; height:6px; background:#000; border-radius:1px;\"></span>
                            <span style=\"width:10px; height:6px; background:#000; border-radius:1px;\"></span>
                            <span style=\"width:10px; height:6px; background:#000; border-radius:1px;\"></span>
                        </div>
                    </div>";
                } elseif ($cat === 'firewall') {
                    $sn_tag = $serial ? "<span class=\"fw-sn\">S/N: {$serial}</span>" : '';
                    $face_content = "<div class=\"appliance-face face-firewall\" style=\"height:{$dev_h}px;\">
                        <div class=\"fw-info\"><span class=\"fw-title\">{$d_name} <span class=\"fw-role-tag principal\">FORTINET</span></span>{$sn_tag}</div>
                        <div class=\"fw-ports\"><div class=\"fw-port-slot\" title=\"WAN1\"></div><div class=\"fw-port-slot\" title=\"WAN2\"></div><div class=\"fw-port-slot\" title=\"LAN\"></div></div>
                    </div>";
                } else {
                    $face_content = "<div class=\"appliance-face\" style=\"height:{$dev_h}px; background:#1e293b; color:#fff; display:flex; align-items:center; justify-content:space-between; padding:0 12px; border-radius:3px; border:1px solid #334155;\">
                        <span style=\"font-size:9px; font-weight:800; color:#38bdf8;\">{$d_name}</span>
                        <span style=\"font-size:7.5px; color:#cbd5e1;\">{$hu}U</span>
                    </div>";
                }
            } else {
                if ($cat === 'patch_panel') {
                    $face_content = "<div class=\"appliance-face face-patch-panel-rear\" style=\"height:{$dev_h}px;\">
                        <div class=\"pp-label-box\"><span class=\"pp-title\" style=\"color:#ffffff;\">{$d_name}</span><span class=\"pp-tag\" style=\"color:#ffffff;\">[IDC 110 PUNCH DOWN]</span></div>
                        <div class=\"pp-rear-wireblocks\">
                            <div class=\"pp-idc-block\"><span class=\"pp-idc-pin blue\"></span><span class=\"pp-idc-pin orange\"></span><span class=\"pp-idc-pin green\"></span><span class=\"pp-idc-pin brown\"></span></div>
                            <div class=\"pp-idc-block\"><span class=\"pp-idc-pin blue\"></span><span class=\"pp-idc-pin orange\"></span><span class=\"pp-idc-pin green\"></span><span class=\"pp-idc-pin brown\"></span></div>
                        </div>
                        <div style=\"display:flex; align-items:center; gap:6px;\"><span class=\"pp-ground-stud\"></span><span style=\"font-size:7px; color:#fff; font-weight:700;\">&bull; TIERRA</span></div>
                    </div>";
                } elseif ($cat === 'switch') {
                    $face_content = "<div class=\"appliance-face face-switch-rear\" style=\"height:{$dev_h}px;\">
                        <div class=\"sw-rear-info\"><span class=\"sw-model\" style=\"color:#ffffff;\">{$d_name}</span><span class=\"sw-rear-power-tag\">AC DUAL POWER</span></div>
                        <div class=\"sw-rear-c14\"><div class=\"c14-socket\"><span class=\"c14-prongs\"></span></div><span class=\"sw-ground-label\">PSU 1</span></div>
                        <div class=\"sw-fan-unit\"><div class=\"fan-grill\"></div><div class=\"fan-grill\"></div></div>
                    </div>";
                } else {
                    $face_content = "<div class=\"appliance-face\" style=\"height:{$dev_h}px; background:#0f172a; color:#fff; display:flex; align-items:center; justify-content:space-between; padding:0 12px; border-radius:3px; border:1px solid #1e293b;\">
                        <span style=\"font-size:8.5px; font-weight:700; color:#cbd5e1;\">{$d_name} [ACCESO TRASERO]</span>
                        <div style=\"display:flex; gap:4px; align-items:center;\"><div style=\"width:14px; height:8px; background:#334155; border-radius:2px;\"></div><span style=\"font-size:7px; color:#64748b;\">220V</span></div>
                    </div>";
                }
            }

            $slots_html .= "<div class=\"rack-u-slot\" style=\"height:{$slot_h}px;\">{$face_content}</div>";
        } elseif (!isset($occupied[$u])) {
            $empty_text = ($side === 'front') ? 'VACÍO &bull; DISPONIBLE' : 'VACÍO [ACCESO TRASERO]';
            $slots_html .= "<div class=\"rack-u-slot empty-slot\" style=\"height:{$slot_h}px;\">{$empty_text}</div>";
        } else {
            $slots_html .= "<div class=\"rack-u-slot\" style=\"height:{$slot_h}px; border:none; padding:0; margin:0;\"></div>";
        }
    }

    $channel_l = $pdu_left ? '<div class="rack-pdu-channel left-channel">' . htmlspecialchars($pdu_left['name']) . '</div>' : '';
    $channel_r = $pdu_right ? '<div class="rack-pdu-channel right-channel">' . htmlspecialchars($pdu_right['name']) . '</div>' : '';

    return [
        'rail_left' => $rails_l_html,
        'slots' => $slots_html,
        'rail_right' => $rails_r_html,
        'pdu_left' => $channel_l,
        'pdu_right' => $channel_r,
        'slot_h' => $slot_h
    ];
}

// Logos corporativos en Base64 para impresión offline
$sonda_logo_path = __DIR__ . '/../logo/sondalogo.png';
$vilaseca_logo_path = __DIR__ . '/datacenter/assets/sample/logo_vilaseca.png';
$sonda_logo_b64 = file_exists($sonda_logo_path) ? 'data:image/png;base64,' . base64_encode(file_get_contents($sonda_logo_path)) : '';
$vilaseca_logo_b64 = file_exists($vilaseca_logo_path) ? 'data:image/png;base64,' . base64_encode(file_get_contents($vilaseca_logo_path)) : '';

// 1. Catálogos para el Diseñador (Clientes, Ciudades, Localidades)
$clients_list = $pdo->query("SELECT DISTINCT UPPER(TRIM(client)) FROM manual_portmap_surveys WHERE client IS NOT NULL AND client != '' ORDER BY UPPER(TRIM(client)) ASC")->fetchAll(PDO::FETCH_COLUMN);
$cities_list = $pdo->query("SELECT DISTINCT UPPER(TRIM(ciudad)) FROM manual_portmap_surveys WHERE ciudad IS NOT NULL AND ciudad != '' ORDER BY UPPER(TRIM(ciudad)) ASC")->fetchAll(PDO::FETCH_COLUMN);

// Matriz jerárquica para selectores reactivos JS (siempre en mayúsculas limpias)
$geo_stmt = $pdo->query("SELECT DISTINCT UPPER(TRIM(client)) as client, UPPER(TRIM(ciudad)) as ciudad, TRIM(location) as location FROM manual_portmap_surveys WHERE location IS NOT NULL AND location != '' ORDER BY client, ciudad, location");
$geo_data = $geo_stmt->fetchAll(PDO::FETCH_ASSOC);

// Parámetros de petición
$client_param = strtoupper(trim($_GET['cliente'] ?? $_GET['client'] ?? 'VILASECA'));
$ciudad_param = strtoupper(trim($_GET['ciudad'] ?? $_GET['city'] ?? ''));
$location_param = trim($_GET['localidad'] ?? $_GET['location'] ?? '');
$active_tab = trim($_GET['tab'] ?? 'builder'); // 'builder' o 'preview'
$auto_print = isset($_GET['print']) && $_GET['print'] == '1';

// Parámetros de configuración del diseñador (Builder)
$report_code = trim($_GET['doc_code'] ?? 'INF-SONDA-AUD-2026-01');
$auditor_name = trim($_GET['doc_auditor'] ?? 'Ing. Especialista SONDA');
$approver_name = trim($_GET['doc_approver'] ?? 'Ing. Administrador de Infraestructura');
$report_date = trim($_GET['doc_date'] ?? date('d/m/Y'));

// Opciones de inclusión de los 8 módulos (Por defecto todos activos: 1)
$inc_p1 = isset($_GET['inc_p1']) ? ($_GET['inc_p1'] === '1') : true; // 01. Antecedentes y Ubicación
$inc_p2 = isset($_GET['inc_p2']) ? ($_GET['inc_p2'] === '1') : true; // 02. Distribución Racks 3D
$inc_p3 = isset($_GET['inc_p3']) ? ($_GET['inc_p3'] === '1') : true; // 03. Listado de Equipos
$inc_p4 = isset($_GET['inc_p4']) ? ($_GET['inc_p4'] === '1') : true; // 04. Distribución en los Racks (Hoja por Hoja)
$inc_p5 = isset($_GET['inc_p5']) ? ($_GET['inc_p5'] === '1') : true; // 05. Portmapping Detallado
$inc_p6 = isset($_GET['inc_p6']) ? ($_GET['inc_p6'] === '1') : true; // 06. Conexiones Físicas
$inc_p7 = isset($_GET['inc_p7']) ? ($_GET['inc_p7'] === '1') : true; // 07. Conexiones Lógicas
$inc_p8 = isset($_GET['inc_p8']) ? ($_GET['inc_p8'] === '1') : true; // 08. VLANs, Puertos, Hallazgos y Firmas

// Si no se pasó localidad pero sí cliente, tomar la primera con datos
if (empty($location_param)) {
    foreach ($geo_data as $g) {
        if (strtoupper($g['client']) === strtoupper($client_param)) {
            $location_param = $g['location'];
            if (empty($ciudad_param)) $ciudad_param = strtoupper($g['ciudad']);
            break;
        }
    }
}
if (empty($location_param) && count($geo_data) > 0) {
    $location_param = $geo_data[0]['location'];
    $ciudad_param = strtoupper($geo_data[0]['ciudad']);
    $client_param = strtoupper($geo_data[0]['client']);
}

// Si se pasó localidad pero la ciudad viene vacía, deducir la ciudad de la sede desde $geo_data
if (empty($ciudad_param) && !empty($location_param)) {
    foreach ($geo_data as $g) {
        if (strcasecmp($g['location'], $location_param) === 0) {
            $ciudad_param = strtoupper($g['ciudad']);
            break;
        }
    }
}

// 2. EXTRACCIÓN DE DATOS DE LA SEDE SELECCIONADA
// 2.1. Equipos y Levantamientos de la Sede
$stmt_surveys = $pdo->prepare("SELECT * FROM manual_portmap_surveys WHERE location = ? ORDER BY rack ASC, ur_rack DESC, device_name ASC");
$stmt_surveys->execute([$location_param]);
$location_surveys = $stmt_surveys->fetchAll(PDO::FETCH_ASSOC);

// Métricas consolidadas de la sede
$total_equipos = count($location_surveys);
$total_ports_sede = 0;
$total_ports_up_sede = 0;
$total_ports_down_sede = 0;
$all_vlans_sede = [];
$all_devices_by_rack = [];

foreach ($location_surveys as $srv) {
    $r_name = !empty($srv['rack']) ? trim($srv['rack']) : 'RACK NO ASIGNADO';
    if (!isset($all_devices_by_rack[$r_name])) {
        $all_devices_by_rack[$r_name] = [];
    }
    $all_devices_by_rack[$r_name][] = $srv;

    $p_list = [];
    if (!empty($srv['ports_data_json'])) {
        $dec = json_decode($srv['ports_data_json'], true);
        if (is_array($dec)) $p_list = $dec;
    }
    
    $cnt_up = 0;
    foreach ($p_list as $p) {
        $st = strtoupper(trim((string)($p['link_status'] ?? $p['status'] ?? $p['estado_link'] ?? 'DOWN')));
        if (in_array($st, ['UP', 'ON', 'ACTIVO', 'CONECTADO'])) {
            $cnt_up++;
        }

        $vlan_raw = trim((string)($p['vlan'] ?? ''));
        if ($vlan_raw !== '' && $vlan_raw !== '-' && $vlan_raw !== '0' && strtolower($vlan_raw) !== 'null' && strtolower($vlan_raw) !== 'n/a') {
            if (!isset($all_vlans_sede[$vlan_raw])) {
                $all_vlans_sede[$vlan_raw] = [
                    'id' => $vlan_raw,
                    'ports_count' => 0,
                    'devices' => []
                ];
            }
            $all_vlans_sede[$vlan_raw]['ports_count']++;
            if (!in_array($srv['device_name'], $all_vlans_sede[$vlan_raw]['devices'])) {
                $all_vlans_sede[$vlan_raw]['devices'][] = $srv['device_name'];
            }
        }
    }
    $dev_total_p = count($p_list) > 0 ? count($p_list) : intval($srv['ports_count'] ?? 0);
    $total_ports_sede += $dev_total_p;
    $total_ports_up_sede += $cnt_up;
    $total_ports_down_sede += ($dev_total_p - $cnt_up);
}

// 2.2. Racks y Salas de la Sede en DataCenter Module
$stmt_racks = $pdo->prepare("SELECT r.*, rm.name as room_name, rm.width_meters, rm.length_meters, rm.id as room_real_id FROM dc_racks r LEFT JOIN dc_rooms rm ON r.room_id = rm.id WHERE r.location = ? ORDER BY r.name ASC");
$stmt_racks->execute([$location_param]);
$location_racks = $stmt_racks->fetchAll(PDO::FETCH_ASSOC);

if (empty($location_racks)) {
    $stmt_racks_like = $pdo->prepare("SELECT r.*, rm.name as room_name, rm.width_meters, rm.length_meters, rm.id as room_real_id FROM dc_racks r LEFT JOIN dc_rooms rm ON r.room_id = rm.id WHERE r.location LIKE ? ORDER BY r.name ASC");
    $stmt_racks_like->execute(['%' . $location_param . '%']);
    $location_racks = $stmt_racks_like->fetchAll(PDO::FETCH_ASSOC);
}

// Para cada rack, extraer dispositivos ocupados en dc_rack_devices
$racks_full_data = [];
$total_ur_libres_sede = 0;
$total_ur_ocupadas_sede = 0;

foreach ($location_racks as $rk) {
    $rk_id = $rk['id'];
    $tot_u = intval($rk['total_u'] ?? 42);
    if ($tot_u <= 0) $tot_u = 42;

    $stmt_devs = $pdo->prepare("
        SELECT d.*, i.hostname as cmdb_hostname, i.attributes_json as cmdb_attrs 
        FROM dc_rack_devices d 
        LEFT JOIN ci_instances i ON d.cmdb_reference = i.id 
        WHERE d.rack_id = ? 
        ORDER BY d.start_u DESC
    ");
    $stmt_devs->execute([$rk_id]);
    $rk_devs = $stmt_devs->fetchAll(PDO::FETCH_ASSOC);

    // Decodificar atributos y detalles CMDB
    foreach ($rk_devs as &$rd_item) {
        $rd_item['details'] = json_decode($rd_item['details_json'] ?? '{}', true) ?: [];
        if (!empty($rd_item['cmdb_reference'])) {
            $cmdb_attrs = json_decode($rd_item['cmdb_attrs'] ?? '{}', true) ?: [];
            if (!empty($cmdb_attrs['marca'])) $rd_item['details']['make'] = $cmdb_attrs['marca'];
            if (!empty($cmdb_attrs['modelo'])) $rd_item['details']['model'] = $cmdb_attrs['modelo'];
            if (!empty($cmdb_attrs['serial_number'])) $rd_item['details']['serial_number'] = $cmdb_attrs['serial_number'];
            if (!empty($cmdb_attrs['asset_tag'])) $rd_item['details']['asset_tag'] = $cmdb_attrs['asset_tag'];
            if (!empty($rd_item['cmdb_hostname'])) $rd_item['name'] = $rd_item['cmdb_hostname'];
        }
    }
    unset($rd_item);

    // Calcular ocupación UR
    $occupied_u_map = array_fill(1, $tot_u, null);
    foreach ($rk_devs as $rd) {
        $st_u = intval($rd['start_u']);
        $h_u = intval($rd['height_u'] ?? 1);
        if ($h_u <= 0) $h_u = 1;
        for ($u = $st_u; $u < ($st_u + $h_u); $u++) {
            if ($u <= $tot_u) {
                $occupied_u_map[$u] = $rd;
            }
        }
    }
    $u_ocupadas = count(array_filter($occupied_u_map));
    $u_libres = $tot_u - $u_ocupadas;
    $total_ur_ocupadas_sede += $u_ocupadas;
    $total_ur_libres_sede += $u_libres;

    // Fotos de rack
    $rk_photos = [];
    if (!empty($rk['photos_json'])) {
        $dp = json_decode($rk['photos_json'], true);
        if (is_array($dp)) $rk_photos = $dp;
    }

    $racks_full_data[] = [
        'info' => $rk,
        'total_u' => $tot_u,
        'devices' => $rk_devs,
        'occupied_map' => $occupied_u_map,
        'u_ocupadas' => $u_ocupadas,
        'u_libres' => $u_libres,
        'pct_uso' => round(($u_ocupadas / $tot_u) * 100),
        'photos' => $rk_photos
    ];
}

$total_racks_sede = count($racks_full_data);

// Agrupar Racks y Equipos por cada Cuarto / Sala Técnica de la sede
$rooms_grouped = [];
foreach ($racks_full_data as $rk_item) {
    $rk = $rk_item['info'];
    $rm_name = !empty($rk['room_name']) ? trim($rk['room_name']) : (!empty($rk['location']) ? trim($rk['location']) : 'SALA TÉCNICA PRINCIPAL');
    $rm_id = !empty($rk['room_real_id']) ? (int)$rk['room_real_id'] : (!empty($rk['room_id']) ? (int)$rk['room_id'] : 0);
    
    if (!isset($rooms_grouped[$rm_name])) {
        $rooms_grouped[$rm_name] = [
            'id' => $rm_id,
            'name' => $rm_name,
            'racks' => [],
            'width_m' => !empty($rk['width_meters']) ? floatval($rk['width_meters']) : 6.0,
            'length_m' => !empty($rk['length_meters']) ? floatval($rk['length_meters']) : 6.0,
            'total_devs' => 0
        ];
    } elseif ($rooms_grouped[$rm_name]['id'] <= 0 && $rm_id > 0) {
        $rooms_grouped[$rm_name]['id'] = $rm_id;
    }
    $rooms_grouped[$rm_name]['racks'][] = $rk_item;
    $rooms_grouped[$rm_name]['total_devs'] += count($rk_item['devices']);
}
if (empty($rooms_grouped) && !empty($location_surveys)) {
    $rooms_grouped['SALA TÉCNICA GENERAL'] = [
        'id' => 0,
        'name' => 'SALA TÉCNICA GENERAL',
        'racks' => $racks_full_data,
        'width_m' => 6.0,
        'length_m' => 6.0,
        'total_devs' => count($location_surveys)
    ];
}


// 2.3. Diagramas Visio registrados para esta sede (por vinculación directa de sede o nombre)
$stmt_visio = $pdo->prepare("SELECT * FROM visio_diagrams WHERE location = ? OR UPPER(title) LIKE UPPER(?) OR UPPER(filename_original) LIKE UPPER(?) OR UPPER(description) LIKE UPPER(?) ORDER BY id DESC");
$term = '%' . $location_param . '%';
$stmt_visio->execute([$location_param, $term, $term, $term]);
$location_visios = $stmt_visio->fetchAll(PDO::FETCH_ASSOC);

if (empty($location_visios)) {
    $tokens = explode(' ', $location_param);
    foreach ($tokens as $t) {
        if (strlen($t) > 4 && !in_array(strtoupper($t), ['BODEGA', 'PLANTA', 'SUCURSAL'])) {
            $stmt_visio->execute([$location_param, '%' . $t . '%', '%' . $t . '%', '%' . $t . '%']);
            $location_visios = $stmt_visio->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($location_visios)) break;
        }
    }
}

// 2.4. GENERADOR DE GRAFOS FÍSICOS Y LÓGICOS (VIS-NETWORK)
$dev_categorizer = function($type_str, $name_str) {
    $t = strtolower(($type_str ?? '') . ' ' . ($name_str ?? ''));
    if (strpos($t, 'firewall') !== false || strpos($t, 'forti') !== false || strpos($t, '_fw') !== false) return 'firewall';
    if (strpos($t, 'router') !== false || strpos($t, '_rt') !== false) return 'router';
    if (strpos($t, 'switch') !== false || strpos($t, '_sw') !== false) return 'switch';
    if (strpos($t, 'patch') !== false || strpos($t, '_pp') !== false) return 'patch_panel';
    if (strpos($t, 'convertidor') !== false || strpos($t, 'cvm') !== false || strpos($t, 'transceiver') !== false) return 'converter';
    if (strpos($t, 'inyector') !== false || strpos($t, 'poe') !== false || strpos($t, 'ipoe') !== false) return 'poe';
    if (strpos($t, 'access point') !== false || strpos($t, '_ap') !== false || preg_match('/\bap\d*\b/i', $name_str ?? '')) return 'ap';
    if (strpos($t, 'server') !== false || strpos($t, 'servidor') !== false) return 'server';
    if (strpos($t, 'odf') !== false || strpos($t, 'fibra') !== false) return 'demarcation';
    return 'device';
};

$phys_nodes = [];
$phys_edges = [];
$conns_fisicas = [];
$conns_logicas = [];
$node_tracker = [];
$edge_tracker = [];

foreach ($location_surveys as $srv) {
    $d_name = trim($srv['device_name']);
    $cat = $dev_categorizer($srv['device_type'], $d_name);
    
    $p_list = [];
    if (!empty($srv['ports_data_json'])) {
        $dec = json_decode($srv['ports_data_json'], true);
        if (is_array($dec)) $p_list = $dec;
    }

    $active_p = 0;
    foreach ($p_list as $p) {
        $st = strtoupper(trim((string)($p['link_status'] ?? $p['status'] ?? 'DOWN')));
        if (in_array($st, ['UP', 'ON', 'ACTIVO'])) $active_p++;
    }

    if (!isset($node_tracker[$d_name])) {
        $node_item = [
            'id' => $d_name,
            'label' => $d_name,
            'device_type' => $cat,
            'rack' => $srv['rack'] ?? 'N/A',
            'ur_rack' => $srv['ur_rack'] ?? 'N/A',
            'ip_address' => $srv['ip_address'] ?? '',
            'location' => $srv['location'] ?? '',
            'ports_count' => count($p_list) > 0 ? count($p_list) : intval($srv['ports_count'] ?? 0),
            'active_ports' => $active_p,
            'tier' => ($cat === 'firewall' || $cat === 'router') ? 1 : (($cat === 'switch') ? 2 : 3)
        ];
        $phys_nodes[] = $node_item;
        $node_tracker[$d_name] = true;
    }

    foreach ($p_list as $idx => $p) {
        $p_num = $p['nomenclature'] ?? $p['port_name'] ?? ('P-' . ($idx + 1));
        $dest_dev = trim((string)($p['dest_device'] ?? $p['dest_dev'] ?? ''));
        $dest_port = trim((string)($p['dest_port'] ?? ''));
        $vlan_val = trim((string)($p['vlan'] ?? ''));
        $cable_type = trim((string)($p['cable_type'] ?? $p['medium'] ?? 'UTP Cat6A'));
        $speed = trim((string)($p['speed'] ?? '1 Gbps'));
        $status = strtoupper(trim((string)($p['link_status'] ?? $p['status'] ?? 'DOWN')));

        $is_connected = ($dest_dev !== '' && !in_array(strtolower($dest_dev), ['libre', 'libre / sin conexión', 'sin conexión', '-', 'n/a', 'null']));

        if ($is_connected) {
            if (!isset($node_tracker[$dest_dev])) {
                $dest_cat = $dev_categorizer('', $dest_dev);
                $dest_node = [
                    'id' => $dest_dev,
                    'label' => $dest_dev,
                    'device_type' => $dest_cat,
                    'rack' => 'Enlace Remoto',
                    'ur_rack' => '',
                    'ip_address' => '',
                    'location' => $srv['location'] ?? '',
                    'ports_count' => 0,
                    'active_ports' => 1,
                    'tier' => ($dest_cat === 'demarcation' || $dest_cat === 'router') ? 1 : 3
                ];
                $phys_nodes[] = $dest_node;
                $node_tracker[$dest_dev] = true;
            }

            $pair = [$d_name, $dest_dev];
            sort($pair);
            $edge_key = implode('---', $pair);
            $is_fiber = (stripos($cable_type, 'fibra') !== false || stripos($dest_dev, 'odf') !== false);

            if (!isset($edge_tracker[$edge_key])) {
                $edge_tracker[$edge_key] = [
                    'id' => 'e_' . md5($edge_key),
                    'from' => $d_name,
                    'to' => $dest_dev,
                    'count' => 1,
                    'cable_type' => $cable_type,
                    'is_fiber' => $is_fiber
                ];
            } else {
                $edge_tracker[$edge_key]['count']++;
            }

            $conns_fisicas[] = [
                'src_device' => $d_name,
                'src_rack' => $srv['rack'] ?? 'N/A',
                'src_port' => $p_num,
                'dest_device' => $dest_dev,
                'dest_port' => !empty($dest_port) ? $dest_port : 'Puerto Remoto',
                'cable_type' => $cable_type,
                'speed' => $speed,
                'status' => $status
            ];
        }

        if ($vlan_val !== '' && $vlan_val !== '-' && $vlan_val !== '0' && strtolower($vlan_val) !== 'null' && strtolower($vlan_val) !== 'n/a') {
            $conns_logicas[] = [
                'vlan' => $vlan_val,
                'device' => $d_name,
                'port' => $p_num,
                'dest_device' => !empty($dest_dev) ? $dest_dev : 'Endpoint / Host',
                'status' => $status
            ];
        }
    }
}
$phys_edges = array_values($edge_tracker);

// 2.5. ESTRUCTURA Y SECUENCIALES EXACTOS DE LOS 8 PUNTOS
$chapters = [];
$chap_idx = 1;

if ($inc_p1) {
    $chapters['p1'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Antecedentes, Alcance y Ubicación Geográfica de la Sede',
        'sub' => [
            '1.1' => 'Justificación y Antecedentes del Servicio Gestionado',
            '1.2' => 'Identificación de la Sede y Entorno Operativo',
            '1.3' => 'Resumen Cuantitativo Consolidado de la Infraestructura'
        ]
    ];
}
if ($inc_p2) {
    $chapters['p2'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Distribución Espacial de Racks en Sala Técnica (Modelado 3D / Isométrico)',
        'sub' => [
            '2.1' => 'Plano Isométrico 3D de Gabinetes en Data Room',
            '2.2' => 'Distribución de Pasillos y Piso Técnico (Baldosas 60x60 cm)',
            '2.3' => 'Condiciones Ambientales y Respaldo Eléctrico'
        ]
    ];
}
if ($inc_p3) {
    $chapters['p3'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Inventario Maestro Consolidado de Equipos Activos',
        'sub' => [
            '3.1' => 'Matriz Consolidada de Equipamiento de Red y Cómputo',
            '3.2' => 'Balance Operativo por Fabricante y Tipo de Rol'
        ]
    ];
}
if ($inc_p4) {
    $chapters['p4'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Distribución Detallada en los Racks (Paginado Individual por Gabinete)',
        'sub' => [
            '4.1' => 'Elevación Frontal del Gabinete (Front View)',
            '4.2' => 'Elevación Posterior del Gabinete (Rear View)',
            '4.3' => 'Métricas de Capacidad, URs Ocupadas y Fotos en Sitio'
        ]
    ];
}
if ($inc_p5) {
    $chapters['p5'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Portmapping Detallado y Matriz Traza por Dispositivo',
        'sub' => [
            '5.1' => 'Ficha Técnica Individualizada por Equipo',
            '5.2' => 'Frontal Gráfico de Puertos en Tiempo Real',
            '5.3' => 'Matriz Traza Punta a Punta de Conectividad'
        ]
    ];
}
if ($inc_p6) {
    $chapters['p6'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Diagrama de Conexiones Físicas de Cableado (Visio Blueprint)',
        'sub' => [
            '6.1' => 'Topología Física de Interconexión Visio Blueprint',
            '6.2' => 'Matriz Maestra de Enlaces Troncales (Trunks / Uplinks)',
            '6.3' => 'Auditoría de Planta Pasiva (Norma ANSI/TIA-606-B)'
        ]
    ];
}
if ($inc_p7) {
    $chapters['p7'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Diagrama de Conexiones Lógicas y Segmentación por VLANs',
        'sub' => [
            '7.1' => 'Topología Lógica de Red y Dominios de Broadcast',
            '7.2' => 'Mapeo de Transporte 802.1Q hacia Gateway de Seguridad'
        ]
    ];
}
if ($inc_p8) {
    $chapters['p8'] = [
        'num' => sprintf('%02d', $chap_idx++),
        'title' => 'Matriz Maestra de Redes / VLANs, Puertos Usados, Hallazgos y Conformidad',
        'sub' => [
            '8.1' => 'Diccionario y Matriz Maestra de VLANs y Puertos Asignados',
            '8.2' => 'Balance de Capacidad de Crecimiento y Hallazgos Técnicos',
            '8.3' => 'Dictamen Ejecutivo de Conformidad y Cuadro de Firmas'
        ]
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informe Técnico SONDA - <?php echo htmlspecialchars($location_param); ?> - <?php echo htmlspecialchars($client_param); ?></title>
    <link rel="stylesheet" href="assets/plugins/fontawesome-free/css/all.min.css">
    
    <!-- Rack Infographic CSS (Mismo diseño gráfico de bastidor que racks.php) -->
    <link rel="stylesheet" href="datacenter/css/rack_infographic.css?v=<?php echo filemtime(__DIR__ . '/datacenter/css/rack_infographic.css'); ?>">

    <!-- jQuery para renderizado infográfico interactivo -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Rack Infographic JS (Motor idéntico de carátulas realistas de racks.php) -->
    <script src="datacenter/js/rack_infographic.js?v=<?php echo filemtime(__DIR__ . '/datacenter/js/rack_infographic.js'); ?>"></script>

    <!-- Three.js & OrbitControls para Renderizado 3D Real del Data Center -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>

<!-- Librería Vis-Network para Renderizado Idéntico a analisis_conexiones.php -->
    <script type="text/javascript" src="cmdb_sonda/vendor/vis/vis-network.min.js"></script>
    <script>
    if (typeof vis === 'undefined') {
        document.write('<script type="text/javascript" src="https://unpkg.com/vis-network/standalone/umd/vis-network.min.js"><\/script>');
    }
    </script>

    <style>
        :root {
            --sonda-navy: #002B49;
            --sonda-blue: #006699;
            --sonda-accent: #0099D8;
            --sonda-dark: #0f172a;
            --sonda-gray: #64748b;
            --sonda-bg: #f8fafc;
            --border-line: #cbd5e1;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            background: #e2e8f0;
            margin: 0;
            padding: 0;
        }

        /* BARRA SUPERIOR */
        .top-app-header {
            background: #002B49;
            color: #ffffff;
            padding: 10px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 9999;
            box-shadow: 0 4px 14px rgba(0,0,0,0.25);
        }
        .top-app-header .app-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .top-app-header .app-brand span.tag-sonda {
            background: #0099D8;
            color: #fff;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
        }
        .top-app-tabs {
            display: flex;
            gap: 8px;
        }
        .top-app-tabs a {
            color: #94a3b8;
            text-decoration: none;
            padding: 7px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .top-app-tabs a.active, .top-app-tabs a:hover {
            background: rgba(255,255,255,0.15);
            color: #ffffff;
        }
        .top-app-actions {
            display: flex;
            gap: 10px;
        }
        .btn-action {
            border: none;
            border-radius: 6px;
            padding: 7px 14px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-action.btn-primary { background: #0099D8; color: #ffffff; }
        .btn-action.btn-primary:hover { background: #0284c7; }
        .btn-action.btn-secondary { background: #334155; color: #f8fafc; }
        .btn-action.btn-secondary:hover { background: #475569; }
        .btn-action.btn-success { background: #10b981; color: #ffffff; }

        /* BUILDER STYLES */
        .builder-wrapper {
            max-width: 1200px;
            margin: 25px auto;
            padding: 0 20px;
        }
        .builder-card {
            background: #ffffff;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 16px rgba(0,0,0,0.06);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .builder-card-header {
            background: #f8fafc;
            padding: 14px 20px;
            border-bottom: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .builder-card-header h3 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #002B49;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .builder-card-body {
            padding: 20px;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 16px;
        }
        .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .form-group select, .form-group input {
            width: 100%;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            font-size: 12px;
            background: #fff;
            color: #0f172a;
        }

        .modules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 14px;
        }
        .module-item-box {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 14px 16px;
            background: #ffffff;
            transition: all 0.2s;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .module-item-box:hover {
            border-color: #0099D8;
            box-shadow: 0 3px 10px rgba(0,153,216,0.08);
        }
        .module-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        .module-head .mod-title {
            font-weight: 700;
            font-size: 13px;
            color: #002B49;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .module-desc {
            font-size: 11px;
            color: #64748b;
            line-height: 1.4;
            margin-bottom: 10px;
        }
        .module-subs {
            font-size: 10px;
            color: #475569;
            background: #f8fafc;
            padding: 6px 10px;
            border-radius: 6px;
            border-left: 3px solid #0099D8;
        }

        /* TOGGLES */
        .switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 22px;
        }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0;
            background-color: #cbd5e1; transition: .3s; border-radius: 22px;
        }
        .slider:before {
            position: absolute; content: ""; height: 16px; width: 16px; left: 3px; bottom: 3px;
            background-color: white; transition: .3s; border-radius: 50%;
        }
        input:checked + .slider { background-color: #0099D8; }
        input:checked + .slider:before { transform: translateX(22px); }

        /* PREVIEW / PRINT */
        .preview-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 25px;
            padding: 25px 0 60px 0;
        }
        .pdf-page {
            width: 210mm;
            min-height: 297mm;
            background: #ffffff;
            box-shadow: 0 4px 20px rgba(0,0,0,0.18);
            position: relative;
            box-sizing: border-box;
            padding: 8mm 12mm 10mm 12mm;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: stretch;
        }
        .pdf-page .page-footer-bottom {
            margin-top: auto !important;
        }
        /* PÁGINA HORIZONTAL REAL A4 LANDSCAPE (297mm x 210mm) PARA DIAGRAMAS A HOJA COMPLETA */
        .pdf-page.page-landscape {
            width: 297mm;
            min-height: 210mm;
            height: 210mm;
            padding: 6mm 10mm 6mm 10mm;
            overflow: hidden;
            position: relative;
            box-sizing: border-box;
        }
        .landscape-diagram-full {
            flex: 1 1 auto;
            width: 100%;
            height: 162mm !important;
            min-height: 162mm !important;
            display: flex;
            align-items: flex-start;
            justify-content: flex-start;
            overflow: hidden;
            position: relative;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .landscape-diagram-full svg,
        .landscape-diagram-full img {
            width: 100% !important;
            height: 100% !important;
            max-width: 100% !important;
            max-height: 100% !important;
            object-fit: contain;
            object-position: left top;
            display: block;
        }
        .pdf-page.page-landscape .visio-blueprint-canvas {
            width: 100% !important;
            height: 162mm !important;
            min-height: 162mm !important;
            margin: 0 !important;
        }
        @media screen {
            .pdf-page { border-radius: 4px; }
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 0;
            }
            @page landscape-page {
                size: A4 landscape;
                margin: 0;
            }
            body { 
                background: #ffffff !important; 
                -webkit-print-color-adjust: exact !important; 
                print-color-adjust: exact !important; 
                margin: 0 !important;
                padding: 0 !important;
            }
            body, body * {
                visibility: visible !important;
            }
            .top-app-header, .builder-wrapper, .no-print { 
                display: none !important; 
                visibility: hidden !important;
            }
            .preview-wrapper { 
                display: block !important;
                visibility: visible !important;
                padding: 0 !important; 
                gap: 0 !important; 
                margin: 0 !important;
            }
            .pdf-page {
                display: flex !important;
                visibility: visible !important;
                box-shadow: none !important; 
                border-radius: 0 !important; 
                width: 100% !important;
                min-height: 297mm !important; 
                height: 297mm !important;
                page-break-after: always !important; 
                break-after: page !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                margin: 0 !important; 
                padding: 8mm 12mm 8mm 12mm !important;
                box-sizing: border-box !important;
                overflow: hidden !important;
            }
            .pdf-page.page-landscape {
                page: landscape-page !important;
                width: 297mm !important;
                min-height: 210mm !important;
                height: 210mm !important;
                padding: 6mm 10mm 6mm 10mm !important;
            }
            /* Ocultar iframes WebGL en impresión y forzar visualización de la captura 3D */
            iframe.v3d-iframe {
                display: none !important;
                visibility: hidden !important;
            }
            img.print-room-3d {
                display: block !important;
                visibility: visible !important;
                position: absolute !important;
                top: 0 !important;
                left: 0 !important;
                width: 100% !important;
                height: 100% !important;
                object-fit: contain !important;
                background: #0B1120 !important;
                z-index: 10 !important;
            }
        }

        .page-header-top {
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            border-bottom: 2px solid #002B49; 
            padding-bottom: 8px; 
            margin-bottom: 12px;
            font-size: 8.5px; 
            color: #475569; 
            text-transform: uppercase; 
            font-weight: 700;
        }
        .page-header-top .header-left-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .page-header-top .header-title-main {
            color: #002B49;
            font-size: 9.5px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }
        .page-header-top .header-sub-meta {
            color: #64748b;
            font-size: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .page-header-top .header-right-logo {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            min-height: 28px;
        }
        .page-header-top .header-right-logo img {
            height: 28px;
            max-width: 140px;
            object-fit: contain;
        }
        .page-footer-bottom {
            border-top: 1.5px solid #002B49; 
            padding-top: 6px; 
            margin-top: 12px;
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            font-size: 8.5px; 
            color: #64748b;
            font-weight: 600;
        }
        .page-footer-bottom .footer-pg {
            font-weight: 800;
            color: #002B49;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 3px;
            border: 1px solid #cbd5e1;
        }

        .cover-container {
            display: flex; 
            flex-direction: column; 
            justify-content: center; 
            flex: 1;
            padding: 10px 10px;
        }
        .cover-title-box {
            margin: 0 0 35px 0; 
            border-left: 6px solid #0099D8; 
            padding-left: 20px;
        }
        .cover-title-box h1 {
            font-size: 26px; font-weight: 900; color: #002B49; margin: 0 0 10px 0;
            line-height: 1.2; text-transform: uppercase;
        }
        .cover-title-box h2 {
            font-size: 15px; font-weight: 600; color: #0099D8; margin: 0;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .cover-meta-table {
            width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 25px;
        }
        .cover-meta-table td { padding: 8px 12px; border: 1px solid #cbd5e1; }
        .cover-meta-table td.lbl {
            background: #f1f5f9; font-weight: 700; color: #002B49; width: 28%;
            text-transform: uppercase; font-size: 10px;
        }

        .section-header {
            font-size: 13px; font-weight: 800; color: #002B49; text-transform: uppercase;
            padding-bottom: 2px; margin: 12px 0 8px 0;
            display: flex; justify-content: space-between; align-items: baseline;
        }
        .section-header .sec-badge {
            background: #002B49; color: #ffffff; padding: 2px 8px; border-radius: 3px;
            font-size: 11px; margin-right: 8px;
        }
        .sub-heading {
            font-size: 11.5px; font-weight: 800; color: #006699; margin: 14px 0 6px 0;
            display: flex; align-items: center; gap: 6px; text-transform: uppercase;
        }
        .sub-heading span.num {
            background: #e0f2fe; color: #0369a1; padding: 1px 6px; border-radius: 3px; font-size: 10px;
        }

        table.tbl-data {
            width: 100%; border-collapse: collapse; font-size: 9.5px; margin-bottom: 12px;
        }
        table.tbl-data th, table.tbl-data td {
            border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left;
        }
        table.tbl-data th {
            background: #002B49; color: #ffffff; font-weight: 700; text-transform: uppercase;
            font-size: 8.5px; letter-spacing: 0.3px;
        }
        table.tbl-data tr:nth-child(even) td { background: #f8fafc; }

        .kpi-row {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px;
        }
        .kpi-card {
            background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;
            padding: 8px 10px; text-align: center; border-top: 3px solid #002B49;
        }
        .kpi-card .val { font-size: 18px; font-weight: 800; color: #002B49; }
        .kpi-card .lbl { font-size: 9px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-top: 2px; }

        /* RACK INFOGRAPHIC ENCLOSURE (IDÉNTICO A RACKS.PHP MODAL POPUP) */
        .info-rack-side-by-side {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 14px;
        }
        .info-col-cabinet {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .info-col-title {
            font-size: 11px;
            font-weight: 800;
            color: #0f4c5c;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            border-bottom: 2px solid #0f4c5c;
            padding-bottom: 4px;
        }
        .info-col-cabinet .cabinet-3d-wrapper {
            width: 100%;
            max-width: 380px;
        }
        .info-col-cabinet .cabinet-front {
            width: 100% !important;
            max-width: 380px !important;
            box-sizing: border-box;
        }
        .info-col-cabinet .cabinet-top-face {
            width: calc(100% - 16px);
            height: 32px;
        }
        .info-col-cabinet .cabinet-right-side {
            width: 16px;
        }
        .info-col-cabinet .rack-rail-left,
        .info-col-cabinet .rack-rail-right {
            width: 22px;
            flex: 0 0 22px;
        }
        .info-col-cabinet .rail-unit-slot {
            font-size: 8.5px;
            padding: 0 1px;
        }
        .info-col-cabinet .rack-slots-column {
            flex: 1 1 auto;
            min-width: 0;
        }
        .info-col-cabinet .rack-pdu-channel {
            width: 24px;
            flex: 0 0 24px;
        }
        .info-col-cabinet .cabinet-header-plate {
            padding: 5px 8px;
            font-size: 10px;
        }
        .info-col-cabinet .cabinet-footer-plate {
            padding: 4px 8px;
            font-size: 9.5px;
        }
        .info-col-cabinet .appliance-face {
            font-size: 9px;
        }

        .ports-visual-bar {
            display: flex; flex-wrap: wrap; gap: 2px; background: #0f172a; padding: 6px; border-radius: 4px; margin-bottom: 8px;
        }
        .port-pip {
            width: 14px; height: 14px; border-radius: 2px; display: flex; align-items: center;
            justify-content: center; font-size: 7px; font-weight: 700; color: #fff;
        }
        .port-pip.up { background: #10b981; }
        .port-pip.down { background: #64748b; }

        .badge-up { background: #dcfce7; color: #166534; font-weight: 700; padding: 1px 4px; border-radius: 3px; font-size: 8px; }
        .badge-down { background: #fee2e2; color: #991b1b; font-weight: 700; padding: 1px 4px; border-radius: 3px; font-size: 8px; }
        .badge-vlan { background: #e0f2fe; color: #0369a1; font-weight: 700; padding: 1px 4px; border-radius: 3px; font-size: 8px; }

        .photos-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px; }
        .photo-card { border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; background: #f8fafc; text-align: center; }
        .photo-card img { width: 100%; height: 260px; object-fit: contain; background:#0f172a; display: block; }
        .photo-card .photo-caption { padding: 6px 8px; font-size: 9.5px; font-weight: 700; color: #334155; background: #f1f5f9; border-top:1px solid #e2e8f0; }

        /* BLUEPRINT CANVAS STYLES IDÉNTICOS A ANALISIS_CONEXIONES.PHP */
        .visio-blueprint-canvas {
            width: 100%;
            height: 480px;
            background-color: #ffffff;
            background-image: 
                radial-gradient(circle, #cbd5e1 1.2px, transparent 1.2px),
                linear-gradient(to right, rgba(226, 232, 240, 0.6) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(226, 232, 240, 0.6) 1px, transparent 1px);
            background-size: 20px 20px, 100px 100px, 100px 100px;
            border: 2px solid #cbd5e1;
            border-radius: 8px;
            position: relative;
            overflow: hidden;
            margin-bottom: 12px;
        }

        .signatures-box { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; margin-top: 25px; }
        .sig-col { border-top: 1px solid #002B49; padding-top: 8px; text-align: center; }
        .sig-col .name { font-weight: 800; font-size: 10px; color: #002B49; }
        .sig-col .role { font-size: 9px; color: #64748b; }
    </style>
</head>
<body>

    <!-- BARRA SUPERIOR DE CONTROL -->
    <?php if (!empty($_GET['spatial'])): ?>
    <style>
        .top-app-tabs,
        .top-app-actions a.btn-secondary,
        .spatial-hide-dup-actions {
            display: none !important;
        }
    </style>
    <?php endif; ?>
    <header class="top-app-header no-print">
        <div class="app-brand">
            <i class="fas fa-file-contract" style="color:#0099D8; font-size:18px;"></i>
            <span>INFORME TÉCNICO SONDA</span>
            <span class="tag-sonda">AUDITORÍA TIA / ISO</span>
        </div>

        <nav class="top-app-tabs">
            <a href="?tab=builder&cliente=<?php echo urlencode($client_param); ?>&ciudad=<?php echo urlencode($ciudad_param); ?>&localidad=<?php echo urlencode($location_param); ?>" class="<?php echo $active_tab === 'builder' ? 'active' : ''; ?>">
                <i class="fas fa-sliders-h"></i> ⚙️ 1. Diseñador del Informe
            </a>
            <a href="?tab=preview&cliente=<?php echo urlencode($client_param); ?>&ciudad=<?php echo urlencode($ciudad_param); ?>&localidad=<?php echo urlencode($location_param); ?>&inc_p1=<?php echo $inc_p1?'1':'0'; ?>&inc_p2=<?php echo $inc_p2?'1':'0'; ?>&inc_p3=<?php echo $inc_p3?'1':'0'; ?>&inc_p4=<?php echo $inc_p4?'1':'0'; ?>&inc_p5=<?php echo $inc_p5?'1':'0'; ?>&inc_p6=<?php echo $inc_p6?'1':'0'; ?>&inc_p7=<?php echo $inc_p7?'1':'0'; ?>&inc_p8=<?php echo $inc_p8?'1':'0'; ?>" class="<?php echo $active_tab === 'preview' ? 'active' : ''; ?>">
                <i class="fas fa-file-pdf"></i> 📄 2. Vista Previa & Generador PDF
            </a>
        </nav>

        <div class="top-app-actions">
            <?php if ($active_tab === 'preview'): ?>
                <button type="button" onclick="createDirectPdfFile()" class="btn-action btn-success" id="btnCreateDirectPdf">
                    <i class="fas fa-file-pdf"></i> Crear PDF
                </button>
                <button type="button" onclick="printReportWith3D()" class="btn-action btn-primary" id="btnPrintReport">
                    <i class="fas fa-print"></i> Imprimir / Guardar PDF
                </button>
            <?php else: ?>
                <button type="button" onclick="document.getElementById('builderForm').submit();" class="btn-action btn-primary">
                    <i class="fas fa-eye"></i> 1. Vista Previa
                </button>
                <button type="button" onclick="generateDirectPdf();" class="btn-action btn-success">
                    <i class="fas fa-file-pdf"></i> 2. Crear PDF Directo
                </button>
            <?php endif; ?>
            <a href="datacenter/racks.php?cliente=<?php echo urlencode($client_param); ?>" class="btn-action btn-secondary">
                <i class="fas fa-server"></i> Racks
            </a>
            <a href="portmapping.php?cliente=<?php echo urlencode($client_param); ?>" class="btn-action btn-secondary">
                <i class="fas fa-network-wired"></i> Portmapping
            </a>
            <a href="analisis_conexiones.php?cliente=<?php echo urlencode($client_param); ?>" class="btn-action btn-secondary">
                <i class="fas fa-project-diagram"></i> Topología
            </a>
        </div>
    </header>

    <?php if ($active_tab === 'builder'): ?>
    <!-- PESTAÑA 1: ⚙️ DISEÑADOR MODULAR (BUILDER) -->
    <main class="builder-wrapper no-print">
        <form id="builderForm" method="GET" action="informesonda.php">
            <input type="hidden" name="tab" value="preview">

            <!-- 1. ALCANCE AUDITADO -->
            <div class="builder-card">
                <div class="builder-card-header">
                    <h3><i class="fas fa-map-marker-alt" style="color:#0099D8;"></i> 1. Alcance de Auditoría: Cliente, Ciudad y Sede</h3>
                    <span style="font-size:11px; color:#64748b;">Selecciona la localidad para extraer toda su infraestructura</span>
                </div>
                <div class="builder-card-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label><i class="fas fa-building"></i> Cliente</label>
                            <select id="selClient" name="cliente" onchange="updateGeoSelectors()">
                                <?php foreach ($clients_list as $cl): ?>
                                    <option value="<?php echo htmlspecialchars($cl); ?>" <?php echo strtoupper($cl) === strtoupper($client_param) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cl); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-city"></i> Ciudad</label>
                            <select id="selCity" name="ciudad" onchange="filterLocations()">
                                <option value="">-- TODAS LAS CIUDADES --</option>
                                <?php foreach ($cities_list as $ct): ?>
                                    <option value="<?php echo htmlspecialchars(strtoupper($ct)); ?>" <?php echo strtoupper($ct) === strtoupper($ciudad_param) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(strtoupper($ct)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-map-pin"></i> Localidad / Sede</label>
                            <select id="selLocation" name="localidad">
                                <!-- Llenado dinámico JS -->
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. METADATOS DE CONTROL -->
            <div class="builder-card">
                <div class="builder-card-header">
                    <h3><i class="fas fa-id-card" style="color:#0099D8;"></i> 2. Metadatos de Portada y Control Oficial</h3>
                    <span style="font-size:11px; color:#64748b;">Datos para la ficha de control y cuadro de firmas</span>
                </div>
                <div class="builder-card-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Código de Informe Oficial</label>
                            <input type="text" name="doc_code" value="<?php echo htmlspecialchars($report_code); ?>">
                        </div>
                        <div class="form-group">
                            <label>Fecha de Emisión</label>
                            <input type="text" name="doc_date" value="<?php echo htmlspecialchars($report_date); ?>">
                        </div>
                        <div class="form-group">
                            <label>Auditor / Especialista SONDA</label>
                            <input type="text" name="doc_auditor" value="<?php echo htmlspecialchars($auditor_name); ?>">
                        </div>
                        <div class="form-group">
                            <label>Aprobador por el Cliente</label>
                            <input type="text" name="doc_approver" value="<?php echo htmlspecialchars($approver_name); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. MÓDULOS DEL INFORME (8 PUNTOS EXACTOS CON TOGGLES) -->
            <div class="builder-card">
                <div class="builder-card-header">
                    <h3><i class="fas fa-puzzle-piece" style="color:#0099D8;"></i> 3. Módulos del Informe Técnico (8 Puntos Exactos)</h3>
                    <span style="font-size:11px; color:#64748b;">Activa o desactiva con toggles según el alcance de tu informe</span>
                </div>
                <div class="builder-card-body">
                    <div class="modules-grid">

                        <!-- PUNTO 1 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-info-circle" style="color:#002B49;"></i> 01. Antecedentes y Ubicación</div>
                                    <label class="switch"><input type="checkbox" name="inc_p1" value="1" <?php echo $inc_p1 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Ubicación, nombre de sede, justificación del servicio y resumen cuantitativo.</div>
                            </div>
                            <div class="module-subs">1.1 Justificación &bull; 1.2 Ubicación &bull; 1.3 KPIs Consolidados</div>
                        </div>

                        <!-- PUNTO 2 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-cube" style="color:#002B49;"></i> 02. Distribución Racks en 3D</div>
                                    <label class="switch"><input type="checkbox" name="inc_p2" value="1" <?php echo $inc_p2 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Plano isométrico 3D de la sala técnica con los gabinetes sobre piso técnico de baldosas de 60x60 cm.</div>
                            </div>
                            <div class="module-subs">2.1 Isometría 3D &bull; 2.2 Piso Técnico &bull; 2.3 Entorno y PDU</div>
                        </div>

                        <!-- PUNTO 3 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-list-ul" style="color:#002B49;"></i> 03. Listado de Equipos Activos</div>
                                    <label class="switch"><input type="checkbox" name="inc_p3" value="1" <?php echo $inc_p3 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Matriz maestra consolidada de todos los dispositivos de red, switches, firewalls y servidores.</div>
                            </div>
                            <div class="module-subs">3.1 Matriz de Equipos &bull; 3.2 Balance por Fabricante</div>
                        </div>

                        <!-- PUNTO 4 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-server" style="color:#002B49;"></i> 04. Distribución en los Racks</div>
                                    <label class="switch"><input type="checkbox" name="inc_p4" value="1" <?php echo $inc_p4 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Hoja individual por cada rack con su nombre de título, elevación frontal, posterior, métricas y fotos.</div>
                            </div>
                            <div class="module-subs">4.1 Front View &bull; 4.2 Rear View &bull; 4.3 Métricas UR & Fotos</div>
                        </div>

                        <!-- PUNTO 5 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-network-wired" style="color:#002B49;"></i> 05. Portmapping Detallado</div>
                                    <label class="switch"><input type="checkbox" name="inc_p5" value="1" <?php echo $inc_p5 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Cada equipo con su frontal visual de puertos (Up/Down) y su matriz traza de interconexión completa.</div>
                            </div>
                            <div class="module-subs">5.1 Ficha Técnica &bull; 5.2 Frontal Puertos &bull; 5.3 Portmapping</div>
                        </div>

                        <!-- PUNTO 6 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-ethernet" style="color:#002B49;"></i> 06. Conexiones Físicas</div>
                                    <label class="switch"><input type="checkbox" name="inc_p6" value="1" <?php echo $inc_p6 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Topología física con stencils 3D de hardware Visio Blueprint idéntico a Análisis de Conexiones.</div>
                            </div>
                            <div class="module-subs">6.1 Diagrama Físico 3D &bull; 6.2 Enlaces Troncales &bull; 6.3 TIA-606</div>
                        </div>

                        <!-- PUNTO 7 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-sitemap" style="color:#002B49;"></i> 07. Conexiones Lógicas</div>
                                    <label class="switch"><input type="checkbox" name="inc_p7" value="1" <?php echo $inc_p7 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Topología lógica segmentada según las VLANs de transporte y dominios de difusión.</div>
                            </div>
                            <div class="module-subs">7.1 Diagrama VLANs &bull; 7.2 Troncales 802.1Q</div>
                        </div>

                        <!-- PUNTO 8 -->
                        <div class="module-item-box">
                            <div>
                                <div class="module-head">
                                    <div class="mod-title"><i class="fas fa-clipboard-check" style="color:#002B49;"></i> 08. VLANs, Puertos y Firmas</div>
                                    <label class="switch"><input type="checkbox" name="inc_p8" value="1" <?php echo $inc_p8 ? 'checked' : ''; ?>><span class="slider"></span></label>
                                </div>
                                <div class="module-desc">Diccionario de redes/VLANs, puertos usados vs libres, matriz de hallazgos y cuadro de doble firma.</div>
                            </div>
                            <div class="module-subs">8.1 Matriz VLANs &bull; 8.2 Hallazgos &bull; 8.3 Cuadro de Firmas</div>
                        </div>

                    </div>
                </div>
            </div>

            <input type="hidden" name="print" id="inputAutoPrint" value="0">

            <div class="spatial-hide-dup-actions" style="display:flex; justify-content:center; gap:16px; margin-bottom:40px;">
                <button type="submit" onclick="document.getElementById('inputAutoPrint').value='0';" class="btn-action btn-primary" style="font-size:14px; padding:12px 28px;">
                    <i class="fas fa-eye"></i> 1. PREVISUALIZAR INFORME (PANTALLA)
                </button>
                <button type="button" onclick="generateDirectPdf();" class="btn-action btn-success" style="font-size:14px; padding:12px 28px;">
                    <i class="fas fa-file-pdf"></i> 2. GENERAR Y DESCARGAR PDF DIRECTO
                </button>
            </div>
        </form>
    </main>

    <script>
        function generateDirectPdf() {
            const form = document.getElementById('builderForm');
            if (form) {
                document.getElementById('inputAutoPrint').value = '1';
                form.submit();
            }
        }
        const GEO_DATA = <?php echo json_encode($geo_data); ?>;
        const CURRENT_CLIENT = <?php echo json_encode($client_param); ?>;
        const CURRENT_CITY = <?php echo json_encode($ciudad_param); ?>;
        const CURRENT_LOC = <?php echo json_encode($location_param); ?>;

        function updateGeoSelectors() {
            const clientVal = (document.getElementById('selClient').value || '').toUpperCase();
            const citySel = document.getElementById('selCity');
            const locSel = document.getElementById('selLocation');

            const cities = [...new Set(GEO_DATA.filter(g => (g.client || '').toUpperCase() === clientVal).map(g => (g.ciudad || '').toUpperCase()))].filter(Boolean).sort();
            
            citySel.innerHTML = '<option value="">-- TODAS LAS CIUDADES --</option>';
            cities.forEach(c => {
                const opt = document.createElement('option');
                opt.value = c;
                opt.textContent = c;
                if (c === CURRENT_CITY.toUpperCase()) opt.selected = true;
                citySel.appendChild(opt);
            });

            filterLocations();
        }

        function filterLocations() {
            const clientVal = (document.getElementById('selClient').value || '').toUpperCase();
            const cityVal = (document.getElementById('selCity').value || '').toUpperCase();
            const locSel = document.getElementById('selLocation');

            const filtered = GEO_DATA.filter(g => {
                const matchClient = ((g.client || '').toUpperCase() === clientVal);
                const matchCity = (!cityVal || (g.ciudad || '').toUpperCase() === cityVal);
                return matchClient && matchCity;
            });

            const uniqueLocs = [...new Set(filtered.map(g => g.location))].sort();

            locSel.innerHTML = '';
            uniqueLocs.forEach(l => {
                const opt = document.createElement('option');
                opt.value = l;
                opt.textContent = l;
                if (l.toUpperCase() === CURRENT_LOC.toUpperCase()) opt.selected = true;
                locSel.appendChild(opt);
            });
        }

        
    // ==============================================================
    // MOTOR DE RENDERIZADO 3D DE SALAS TÉCNICAS (ESTILO VIEWER_3D.PHP)
    // ==============================================================
    function initRooms3D() {
        if (typeof THREE === 'undefined') return;

        const containers = document.querySelectorAll('.room-3d-canvas');
        containers.forEach(container => {
            const roomName = container.dataset.roomName;
            let racks = [];
            try {
                racks = JSON.parse(container.dataset.racks || '[]');
            } catch(e) { racks = []; }

            const width = container.clientWidth || 700;
            const height = container.clientHeight || 260;

            // Escena y Cámara con fondo blanco técnico
            const scene = new THREE.Scene();
            scene.background = new THREE.Color(0xf8fafc);

            const camera = new THREE.PerspectiveCamera(40, width / height, 0.1, 1000);
            camera.position.set(6, 6, 7.5);

            const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
            renderer.setSize(width, height);
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
            renderer.shadowMap.enabled = true;
            renderer.shadowMap.type = THREE.PCFSoftShadowMap;
            container.appendChild(renderer.domElement);

            let controls = null;
            if (typeof THREE.OrbitControls !== 'undefined') {
                controls = new THREE.OrbitControls(camera, renderer.domElement);
                controls.enableDamping = true;
                controls.dampingFactor = 0.05;
                controls.target.set(0, 0.9, 0);
                controls.maxPolarAngle = Math.PI / 2.05; // No ver bajo el suelo
            }

            // Iluminación Profesional de Estudio / Data Center
            const ambientLight = new THREE.AmbientLight(0xffffff, 0.75);
            scene.add(ambientLight);

            const hemiLight = new THREE.HemisphereLight(0xffffff, 0x94a3b8, 0.4);
            hemiLight.position.set(0, 20, 0);
            scene.add(hemiLight);

            const dirLight = new THREE.DirectionalLight(0xffffff, 0.85);
            dirLight.position.set(8, 14, 10);
            dirLight.castShadow = true;
            dirLight.shadow.mapSize.width = 1024;
            dirLight.shadow.mapSize.height = 1024;
            scene.add(dirLight);

            // Suelo Técnico (Baldosas 60x60 cm)
            const floorGeo = new THREE.PlaneGeometry(10, 8);
            const floorCanvas = document.createElement('canvas');
            floorCanvas.width = 256;
            floorCanvas.height = 256;
            const ctx = floorCanvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, 256, 256);
            ctx.strokeStyle = '#cbd5e1';
            ctx.lineWidth = 4;
            ctx.strokeRect(0, 0, 256, 256);
            ctx.strokeStyle = '#e2e8f0';
            ctx.lineWidth = 1;
            ctx.strokeRect(64, 64, 128, 128);

            const floorTexture = new THREE.CanvasTexture(floorCanvas);
            floorTexture.wrapS = THREE.RepeatWrapping;
            floorTexture.wrapT = THREE.RepeatWrapping;
            floorTexture.repeat.set(10, 8);

            const floorMat = new THREE.MeshStandardMaterial({
                map: floorTexture,
                roughness: 0.3,
                metalness: 0.05
            });
            const floorMesh = new THREE.Mesh(floorGeo, floorMat);
            floorMesh.rotation.x = -Math.PI / 2;
            floorMesh.receiveShadow = true;
            scene.add(floorMesh);

            // Construir los Racks 3D con sus equipos colocados
            const rackCount = racks.length || 1;
            const rackSpacing = Math.min(6 / Math.max(rackCount, 1), 1.5);
            const startX = -((rackCount - 1) * rackSpacing) / 2;

            racks.forEach((rkObj, rkIdx) => {
                const rkGroup = new THREE.Group();
                const totalU = parseInt(rkObj.total_u || 42);
                const isMini = totalU <= 24;
                const rackH = isMini ? 1.3 : 2.0;
                const rackW = 0.65;
                const rackD = 0.95;

                // Estructura del Gabinete
                const frameGeo = new THREE.BoxGeometry(rackW, rackH, rackD);
                const frameMat = new THREE.MeshStandardMaterial({
                    color: 0x0f172a,
                    roughness: 0.4,
                    metalness: 0.5
                });
                const frameMesh = new THREE.Mesh(frameGeo, frameMat);
                frameMesh.position.y = rackH / 2;
                frameMesh.castShadow = true;
                frameMesh.receiveShadow = true;
                rkGroup.add(frameMesh);

                // Puerta Frontal Perforada con Malla y Borde Azul
                const doorGeo = new THREE.PlaneGeometry(rackW * 0.92, rackH * 0.95);
                const doorMat = new THREE.MeshStandardMaterial({
                    color: 0x0284c7,
                    roughness: 0.3,
                    metalness: 0.7,
                    wireframe: true
                });
                const doorMesh = new THREE.Mesh(doorGeo, doorMat);
                doorMesh.position.set(0, rackH / 2, (rackD / 2) + 0.005);
                rkGroup.add(doorMesh);

                // Equipos Montados dentro del Rack
                const devs = rkObj.devices || [];
                const displayDevs = devs.slice(0, 6);
                displayDevs.forEach((dev, dIdx) => {
                    const devH = 0.08;
                    const devW = rackW * 0.88;
                    const devD = rackD * 0.75;
                    const devGeo = new THREE.BoxGeometry(devW, devH, devD);

                    let devColor = 0x0284c7; // Switch azul
                    const devNameLower = (dev.name || '').toLowerCase();
                    if (devNameLower.includes('patch')) devColor = 0x475569; // Patch panel gris
                    else if (devNameLower.includes('firewall') || devNameLower.includes('forti')) devColor = 0x991b1b; // Firewall rojo
                    else if (devNameLower.includes('fibra') || devNameLower.includes('odf')) devColor = 0xd97706; // ODF ambar
                    else if (devNameLower.includes('server')) devColor = 0x059669; // Servidor verde

                    const devMat = new THREE.MeshStandardMaterial({
                        color: devColor,
                        roughness: 0.3,
                        metalness: 0.6
                    });
                    const devMesh = new THREE.Mesh(devGeo, devMat);
                    const devY = 0.4 + (dIdx * 0.16);
                    if (devY < (rackH - 0.15)) {
                        devMesh.position.set(0, devY, 0.06);
                        rkGroup.add(devMesh);

                        // Led Verde indicador en frontal de equipo
                        const ledGeo = new THREE.SphereGeometry(0.012, 8, 8);
                        const ledMat = new THREE.MeshBasicMaterial({ color: 0x22c55e });
                        const ledMesh = new THREE.Mesh(ledGeo, ledMat);
                        ledMesh.position.set(devW / 2 - 0.04, devY, (rackD / 2) + 0.01);
                        rkGroup.add(ledMesh);
                    }
                });

                // Posicionar Rack en fila
                const posX = startX + (rkIdx * rackSpacing);
                const posZ = (rkIdx % 2 === 0) ? -0.2 : 0.2;
                rkGroup.position.set(posX, 0, posZ);
                scene.add(rkGroup);
            });

            // Ajustar cámara para encuadre perfecto
            if (controls) controls.update();

            // Loop de animación
            let animId;
            function animate() {
                animId = requestAnimationFrame(animate);
                if (controls) controls.update();
                renderer.render(scene, camera);
            }
            animate();
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
            updateGeoSelectors();
        });
    </script>
    <?php endif; ?>

    <?php if ($active_tab === 'preview'): ?>
    <?php
    // Cálculo exacto del total de páginas para numeración profesional Página X de Y
    $total_pdf_pages = 2; // Portada (Pág 1) + Índice (Pág 2)
    if ($inc_p1) $total_pdf_pages += 1; // Capítulo 01
    if ($inc_p2) $total_pdf_pages += count($rooms_grouped); // Capítulo 02 (1 hoja por sala técnica 3D)
    if ($inc_p3) {
        $p3_chunks_calc = !empty($location_surveys) ? array_chunk($location_surveys, 15) : [[]];
        $total_pdf_pages += max(1, count($p3_chunks_calc)); // Capítulo 03 (paginado cada 15 equipos)
    }
    if ($inc_p4) {
        if (count($racks_full_data) > 0) {
            foreach ($racks_full_data as $rk_check) {
                $total_pdf_pages += 1; // Hoja principal de bastidores 2D (Front/Rear)
                // Si el rack tiene fotos, se crea una segunda hoja dedicada para que todo entre perfectamente sin desbordes
                if (!empty($rk_check['photos']) && count($rk_check['photos']) > 0) {
                    $total_pdf_pages += 1;
                }
            }
        } else {
            $total_pdf_pages += 1;
        }
    }
    if ($inc_p5) {
        if (!empty($location_surveys)) {
            foreach ($location_surveys as $srv_chk) {
                $chk_ports = !empty($srv_chk['ports_data_json']) ? json_decode($srv_chk['ports_data_json'], true) : [];
                $tot_chk_ports = count($chk_ports);
                if ($tot_chk_ports <= 16) {
                    $total_pdf_pages += 1;
                } else {
                    $rem_ports = $tot_chk_ports - 16;
                    $extra_pages = ceil($rem_ports / 24);
                    $total_pdf_pages += (1 + (int)$extra_pages);
                }
            }
        } else {
            $total_pdf_pages += 1;
        }
    }
    if ($inc_p6) {
        $total_pdf_pages += 1; // Capítulo 06 (Hoja vertical: Topología física y enlaces)
        // Si hay diagramas Visio vinculados a la localidad, se añade una hoja HORIZONTAL dedicada por cada diagrama
        if (!empty($location_visios)) {
            $total_pdf_pages += count($location_visios);
        }
    }
    if ($inc_p7) $total_pdf_pages += 1; // Capítulo 07
    if ($inc_p8) $total_pdf_pages += 1; // Capítulo 08
    $curr_page = 0;
    ?>
    <!-- PESTAÑA 2: 📄 VISTA PREVIA & GENERADOR CONTINUO A4 -->
    <div class="preview-wrapper">

        <!-- PÁGINA 1: PORTADA OFICIAL -->
        <?php $curr_page++; ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; SERVICIO GESTIONADO POR SONDA</span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cover-container">
                <div class="cover-title-box">
                    <h1>Informe Técnico de Auditoría de Infraestructura IT y Redes</h1>
                    <h2>Levantamiento Integral por Localidad: <?php echo htmlspecialchars($location_param); ?></h2>
                </div>

                <div>
                    <table class="cover-meta-table">
                        <tr>
                            <td class="lbl">CLIENTE / ORGANIZACIÓN</td>
                            <td style="font-weight:700;"><?php echo htmlspecialchars($client_param); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">CIUDAD / JURISDICCIÓN</td>
                            <td><?php echo htmlspecialchars(!empty($ciudad_param) ? strtoupper($ciudad_param) : 'NO ESPECIFICADA'); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">LOCALIDAD / SEDE TÉCNICA</td>
                            <td style="font-weight:700; color:#002B49;"><?php echo htmlspecialchars($location_param); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">CÓDIGO DE DOCUMENTO</td>
                            <td><?php echo htmlspecialchars($report_code); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">FECHA DE EMISIÓN</td>
                            <td><?php echo htmlspecialchars($report_date); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">RESPONSABLE TÉCNICO SONDA</td>
                            <td><?php echo htmlspecialchars($auditor_name); ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">APROBADO POR CLIENTE</td>
                            <td><?php echo htmlspecialchars($approver_name); ?></td>
                        </tr>
                    </table>

                    <div style="background:#f8fafc; border-left:4px solid #002B49; padding:12px 16px; font-size:9.5px; color:#475569; line-height:1.5;">
                        <strong>Confidencialidad & Cumplimiento:</strong> Este informe contiene el relevamiento técnico detallado de gabinetes, switches, diagramas de interconexión y segmentación lógica de la sede. Elaborado bajo las mejores prácticas internacionales de cableado estructurado ANSI/TIA-568, centros de datos ANSI/TIA-942 e ISO/IEC 27001.
                    </div>
                </div>

                <div class="page-footer-bottom" style="margin-top:auto;">
                    <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                    <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                </div>
            </div>
        </div>

        <!-- PÁGINA 2: ÍNDICE GENERAL Y SECUENCIALES TÉCNICOS -->
        <?php $curr_page++; ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; SERVICIO GESTIONADO POR SONDA</span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-header">
                    <span><span class="sec-badge">TOC</span> Índice Técnico y Contenido Modular (8 Puntos Exactos)</span>
                </div>

                <p style="font-size:10px; color:#475569; margin-bottom:18px;">
                    Estructura analítica del informe técnico conforme a los 8 módulos oficiales requeridos:
                </p>

                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:15%;">SECCIÓN</th>
                            <th style="width:60%;">CAPÍTULO / ALCANCE TÉCNICO</th>
                            <th style="width:25%; text-align:center;">ESTADO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($chapters as $key => $chap): ?>
                            <tr style="background:#f1f5f9; font-weight:700;">
                                <td style="color:#002B49;">CAPÍTULO <?php echo $chap['num']; ?></td>
                                <td style="color:#002B49;"><?php echo htmlspecialchars($chap['title']); ?></td>
                                <td style="text-align:center; color:#10b981;"><i class="fas fa-check-circle"></i> Incluido</td>
                            </tr>
                            <?php foreach ($chap['sub'] as $sub_code => $sub_title): ?>
                                <tr>
                                    <td style="padding-left:18px; color:#64748b;"><?php echo $sub_code; ?></td>
                                    <td style="padding-left:18px;"><?php echo htmlspecialchars($sub_title); ?></td>
                                    <td style="text-align:center; font-size:8px; color:#64748b;">Detallado</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="section-header" style="margin-top:25px;">
                    <span>Control de Versiones y Revisiones</span>
                </div>
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:15%;">VERSIÓN</th>
                            <th style="width:20%;">FECHA</th>
                            <th style="width:40%;">DESCRIPCIÓN DEL CAMBIO</th>
                            <th style="width:25%;">AUTOR</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight:700;">v2.0</td>
                            <td><?php echo htmlspecialchars($report_date); ?></td>
                            <td>Estructura completa de 8 capítulos con sala 3D, racks individuales y Visio físico/lógico</td>
                            <td><?php echo htmlspecialchars($auditor_name); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>

        <?php if ($inc_p1): ?>
        <!-- PÁGINA 3: PUNTO 01 - ANTECEDENTES Y UBICACIÓN DE LA SEDE -->
        <?php $curr_page++; ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-header">
                    <span><span class="sec-badge"><?php echo $chapters['p1']['num']; ?></span> <?php echo $chapters['p1']['title']; ?></span>
                </div>

                <!-- 1.1 JUSTIFICACIÓN Y ANTECEDENTES -->
                <div class="sub-heading">
                    <span class="num">1.1</span> Justificación y Antecedentes del Servicio Gestionado
                </div>
                <p style="font-size:10px; color:#334155; line-height:1.5; margin-bottom:12px; text-align:justify;">
                    En el marco del contrato de gestión y soporte integral de infraestructura IT suscrito entre <strong>SONDA</strong> y <strong>Grupo <?php echo htmlspecialchars($client_param); ?></strong>, se lleva a cabo el presente levantamiento técnico oficial de la localidad <strong><?php echo htmlspecialchars($location_param); ?></strong>. El objetivo primordial de este documento es registrar de forma fidedigna y auditable el estado actual de las comunicaciones, cableado estructurado, ocupación de gabinetes y segmentación lógica de redes, sirviendo de base técnica para la certificación de infraestructura bajo normativas internacionales ANSI/TIA-568, ANSI/TIA-942 e ISO/IEC 27001.
                </p>

                <!-- 1.2 IDENTIFICACIÓN DE LA SEDE -->
                <div class="sub-heading">
                    <span class="num">1.2</span> Ficha de Identificación Geográfica y Entorno Operativo
                </div>
                <table class="tbl-data">
                    <tr>
                        <td style="width:25%; font-weight:700; background:#f1f5f9;">Cliente / Empresa:</td>
                        <td style="width:25%; font-weight:700; color:#002B49;"><?php echo htmlspecialchars(strtoupper($client_param)); ?></td>
                        <td style="width:25%; font-weight:700; background:#f1f5f9;">Ciudad / Jurisdicción:</td>
                        <td style="width:25%;"><?php echo htmlspecialchars(!empty($ciudad_param) ? strtoupper($ciudad_param) : 'GUAYAQUIL'); ?></td>
                    </tr>
                    <tr>
                        <td style="font-weight:700; background:#f1f5f9;">Nombre de la Sede / Localidad:</td>
                        <td style="font-weight:700; color:#0099D8;"><?php echo htmlspecialchars($location_param); ?></td>
                        <td style="font-weight:700; background:#f1f5f9;">Tipo de Instalación:</td>
                        <td>Planta / Sucursal Operativa</td>
                    </tr>
                    <tr>
                        <td style="font-weight:700; background:#f1f5f9;">Gabinetes Relevados:</td>
                        <td><?php echo $total_racks_sede > 0 ? $total_racks_sede : '1 (Levantamiento Lógico)'; ?> rack(s)</td>
                        <td style="font-weight:700; background:#f1f5f9;">Equipos Activos:</td>
                        <td><?php echo $total_equipos; ?> dispositivo(s)</td>
                    </tr>
                </table>

                <!-- 1.3 KPIS CONSOLIDADOS -->
                <div class="sub-heading">
                    <span class="num">1.3</span> Resumen Cuantitativo Consolidado de la Infraestructura
                </div>
                <div class="kpi-row">
                    <div class="kpi-card">
                        <div class="val"><?php echo $total_racks_sede; ?></div>
                        <div class="lbl">Gabinetes / Racks</div>
                    </div>
                    <div class="kpi-card">
                        <div class="val"><?php echo $total_equipos; ?></div>
                        <div class="lbl">Equipos de Red</div>
                    </div>
                    <div class="kpi-card">
                        <div class="val" style="color:#10b981;"><?php echo $total_ports_up_sede; ?> / <?php echo $total_ports_sede; ?></div>
                        <div class="lbl">Puertos Activos / Total</div>
                    </div>
                    <div class="kpi-card">
                        <div class="val" style="color:#0099D8;"><?php echo $total_ur_ocupadas_sede; ?> / <?php echo ($total_ur_ocupadas_sede + $total_ur_libres_sede); ?> U</div>
                        <div class="lbl">URs Ocupadas</div>
                    </div>
                </div>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($inc_p2): ?>
        <!-- PUNTO 02: DISTRIBUCIÓN ESPACIAL DE RACKS EN SALA TÉCNICA (MODELADO ISOMÉTRICO 3D POR CADA CUARTO) -->
        <?php foreach ($rooms_grouped as $rm_idx => $room): ?>
        <?php $curr_page++; ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-header">
                    <span><span class="sec-badge"><?php echo $chapters['p2']['num']; ?></span> DISTRIBUCIÓN 3D EN SALA: <?php echo htmlspecialchars($room['name']); ?></span>
                    <span style="font-size:10px; color:#0099D8; font-weight:700;">SALA TÉCNICA <?php echo htmlspecialchars($room['name']); ?></span>
                </div>

                <div style="background:#f8fafc; border-left:4px solid #002B49; padding:8px 12px; font-size:9.5px; margin-bottom:12px;">
                    <strong>Modelado Espacial de Data Center (Norma TIA-942):</strong> Distribución tridimensional de los gabinetes colocados en la sala <strong><?php echo htmlspecialchars($room['name']); ?></strong> con sus equipos activos montados, pasillos fríos/calientes y piso técnico modulado en baldosas de 60x60 cm.
                </div>

                <!-- 2.1 PLANO ISOMÉTRICO 3D DEL CUARTO ESPECÍFICO -->
                <div class="sub-heading">
                    <span class="num">2.1</span> Plano Isométrico 3D de Gabinetes y Equipos en <?php echo htmlspecialchars($room['name']); ?>
                </div>

                <!-- IMAGEN 3D OFICIAL DE SALA TÉCNICA Y EQUIPOS (MOTOR DCIM 3DVIEWER) -->
                <?php
                $curr_room_id = (int)($room['id'] ?? 0);
                $snapshot_path = "storage/uploads/datacenter_3d/room_3d_{$curr_room_id}.png";
                $has_snapshot = ($curr_room_id > 0 && file_exists(__DIR__ . '/../' . $snapshot_path));
                ?>
                <div class="room-3d-image-card" style="border:2px solid #002B49; border-radius:8px; background:#0B1120; position:relative; overflow:hidden; margin-bottom:14px; box-shadow:0 4px 14px rgba(0,43,73,0.15);">
                    <div style="background:#002B49; color:#ffffff; padding:6px 14px; display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-weight:800; font-size:10px; letter-spacing:0.5px;">
                            <i class="fas fa-cube" style="color:#0099D8; margin-right:6px;"></i> MODELADO 3D DE SALA: <?php echo htmlspecialchars($room['name']); ?>
                        </span>
                        <span style="font-size:9px; color:#38bdf8; font-weight:700;">
                            DCIM 3DVIEWER &bull; BALDOSAS 60 &times; 60 CM
                        </span>
                    </div>

                    <!-- VISUALIZADOR 3D OFICIAL O CAPTURA DE ALTA RESOLUCIÓN -->
                    <div style="width:100%; height:340px; position:relative; background:#0B1120; display:flex; align-items:center; justify-content:center; overflow:hidden;">
                        <?php if ($curr_room_id > 0): ?>
                            <!-- Visor WebGL 3D Oficial Embebido -->
                            <iframe id="iframe_room_3d_<?php echo $curr_room_id; ?>"
                                    class="v3d-iframe"
                                    data-room-id="<?php echo $curr_room_id; ?>"
                                    src="datacenter/viewer_3d.php?cliente=<?php echo urlencode($client_param); ?>&room_id=<?php echo $curr_room_id; ?>&embed=1" 
                                    style="width:100%; height:100%; border:none; display:block;" 
                                    scrolling="no" 
                                    loading="lazy"
                                    title="Datacenter 3D Viewer - <?php echo htmlspecialchars($room['name']); ?>">
                            </iframe>

                            <!-- Imagen fija para impresión / PDF (@media print) -->
                            <img id="img_room_3d_<?php echo $curr_room_id; ?>"
                                 src="<?php echo $has_snapshot ? $snapshot_path : 'data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'600\' height=\'300\'></svg>'; ?>" 
                                 alt="Render 3D <?php echo htmlspecialchars($room['name']); ?>" 
                                 class="print-room-3d" 
                                 style="position:absolute; top:0; left:0; width:100%; height:100%; object-fit:contain; background:#0B1120; <?php echo $has_snapshot ? '' : 'display:none;'; ?>">
                        <?php else: ?>
                            <!-- Fallback si no tiene ID asignado de sala -->
                            <div style="color:#94a3b8; font-size:11px; padding:20px; text-align:center;">
                                <i class="fas fa-cube fa-2x mb-2 text-info"></i><br>
                                Sala técnica sin modelado 3D registrado en el sistema DCIM.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 2.2 RESUMEN DE EQUIPOS Y GABINETES COLOCADOS EN LA SALA -->
                <div class="sub-heading">
                    <span class="num">2.2</span> Gabinetes y Equipos Instalados en <?php echo htmlspecialchars($room['name']); ?>
                </div>
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:25%;">GABINETE / RACK</th>
                            <th style="width:15%; text-align:center;">ALTURA</th>
                            <th style="width:20%; text-align:center;">URs OCUPADAS</th>
                            <th style="width:40%;">EQUIPOS INSTALADOS EN EL RACK</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($room['racks'] as $r_item): 
                            $dev_names = array_map(function($d) { return $d['name']; }, $r_item['devices']);
                        ?>
                            <tr>
                                <td style="font-weight:700; color:#002B49;"><?php echo htmlspecialchars($r_item['info']['name']); ?></td>
                                <td style="text-align:center;"><?php echo $r_item['total_u']; ?> U</td>
                                <td style="text-align:center;">
                                    <span class="badge-up"><?php echo $r_item['u_ocupadas']; ?> U Ocupadas</span> (<?php echo $r_item['pct_uso']; ?>%)
                                </td>
                                <td style="font-size:8.5px;">
                                    <?php echo !empty($dev_names) ? htmlspecialchars(implode(', ', array_slice($dev_names, 0, 4))) : 'Gabinete en reserva / Pasivo'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="sub-heading">
                    <span class="num">2.3</span> Dimensiones de la Sala y Respaldo Eléctrico
                </div>
                <table class="tbl-data">
                    <tr>
                        <td style="font-weight:700; width:25%; background:#f1f5f9;">Dimensiones del Cuarto:</td>
                        <td style="width:25%;"><?php echo $room['width_m']; ?> m ancho &times; <?php echo $room['length_m']; ?> m largo</td>
                        <td style="font-weight:700; width:25%; background:#f1f5f9;">Piso Técnico Elevado:</td>
                        <td style="width:25%;">Baldosas modulares 60 &times; 60 cm</td>
                    </tr>
                    <tr>
                        <td style="font-weight:700; background:#f1f5f9;">Total Gabinetes en Sala:</td>
                        <td style="font-weight:700; color:#0099D8;"><?php echo count($room['racks']); ?> rack(s)</td>
                        <td style="font-weight:700; background:#f1f5f9;">Total Equipos en Sala:</td>
                        <td style="font-weight:700; color:#10b981;"><?php echo $room['total_devs']; ?> dispositivo(s)</td>
                    </tr>
                </table>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Sala: <?php echo htmlspecialchars($room['name']); ?></span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($inc_p3): ?>
        <!-- PÁGINA: PUNTO 03 - LISTADO DE EQUIPOS ACTIVOS (CON SOPORTE MULTIPÁGINA SI EXCEDE 15 EQUIPOS) -->
        <?php 
        $p3_chunks = !empty($location_surveys) ? array_chunk($location_surveys, 15) : [[]];
        $p3_total_chunks = count($p3_chunks);
        foreach ($p3_chunks as $chunk_idx => $chunk_equipos):
            $curr_page++;
        ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-header">
                    <span><span class="sec-badge"><?php echo $chapters['p3']['num']; ?></span> <?php echo $chapters['p3']['title']; ?><?php if ($p3_total_chunks > 1): ?> (Parte <?php echo ($chunk_idx + 1); ?> de <?php echo $p3_total_chunks; ?>)<?php endif; ?></span>
                    <?php if ($p3_total_chunks > 1): ?>
                        <span style="font-size:10px; color:#0099D8; font-weight:700;">HOJA <?php echo ($chunk_idx + 1); ?> DE <?php echo $p3_total_chunks; ?></span>
                    <?php endif; ?>
                </div>

                <p style="font-size:10px; color:#475569; margin-bottom:12px;">
                    <?php if ($chunk_idx === 0): ?>
                        Inventario maestro de equipos relevados en la localidad ordenados por gabinete de montaje y nivel de criticidad:
                    <?php else: ?>
                        Continuación del inventario maestro de equipos relevados en la localidad:
                    <?php endif; ?>
                </p>

                <!-- TABLA MAESTRA CONSOLIDADA DE EQUIPOS -->
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:5%;">#</th>
                            <th style="width:25%;">HOSTNAME / DISPOSITIVO</th>
                            <th style="width:15%;">TIPO / ROL</th>
                            <th style="width:20%;">FABRICANTE / MODELO</th>
                            <th style="width:15%;">IP DE GESTIÓN</th>
                            <th style="width:10%;">RACK</th>
                            <th style="width:10%; text-align:center;">ESTADO PUERTOS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $global_idx_start = $chunk_idx * 15;
                        foreach ($chunk_equipos as $idx => $eq): 
                            $real_idx = $global_idx_start + $idx;
                            $p_arr = !empty($eq['ports_data_json']) ? json_decode($eq['ports_data_json'], true) : [];
                            $up_c = 0;
                            foreach ($p_arr ?? [] as $p_item) {
                                $st = strtoupper(trim((string)($p_item['link_status'] ?? $p_item['status'] ?? 'DOWN')));
                                if (in_array($st, ['UP', 'ON', 'ACTIVO'])) $up_c++;
                            }
                            $tot_p = count($p_arr) > 0 ? count($p_arr) : intval($eq['ports_count'] ?? 0);
                        ?>
                            <tr>
                                <td style="text-align:center; font-weight:700;"><?php echo ($real_idx + 1); ?></td>
                                <td style="font-weight:700; color:#002B49;"><?php echo htmlspecialchars($eq['device_name']); ?></td>
                                <td><?php echo htmlspecialchars($eq['device_type'] ?? 'Switch'); ?></td>
                                <td><?php echo htmlspecialchars(($eq['vendor'] ?? '') . ' ' . ($eq['model'] ?? '')); ?></td>
                                <td style="font-family:monospace;"><?php echo htmlspecialchars(!empty($eq['ip_address']) ? $eq['ip_address'] : 'No asignada'); ?></td>
                                <td><?php echo htmlspecialchars(!empty($eq['rack']) ? $eq['rack'] : 'N/A'); ?></td>
                                <td style="text-align:center;">
                                    <span class="badge-up"><?php echo $up_c; ?> UP</span> / <?php echo $tot_p; ?> P
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($chunk_equipos)): ?>
                            <tr>
                                <td colspan="7" style="text-align:center; color:#64748b; padding:15px;">
                                    No se registraron equipos en el inventario para esta localidad.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($inc_p4): ?>
        <!-- PUNTO 04: DISTRIBUCIÓN EN LOS RACKS (HOJA INDIVIDUAL POR CADA RACK) -->
        <?php if (count($racks_full_data) > 0): ?>
            <?php foreach ($racks_full_data as $rk_idx => $rk_item): 
                $rk = $rk_item['info'];
                $tot_u = $rk_item['total_u'];
                $curr_page++;
            ?>
            <div class="pdf-page">
                <div class="page-header-top">
                    <div class="header-left-meta">
                        <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                        <span class="header-sub-meta">
                            <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                            <span>&bull;</span>
                            <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                        </span>
                    </div>
                    <div class="header-right-logo">
                        <?php if (!empty($vilaseca_logo_b64)): ?>
                            <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                        <?php else: ?>
                            <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <!-- TÍTULO PRINCIPAL CON EL NOMBRE DEL RACK -->
                    <div class="section-header">
                        <span><span class="sec-badge"><?php echo $chapters['p4']['num']; ?>.<?php echo ($rk_idx + 1); ?></span> RACK: <?php echo htmlspecialchars($rk['name']); ?></span>
                        <span style="font-size:10px; color:#0099D8; font-weight:700;">GABINETE <?php echo ($rk_idx + 1); ?> DE <?php echo count($racks_full_data); ?></span>
                    </div>

                    <table class="tbl-data" style="margin-bottom:12px;">
                        <tr>
                            <td style="font-weight:700; width:20%; background:#f1f5f9;">Nombre del Gabinete:</td>
                            <td style="font-weight:700; color:#002B49; width:30%;"><?php echo htmlspecialchars($rk['name']); ?></td>
                            <td style="font-weight:700; width:20%; background:#f1f5f9;">Ubicación / Sala:</td>
                            <td style="width:30%;"><?php echo htmlspecialchars($rk['room_name'] ?? $rk['location'] ?? 'Sala Técnica'); ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight:700; background:#f1f5f9;">Altura Total:</td>
                            <td><?php echo $tot_u; ?> Unidades de Rack (UR)</td>
                            <td style="font-weight:700; background:#f1f5f9;">Ocupación Actual:</td>
                            <td>
                                <span class="badge-up" style="background:#002B49; color:#fff; border:none;"><?php echo $rk_item['u_ocupadas']; ?> U Ocupadas</span> &bull; 
                                <span class="badge-up" style="background:#10b981; color:#fff; border:none;"><?php echo $rk_item['u_libres']; ?> U Libres</span> 
                                (<strong><?php echo $rk_item['pct_uso']; ?>% de uso</strong>)
                            </td>
                        </tr>
                    </table>

                    <!-- 4.1 Y 4.2 RACK FRONT & REAR RENDER (DISEÑO INFOGRÁFICO IDÉNTICO A RACKS.PHP POPUP) -->
                    <?php
                    $front_cab = render_rack_cabinet_html($rk, $rk_item['devices'], 'front');
                    $rear_cab = render_rack_cabinet_html($rk, $rk_item['devices'], 'rear');
                    ?>
                    <div class="info-rack-side-by-side">
                        <!-- 4.1 VISTA FRONTAL -->
                        <div class="info-col-cabinet">
                            <div class="info-col-title">
                                <span><i class="fas fa-desktop text-primary mr-1"></i> 4.1 VISTA FRONTAL</span>
                                <span class="badge badge-primary px-2 py-1"><?php echo $tot_u; ?>U</span>
                            </div>
                            <div class="cabinet-3d-wrapper">
                                <div class="cabinet-top-face">
                                    <div class="top-vent-grill"><?php echo htmlspecialchars($rk['name']); ?> &bull; TOP</div>
                                </div>
                                <div class="cabinet-main-frame">
                                    <div class="cabinet-front">
                                        <div class="cabinet-header-plate">
                                            <?php echo htmlspecialchars($rk['name']); ?> &bull; <?php echo htmlspecialchars($rk['room_name'] ?? $rk['location'] ?? 'SALA'); ?>
                                        </div>
                                        <div class="cabinet-interior">
                                            <?php echo $front_cab['pdu_left']; ?>
                                            <div class="rack-rail-left"><?php echo $front_cab['rail_left']; ?></div>
                                            <div class="rack-slots-column"><?php echo $front_cab['slots']; ?></div>
                                            <div class="rack-rail-right"><?php echo $front_cab['rail_right']; ?></div>
                                            <?php echo $front_cab['pdu_right']; ?>
                                        </div>
                                        <div class="cabinet-footer-plate">
                                            <?php echo $tot_u; ?>U &bull; ACCESO FRONTAL
                                        </div>
                                    </div>
                                    <div class="cabinet-right-side"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 4.2 VISTA POSTERIOR -->
                        <div class="info-col-cabinet">
                            <div class="info-col-title">
                                <span><i class="fas fa-server text-info mr-1"></i> 4.2 VISTA POSTERIOR (TRASERA)</span>
                                <span class="badge badge-info px-2 py-1"><?php echo $tot_u; ?>U</span>
                            </div>
                            <div class="cabinet-3d-wrapper">
                                <div class="cabinet-top-face">
                                    <div class="top-vent-grill"><?php echo htmlspecialchars($rk['name']); ?> &bull; REAR</div>
                                </div>
                                <div class="cabinet-main-frame">
                                    <div class="cabinet-front rear-cabinet">
                                        <div class="cabinet-header-plate">
                                            <?php echo htmlspecialchars($rk['name']); ?> &bull; REAR ACCESS
                                        </div>
                                        <div class="cabinet-interior">
                                            <?php echo $rear_cab['pdu_left']; ?>
                                            <div class="rack-rail-left"><?php echo $rear_cab['rail_left']; ?></div>
                                            <div class="rack-slots-column"><?php echo $rear_cab['slots']; ?></div>
                                            <div class="rack-rail-right"><?php echo $rear_cab['rail_right']; ?></div>
                                            <?php echo $rear_cab['pdu_right']; ?>
                                        </div>
                                        <div class="cabinet-footer-plate">
                                            <?php echo $tot_u; ?>U &bull; CABLEADO Y ENERGÍA
                                        </div>
                                    </div>
                                    <div class="cabinet-right-side"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="page-footer-bottom">
                    <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Diagrama de Bastidor: <?php echo htmlspecialchars($rk['name']); ?></span>
                    <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                </div>
            </div>

            <!-- HOJA 2 DEDICADA PARA FOTOGRAFÍAS DEL RACK (SI EXISTEN FOTOS) -->
            <?php if (count($rk_item['photos']) > 0): ?>
                <?php $curr_page++; ?>
                <div class="pdf-page">
                    <div class="page-header-top">
                        <div class="header-left-meta">
                            <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                            <span class="header-sub-meta">
                                <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                                <span>&bull;</span>
                                <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                            </span>
                        </div>
                        <div class="header-right-logo">
                            <?php if (!empty($vilaseca_logo_b64)): ?>
                                <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                            <?php else: ?>
                                <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div>
                        <div class="section-header">
                            <span><span class="sec-badge"><?php echo $chapters['p4']['num']; ?>.<?php echo ($rk_idx + 1); ?>.B</span> EVIDENCIA FOTOGRÁFICA: <?php echo htmlspecialchars($rk['name']); ?></span>
                            <span style="font-size:10px; color:#0099D8; font-weight:700;">REGISTRO FOTOGRÁFICO OFICIAL</span>
                        </div>

                        <p style="font-size:10px; color:#475569; margin-bottom:14px;">
                            Inspección visual y registro fotográfico en sitio del gabinete <strong><?php echo htmlspecialchars($rk['name']); ?></strong> (Sala: <?php echo htmlspecialchars($rk['room_name'] ?? $rk['location'] ?? 'Sala Técnica'); ?>), evidenciando organización de cables, peinado, anclaje y estado operativo:
                        </p>

                        <div class="photos-grid">
                            <?php foreach ($rk_item['photos'] as $p_item): 
                                $img_src = $p_item['url'] ?? '';
                            ?>
                                <div class="photo-card">
                                    <img src="<?php echo htmlspecialchars($img_src); ?>" alt="Foto Rack">
                                    <div class="photo-caption"><?php echo htmlspecialchars($p_item['title'] ?? 'Evidencia Técnica del Gabinete'); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="page-footer-bottom">
                        <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Fotos de Rack: <?php echo htmlspecialchars($rk['name']); ?></span>
                        <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                    </div>
                </div>
            <?php endif; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <?php $curr_page++; ?>
            <div class="pdf-page">
                <div class="page-header-top">
                    <div class="header-left-meta">
                        <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                        <span class="header-sub-meta">
                            <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                            <span>&bull;</span>
                            <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                        </span>
                    </div>
                    <div class="header-right-logo">
                        <?php if (!empty($vilaseca_logo_b64)): ?>
                            <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                        <?php else: ?>
                            <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="section-header">
                        <span><span class="sec-badge"><?php echo $chapters['p4']['num']; ?></span> <?php echo $chapters['p4']['title']; ?></span>
                    </div>
                    <div style="padding:40px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; color:#64748b; text-align:center;">
                        No se encontraron gabinetes físicos independientes registrados para esta sede en el módulo Data Center.
                    </div>
                </div>
                <div class="page-footer-bottom">
                    <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                    <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($inc_p5): ?>
        <!-- PUNTO 05: PORTMAPPING DETALLADO POR EQUIPO (HOJA DEDICADA POR EQUIPO CON PORTMAPPING COMPLETO) -->
        <?php if (!empty($location_surveys)): ?>
            <?php foreach ($location_surveys as $s_idx => $srv_dev): 
                $p_arr = [];
                if (!empty($srv_dev['ports_data_json'])) {
                    $dec = json_decode($srv_dev['ports_data_json'], true);
                    if (is_array($dec)) $p_arr = $dec;
                }
                $dev_up = 0;
                foreach ($p_arr as $p) {
                    $st = strtoupper(trim((string)($p['link_status'] ?? $p['status'] ?? 'DOWN')));
                    if (in_array($st, ['UP', 'ON', 'ACTIVO'])) $dev_up++;
                }
                $dev_tot = count($p_arr) > 0 ? count($p_arr) : intval($srv_dev['ports_count'] ?? 0);

                // Separación en lotes para que NUNCA desborde la página A4:
                // En la primera hoja entran hasta 16 puertos (con Ficha Técnica + Tablero gráfico de pips)
                // En hojas siguientes entran hasta 24 puertos de continuación
                $chunks_dev_ports = [];
                if (count($p_arr) <= 16) {
                    $chunks_dev_ports[] = $p_arr;
                } else {
                    $chunks_dev_ports[] = array_slice($p_arr, 0, 16);
                    $rem_p = array_slice($p_arr, 16);
                    $extra_chunks = array_chunk($rem_p, 24);
                    foreach ($extra_chunks as $ec) {
                        $chunks_dev_ports[] = $ec;
                    }
                }
                $dev_total_pages = count($chunks_dev_ports);

                foreach ($chunks_dev_ports as $p_page_idx => $current_ports_chunk):
                    $curr_page++;
                    $is_first_dev_page = ($p_page_idx === 0);
                    $chunk_start_idx = ($p_page_idx === 0) ? 0 : (16 + ($p_page_idx - 1) * 24);
            ?>
            <div class="pdf-page">
                <div class="page-header-top">
                    <div class="header-left-meta">
                        <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                        <span class="header-sub-meta">
                            <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                            <span>&bull;</span>
                            <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                        </span>
                    </div>
                    <div class="header-right-logo">
                        <?php if (!empty($vilaseca_logo_b64)): ?>
                            <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                        <?php else: ?>
                            <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <div class="section-header">
                        <span><span class="sec-badge"><?php echo $chapters['p5']['num']; ?>.<?php echo ($s_idx + 1); ?></span> PORTMAPPING: <?php echo htmlspecialchars($srv_dev['device_name']); ?><?php if ($dev_total_pages > 1): ?> (Hoja <?php echo ($p_page_idx + 1); ?> de <?php echo $dev_total_pages; ?>)<?php endif; ?></span>
                        <span style="font-size:10px; color:#0099D8; font-weight:700;">
                            EQUIPO <?php echo ($s_idx + 1); ?> DE <?php echo count($location_surveys); ?>
                            <?php if ($dev_total_pages > 1): ?> &bull; PÁG <?php echo ($p_page_idx + 1); ?>/<?php echo $dev_total_pages; ?><?php endif; ?>
                        </span>
                    </div>

                    <?php if ($is_first_dev_page): ?>
                        <!-- 5.1 FICHA TÉCNICA DEL DISPOSITIVO -->
                        <table class="tbl-data" style="margin-bottom:10px;">
                            <tr>
                                <td style="font-weight:700; background:#f1f5f9; width:18%;">Nombre de Equipo:</td>
                                <td style="font-weight:800; color:#002B49; width:32%;"><?php echo htmlspecialchars($srv_dev['device_name']); ?></td>
                                <td style="font-weight:700; background:#f1f5f9; width:18%;">Ubicación / Rack:</td>
                                <td style="width:32%;">
                                    <span class="badge badge-info" style="font-size:8.5px;"><?php echo htmlspecialchars(!empty($srv_dev['rack']) ? $srv_dev['rack'] : 'Gabinete General'); ?></span>
                                    <?php if (!empty($srv_dev['ur_rack'])): ?> (UR <?php echo htmlspecialchars($srv_dev['ur_rack']); ?>)<?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="font-weight:700; background:#f1f5f9;">Tipo de Dispositivo:</td>
                                <td><?php echo htmlspecialchars($srv_dev['device_type'] ?? 'Switch L2/L3'); ?></td>
                                <td style="font-weight:700; background:#f1f5f9;">IP de Gestión:</td>
                                <td style="font-family:'JetBrains Mono', monospace; font-weight:700; color:#006699;"><?php echo htmlspecialchars(!empty($srv_dev['ip_address']) ? $srv_dev['ip_address'] : 'No asignada'); ?></td>
                            </tr>
                            <tr>
                                <td style="font-weight:700; background:#f1f5f9;">Marca / Modelo:</td>
                                <td><?php echo htmlspecialchars(($srv_dev['vendor'] ?? 'Cisco / Generico') . ' ' . ($srv_dev['model'] ?? '')); ?></td>
                                <td style="font-weight:700; background:#f1f5f9;">Ocupación de Puertos:</td>
                                <td>
                                    <span class="badge-up"><?php echo $dev_up; ?> UP</span> &bull; 
                                    <span class="badge-down"><?php echo ($dev_tot - $dev_up); ?> DOWN</span> 
                                    (<strong><?php echo $dev_tot; ?> Puertos Totales</strong>)
                                </td>
                            </tr>
                        </table>

                        <!-- 5.2 TABLERO GRÁFICO FRONTAL DE PUERTOS -->
                        <div class="sub-heading" style="margin: 8px 0 4px 0;">
                            <span class="num">5.<?php echo ($s_idx + 1); ?>.1</span> Frontal Gráfico de Interfaces (Verde: Enlace Activo UP &bull; Gris: Down)
                        </div>
                        <div class="ports-visual-bar" style="margin-bottom:12px; padding:8px 10px;">
                            <?php foreach ($p_arr as $p_idx => $p_item): 
                                $st = strtoupper(trim((string)($p_item['link_status'] ?? $p_item['status'] ?? 'DOWN')));
                                $is_u = in_array($st, ['UP', 'ON', 'ACTIVO']);
                            ?>
                                <div class="port-pip <?php echo $is_u ? 'up' : 'down'; ?>" title="<?php echo htmlspecialchars($p_item['nomenclature'] ?? ('P-' . ($p_idx+1))); ?>: <?php echo $is_u?'UP':'DOWN'; ?>" style="width:20px; height:18px; font-size:8px;">
                                    <?php echo ($p_idx + 1); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- 5.3 MATRIZ DE PORTMAPPING (PARTE 1) -->
                        <div class="sub-heading" style="margin: 8px 0 4px 0;">
                            <span class="num">5.<?php echo ($s_idx + 1); ?>.2</span> Matriz Traza y Mapeo de Puertos (Puertos 1 a <?php echo min(16, count($p_arr)); ?>)
                        </div>
                    <?php else: ?>
                        <!-- ENCABEZADO DE CONTINUACIÓN DE PORTMAPPING -->
                        <div style="background:#f8fafc; border:1px solid #cbd5e1; border-left:4px solid #002B49; padding:8px 12px; border-radius:4px; margin-bottom:10px; display:flex; justify-content:space-between; align-items:center;">
                            <div>
                                <span style="font-weight:800; font-size:11px; color:#002B49;"><i class="fas fa-network-wired"></i> CONTINUACIÓN DE PORTMAPPING: <?php echo htmlspecialchars($srv_dev['device_name']); ?></span>
                                <span style="font-size:9.5px; color:#64748b; margin-left:10px;">(Puertos <?php echo ($chunk_start_idx + 1); ?> a <?php echo ($chunk_start_idx + count($current_ports_chunk)); ?> de <?php echo count($p_arr); ?>)</span>
                            </div>
                            <span style="font-size:9.5px; font-weight:700; color:#0099D8;">Rack: <?php echo htmlspecialchars(!empty($srv_dev['rack']) ? $srv_dev['rack'] : 'N/A'); ?> &bull; IP: <?php echo htmlspecialchars(!empty($srv_dev['ip_address']) ? $srv_dev['ip_address'] : '-'); ?></span>
                        </div>
                    <?php endif; ?>

                    <table class="tbl-data" style="margin-bottom:0; font-size:9px;">
                        <thead>
                            <tr>
                                <th style="width:12%;">PUERTO</th>
                                <th style="width:10%; text-align:center;">ESTADO</th>
                                <th style="width:14%;">VLAN</th>
                                <th style="width:38%;">DISPOSITIVO DESTINO / SERVICIO CONECTADO</th>
                                <th style="width:16%;">PUERTO DESTINO</th>
                                <th style="width:10%; text-align:center;">VELOCIDAD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($current_ports_chunk) > 0): ?>
                                <?php foreach ($current_ports_chunk as $p_c_idx => $p_row): 
                                    $real_p_idx = $chunk_start_idx + $p_c_idx;
                                    $st = strtoupper(trim((string)($p_row['link_status'] ?? $p_row['status'] ?? 'DOWN')));
                                    $is_u = in_array($st, ['UP', 'ON', 'ACTIVO']);
                                    $p_nom = $p_row['nomenclature'] ?? ('P-' . ($real_p_idx + 1));
                                    $p_vlan = $p_row['vlan'] ?? 'N/A';
                                    $p_dest = !empty($p_row['dest_device']) ? $p_row['dest_device'] : ($is_u ? 'Dispositivo de Red' : 'Libre / Disponible');
                                    $p_dport = !empty($p_row['dest_port']) ? $p_row['dest_port'] : '-';
                                    $p_speed = !empty($p_row['speed']) ? $p_row['speed'] : ($is_u ? '1 Gbps' : '-');
                                ?>
                                    <tr>
                                        <td style="font-weight:700; font-family:'JetBrains Mono', monospace; color:#002B49;"><?php echo htmlspecialchars($p_nom); ?></td>
                                        <td style="text-align:center;">
                                            <span class="<?php echo $is_u ? 'badge-up' : 'badge-down'; ?>"><?php echo $is_u ? 'UP' : 'DOWN'; ?></span>
                                        </td>
                                        <td><span class="badge-vlan"><?php echo htmlspecialchars($p_vlan); ?></span></td>
                                        <td style="font-weight:<?php echo $is_u ? '600' : 'normal'; ?>; color:<?php echo $is_u ? '#0f172a' : '#94a3b8'; ?>;">
                                            <?php echo htmlspecialchars($p_dest); ?>
                                        </td>
                                        <td style="font-family:'JetBrains Mono', monospace; font-size:8.5px;"><?php echo htmlspecialchars($p_dport); ?></td>
                                        <td style="text-align:center; font-size:8px; color:#64748b;"><?php echo htmlspecialchars($p_speed); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; color:#64748b; padding:15px;">
                                        No se registran puertos mapeados individualmente en el survey de este equipo.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="page-footer-bottom">
                    <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Portmapping: <?php echo htmlspecialchars($srv_dev['device_name']); ?><?php if ($dev_total_pages > 1): ?> (Pág <?php echo ($p_page_idx + 1); ?>/<?php echo $dev_total_pages; ?>)<?php endif; ?></span>
                    <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <?php $curr_page++; ?>
            <div class="pdf-page">
                <div class="page-header-top">
                    <div class="header-left-meta">
                        <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                        <span class="header-sub-meta">
                            <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                            <span>&bull;</span>
                            <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                        </span>
                    </div>
                    <div class="header-right-logo">
                        <?php if (!empty($vilaseca_logo_b64)): ?>
                            <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                        <?php else: ?>
                            <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="section-header">
                        <span><span class="sec-badge"><?php echo $chapters['p5']['num']; ?></span> <?php echo $chapters['p5']['title']; ?></span>
                    </div>
                    <div style="padding:40px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; color:#64748b; text-align:center;">
                        No se registraron equipos con levantamiento de portmapping para esta sede.
                    </div>
                </div>
                <div class="page-footer-bottom">
                    <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA</span>
                    <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($inc_p6): ?>
        <!-- PUNTO 06: CONEXIONES FÍSICAS DE CABLEADO (HOJA HORIZONTAL COMPLETA SOLO DIAGRAMA) -->
        <?php $curr_page++; ?>
        <div class="pdf-page page-landscape">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?> &nbsp;|&nbsp; TOPOLOGÍA FÍSICA (HORIZONTAL)</span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="flex:1; display:flex; flex-direction:column;">
                <div class="section-header" style="margin: 2px 0 6px 0;">
                    <span><span class="sec-badge"><?php echo $chapters['p6']['num']; ?>.1</span> DIAGRAMA TOPOLÓGICO DE INTERCONEXIÓN FÍSICA VISIO BLUEPRINT</span>
                </div>
                <div id="visio_physical_canvas" class="visio-blueprint-canvas"></div>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Topología Física</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>

        <!-- 6.2 MATRIZ DE ENLACES FÍSICOS (HOJA VERTICAL DEDICADA) -->
        <div class="pdf-page">
            <div>
                <div class="sub-heading">
                    <span class="num">6.2</span> Matriz Maestra de Enlaces Troncales y Patchcords
                </div>
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:25%;">ORIGEN (EQUIPO / PUERTO)</th>
                            <th style="width:25%;">DESTINO (EQUIPO / PUERTO)</th>
                            <th style="width:20%;">MEDIO FÍSICO</th>
                            <th style="width:15%;">VELOCIDAD</th>
                            <th style="width:15%; text-align:center;">ESTADO FÍSICO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($conns_fisicas) > 0): ?>
                            <?php foreach (array_slice($conns_fisicas, 0, 14) as $cf): ?>
                                <tr>
                                    <td style="font-weight:700;"><?php echo htmlspecialchars($cf['src_device'] . ' [' . $cf['src_port'] . ']'); ?></td>
                                    <td><?php echo htmlspecialchars($cf['dest_device'] . ' [' . $cf['dest_port'] . ']'); ?></td>
                                    <td><?php echo htmlspecialchars($cf['cable_type']); ?></td>
                                    <td><?php echo htmlspecialchars($cf['speed']); ?></td>
                                    <td style="text-align:center;">
                                        <span class="<?php echo $cf['status'] === 'UP' ? 'badge-up' : 'badge-down'; ?>"><?php echo $cf['status']; ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align:center; color:#64748b; padding:10px;">
                                    No se registraron interconexiones troncales cruzadas hacia otros gabinetes en esta sede.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Conexiones Físicas</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>

        <?php 
        // HOJAS HORIZONTALES (LANDSCAPE) A PANTALLA COMPLETA PARA CADA DIAGRAMA VISIO VINCULADO
        if (!empty($location_visios)):
            foreach ($location_visios as $v_idx => $v_diag):
                $curr_page++;
                $diag_title = !empty($v_diag['title']) ? $v_diag['title'] : 'DIAGRAMA DE RED VISIO';
                $diag_orig = !empty($v_diag['filename_original']) ? $v_diag['filename_original'] : 'Modelo Visio VSDX/Draw.io';
                $diag_dev = !empty($v_diag['device_name']) ? (' &bull; Equipo: ' . $v_diag['device_name']) : '';

                // Extraer SVG nativo para garantizar resolución vectorial 100% nítida
                $raw_img = trim($v_diag['image_data'] ?? '');
                $native_svg = '';
                if (!empty($raw_img)) {
                    if (strpos($raw_img, 'data:image/svg+xml;base64,') === 0) {
                        $native_svg = base64_decode(substr($raw_img, strlen('data:image/svg+xml;base64,')));
                    } elseif (strpos($raw_img, 'data:image/svg+xml,') === 0) {
                        $native_svg = rawurldecode(substr($raw_img, strlen('data:image/svg+xml,')));
                    } elseif (strpos($raw_img, '<svg') !== false) {
                        $native_svg = $raw_img;
                    }
                }
                if (!empty($native_svg)) {
                    // Ajustar atributos de dimensión para adaptabilidad fluida sin distorsión
                    $native_svg = preg_replace('/width="[^"]+"/', 'width="100%"', $native_svg, 1);
                    $native_svg = preg_replace('/height="[^"]+"/', 'height="100%"', $native_svg, 1);
                    if (strpos($native_svg, 'preserveAspectRatio') === false) {
                        $native_svg = preg_replace('/<svg\b/', '<svg preserveAspectRatio="xMidYMid meet"', $native_svg, 1);
                    }
                }
        ?>
        <div class="pdf-page page-landscape">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?> &nbsp;|&nbsp; ARQUITECTURA VISIO (HORIZONTAL)</span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-sitemap"></i> Diagrama: <?php echo htmlspecialchars($diag_orig . $diag_dev); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="flex:1; display:flex; flex-direction:column;">
                <div class="section-header" style="margin: 2px 0 6px 0;">
                    <span><span class="sec-badge">6.<?php echo ($v_idx + 1); ?>.B</span> ARQUITECTURA VISIO: <?php echo htmlspecialchars($diag_title); ?></span>
                    <span style="font-size:9.5px; color:#0099D8; font-weight:700;">HOJA HORIZONTAL A4 &bull; MÁXIMA ESCALA</span>
                </div>

                <!-- CONTENEDOR HORIZONTAL A HOJA COMPLETA -->
                <div class="landscape-diagram-full">
                    <?php if (!empty($native_svg)): ?>
                        <?php echo $native_svg; ?>
                    <?php else: ?>
                        <img src="api_visio.php?action=get_preview&id=<?php echo $v_diag['id']; ?>" 
                             alt="<?php echo htmlspecialchars($diag_title); ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Diagrama Visio: <?php echo htmlspecialchars($diag_title); ?></span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php 
            endforeach;
        endif; 
        ?>
        <?php endif; ?>

        <?php if ($inc_p7): ?>
        <!-- PUNTO 07: CONEXIONES LÓGICAS & VLANS (HOJA HORIZONTAL COMPLETA SOLO DIAGRAMA) -->
        <?php $curr_page++; ?>
        <div class="pdf-page page-landscape">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?> &nbsp;|&nbsp; TOPOLOGÍA LÓGICA (HORIZONTAL)</span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="flex:1; display:flex; flex-direction:column;">
                <div class="section-header" style="margin: 2px 0 6px 0;">
                    <span><span class="sec-badge"><?php echo $chapters['p7']['num']; ?>.1</span> DIAGRAMA DE TOPOLOGÍA LÓGICA POR DOMINIOS DE BROADCAST (VLANS)</span>
                </div>
                <div id="visio_logical_canvas" class="visio-blueprint-canvas"></div>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Topología Lógica</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>

        <!-- 7.2 MAPEO DE SEGURIDAD INTER-VLAN (HOJA VERTICAL DEDICADA) -->
        <div class="pdf-page">
            <div>
                <div class="sub-heading">
                    <span class="num">7.2</span> Mapeo de Seguridad y Aislamiento de Tráfico Inter-VLAN
                </div>
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:25%;">DOMINIO LÓGICO</th>
                            <th style="width:45%;">POLÍTICA DE AISLAMIENTO</th>
                            <th style="width:30%; text-align:center;">NIVEL DE CUMPLIMIENTO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight:700;">VLAN Datos vs Voz/CCTV</td>
                            <td>El tráfico de cámaras y telefonía opera segregado del tráfico administrativo.</td>
                            <td style="text-align:center;"><span class="badge-up">Cumple</span></td>
                        </tr>
                        <tr>
                            <td style="font-weight:700;">Acceso a Gestión (OOB)</td>
                            <td>Gestión de switches restringida por lista de control de acceso y segmento administrativo.</td>
                            <td style="text-align:center;"><span class="badge-up">Cumple</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Conexiones Lógicas</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($inc_p8): ?>
        <!-- PUNTO 08: MATRIZ MAESTRA DE REDES / VLANS, PUERTOS, HALLAZGOS Y FIRMAS -->
        <?php $curr_page++; ?>
        <div class="pdf-page">
            <div class="page-header-top">
                <div class="header-left-meta">
                    <span class="header-title-main">GRUPO <?php echo htmlspecialchars($client_param); ?> &nbsp;|&nbsp; LOCALIDAD: <?php echo htmlspecialchars($location_param); ?></span>
                    <span class="header-sub-meta">
                        <span><i class="far fa-calendar-alt"></i> Fecha: <?php echo date('d/m/Y'); ?></span>
                        <span>&bull;</span>
                        <span><i class="fas fa-file-alt"></i> Doc: <?php echo htmlspecialchars($report_code); ?></span>
                    </span>
                </div>
                <div class="header-right-logo">
                    <?php if (!empty($vilaseca_logo_b64)): ?>
                        <img src="<?php echo $vilaseca_logo_b64; ?>" alt="<?php echo htmlspecialchars($client_param); ?>">
                    <?php else: ?>
                        <span style="font-weight:900; color:#002B49; font-size:12px;"><?php echo htmlspecialchars($client_param); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-header">
                    <span><span class="sec-badge"><?php echo $chapters['p8']['num']; ?></span> <?php echo $chapters['p8']['title']; ?></span>
                </div>

                <!-- 8.1 DICCIONARIO DE VLANS Y PUERTOS -->
                <div class="sub-heading">
                    <span class="num">8.1</span> Diccionario y Matriz Maestra de VLANs y Puertos Asignados
                </div>
                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:15%;">VLAN ID</th>
                            <th style="width:25%;">PROPÓSITO / SEGMENTO</th>
                            <th style="width:20%; text-align:center;">PUERTOS ASIGNADOS</th>
                            <th style="width:40%;">EQUIPOS QUE PROPAGAN LA VLAN</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($all_vlans_sede) > 0): ?>
                            <?php foreach ($all_vlans_sede as $vid => $vinfo): ?>
                                <tr>
                                    <td style="font-weight:700;"><span class="badge-vlan">VLAN <?php echo htmlspecialchars($vid); ?></span></td>
                                    <td style="font-weight:600;">
                                        <?php 
                                        if ($vid == '1') echo 'Gestión / Default LAN';
                                        elseif ($vid == '10' || $vid == '20') echo 'Datos Operativos / LAN';
                                        elseif ($vid == '30') echo 'Voz sobre IP (VoIP)';
                                        elseif ($vid == '40' || $vid == '50') echo 'CCTV / Seguridad Física';
                                        elseif ($vid == '100') echo 'Wifi Corporativo / Invitados';
                                        else echo 'Segmento Operativo Local';
                                        ?>
                                    </td>
                                    <td style="text-align:center; font-weight:700;"><?php echo $vinfo['ports_count']; ?> puerto(s)</td>
                                    <td style="font-size:8.5px;"><?php echo htmlspecialchars(implode(', ', array_slice($vinfo['devices'], 0, 3))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center; color:#64748b; padding:10px;">
                                    No se identificaron etiquetas de VLAN explícitas en los switches relevados (Tráfico en VLAN nativa 1).
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- 8.2 HALLAZGOS Y CAPACIDAD -->
                <div class="sub-heading">
                    <span class="num">8.2</span> Balance de Capacidad y Matriz de Hallazgos Técnicos
                </div>
                <table class="tbl-data">
                    <tr>
                        <td style="font-weight:700; width:30%; background:#f1f5f9;">Espacio en Racks Disponibles:</td>
                        <td style="width:70%; font-weight:700; color:#10b981;"><?php echo $total_ur_libres_sede; ?> Unidades de Rack (UR) libres consolidadas.</td>
                    </tr>
                    <tr>
                        <td style="font-weight:700; background:#f1f5f9;">Puertos Físicos Libres (Switching):</td>
                        <td style="width:70%; font-weight:700; color:#0099D8;"><?php echo $total_ports_down_sede; ?> puertos físicos disponibles para conexión inmediata.</td>
                    </tr>
                </table>

                <table class="tbl-data">
                    <thead>
                        <tr>
                            <th style="width:10%;">ID</th>
                            <th style="width:25%;">ELEMENTO AUDITADO</th>
                            <th style="width:45%;">HALLAZGO TÉCNICO REGISTRADO</th>
                            <th style="width:20%; text-align:center;">CRITICIDAD</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight:700; color:#002B49;">H-01</td>
                            <td>Rotulación de Puertos</td>
                            <td>Existen puertos activos sin descripción normalizada ifAlias en configuración de switches.</td>
                            <td style="text-align:center;"><span class="badge-up" style="background:#fef3c7; color:#92400e;">Media</span></td>
                        </tr>
                        <tr>
                            <td style="font-weight:700; color:#002B49;">H-02</td>
                            <td>Alimentación Gabinete</td>
                            <td>Verificar redundancia de fuentes de poder en equipos de misión crítica.</td>
                            <td style="text-align:center;"><span class="badge-up" style="background:#fee2e2; color:#991b1b;">Informativa</span></td>
                        </tr>
                    </tbody>
                </table>

                <!-- 8.3 DICTAMEN & FIRMAS -->
                <div class="sub-heading">
                    <span class="num">8.3</span> Dictamen de Conformidad y Cuadro de Firmas Oficiales
                </div>
                <div style="font-size:9px; color:#475569; margin-bottom:20px;">
                    Se certifica la veracidad del relevamiento técnico y su correspondencia con la base de datos de infraestructura CMDB.
                </div>

                <div class="signatures-box">
                    <div class="sig-col">
                        <div style="height:45px;"></div>
                        <div class="name"><?php echo htmlspecialchars($auditor_name); ?></div>
                        <div class="role">Especialista Técnico de Soporte & Redes &bull; SONDA</div>
                    </div>
                    <div class="sig-col">
                        <div style="height:45px;"></div>
                        <div class="name"><?php echo htmlspecialchars($approver_name); ?></div>
                        <div class="role">Administrador de Infraestructura &bull; <?php echo htmlspecialchars($client_param); ?></div>
                    </div>
                </div>
            </div>

            <div class="page-footer-bottom">
                <span>SYNAPSE &bull; Plataforma Centralizada de Gestión de Redes SONDA &bull; Conclusiones & Dictamen</span>
                <span class="footer-pg">Página <?php echo $curr_page; ?> de <?php echo $total_pdf_pages; ?></span>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- MOTOR JS DE GRAFOS VIS-NETWORK -->
    <script>
    const PHYS_NODES_DATA = <?php echo json_encode($phys_nodes); ?>;
    const PHYS_EDGES_DATA = <?php echo json_encode($phys_edges); ?>;
    const VLANS_DATA = <?php echo json_encode($all_vlans_sede); ?>;

    function getSvgGradientDefs() {
        return `
          <defs>
            <linearGradient id="swTopGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#0284c7"/>
              <stop offset="100%" stop-color="#0369a1"/>
            </linearGradient>
            <linearGradient id="swSideGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#0369a1"/>
              <stop offset="100%" stop-color="#075985"/>
            </linearGradient>
            <linearGradient id="swFrontGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#1e293b"/>
              <stop offset="100%" stop-color="#0f172a"/>
            </linearGradient>
            <linearGradient id="fwTopGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#7c3aed"/>
              <stop offset="100%" stop-color="#5b21b6"/>
            </linearGradient>
            <linearGradient id="rtTopGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#dc2626"/>
              <stop offset="100%" stop-color="#991b1b"/>
            </linearGradient>
            <linearGradient id="ppTopGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#d97706"/>
              <stop offset="100%" stop-color="#92400e"/>
            </linearGradient>
          </defs>
        `;
    }

    function getNetworkHardwareIconSvg(type) {
        if (type === 'firewall') {
            return `
            <g transform="translate(10, 6)">
                <ellipse cx="70" cy="46" rx="55" ry="6" fill="rgba(0,0,0,0.35)"/>
                <path d="M 16,22 L 48,8 L 124,8 L 92,22 Z" fill="url(#fwTopGrad)" stroke="#c084fc" stroke-width="0.8"/>
                <path d="M 92,22 L 124,8 L 124,24 L 92,38 Z" fill="#5b21b6" stroke="#4c1d95" stroke-width="0.6"/>
                <path d="M 16,22 L 92,22 L 92,38 L 16,38 Z" fill="#1e1b4b" stroke="#334155" stroke-width="0.8"/>
                <text x="54" y="33" fill="#fff" font-size="9" font-weight="bold" text-anchor="middle">FIREWALL</text>
            </g>`;
        } else if (type === 'router' || type === 'demarcation') {
            return `
            <g transform="translate(10, 6)">
                <ellipse cx="70" cy="46" rx="55" ry="6" fill="rgba(0,0,0,0.35)"/>
                <path d="M 16,22 L 48,8 L 124,8 L 92,22 Z" fill="url(#rtTopGrad)" stroke="#f87171" stroke-width="0.8"/>
                <path d="M 92,22 L 124,8 L 124,24 L 92,38 Z" fill="#991b1b" stroke="#7f1d1d" stroke-width="0.6"/>
                <path d="M 16,22 L 92,22 L 92,38 L 16,38 Z" fill="#450a0a" stroke="#334155" stroke-width="0.8"/>
                <text x="54" y="33" fill="#fff" font-size="9" font-weight="bold" text-anchor="middle">${type === 'demarcation' ? 'ODF FIBRA' : 'ROUTER'}</text>
            </g>`;
        } else if (type === 'patch_panel') {
            return `
            <g transform="translate(10, 6)">
                <ellipse cx="70" cy="46" rx="55" ry="6" fill="rgba(0,0,0,0.35)"/>
                <path d="M 16,22 L 48,8 L 124,8 L 92,22 Z" fill="url(#ppTopGrad)" stroke="#fcd34d" stroke-width="0.8"/>
                <path d="M 92,22 L 124,8 L 124,24 L 92,38 Z" fill="#92400e" stroke="#78350f" stroke-width="0.6"/>
                <path d="M 16,22 L 92,22 L 92,38 L 16,38 Z" fill="#1e293b" stroke="#334155" stroke-width="0.8"/>
                <text x="54" y="33" fill="#fff" font-size="9" font-weight="bold" text-anchor="middle">PATCH PANEL</text>
            </g>`;
        } else {
            return `
            <g transform="translate(10, 6)">
                <ellipse cx="70" cy="46" rx="55" ry="6" fill="rgba(0,0,0,0.35)"/>
                <path d="M 16,22 L 48,8 L 124,8 L 92,22 Z" fill="url(#swTopGrad)" stroke="#38bdf8" stroke-width="0.8"/>
                <path d="M 92,22 L 124,8 L 124,24 L 92,38 Z" fill="url(#swSideGrad)" stroke="#0369a1" stroke-width="0.6"/>
                <path d="M 16,22 L 92,22 L 92,38 L 16,38 Z" fill="url(#swFrontGrad)" stroke="#334155" stroke-width="0.8"/>
                <g fill="#0284c7" stroke="#38bdf8" stroke-width="0.4">
                    <rect x="22" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="29" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="36" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="43" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="52" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="59" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="66" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="73" y="25" width="5" height="4" rx="0.5"/>
                    <rect x="22" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="29" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="36" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="43" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="52" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="59" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="66" y="31" width="5" height="4" rx="0.5"/>
                    <rect x="73" y="31" width="5" height="4" rx="0.5"/>
                </g>
                <circle cx="84" cy="27" r="1.5" fill="#22c55e"/>
                <circle cx="84" cy="33" r="1.5" fill="#38bdf8"/>
            </g>`;
        }
    }

    function generateVisioStencilSvg(node, isLogical = false) {
        let displayName = node.id || 'Equipo';
        if (displayName.length > 20) displayName = displayName.slice(0, 19) + '…';

        const portText = node.ports_count > 0 ? `${node.active_ports || 0}/${node.ports_count} P` : `${node.active_ports || 0} Enl`;
        const rackText = node.rack ? `${node.rack}${node.ur_rack ? ' · U' + node.ur_rack : ''}` : 'Sin Rack';
        const subText = isLogical ? (node.vlans_label || 'VLAN 1') : (node.ip_address || 'Conectado');

        const svg = `
        <svg xmlns="http://www.w3.org/2000/svg" width="160" height="114" viewBox="0 0 160 114">
          ${getSvgGradientDefs()}
          <rect x="104" y="3" width="52" height="15" rx="3" fill="#f1f5f9" stroke="#cbd5e1" stroke-width="0.8"/>
          <circle cx="110" cy="10.5" r="2" fill="#16a34a"/>
          <text x="116" y="13.5" font-family="-apple-system, sans-serif" font-size="8" font-weight="700" fill="#15803d">${portText}</text>

          ${getNetworkHardwareIconSvg(node.device_type)}

          <rect x="5" y="66" width="150" height="23" rx="4" fill="#ffffff" stroke="#002B49" stroke-width="1.5"/>
          <text x="80" y="81.5" text-anchor="middle" font-family="'JetBrains Mono', monospace" font-size="9.5" font-weight="800" fill="#002B49">${displayName}</text>

          <rect x="5" y="91" width="150" height="18" rx="3" fill="#f8fafc" stroke="#cbd5e1" stroke-width="0.8"/>
          <text x="10" y="103" font-family="-apple-system, sans-serif" font-size="8" font-weight="700" fill="#0284c7">${rackText}</text>
          <text x="150" y="103" text-anchor="end" font-family="-apple-system, sans-serif" font-size="8" font-weight="600" fill="#64748b">${subText}</text>
        </svg>`;

        return "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
    }

    function initVisioDiagrams() {
        if (typeof vis === 'undefined') return;

        // MOTOR SVG VECTORIAL NATIVO DE ALTA DEFINICIÓN (ZOOM INFINITO SIN PIXELACIÓN)
        function svgEsc(s) {
            return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        }

        function renderVectorSvgTopology(container, nodesData, edgesData, isLogical) {
            if (!container || !nodesData || nodesData.length === 0) return;

            const W = 1400;
            const H = 760;
            const PAD_X = 36;
            const TOP_Y = 54;
            const BOT_Y = H - 24;

            // Si hay más de 1 punto de conexión (múltiples nodos/enlaces), distribuir en anillo circular/elíptico balanceado
            const posMap = {};
            const totalNodes = nodesData.length;
            const hasMultiConns = (edgesData && edgesData.length > 1) || totalNodes > 2;

            if (hasMultiConns && totalNodes >= 3) {
                const cardW = Math.min(205, Math.max(140, Math.floor(1500 / Math.max(6, totalNodes))));
                const cardH = Math.min(96, Math.max(74, Math.floor(720 / Math.max(6, Math.ceil(totalNodes / 2)))));
                const cx0 = W / 2;
                const cy0 = (TOP_Y + BOT_Y) / 2;
                const rx = (W / 2) - (cardW / 2) - 42;
                const ry = ((BOT_Y - TOP_Y) / 2) - (cardH / 2) - 18;

                // Ordenar por tier para mantener los core/principales en la parte superior del círculo
                const ordered = [...nodesData].sort((a, b) => (Number(a.tier) || 2) - (Number(b.tier) || 2));
                ordered.forEach((n, idx) => {
                    const angle = -Math.PI / 2 + (2 * Math.PI * idx) / totalNodes;
                    const cx = cx0 + rx * Math.cos(angle);
                    const cy = cy0 + ry * Math.sin(angle);
                    const x = cx - cardW / 2;
                    const y = cy - cardH / 2;
                    posMap[n.id] = { x, y, w: cardW, h: cardH, cx, cy, node: n };
                });
            } else {
                const cardW = 220;
                const cardH = 104;
                const startX = (W - (totalNodes * cardW + (totalNodes - 1) * 40)) / 2;
                const y = (TOP_Y + BOT_Y - cardH) / 2;
                nodesData.forEach((n, idx) => {
                    const x = startX + idx * (cardW + 40);
                    posMap[n.id] = { x, y, w: cardW, h: cardH, cx: x + cardW / 2, cy: y + cardH / 2, node: n };
                });
            }

            const typeColor = (n) => {
                const t = String(n.type || n.device_type || '').toUpperCase();
                if (t.includes('FIREWALL')) return '#dc2626';
                if (t.includes('ROUTER')) return '#7c3aed';
                if (t.includes('SERVIDOR') || t.includes('SERVER')) return '#0f766e';
                if (t.includes('PATCH') || t.includes('ODF')) return '#d97706';
                return '#0284c7';
            };

            const vlanPalette = ['#0284c7', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6'];

            // 1. Dibujar enlaces SVG (curvas suaves + píldora blanca centrada)
            let edgesSvg = '';
            (edgesData || []).forEach((e, idx) => {
                const p1 = posMap[e.from];
                const p2 = posMap[e.to];
                if (!p1 || !p2) return;

                const strokeCol = isLogical
                    ? vlanPalette[idx % vlanPalette.length]
                    : (e.is_fiber ? '#ea580c' : '#0284c7');
                const strokeW = (e.count && e.count > 1) ? 3.5 : 2.2;

                const x1 = p1.cx, y1 = p1.cy;
                const x2 = p2.cx, y2 = p2.cy;
                const mx = (x1 + x2) / 2;
                const my = (y1 + y2) / 2;
                const dx = x2 - x1, dy = y2 - y1;
                const curveOff = Math.abs(dy) < 25 ? -36 : 0;
                const cx = mx;
                const cy = my + curveOff;

                edgesSvg += `<path d="M ${x1} ${y1} Q ${cx} ${cy} ${x2} ${y2}" fill="none" stroke="${strokeCol}" stroke-width="${strokeW}" stroke-opacity="0.88" ${isLogical ? 'stroke-dasharray="6 3"' : ''}/>`;

                const lbl = isLogical
                    ? (e.count > 1 ? `Trunk 802.1Q (${e.count}x)` : 'Trunk 802.1Q')
                    : (e.label ? e.label : (e.count > 1 ? `${e.count}x ${e.is_fiber ? 'Fibra' : 'Enlaces'}` : (e.is_fiber ? 'Fibra' : 'Enlace')));
                if (lbl) {
                    const lx = (x1 + 2 * cx + x2) / 4;
                    const ly = (y1 + 2 * cy + y2) / 4;
                    const pillW = Math.max(66, lbl.length * 6.4 + 14);
                    edgesSvg += `
                      <g transform="translate(${lx - pillW / 2}, ${ly - 10})">
                        <rect width="${pillW}" height="20" rx="10" fill="#ffffff" stroke="${strokeCol}" stroke-width="1.2"/>
                        <text x="${pillW / 2}" y="13.5" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="10" font-weight="700" fill="#0f172a">${svgEsc(lbl)}</text>
                      </g>`;
                }
            });

            // 2. Dibujar tarjetas de equipos SVG
            let nodesSvg = '';
            Object.values(posMap).forEach(p => {
                const n = p.node;
                const col = typeColor(n);
                const name = String(n.label || n.name || n.device_name || n.id);
                const shortName = name.length > 24 ? name.slice(0, 23) + '…' : name;
                const ipTxt = (n.ip && n.ip !== '-' && n.ip !== '0') ? n.ip : 'Sin IP';
                const rackTxt = n.rack ? ` · ${n.rack}` : '';
                const usedP = Number(n.ports_used ?? n.occupied ?? n.used ?? 0);
                const totP  = Number(n.ports_total ?? n.ports ?? n.total_ports ?? 0);
                const pct   = totP > 0 ? Math.min(100, Math.round((usedP / totP) * 100)) : 0;
                const barCol = pct >= 80 ? '#ef4444' : (pct >= 50 ? '#f59e0b' : '#10b981');

                // VLANs para vista lógica
                let vlanLine = '';
                if (isLogical && typeof VLANS_DATA === 'object') {
                    const nv = [];
                    for (const vid in VLANS_DATA) {
                        if (VLANS_DATA[vid].devices && VLANS_DATA[vid].devices.includes(n.id)) nv.push('V' + vid);
                    }
                    vlanLine = nv.length ? nv.slice(0, 5).join(', ') : 'VLAN 1';
                }

                nodesSvg += `
                  <g transform="translate(${p.x}, ${p.y})">
                    <rect width="${p.w}" height="${p.h}" rx="10" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                    <path d="M 0 10 Q 0 0 10 0 L ${p.w - 10} 0 Q ${p.w} 0 ${p.w} 10 L ${p.w} 22 L 0 22 Z" fill="${col}"/>
                    <text x="10" y="15" font-family="Inter, Arial, sans-serif" font-size="10" font-weight="800" fill="#ffffff">${svgEsc(String(n.type || n.device_type || 'EQUIPO').toUpperCase().slice(0, 18))}</text>
                    <text x="${p.w - 10}" y="15" text-anchor="end" font-family="Inter, Arial, sans-serif" font-size="9.5" font-weight="700" fill="#f8fafc">${usedP}/${totP} pts</text>

                    <text x="10" y="42" font-family="Inter, Arial, sans-serif" font-size="12" font-weight="800" fill="#0f172a">${svgEsc(shortName)}</text>
                    <text x="10" y="58" font-family="Inter, Arial, sans-serif" font-size="10" font-weight="600" fill="#475569">${svgEsc((ipTxt + rackTxt).slice(0, 28))}</text>

                    ${isLogical
                      ? `<text x="10" y="74" font-family="Inter, Arial, sans-serif" font-size="9.5" font-weight="700" fill="#0284c7">${svgEsc(vlanLine)}</text>`
                      : `<rect x="10" y="${p.h - 16}" width="${p.w - 20}" height="7" rx="3.5" fill="#e2e8f0"/>
                         <rect x="10" y="${p.h - 16}" width="${Math.round(((p.w - 20) * pct) / 100)}" height="7" rx="3.5" fill="${barCol}"/>`
                    }
                  </g>`;
            });

            // 3. Leyenda superior limpia
            const legendSvg = isLogical
                ? `<text x="36" y="30" font-family="Inter, Arial, sans-serif" font-size="12" font-weight="800" fill="#0f172a">TOPOLOGÍA LÓGICA VECTORIAL SVG (${nodesData.length} Equipos · ${(edgesData || []).length} Enlaces Troncales 802.1Q)</text>`
                : `<text x="36" y="30" font-family="Inter, Arial, sans-serif" font-size="12" font-weight="800" fill="#0f172a">TOPOLOGÍA FÍSICA VECTORIAL SVG (${nodesData.length} Equipos · ${(edgesData || []).length} Interconexiones)</text>
                   <circle cx="${W - 230}" cy="26" r="5" fill="#ea580c"/><text x="${W - 220}" y="30" font-family="Inter, Arial, sans-serif" font-size="11" font-weight="700" fill="#334155">Fibra / Troncal</text>
                   <circle cx="${W - 115}" cy="26" r="5" fill="#0284c7"/><text x="${W - 105}" y="30" font-family="Inter, Arial, sans-serif" font-size="11" font-weight="700" fill="#334155">Cobre / Acceso</text>`;

            container.innerHTML = `
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" width="100%" height="100%" preserveAspectRatio="xMidYMid meet" style="background:#f8fafc; display:block;">
                <defs>
                  <pattern id="svgGrid_${isLogical ? 'L' : 'P'}" width="28" height="28" patternUnits="userSpaceOnUse">
                    <path d="M 28 0 L 0 0 0 28" fill="none" stroke="#e2e8f0" stroke-width="0.7"/>
                  </pattern>
                </defs>
                <rect width="${W}" height="${H}" fill="url(#svgGrid_${isLogical ? 'L' : 'P'})"/>
                <rect x="0" y="0" width="${W}" height="44" fill="#ffffff" stroke="#cbd5e1" stroke-width="1"/>
                ${legendSvg}
                ${edgesSvg}
                ${nodesSvg}
              </svg>`;
        }

        // 1. DIAGRAMA FÍSICO VECTORIAL SVG (CAPÍTULO 06)
        const physContainer = document.getElementById('visio_physical_canvas');
        if (physContainer && PHYS_NODES_DATA.length > 0) {
            renderVectorSvgTopology(physContainer, PHYS_NODES_DATA, PHYS_EDGES_DATA, false);
        }

        // 2. DIAGRAMA LÓGICO VECTORIAL SVG DE VLANS (CAPÍTULO 07)
        const logContainer = document.getElementById('visio_logical_canvas');
        if (logContainer && PHYS_NODES_DATA.length > 0) {
            renderVectorSvgTopology(logContainer, PHYS_NODES_DATA, PHYS_EDGES_DATA, true);
        }
    }

    // COMUNICACIÓN CON LOS IFRAMES 3D PARA IMPRESIÓN Y PDF
    window.addEventListener('message', function(ev) {
        if (ev.data && ev.data.type === 'SYNAPSE_3D_SNAPSHOT') {
            const rId = ev.data.roomId;
            const b64 = ev.data.imageB64;
            if (rId && b64) {
                const targetImg = document.getElementById('img_room_3d_' + rId);
                if (targetImg) {
                    targetImg.src = b64;
                    targetImg.style.display = 'block';
                }
            }
        }
    });

    function printReportWith3D() {
        const btn = document.getElementById('btnPrintReport');
        if (btn) btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Preparando Impresión...';

        try {
            // 1. Solicitar captura fresca a todos los visores 3D embebidos
            const iframes = document.querySelectorAll('iframe.v3d-iframe');
            if (iframes.length > 0) {
                iframes.forEach(ifr => {
                    try {
                        ifr.contentWindow.postMessage({ type: 'REQUEST_SNAPSHOT' }, '*');
                    } catch(e) {}
                });
            }
        } catch(e) {}

        // Asegurar que la ventana principal tenga el foco antes de invocar print()
        setTimeout(() => {
            if (btn) btn.innerHTML = '<i class="fas fa-print"></i> Imprimir / Guardar PDF';
            try {
                window.focus();
                window.print();
            } catch(err) {
                console.error("Error al ejecutar window.print():", err);
            }
        }, 350);
    }

    document.addEventListener('DOMContentLoaded', () => {
        try {
            if (typeof initVisioDiagrams === 'function') initVisioDiagrams();
        } catch(e) { console.error("Error en initVisioDiagrams:", e); }

        try {
            if (typeof initRooms3D === 'function') initRooms3D();
        } catch(e) { console.error("Error en initRooms3D:", e); }
    });
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
    async function createDirectPdfFile() {
        const btn = document.getElementById('btnCreateDirectPdf');
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generando PDF...';
        }

        try {
            // 1. Solicitar capturas 3D frescas
            const iframes = document.querySelectorAll('iframe.v3d-iframe');
            iframes.forEach(ifr => {
                try { ifr.contentWindow.postMessage({ type: 'REQUEST_SNAPSHOT' }, '*'); } catch(e) {}
            });
            await new Promise(r => setTimeout(r, 450));

            // Ocultar iframes WebGL temporalmente y mostrar capturas 3D
            iframes.forEach(ifr => ifr.style.display = 'none');
            document.querySelectorAll('img.print-room-3d').forEach(img => {
                if (img.src) img.style.display = 'block';
            });

            const pages = Array.from(document.querySelectorAll('.preview-wrapper .pdf-page'));
            if (!pages.length) throw new Error('No hay páginas visibles para exportar.');

            const { jsPDF } = window.jspdf;
            let pdf = null;

            for (let i = 0; i < pages.length; i++) {
                const page = pages[i];
                const isLandscape = page.classList.contains('page-landscape');
                const orient = isLandscape ? 'l' : 'p';
                const wMm = isLandscape ? 297 : 210;
                const hMm = isLandscape ? 210 : 297;

                if (btn) btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Página ${i + 1}/${pages.length}...`;

                const canvas = await html2canvas(page, {
                    scale: 2,
                    useCORS: true,
                    allowTaint: true,
                    backgroundColor: '#ffffff',
                    logging: false
                });
                const imgData = canvas.toDataURL('image/jpeg', 0.94);

                if (!pdf) {
                    pdf = new jsPDF({ orientation: orient, unit: 'mm', format: 'a4', compress: true });
                } else {
                    pdf.addPage('a4', orient);
                }
                pdf.addImage(imgData, 'JPEG', 0, 0, wMm, hMm, undefined, 'FAST');
            }

            const locName = <?php echo json_encode(preg_replace('/[^A-Za-z0-9_\-]/', '_', $location_param ?: 'SEDE')); ?>;
            pdf.save(`Informe_Ejecutivo_SONDA_${locName}.pdf`);
        } catch (err) {
            console.error('Error generando PDF directo:', err);
            alert('Error al generar el PDF directo: ' + err.message);
        } finally {
            document.querySelectorAll('iframe.v3d-iframe').forEach(ifr => ifr.style.display = '');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml || '<i class="fas fa-file-pdf"></i> Crear PDF';
            }
        }
    }
    </script>

    <?php if ($auto_print): ?>
    <script>
        window.addEventListener('load', () => {
            setTimeout(() => {
                if (typeof createDirectPdfFile === 'function') {
                    createDirectPdfFile();
                }
            }, 1200);
        });
    </script>
    <?php endif; ?>
    <?php endif; ?>

</body>
</html>
