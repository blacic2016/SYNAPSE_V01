<?php
/**
 * SYNAPSE CMDB-V — CMDB Unificada de Equipos Activos y Pasivos
 * Consolida Portmapping, Datacenter (Salas/Racks), Fotos, Configs, Visio y Zabbix bajo demanda.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/permissions_helper.php';

require_login();

$client_filter = trim($_GET['cliente'] ?? 'VILASECA');
$page_title = 'CMDB-V · Inventario Unificado';
$hide_content_header = true;

require_once __DIR__ . '/partials/header.php';
?>
<style>
  .cmdbv-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 12px; margin-bottom: 16px; }
  .cmdbv-kpi { padding: 14px 16px; border-radius: 14px; border: 1px solid var(--sp-border, #e2e8f0); background: var(--sp-surface, #fff); }
  .cmdbv-kpi-lbl { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.6px; color: var(--sp-text-muted, #64748b); font-weight: 700; }
  .cmdbv-kpi-val { font-size: 1.55rem; font-weight: 800; color: var(--sp-text, #0f172a); margin-top: 2px; font-family: 'Plus Jakarta Sans', sans-serif; }
  .cmdbv-badge-activo { background: rgba(16, 185, 129, 0.16); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35); }
  .cmdbv-badge-pasivo { background: rgba(245, 158, 11, 0.16); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.35); }
  .cmdbv-badge-zbx-ok { background: rgba(56, 189, 248, 0.18); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.4); }
  .cmdbv-badge-na { background: rgba(148, 163, 184, 0.16); color: var(--sp-text-muted, #64748b); border: 1px solid var(--sp-border, #cbd5e1); }
  .cmdbv-photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
  .cmdbv-photo-grid img { width: 100%; height: 150px; object-fit: cover; border-radius: 10px; border: 1px solid var(--sp-border, #cbd5e1); cursor: pointer; }
</style>

<div class="container-fluid pt-2 pb-4">
  <!-- Cabecera Ejecutiva CMDB-V -->
  <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 10px;">
    <div>
      <h4 class="font-weight-bold mb-0"><i class="fas fa-database mr-2 text-primary"></i>CMDB-V · Inventario Unificado (<?php echo htmlspecialchars($client_filter); ?>)</h4>
      <small class="text-muted">Consolidación de equipos Activos y Pasivos con Portmapping, Datacenter, Fotos y Sincronización Zabbix bajo demanda.</small>
    </div>
    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
      <button type="button" class="btn btn-outline-secondary btn-sm font-weight-bold" onclick="loadCmdbVList()">
        <i class="fas fa-sync-alt mr-1"></i> Recargar Tabla
      </button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="cmdbv-kpi-grid">
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Total Equipos</div><div class="cmdbv-kpi-val" id="kv_total">0</div></div>
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Activos</div><div class="cmdbv-kpi-val" id="kv_activos" style="color:#10b981;">0</div></div>
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Pasivos</div><div class="cmdbv-kpi-val" id="kv_pasivos" style="color:#f59e0b;">0</div></div>
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Con IP</div><div class="cmdbv-kpi-val" id="kv_ip">0</div></div>
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Zabbix Sincronizado</div><div class="cmdbv-kpi-val" id="kv_zbx" style="color:#38bdf8;">0</div></div>
    <div class="cmdbv-kpi"><div class="cmdbv-kpi-lbl">Puertos Totales</div><div class="cmdbv-kpi-val" id="kv_ports">0</div></div>
  </div>

  <!-- Filtros en Cascada (Ciudad -> Localidad -> Cuarto -> Tipo -> Clasificación) -->
  <div class="card border shadow-xs mb-3 p-3">
    <div class="row align-items-end" style="row-gap: 8px;">
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">1. Ciudad</label>
        <select id="cv_flt_city" class="form-control form-control-sm" onchange="onCmdbVFilterChange('city')">
          <option value="">Todas las Ciudades</option>
        </select>
      </div>
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">2. Localidad</label>
        <select id="cv_flt_loc" class="form-control form-control-sm" onchange="onCmdbVFilterChange('loc')">
          <option value="">Todas las Localidades</option>
        </select>
      </div>
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">3. Cuarto</label>
        <select id="cv_flt_area" class="form-control form-control-sm" onchange="onCmdbVFilterChange('area')">
          <option value="">Todos los Cuartos</option>
        </select>
      </div>
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">4. Tipo</label>
        <select id="cv_flt_type" class="form-control form-control-sm" onchange="onCmdbVFilterChange('type')">
          <option value="">Todos los Tipos</option>
        </select>
      </div>
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">5. Clasificación</label>
        <select id="cv_flt_class" class="form-control form-control-sm" onchange="onCmdbVFilterChange('class')">
          <option value="">Todas</option>
        </select>
      </div>
      <div class="col-md-2 col-sm-6">
        <label class="small font-weight-bold mb-1">Buscador Rápido</label>
        <div class="input-group input-group-sm">
          <input type="text" id="cv_flt_search" class="form-control form-control-sm" placeholder="Equipo, IP, Rack..." oninput="applyCmdbVFilters()">
          <div class="input-group-append">
            <button type="button" class="btn btn-outline-secondary font-weight-bold" onclick="resetCmdbVFilters()" title="Limpiar filtros">
              <i class="fas fa-undo"></i>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Tabla Maestra CMDB-V -->
  <div class="card border shadow-xs">
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-custom-pm table-hover align-middle m-0" id="tbl_cmdb_v">
          <thead>
            <tr style="user-select:none;">
              <th style="cursor:pointer;" onclick="sortCmdbV('device_name')">Equipo / Tipo <i class="fas fa-sort ml-1 text-muted" id="cv_sort_device_name"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('classification')">Clasificación <i class="fas fa-sort ml-1 text-muted" id="cv_sort_classification"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('ciudad')">Ubicación (Ciudad · Localidad · Cuarto) <i class="fas fa-sort ml-1 text-muted" id="cv_sort_ciudad"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('rack')">Rack / UR <i class="fas fa-sort ml-1 text-muted" id="cv_sort_rack"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('ip_address')">IP Gestión <i class="fas fa-sort ml-1 text-muted" id="cv_sort_ip_address"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('ports_total')">Puertos (Oc/Tot) <i class="fas fa-sort ml-1 text-muted" id="cv_sort_ports_total"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('zabbix_status')">Zabbix <i class="fas fa-sort ml-1 text-muted" id="cv_sort_zabbix_status"></i></th>
              <th style="cursor:pointer;" onclick="sortCmdbV('photos_count')">Fotos <i class="fas fa-sort ml-1 text-muted" id="cv_sort_photos_count"></i></th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody id="tbl_cmdb_v_body">
            <tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-2"></i>Cargando CMDB-V...</td></tr>
          </tbody>
        </table>
      </div>
      <!-- Barra de Paginación (10, 20, 30) -->
      <div class="d-flex justify-content-between align-items-center flex-wrap px-3 py-2 border-top" style="gap: 10px;">
        <div class="d-flex align-items-center" style="gap: 8px;">
          <small class="text-muted">Mostrar</small>
          <select id="cv_page_size" class="form-control form-control-sm" style="width: 78px;" onchange="changeCmdbVPageSize()">
            <option value="10">10</option>
            <option value="20" selected>20</option>
            <option value="30">30</option>
          </select>
          <small class="text-muted" id="cv_page_info">Mostrando 0 de 0</small>
        </div>
        <div class="btn-group btn-group-sm" id="cv_pagination_btns"></div>
      </div>
    </div>
  </div>
</div>

<!-- MODAL FICHA TÉCNICA COMPLETA CMDB-V (6 PESTAÑAS) -->
<div class="modal fade" id="cmdbVDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title font-weight-bold" id="cv_modal_title">Ficha Técnica CMDB-V</h5>
          <small class="text-muted" id="cv_modal_sub"></small>
        </div>
        <div class="d-flex align-items-center" style="gap: 8px;">
          <button type="button" class="btn btn-primary btn-sm font-weight-bold" id="cv_btn_sync_modal" onclick="syncZabbixForCurrent()">
            <i class="fas fa-heartbeat mr-1"></i> Sincronizar Zabbix
          </button>
          <button type="button" class="close ml-2" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
        </div>
      </div>
      <div class="modal-body">
        <ul class="nav nav-tabs mb-3" id="cvModalTabs" role="tablist">
          <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#cv-tab-resumen">1. Resumen & Edición</a></li>
          <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#cv-tab-ports">2. Portmapping + Zabbix</a></li>
          <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#cv-tab-zabbix">3. Salud Zabbix (SNMP)</a></li>
          <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#cv-tab-ubicacion">4. Rack & Cuarto</a></li>
          <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#cv-tab-fotos">5. Fotos</a></li>
          <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#cv-tab-docs">6. Configs & Visio</a></li>
        </ul>

        <div class="tab-content">
          <!-- 1. Resumen & Edición -->
          <div class="tab-pane fade show active" id="cv-tab-resumen">
            <form id="cv_edit_form">
              <input type="hidden" id="cv_e_id" name="id">
              <div class="row">
                <div class="col-md-4 mb-2"><label class="small">Nombre / Hostname</label><input type="text" class="form-control form-control-sm" id="cv_e_name" name="device_name"></div>
                <div class="col-md-4 mb-2"><label class="small">Etiqueta</label><input type="text" class="form-control form-control-sm" id="cv_e_label" name="device_label"></div>
                <div class="col-md-4 mb-2"><label class="small">Tipo de Equipo</label><input type="text" class="form-control form-control-sm" id="cv_e_type" name="device_type"></div>
                <div class="col-md-3 mb-2"><label class="small">Marca / Vendor</label><input type="text" class="form-control form-control-sm" id="cv_e_vendor" name="vendor"></div>
                <div class="col-md-3 mb-2"><label class="small">Modelo</label><input type="text" class="form-control form-control-sm" id="cv_e_model" name="model"></div>
                <div class="col-md-3 mb-2"><label class="small">Número de Serie</label><input type="text" class="form-control form-control-sm" id="cv_e_serial" name="serial"></div>
                <div class="col-md-3 mb-2"><label class="small">IP de Gestión</label><input type="text" class="form-control form-control-sm" id="cv_e_ip" name="ip_address"></div>
                <div class="col-md-3 mb-2"><label class="small">Ciudad</label><input type="text" class="form-control form-control-sm" id="cv_e_city" name="ciudad"></div>
                <div class="col-md-3 mb-2"><label class="small">Localidad / Sede</label><input type="text" class="form-control form-control-sm" id="cv_e_loc" name="location"></div>
                <div class="col-md-3 mb-2"><label class="small">Cuarto / Área</label><input type="text" class="form-control form-control-sm" id="cv_e_area" name="area"></div>
                <div class="col-md-2 mb-2"><label class="small">Rack</label><input type="text" class="form-control form-control-sm" id="cv_e_rack" name="rack"></div>
                <div class="col-md-1 mb-2"><label class="small">UR</label><input type="text" class="form-control form-control-sm" id="cv_e_ur" name="ur_rack"></div>
                <div class="col-12 mb-2"><label class="small">Descripción / Observaciones</label><textarea class="form-control form-control-sm" id="cv_e_desc" name="description" rows="2"></textarea></div>
              </div>
              <div class="text-right mt-2">
                <button type="button" class="btn btn-warning btn-sm font-weight-bold mr-1" id="cv_btn_edit_toggle" onclick="toggleCmdbVEditMode(true)">
                  <i class="fas fa-edit mr-1"></i> Modificar
                </button>
                <button type="button" class="btn btn-success btn-sm font-weight-bold d-none" id="cv_btn_save_device" onclick="saveCmdbVDevice()">
                  <i class="fas fa-save mr-1"></i> Guardar Cambios
                </button>
              </div>
            </form>
          </div>

          <!-- 2. Portmapping + Zabbix Interfaces -->
          <div class="tab-pane fade" id="cv-tab-ports">
            <div class="table-responsive" style="max-height: 55vh;">
              <table class="table table-sm table-custom-pm mb-0">
                <thead>
                  <tr>
                    <th>Puerto</th>
                    <th>Destino (PM)</th>
                    <th>Puerto Dest.</th>
                    <th>VLAN (PM)</th>
                    <th>Obs (PM)</th>
                    <th>Alias (ZBX)</th>
                    <th>Estado (ZBX)</th>
                    <th>Vel. (ZBX)</th>
                    <th>RX (ZBX)</th>
                    <th>TX (ZBX)</th>
                    <th>Err (ZBX)</th>
                  </tr>
                </thead>
                <tbody id="cv_ports_tbody"></tbody>
              </table>
            </div>
          </div>

          <!-- 3. Salud Zabbix (Cisco Nexus 9000 / SNMP) -->
          <div class="tab-pane fade" id="cv-tab-zabbix">
            <div id="cv_zabbix_panel"></div>
          </div>

          <!-- 4. Rack & Cuarto -->
          <div class="tab-pane fade" id="cv-tab-ubicacion">
            <div id="cv_ubicacion_panel"></div>
          </div>

          <!-- 5. Fotos -->
          <div class="tab-pane fade" id="cv-tab-fotos">
            <div id="cv_fotos_panel" class="cmdbv-photo-grid"></div>
          </div>

          <!-- 6. Configs & Visio -->
          <div class="tab-pane fade" id="cv-tab-docs">
            <div id="cv_docs_panel"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const CMDB_V_CLIENT = <?php echo json_encode($client_filter); ?>;
let gCmdbVData = [];
let gCmdbVFiltered = [];
let gCmdbVPage = 1;
let gCmdbVPageSize = 20;
let gCmdbVSortCol = 'device_name';
let gCmdbVSortDir = 'asc';
let gCurrentDeviceId = null;

function esc(s) {
  return String(s ?? 'N/A').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

async function loadCmdbVList() {
  const tbody = document.getElementById('tbl_cmdb_v_body');
  tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-2"></i>Cargando CMDB-V...</td></tr>';
  try {
    const r = await fetch('api_cmdb_v.php?action=list&cliente=' + encodeURIComponent(CMDB_V_CLIENT));
    const d = await r.json();
    if (!d.success) throw new Error(d.error || 'Error');
    gCmdbVData = d.data || [];
    populateCmdbVSelects();
    applyCmdbVFilters();
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-danger">${esc(e.message)}</td></tr>`;
  }
}

function fillCmdbVSelect(id, vals, lbl, preserveVal) {
  const sel = document.getElementById(id);
  if (!sel) return '';
  const uniqueMap = new Map();
  vals.forEach(v => {
    const clean = String(v ?? '').trim();
    if (!clean || clean === 'N/A') return;
    const key = clean.toUpperCase();
    if (!uniqueMap.has(key)) uniqueMap.set(key, clean);
  });
  const arr = Array.from(uniqueMap.values()).sort((a, b) => a.localeCompare(b, 'es', { numeric: true, sensitivity: 'base' }));
  sel.innerHTML = `<option value="">${lbl} (${arr.length})</option>` + arr.map(v => `<option value="${esc(v)}">${esc(v)}</option>`).join('');
  if (preserveVal && arr.includes(preserveVal)) {
    sel.value = preserveVal;
  } else {
    sel.value = '';
  }
  return sel.value;
}

function populateCmdbVSelects() {
  // 1. Ciudad (desde todos los datos)
  const curCity = document.getElementById('cv_flt_city')?.value || '';
  const fCity = fillCmdbVSelect('cv_flt_city', gCmdbVData.map(x => x.ciudad), 'Todas las Ciudades', curCity);

  // 2. Localidad (filtrada por Ciudad)
  const byCity = fCity ? gCmdbVData.filter(x => x.ciudad === fCity) : gCmdbVData;
  const curLoc = document.getElementById('cv_flt_loc')?.value || '';
  const fLoc = fillCmdbVSelect('cv_flt_loc', byCity.map(x => x.location), 'Todas las Localidades', curLoc);

  // 3. Cuarto / Área (filtrada por Ciudad + Localidad)
  const byLoc = fLoc ? byCity.filter(x => x.location === fLoc) : byCity;
  const curArea = document.getElementById('cv_flt_area')?.value || '';
  const fArea = fillCmdbVSelect('cv_flt_area', byLoc.map(x => x.area), 'Todos los Cuartos', curArea);

  // 4. Tipo (filtrada por Ciudad + Localidad + Cuarto)
  const byArea = fArea ? byLoc.filter(x => x.area === fArea) : byLoc;
  const curType = document.getElementById('cv_flt_type')?.value || '';
  const fType = fillCmdbVSelect('cv_flt_type', byArea.map(x => x.device_type), 'Todos los Tipos', curType);

  // 5. Clasificación (filtrada por Ciudad + Localidad + Cuarto + Tipo)
  const byType = fType ? byArea.filter(x => x.device_type === fType) : byArea;
  const curClass = document.getElementById('cv_flt_class')?.value || '';
  fillCmdbVSelect('cv_flt_class', byType.map(x => x.classification), 'Todas', curClass);
}

function onCmdbVFilterChange(level) {
  // Al cambiar un nivel superior, limpiar los niveles inferiores para cascada estricta
  const order = ['city', 'loc', 'area', 'type', 'class'];
  const ids = { city: 'cv_flt_city', loc: 'cv_flt_loc', area: 'cv_flt_area', type: 'cv_flt_type', class: 'cv_flt_class' };
  const idx = order.indexOf(level);
  if (idx >= 0) {
    for (let i = idx + 1; i < order.length; i++) {
      const el = document.getElementById(ids[order[i]]);
      if (el) el.value = '';
    }
  }
  populateCmdbVSelects();
  applyCmdbVFilters();
}

function resetCmdbVFilters() {
  ['cv_flt_city','cv_flt_loc','cv_flt_area','cv_flt_type','cv_flt_class','cv_flt_search'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.value = '';
  });
  populateCmdbVSelects();
  applyCmdbVFilters();
}

function applyCmdbVFilters() {
  const fCity  = document.getElementById('cv_flt_city').value;
  const fLoc   = document.getElementById('cv_flt_loc').value;
  const fArea  = document.getElementById('cv_flt_area').value;
  const fType  = document.getElementById('cv_flt_type').value;
  const fClass = document.getElementById('cv_flt_class').value;
  const fQ     = (document.getElementById('cv_flt_search').value || '').toLowerCase().trim();

  const list = gCmdbVData.filter(x => {
    if (fCity && x.ciudad !== fCity) return false;
    if (fLoc && x.location !== fLoc) return false;
    if (fArea && x.area !== fArea) return false;
    if (fType && x.device_type !== fType) return false;
    if (fClass && x.classification !== fClass) return false;
    if (fQ) {
      const hay = `${x.device_name} ${x.ip_address} ${x.rack} ${x.serial} ${x.vendor} ${x.model} ${x.location} ${x.area} ${x.ciudad}`.toLowerCase();
      if (!hay.includes(fQ)) return false;
    }
    return true;
  });

  gCmdbVFiltered = list;
  gCmdbVPage = 1;

  document.getElementById('kv_total').textContent   = list.length;
  document.getElementById('kv_activos').textContent = list.filter(x => x.classification === 'ACTIVO').length;
  document.getElementById('kv_pasivos').textContent = list.filter(x => x.classification === 'PASIVO').length;
  document.getElementById('kv_ip').textContent      = list.filter(x => x.ip_address && x.ip_address !== '0' && x.ip_address !== 'N/A').length;
  document.getElementById('kv_zbx').textContent     = list.filter(x => x.zabbix_status === 'Conectado').length;
  document.getElementById('kv_ports').textContent   = list.reduce((a, b) => a + (b.ports_total || 0), 0);

  renderCmdbVPage();
}

function sortCmdbV(col) {
  if (gCmdbVSortCol === col) {
    gCmdbVSortDir = gCmdbVSortDir === 'asc' ? 'desc' : 'asc';
  } else {
    gCmdbVSortCol = col;
    gCmdbVSortDir = 'asc';
  }
  document.querySelectorAll('[id^="cv_sort_"]').forEach(ic => {
    ic.className = 'fas fa-sort ml-1 text-muted';
  });
  const activeIc = document.getElementById('cv_sort_' + col);
  if (activeIc) {
    activeIc.className = gCmdbVSortDir === 'asc' ? 'fas fa-sort-up ml-1 text-primary' : 'fas fa-sort-down ml-1 text-primary';
  }
  gCmdbVFiltered.sort((a, b) => {
    let va = a[col] ?? '';
    let vb = b[col] ?? '';
    if (col === 'ports_total' || col === 'photos_count') {
      va = Number(va) || 0;
      vb = Number(vb) || 0;
      return gCmdbVSortDir === 'asc' ? va - vb : vb - va;
    }
    const cmp = String(va).localeCompare(String(vb), 'es', { numeric: true, sensitivity: 'base' });
    return gCmdbVSortDir === 'asc' ? cmp : -cmp;
  });
  gCmdbVPage = 1;
  renderCmdbVPage();
}

function changeCmdbVPageSize() {
  gCmdbVPageSize = parseInt(document.getElementById('cv_page_size')?.value || '20', 10) || 20;
  gCmdbVPage = 1;
  renderCmdbVPage();
}

function goCmdbVPage(p) {
  const totalPages = Math.max(1, Math.ceil(gCmdbVFiltered.length / gCmdbVPageSize));
  gCmdbVPage = Math.min(Math.max(1, p), totalPages);
  renderCmdbVPage();
}

function renderCmdbVPage() {
  const list = gCmdbVFiltered;
  const tbody = document.getElementById('tbl_cmdb_v_body');
  const info = document.getElementById('cv_page_info');
  const btns = document.getElementById('cv_pagination_btns');

  if (!list.length) {
    tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">Sin equipos que coincidan con el filtro.</td></tr>';
    if (info) info.textContent = 'Mostrando 0 de 0';
    if (btns) btns.innerHTML = '';
    return;
  }

  const totalPages = Math.max(1, Math.ceil(list.length / gCmdbVPageSize));
  if (gCmdbVPage > totalPages) gCmdbVPage = totalPages;
  const start = (gCmdbVPage - 1) * gCmdbVPageSize;
  const slice = list.slice(start, start + gCmdbVPageSize);

  if (info) info.textContent = `Mostrando ${start + 1}–${start + slice.length} de ${list.length} equipos`;
  if (btns) {
    btns.innerHTML = `
      <button type="button" class="btn btn-outline-secondary" ${gCmdbVPage <= 1 ? 'disabled' : ''} onclick="goCmdbVPage(${gCmdbVPage - 1})"><i class="fas fa-chevron-left"></i> Anterior</button>
      <button type="button" class="btn btn-outline-secondary" disabled>Página ${gCmdbVPage} / ${totalPages}</button>
      <button type="button" class="btn btn-outline-secondary" ${gCmdbVPage >= totalPages ? 'disabled' : ''} onclick="goCmdbVPage(${gCmdbVPage + 1})">Siguiente <i class="fas fa-chevron-right"></i></button>
    `;
  }

  tbody.innerHTML = slice.map(x => {
    const clsBadge = x.classification === 'ACTIVO'
      ? '<span class="badge cmdbv-badge-activo px-2 py-1">ACTIVO</span>'
      : '<span class="badge cmdbv-badge-pasivo px-2 py-1">PASIVO</span>';
    const zbxBadge = x.zabbix_status === 'Conectado'
      ? `<span class="badge cmdbv-badge-zbx-ok px-2 py-1"><i class="fas fa-check-circle mr-1"></i>${esc(x.zabbix_status)}</span>`
      : `<span class="badge cmdbv-badge-na px-2 py-1">${esc(x.zabbix_status)}</span>`;
    const ipv4Re = /^(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?:\.(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/;
    const hasValidIp = x.ip_address && ipv4Re.test(String(x.ip_address).trim()) && String(x.ip_address).trim() !== '0.0.0.0';
    return `
      <tr>
        <td>
          <a href="javascript:void(0)" onclick="openCmdbVDetail(${x.id})" class="font-weight-bold text-primary">${esc(x.device_name)}</a>
          <div class="small text-muted">${esc(x.device_type)} · ${esc(x.vendor)} ${esc(x.model)}</div>
        </td>
        <td>${clsBadge}</td>
        <td>
          <strong>${esc(x.ciudad)}</strong> · ${esc(x.location)}
          <div class="small text-muted">Cuarto: ${esc(x.area)}</div>
        </td>
        <td>${esc(x.rack)} <span class="small text-muted">(UR: ${esc(x.ur_rack)})</span></td>
        <td><code>${hasValidIp ? esc(x.ip_address) : '0'}</code></td>
        <td><strong>${x.ports_occupied}</strong> / ${x.ports_total}</td>
        <td>${zbxBadge}</td>
        <td>${x.photos_count > 0 ? `<span class="badge badge-info">${x.photos_count}</span>` : '<span class="text-muted">N/A</span>'}</td>
        <td class="text-right text-nowrap">
          ${hasValidIp
            ? `<button type="button" class="btn btn-outline-primary btn-xs mr-1" onclick="syncZabbixRow(${x.id}, this)" title="Sincronizar con Zabbix por IP (bajo demanda)"><i class="fas fa-heartbeat"></i> Sync ZBX</button>`
            : `<button type="button" class="btn btn-outline-secondary btn-xs mr-1" disabled title="Sin IP válida (0) — no sincroniza"><i class="fas fa-ban"></i> Sin IP</button>`}
          <button type="button" class="btn btn-primary btn-xs" onclick="openCmdbVDetail(${x.id})" title="Ver Ficha Técnica Completa">
            <i class="fas fa-eye"></i> Ficha
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

async function openCmdbVDetail(id) {
  gCurrentDeviceId = id;
  $('#cmdbVDetailModal').modal('show');
  document.getElementById('cv_modal_title').textContent = 'Cargando ficha...';
  try {
    const r = await fetch('api_cmdb_v.php?action=detail&id=' + id);
    const d = await r.json();
    if (!d.success) throw new Error(d.error || 'Error');
    const dev = d.device;
    document.getElementById('cv_modal_title').textContent = `${dev.device_name || 'N/A'} (${dev.classification})`;
    document.getElementById('cv_modal_sub').textContent = `${dev.ciudad || 'N/A'} · ${dev.location || 'N/A'} · Rack: ${dev.rack || 'N/A'} · IP: ${dev.ip_address || 'N/A'}`;

    document.getElementById('cv_e_id').value     = dev.id;
    document.getElementById('cv_e_name').value   = dev.device_name;
    document.getElementById('cv_e_label').value  = dev.device_label;
    document.getElementById('cv_e_type').value   = dev.device_type;
    document.getElementById('cv_e_vendor').value = dev.vendor;
    document.getElementById('cv_e_model').value  = dev.model;
    document.getElementById('cv_e_serial').value = dev.serial;
    document.getElementById('cv_e_ip').value     = dev.ip_address;
    document.getElementById('cv_e_city').value   = dev.ciudad;
    document.getElementById('cv_e_loc').value    = dev.location;
    document.getElementById('cv_e_area').value   = dev.area;
    document.getElementById('cv_e_rack').value   = dev.rack;
    document.getElementById('cv_e_ur').value     = dev.ur_rack;
    document.getElementById('cv_e_desc').value   = dev.description;

    // Iniciar ficha en modo lectura hasta que el usuario haga clic en "Modificar"
    toggleCmdbVEditMode(false);

    // Deshabilitar "Sincronizar Zabbix" en el modal si no hay IP válida
    const syncBtn = document.getElementById('cv_btn_sync_modal');
    const ipv4ReModal = /^(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?:\.(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/;
    const hasIpModal = dev.ip_address && ipv4ReModal.test(String(dev.ip_address).trim()) && String(dev.ip_address).trim() !== '0.0.0.0';
    if (syncBtn) {
      syncBtn.disabled = !hasIpModal;
      syncBtn.title = hasIpModal ? 'Sincronizar con Zabbix por IP' : 'Sin IP válida (0) — agregue una IP con Modificar para sincronizar';
    }

    // 2. Puertos enriquecidos
    const ptBody = document.getElementById('cv_ports_tbody');
    ptBody.innerHTML = (d.ports && d.ports.length) ? d.ports.map(p => `
      <tr>
        <td><strong>${esc(p.port)}</strong></td>
        <td>${esc(p.pm_dest)}</td>
        <td>${esc(p.pm_dest_port)}</td>
        <td>${esc(p.pm_vlan)}</td>
        <td>${esc(p.pm_notes)}</td>
        <td>${esc(p.zbx_alias)}</td>
        <td>${p.zbx_status === 'UP' ? '<span class="badge badge-success">UP</span>' : (p.zbx_status === 'DOWN' ? '<span class="badge badge-danger">DOWN</span>' : esc(p.zbx_status))}</td>
        <td>${esc(p.zbx_speed)}</td>
        <td><code>${esc(p.zbx_rx)}</code></td>
        <td><code>${esc(p.zbx_tx)}</code></td>
        <td>${esc(p.zbx_errors)}</td>
      </tr>
    `).join('') : '<tr><td colspan="11" class="text-center py-3 text-muted">N/A (Sin puertos registrados)</td></tr>';

    // 3. Salud Zabbix
    const z = d.zabbix;
    const h = z.health || {};
    document.getElementById('cv_zabbix_panel').innerHTML = `
      <div class="row mb-3">
        <div class="col-md-3"><strong>Host Zabbix:</strong><br>${esc(z.host)}</div>
        <div class="col-md-3"><strong>Estado:</strong><br>${esc(z.status)}</div>
        <div class="col-md-3"><strong>Uptime:</strong><br>${esc(h.uptime || 'N/A')}</div>
        <div class="col-md-3"><strong>Última Sync:</strong><br>${esc(z.synced_at)}</div>
      </div>
      <div class="row mb-3">
        <div class="col-md-3"><strong>ICMP Ping:</strong><br>${esc(h.icmp_ping || 'N/A')}</div>
        <div class="col-md-3"><strong>Latencia / Pérdida:</strong><br>${esc(h.icmp_time || 'N/A')} / ${esc(h.icmp_loss || 'N/A')}</div>
        <div class="col-md-3"><strong>CPU:</strong><br>${esc(h.cpu_util || 'N/A')}</div>
        <div class="col-md-3"><strong>Memoria:</strong><br>${esc(h.mem_util || 'N/A')}</div>
      </div>
      <div class="mb-2"><strong>Descripción SNMP (NX-OS/IOS):</strong><br><small>${esc(h.sys_descr || 'N/A')}</small></div>
      <div class="mb-2"><strong>Sensores Temperatura:</strong> ${(h.temps && h.temps.length) ? h.temps.map(t => `<span class="badge badge-info mr-1">${esc(t.name)}: ${esc(t.value)}</span>`).join('') : 'N/A'}</div>
      <div class="mb-2"><strong>Fuentes (PSU):</strong> ${(h.psus && h.psus.length) ? h.psus.map(t => `<span class="badge badge-secondary mr-1">${esc(t.name)}: ${esc(t.value)}</span>`).join('') : 'N/A'}</div>
      <div class="mb-2"><strong>Ventiladores (Fans):</strong> ${(h.fans && h.fans.length) ? h.fans.map(t => `<span class="badge badge-secondary mr-1">${esc(t.name)}: ${esc(t.value)}</span>`).join('') : 'N/A'}</div>
    `;

    // 4. Rack & Cuarto
    const rk = d.dc_rack;
    document.getElementById('cv_ubicacion_panel').innerHTML = `
      <div class="row">
        <div class="col-md-4 mb-2"><strong>Ciudad:</strong> ${esc(dev.ciudad || 'N/A')}</div>
        <div class="col-md-4 mb-2"><strong>Localidad:</strong> ${esc(dev.location || 'N/A')}</div>
        <div class="col-md-4 mb-2"><strong>Cuarto / Sala:</strong> ${esc(rk ? rk.room_name : (dev.area || 'N/A'))}</div>
        <div class="col-md-4 mb-2"><strong>Rack:</strong> ${esc(dev.rack || 'N/A')}</div>
        <div class="col-md-4 mb-2"><strong>Posición UR:</strong> ${esc(dev.ur_rack || 'N/A')}</div>
        <div class="col-md-4 mb-2"><strong>Capacidad Rack:</strong> ${rk ? esc(rk.total_u + 'U') : 'N/A'}</div>
      </div>
      ${rk ? `<a href="datacenter/rack_builder.php?id=${rk.id}" class="btn btn-primary btn-sm mt-2"><i class="fas fa-server mr-1"></i> Abrir Rack en Datacenter</a>` : ''}
    `;

    // 5. Fotos
    const fPanel = document.getElementById('cv_fotos_panel');
    fPanel.innerHTML = (dev.images && dev.images.length)
      ? dev.images.map(im => {
          const src = typeof im === 'string' ? im : (im.path || im.url || '');
          return src ? `<a href="${esc(src)}" target="_blank"><img src="${esc(src)}" alt="Foto equipo"></a>` : '';
        }).join('')
      : '<div class="text-muted">N/A (Sin fotos asociadas)</div>';

    // 6. Configs & Visio
    const cfgsHtml = (dev.configs && dev.configs.length)
      ? dev.configs.map(c => `<li><a href="${esc(c.path || c.url || '#')}" target="_blank">${esc(c.name || c.filename || 'Archivo')}</a></li>`).join('')
      : '<li class="text-muted">N/A</li>';
    const visHtml = (d.visio && d.visio.length)
      ? d.visio.map(v => `<li><a href="visio.php?id=${v.id}">${esc(v.title || v.filename_original)}</a></li>`).join('')
      : '<li class="text-muted">N/A</li>';
    document.getElementById('cv_docs_panel').innerHTML = `
      <h6>Archivos de Configuración</h6><ul>${cfgsHtml}</ul>
      <h6 class="mt-3">Diagramas Visio de la Sede</h6><ul>${visHtml}</ul>
    `;
  } catch (e) {
    Swal.fire('Error', e.message, 'error');
  }
}

function toggleCmdbVEditMode(editable) {
  const form = document.getElementById('cv_edit_form');
  if (!form) return;
  form.querySelectorAll('input:not([type="hidden"]), textarea').forEach(el => {
    el.readOnly = !editable;
  });
  const btnMod = document.getElementById('cv_btn_edit_toggle');
  const btnSav = document.getElementById('cv_btn_save_device');
  if (btnMod) btnMod.classList.toggle('d-none', editable);
  if (btnSav) btnSav.classList.toggle('d-none', !editable);
}

async function saveCmdbVDevice() {
  const fd = new FormData(document.getElementById('cv_edit_form'));
  const r = await fetch('api_cmdb_v.php?action=save_device', { method: 'POST', body: fd });
  const d = await r.json();
  if (d.success) {
    toggleCmdbVEditMode(false);
    Swal.fire({ icon: 'success', title: 'Guardado', timer: 1400, showConfirmButton: false });
    loadCmdbVList();
    if (gCurrentDeviceId) openCmdbVDetail(gCurrentDeviceId);
  } else {
    Swal.fire('Error', d.error || 'No se pudo guardar', 'error');
  }
}

async function syncZabbixRow(id, btn) {
  const orig = btn ? btn.innerHTML : '';
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; }
  try {
    const fd = new FormData();
    fd.append('id', id);
    const r = await fetch('api_cmdb_v.php?action=sync_zabbix', { method: 'POST', body: fd });
    const d = await r.json();
    if (!d.success) {
      Swal.fire('Zabbix', d.error || 'Error al sincronizar', 'warning');
    } else if (!d.found) {
      Swal.fire('Zabbix', d.message || 'IP no encontrada en Zabbix', 'info');
    } else {
      Swal.fire({ icon: 'success', title: 'Zabbix Sincronizado', text: `Host: ${d.host} · ${d.interfaces} interfaces enriquecidas`, timer: 2200, showConfirmButton: false });
    }
    loadCmdbVList();
    if (gCurrentDeviceId === id && $('#cmdbVDetailModal').hasClass('show')) {
      openCmdbVDetail(id);
    }
  } catch (e) {
    Swal.fire('Error', 'Error de conexión con Zabbix API', 'error');
  } finally {
    if (btn) { btn.disabled = false; btn.innerHTML = orig; }
  }
}

function syncZabbixForCurrent() {
  if (!gCurrentDeviceId) return;
  syncZabbixRow(gCurrentDeviceId, document.getElementById('cv_btn_sync_modal'));
}

document.addEventListener('DOMContentLoaded', loadCmdbVList);
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
