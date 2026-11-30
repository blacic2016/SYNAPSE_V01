<?php
/**
 * SYNAPSE CMDB-V API
 * Consolida equipos Activos y Pasivos (Portmapping + Datacenter + Visio + Caché Zabbix).
 * La sincronización con Zabbix SOLO se ejecuta bajo demanda (action=sync_zabbix).
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/zabbix_api.php';

if (!current_user_id()) {
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$pdo = getPDO();
if (!$pdo) {
    echo json_encode(['success' => false, 'error' => 'Sin conexión a base de datos']);
    exit;
}

// Auto-crear tabla caché de sincronización Zabbix (no toca tablas existentes)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cmdb_v_zabbix_cache (
            id INT AUTO_INCREMENT PRIMARY KEY,
            survey_id INT NOT NULL UNIQUE,
            ip_address VARCHAR(100) DEFAULT '',
            zabbix_hostid VARCHAR(64) DEFAULT '',
            zabbix_host VARCHAR(255) DEFAULT '',
            zabbix_status VARCHAR(50) DEFAULT 'N/A',
            health_json LONGTEXT,
            interfaces_json LONGTEXT,
            synced_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Exception $e) {}

function classifyDevice(string $type): string {
    $t = mb_strtoupper(trim($type), 'UTF-8');
    $passiveKeywords = ['PATCH', 'ODF', 'BANDEJA', 'ORGANIZADOR', 'RACK', 'GABINETE', 'PASIVO', 'CAJA', 'SPLITTER', 'DISTRIBUIDOR'];
    foreach ($passiveKeywords as $kw) {
        if (strpos($t, $kw) !== false) return 'PASIVO';
    }
    return 'ACTIVO';
}

function naVal($val): string {
    $v = trim((string)($val ?? ''));
    if ($v === '' || $v === '-' || strtolower($v) === 'null' || strtolower($v) === 'none') return 'N/A';
    return $v;
}

function validIpv4($val): string {
    $v = trim((string)($val ?? ''));
    // Extraer IPv4 válida si viene con texto/máscara (ej. 10.1.2.3/24 -> 10.1.2.3)
    if (preg_match('/\b((?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?:\.(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3})\b/', $v, $m)) {
        $ip = $m[1];
        if ($ip !== '0.0.0.0' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }
    }
    return '0';
}

function formatBits($bps): string {
    if ($bps === null || $bps === '' || !is_numeric($bps)) return 'N/A';
    $v = (float)$bps;
    if ($v >= 1000000000) return round($v / 1000000000, 2) . ' Gbps';
    if ($v >= 1000000) return round($v / 1000000, 2) . ' Mbps';
    if ($v >= 1000) return round($v / 1000, 2) . ' Kbps';
    return round($v, 0) . ' bps';
}

function formatUptime($sec): string {
    if ($sec === null || $sec === '' || !is_numeric($sec)) return 'N/A';
    $s = (int)$sec;
    $d = floor($s / 86400);
    $h = floor(($s % 86400) / 3600);
    $m = floor(($s % 3600) / 60);
    return "{$d}d {$h}h {$m}m";
}

function extractPortNumber(string $ifName): ?int {
    // Ejemplos: Ethernet1/25 -> 25, Gi1/0/25 -> 25, GigabitEthernet0/25 -> 25, port 25 -> 25
    if (preg_match('/(?:\/|\bport\s*|\bp)(\d+)(?:\b|$)/i', $ifName, $m)) {
        return (int)$m[1];
    }
    if (preg_match('/(\d+)$/', trim($ifName), $m)) {
        return (int)$m[1];
    }
    return null;
}

$action = $_REQUEST['action'] ?? 'list';

try {
    if ($action === 'list') {
        $client = trim($_GET['cliente'] ?? 'VILASECA');
        $sql = "
            SELECT s.id, s.client,
                   COALESCE(
                       (SELECT NULLIF(TRIM(rm.city), '') FROM dc_rooms rm WHERE UPPER(TRIM(rm.location)) COLLATE utf8mb4_general_ci = UPPER(TRIM(s.location)) COLLATE utf8mb4_general_ci AND rm.city IS NOT NULL AND TRIM(rm.city) != '' LIMIT 1),
                       s.ciudad
                   ) AS ciudad,
                   s.location, s.area, s.rack, s.ur_rack,
                   s.device_name, s.device_label, s.device_type, s.vendor, s.model, s.serial,
                   COALESCE(
                       NULLIF(NULLIF(NULLIF(TRIM(s.ip_address), ''), '-'), '0'),
                       (SELECT NULLIF(NULLIF(TRIM(ci.ip_address), ''), '-') FROM ci_instances ci WHERE UPPER(TRIM(ci.hostname)) COLLATE utf8mb4_general_ci = UPPER(TRIM(s.device_name)) COLLATE utf8mb4_general_ci LIMIT 1)
                   ) AS ip_address,
                   s.ports_count, s.ports_data_json, s.images_json, s.config_files_json,
                   s.description, s.created_at,
                   z.zabbix_hostid, z.zabbix_host, z.zabbix_status, z.synced_at
            FROM manual_portmap_surveys s
            LEFT JOIN cmdb_v_zabbix_cache z ON z.survey_id = s.id
            WHERE 1=1
        ";
        $params = [];
        if ($client !== '') {
            $sql .= " AND UPPER(s.client) LIKE UPPER(?)";
            $params[] = '%' . $client . '%';
        }
        $sql .= " ORDER BY s.ciudad ASC, s.location ASC, s.rack ASC, s.device_name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $portsArr = json_decode((string)($r['ports_data_json'] ?? '[]'), true) ?: [];
            $occ = 0;
            $vlans = [];
            foreach ($portsArr as $p) {
                $dst = trim((string)($p['dest_device'] ?? $p['target_device'] ?? $p['connected_to'] ?? ''));
                $st  = strtolower(trim((string)($p['status'] ?? '')));
                if ($dst !== '' || in_array($st, ['ocupado', 'up', 'activo'])) $occ++;
                $v = trim((string)($p['vlan'] ?? ''));
                if ($v !== '' && $v !== '-' && $v !== 'N/A') $vlans[$v] = true;
            }
            $imgs = json_decode((string)($r['images_json'] ?? '[]'), true) ?: [];
            $cfgs = json_decode((string)($r['config_files_json'] ?? '[]'), true) ?: [];
            $pTotal = max((int)($r['ports_count'] ?? 0), count($portsArr));

            $out[] = [
                'id'            => (int)$r['id'],
                'client'        => naVal($r['client']),
                'ciudad'        => naVal($r['ciudad']),
                'location'      => naVal($r['location']),
                'area'          => naVal($r['area']),
                'rack'          => naVal($r['rack']),
                'ur_rack'       => naVal($r['ur_rack']),
                'device_name'   => naVal($r['device_name']),
                'device_label'  => naVal($r['device_label']),
                'device_type'   => naVal($r['device_type'] ?: 'SWITCH'),
                'classification'=> classifyDevice((string)($r['device_type'] ?: 'SWITCH')),
                'vendor'        => naVal($r['vendor']),
                'model'         => naVal($r['model']),
                'serial'        => naVal($r['serial']),
                'ip_address'    => validIpv4($r['ip_address']),
                'ports_total'   => $pTotal,
                'ports_occupied'=> $occ,
                'ports_free'    => max(0, $pTotal - $occ),
                'vlans'         => !empty($vlans) ? implode(', ', array_keys($vlans)) : 'N/A',
                'photos_count'  => count($imgs),
                'configs_count' => count($cfgs),
                'zabbix_hostid' => naVal($r['zabbix_hostid']),
                'zabbix_host'   => naVal($r['zabbix_host']),
                'zabbix_status' => naVal($r['zabbix_status']),
                'synced_at'     => naVal($r['synced_at'])
            ];
        }
        echo json_encode(['success' => true, 'data' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM manual_portmap_surveys WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $s = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$s) {
            echo json_encode(['success' => false, 'error' => 'Equipo no encontrado']);
            exit;
        }

        $stmtZ = $pdo->prepare("SELECT * FROM cmdb_v_zabbix_cache WHERE survey_id = ? LIMIT 1");
        $stmtZ->execute([$id]);
        $z = $stmtZ->fetch(PDO::FETCH_ASSOC) ?: null;

        $zHealth = $z ? (json_decode((string)($z['health_json'] ?? '{}'), true) ?: []) : [];
        $zIfaces = $z ? (json_decode((string)($z['interfaces_json'] ?? '[]'), true) ?: []) : [];

        // Indexar interfaces Zabbix por número de puerto para enriquecer SIN sobrescribir Portmapping
        $zByPort = [];
        foreach ($zIfaces as $zi) {
            if (!empty($zi['port_num'])) {
                $zByPort[(int)$zi['port_num']] = $zi;
            }
        }

        $pmPorts = json_decode((string)($s['ports_data_json'] ?? '[]'), true) ?: [];
        $mergedPorts = [];
        $usedZPorts = [];

        foreach ($pmPorts as $idx => $p) {
            $pName = trim((string)($p['port'] ?? $p['port_name'] ?? $p['source_port'] ?? ($idx + 1)));
            $pNum  = extractPortNumber($pName) ?? ($idx + 1);
            $zMatch = $zByPort[$pNum] ?? null;
            if ($zMatch) $usedZPorts[$pNum] = true;

            $mergedPorts[] = [
                'port'        => $pName !== '' ? $pName : (string)$pNum,
                'pm_dest'     => naVal($p['dest_device'] ?? $p['target_device'] ?? $p['connected_to'] ?? ''),
                'pm_dest_port'=> naVal($p['dest_port'] ?? $p['target_port'] ?? ''),
                'pm_vlan'     => naVal($p['vlan'] ?? ''),
                'pm_notes'    => naVal($p['notes'] ?? $p['description'] ?? $p['obs'] ?? ''),
                'zbx_iface'   => $zMatch ? naVal($zMatch['name'] ?? '') : 'N/A',
                'zbx_alias'   => $zMatch ? naVal($zMatch['alias'] ?? '') : 'N/A',
                'zbx_status'  => $zMatch ? naVal($zMatch['status'] ?? '') : 'N/A',
                'zbx_speed'   => $zMatch ? naVal($zMatch['speed'] ?? '') : 'N/A',
                'zbx_rx'      => $zMatch ? naVal($zMatch['rx'] ?? '') : 'N/A',
                'zbx_tx'      => $zMatch ? naVal($zMatch['tx'] ?? '') : 'N/A',
                'zbx_errors'  => $zMatch ? naVal($zMatch['errors'] ?? '') : 'N/A',
            ];
        }

        // Agregar interfaces adicionales descubiertas en Zabbix que no estaban en Portmapping
        foreach ($zIfaces as $zi) {
            $pn = (int)($zi['port_num'] ?? 0);
            if ($pn > 0 && isset($usedZPorts[$pn])) continue;
            $mergedPorts[] = [
                'port'        => naVal($zi['name'] ?? ''),
                'pm_dest'     => 'N/A',
                'pm_dest_port'=> 'N/A',
                'pm_vlan'     => 'N/A',
                'pm_notes'    => 'N/A',
                'zbx_iface'   => naVal($zi['name'] ?? ''),
                'zbx_alias'   => naVal($zi['alias'] ?? ''),
                'zbx_status'  => naVal($zi['status'] ?? ''),
                'zbx_speed'   => naVal($zi['speed'] ?? ''),
                'zbx_rx'      => naVal($zi['rx'] ?? ''),
                'zbx_tx'      => naVal($zi['tx'] ?? ''),
                'zbx_errors'  => naVal($zi['errors'] ?? ''),
            ];
        }

        // Buscar rack vinculado en Datacenter
        $dcRack = null;
        if (!empty($s['rack'])) {
            try {
                $stmtRk = $pdo->prepare("SELECT r.id, r.name, r.total_u, r.location, r.city, rm.name as room_name FROM dc_racks r LEFT JOIN dc_rooms rm ON r.room_id = rm.id WHERE UPPER(TRIM(r.name)) = UPPER(TRIM(?)) LIMIT 1");
                $stmtRk->execute([$s['rack']]);
                $dcRack = $stmtRk->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (Exception $e) {}
        }

        // Buscar diagramas Visio vinculados a la sede
        $visioList = [];
        try {
            $stmtV = $pdo->prepare("SELECT id, title, filename_original FROM visio_diagrams WHERE UPPER(title) LIKE UPPER(?) OR UPPER(location) LIKE UPPER(?) LIMIT 10");
            $locKey = '%' . trim((string)($s['location'] ?? '')) . '%';
            if ($locKey !== '%%') {
                $stmtV->execute([$locKey, $locKey]);
                $visioList = $stmtV->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Exception $e) {}

        echo json_encode([
            'success' => true,
            'device' => [
                'id'             => (int)$s['id'],
                'client'         => $s['client'] ?? '',
                'ciudad'         => $s['ciudad'] ?? '',
                'location'       => $s['location'] ?? '',
                'area'           => $s['area'] ?? '',
                'rack'           => $s['rack'] ?? '',
                'ur_rack'        => $s['ur_rack'] ?? '',
                'device_name'    => $s['device_name'] ?? '',
                'device_label'   => $s['device_label'] ?? '',
                'device_type'    => $s['device_type'] ?? 'SWITCH',
                'classification' => classifyDevice((string)($s['device_type'] ?? 'SWITCH')),
                'vendor'         => $s['vendor'] ?? '',
                'model'          => $s['model'] ?? '',
                'serial'         => $s['serial'] ?? '',
                'ip_address'     => validIpv4($s['ip_address'] ?? ''),
                'snmp_community' => $s['snmp_community'] ?? '',
                'description'    => $s['description'] ?? '',
                'ports_count'    => (int)($s['ports_count'] ?? 0),
                'images'         => json_decode((string)($s['images_json'] ?? '[]'), true) ?: [],
                'configs'        => json_decode((string)($s['config_files_json'] ?? '[]'), true) ?: [],
            ],
            'ports'  => $mergedPorts,
            'zabbix' => [
                'synced'    => (bool)$z,
                'hostid'    => $z ? naVal($z['zabbix_hostid']) : 'N/A',
                'host'      => $z ? naVal($z['zabbix_host']) : 'N/A',
                'status'    => $z ? naVal($z['zabbix_status']) : 'N/A',
                'synced_at' => $z ? naVal($z['synced_at']) : 'N/A',
                'health'    => $zHealth,
            ],
            'dc_rack' => $dcRack,
            'visio'   => $visioList
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_device') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'error' => 'ID inválido']);
            exit;
        }
        $stmt = $pdo->prepare("
            UPDATE manual_portmap_surveys
            SET ciudad = ?, location = ?, area = ?, rack = ?, ur_rack = ?,
                device_name = ?, device_label = ?, device_type = ?,
                vendor = ?, model = ?, serial = ?, ip_address = ?, description = ?
            WHERE id = ?
        ");
        $stmt->execute([
            trim($_POST['ciudad'] ?? ''),
            trim($_POST['location'] ?? ''),
            trim($_POST['area'] ?? ''),
            trim($_POST['rack'] ?? ''),
            trim($_POST['ur_rack'] ?? ''),
            trim($_POST['device_name'] ?? ''),
            trim($_POST['device_label'] ?? ''),
            trim($_POST['device_type'] ?? 'SWITCH'),
            trim($_POST['vendor'] ?? ''),
            trim($_POST['model'] ?? ''),
            trim($_POST['serial'] ?? ''),
            trim($_POST['ip_address'] ?? ''),
            trim($_POST['description'] ?? ''),
            $id
        ]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'sync_zabbix') {
        // SOLO SE EJECUTA BAJO DEMANDA AL HACER CLICK EN "SINCRONIZAR ZABBIX"
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, device_name, ip_address FROM manual_portmap_surveys WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $dev = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$dev) {
            echo json_encode(['success' => false, 'error' => 'Equipo no encontrado']);
            exit;
        }

        $ip = trim((string)($dev['ip_address'] ?? ''));
        $invalidIps = ['', '-', '0', '0.0.0.0', 'N/A', 'NA', 'NULL', 'NONE', 'SIN IP'];
        if (in_array(strtoupper($ip), $invalidIps, true) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            echo json_encode(['success' => true, 'found' => false, 'message' => 'Sin IP válida registrada: no se ejecutó consulta en Zabbix.']);
            exit;
        }

        // 1. Buscar host en Zabbix por IP en: (a) Interfaz, (b) Hostname (host), (c) Visible Name (name)
        $hostId = '';

        // 1a. Buscar en interfaces de Zabbix
        $resIf = call_zabbix_api('hostinterface.get', [
            'output' => ['hostid', 'ip'],
            'filter' => ['ip' => [$ip]]
        ]);
        if (isset($resIf['error'])) {
            echo json_encode(['success' => false, 'error' => 'Error Zabbix API: ' . $resIf['error']]);
            exit;
        }
        $hostId = $resIf['result'][0]['hostid'] ?? '';

        // 1b. Si no se encontró en interfaz, buscar la IP en el Hostname (host)
        if (!$hostId) {
            $resByHost = call_zabbix_api('host.get', [
                'output' => ['hostid', 'host', 'name'],
                'search' => ['host' => $ip],
                'limit'  => 1
            ]);
            if (!isset($resByHost['error']) && !empty($resByHost['result'][0]['hostid'])) {
                $hostId = $resByHost['result'][0]['hostid'];
            }
        }

        // 1c. Si aún no se encontró, buscar la IP en el Visible Name (name)
        if (!$hostId) {
            $resByName = call_zabbix_api('host.get', [
                'output' => ['hostid', 'host', 'name'],
                'search' => ['name' => $ip],
                'limit'  => 1
            ]);
            if (!isset($resByName['error']) && !empty($resByName['result'][0]['hostid'])) {
                $hostId = $resByName['result'][0]['hostid'];
            }
        }

        // Si no se encontró en ninguno de los 3, no hace nada y reporta "Equipo no encontrado"
        if (!$hostId) {
            echo json_encode(['success' => true, 'found' => false, 'message' => "Equipo no encontrado en Zabbix (IP: $ip)."]);
            exit;
        }

        // 2. Obtener datos del Host
        $resHost = call_zabbix_api('host.get', [
            'hostids' => [$hostId],
            'output'  => ['hostid', 'host', 'name', 'status', 'available']
        ]);
        $hostObj = $resHost['result'][0] ?? ['host' => $dev['device_name'], 'name' => $dev['device_name']];
        $hostName = $hostObj['name'] ?: $hostObj['host'];

        // 3. Obtener ítems del template Cisco Nexus 9000 Series by SNMP / SNMP genérico
        $resItems = call_zabbix_api('item.get', [
            'hostids' => [$hostId],
            'output'  => ['itemid', 'name', 'key_', 'lastvalue', 'units', 'state'],
            'filter'  => ['status' => 0]
        ]);
        $items = $resItems['result'] ?? [];

        $health = [
            'icmp_ping'    => 'N/A',
            'icmp_loss'    => 'N/A',
            'icmp_time'    => 'N/A',
            'uptime'       => 'N/A',
            'sys_descr'    => 'N/A',
            'sys_location' => 'N/A',
            'cpu_util'     => 'N/A',
            'mem_util'     => 'N/A',
            'temps'        => [],
            'psus'         => [],
            'fans'         => []
        ];

        $ifMap = [];
        foreach ($items as $it) {
            $k = strtolower((string)($it['key_'] ?? ''));
            $n = (string)($it['name'] ?? '');
            $nl = strtolower($n);
            $v = (string)($it['lastvalue'] ?? '');

            if ($k === 'icmpping') $health['icmp_ping'] = ($v === '1' ? 'UP (Online)' : 'DOWN');
            elseif ($k === 'icmppingloss') $health['icmp_loss'] = is_numeric($v) ? round((float)$v, 2) . '%' : 'N/A';
            elseif ($k === 'icmppingsec') $health['icmp_time'] = is_numeric($v) ? round((float)$v * 1000, 2) . ' ms' : 'N/A';
            elseif (strpos($k, 'system.uptime') !== false || strpos($nl, 'uptime') !== false) $health['uptime'] = formatUptime($v);
            elseif (strpos($k, 'system.descr') !== false || strpos($nl, 'system description') !== false) $health['sys_descr'] = naVal($v);
            elseif (strpos($k, 'system.location') !== false || strpos($nl, 'system location') !== false) $health['sys_location'] = naVal($v);
            elseif (strpos($k, 'cpu.util') !== false || (strpos($nl, 'cpu') !== false && strpos($nl, 'util') !== false)) {
                if ($health['cpu_util'] === 'N/A' && is_numeric($v)) $health['cpu_util'] = round((float)$v, 1) . '%';
            } elseif (strpos($k, 'mem') !== false && strpos($nl, 'util') !== false) {
                if ($health['mem_util'] === 'N/A' && is_numeric($v)) $health['mem_util'] = round((float)$v, 1) . '%';
            } elseif (strpos($nl, 'temperature') !== false && is_numeric($v)) {
                $health['temps'][] = ['name' => $n, 'value' => round((float)$v, 1) . ' °C'];
            } elseif (strpos($nl, 'power supply') !== false || strpos($nl, 'psu') !== false) {
                $health['psus'][] = ['name' => $n, 'value' => naVal($v)];
            } elseif (strpos($nl, 'fan') !== false && strpos($nl, 'status') !== false) {
                $health['fans'][] = ['name' => $n, 'value' => naVal($v)];
            }

            // Interfaces (Cisco Nexus 9000 / IF-MIB): "Interface Ethernet1/25(Alias): Bits received"
            if (preg_match('/^Interface\s+([^:(]+)(?:\(([^)]*)\))?:\s*(.+)$/i', $n, $m)) {
                $ifName = trim($m[1]);
                $ifAlias = trim($m[2] ?? '');
                $metric = strtolower(trim($m[3]));
                if (!isset($ifMap[$ifName])) {
                    $ifMap[$ifName] = [
                        'name'     => $ifName,
                        'port_num' => extractPortNumber($ifName),
                        'alias'    => $ifAlias !== '' ? $ifAlias : 'N/A',
                        'status'   => 'N/A',
                        'speed'    => 'N/A',
                        'rx'       => 'N/A',
                        'tx'       => 'N/A',
                        'errors'   => '0'
                    ];
                }
                if ($ifAlias !== '' && $ifMap[$ifName]['alias'] === 'N/A') $ifMap[$ifName]['alias'] = $ifAlias;

                if (strpos($metric, 'operational status') !== false) {
                    $ifMap[$ifName]['status'] = ($v === '1' ? 'UP' : ($v === '2' ? 'DOWN' : naVal($v)));
                } elseif (strpos($metric, 'speed') !== false) {
                    $ifMap[$ifName]['speed'] = formatBits($v);
                } elseif (strpos($metric, 'bits received') !== false) {
                    $ifMap[$ifName]['rx'] = formatBits($v);
                } elseif (strpos($metric, 'bits sent') !== false) {
                    $ifMap[$ifName]['tx'] = formatBits($v);
                } elseif (strpos($metric, 'error') !== false && is_numeric($v)) {
                    $ifMap[$ifName]['errors'] = (string)((int)$ifMap[$ifName]['errors'] + (int)$v);
                }
            }
        }

        $ifList = array_values($ifMap);
        $zStatus = ($health['icmp_ping'] === 'UP (Online)' || count($items) > 0) ? 'Conectado' : 'Sin respuesta';

        $stmtSave = $pdo->prepare("
            INSERT INTO cmdb_v_zabbix_cache (survey_id, ip_address, zabbix_hostid, zabbix_host, zabbix_status, health_json, interfaces_json)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              ip_address=VALUES(ip_address), zabbix_hostid=VALUES(zabbix_hostid), zabbix_host=VALUES(zabbix_host),
              zabbix_status=VALUES(zabbix_status), health_json=VALUES(health_json), interfaces_json=VALUES(interfaces_json), synced_at=NOW()
        ");
        $stmtSave->execute([
            $id, $ip, $hostId, $hostName, $zStatus,
            json_encode($health, JSON_UNESCAPED_UNICODE),
            json_encode($ifList, JSON_UNESCAPED_UNICODE)
        ]);

        echo json_encode([
            'success'    => true,
            'found'      => true,
            'host'       => $hostName,
            'status'     => $zStatus,
            'interfaces' => count($ifList),
            'health'     => $health
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Acción no válida']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
