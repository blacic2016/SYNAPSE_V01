/* ==========================================================================
   SYNAPSE SPATIAL COMMAND — Interactive Controller
   Dual-mode toggle (Classic <-> Spatial), Mega-Panels, Workspaces & Ctrl+K
   ========================================================================== */
(function () {
  const MODE_KEY = 'synapse_ui_mode';       // 'classic' | 'spatial'
  const THEME_KEY = 'synapse_spatial_theme'; // 'dark' | 'light'
  const WS_KEY = 'synapse_workspace';        // 'global' | 'vilaseca' | 'femsa' | 'sonda' | 'gpf'

  function applySpatialState() {
    const mode = localStorage.getItem(MODE_KEY) || 'spatial';
    const spTheme = localStorage.getItem(THEME_KEY) || 'dark';
    const ws = localStorage.getItem(WS_KEY) || 'global';

    document.body.dataset.workspace = ws;

    if (mode === 'spatial') {
      document.body.classList.add('synapse-spatial');
      if (spTheme === 'light') {
        document.body.classList.add('spatial-light');
      } else {
        document.body.classList.remove('spatial-light');
      }
    } else {
      document.body.classList.remove('synapse-spatial', 'spatial-light');
    }

    // Sync workspace selector if present
    const wsSelect = document.getElementById('sp-workspace-select');
    if (wsSelect && wsSelect.value !== ws) {
      wsSelect.value = ws;
    }

    // Sync Spatial theme icon
    const themeIcon = document.querySelector('#sp-theme-toggle i');
    if (themeIcon) {
      themeIcon.className = spTheme === 'light' ? 'fas fa-moon' : 'fas fa-sun';
    }
  }

  function toggleUIMode(forceMode) {
    const current = localStorage.getItem(MODE_KEY) || 'spatial';
    const next = forceMode || (current === 'spatial' ? 'classic' : 'spatial');
    localStorage.setItem(MODE_KEY, next);
    applySpatialState();
    // Trigger resize so charts/canvases/DataTables adapt to new width
    window.dispatchEvent(new Event('resize'));
  }

  document.addEventListener('DOMContentLoaded', function () {
    applySpatialState();

    // 1. Dual-Mode Toggle Buttons (both Classic navbar & Spatial floating bar)
    document.querySelectorAll('[data-synapse-toggle-mode]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        toggleUIMode();
      });
    });

    // 2. Spatial Light/Dark Toggle
    const spThemeBtn = document.getElementById('sp-theme-toggle');
    if (spThemeBtn) {
      spThemeBtn.addEventListener('click', function () {
        const cur = localStorage.getItem(THEME_KEY) || 'dark';
        localStorage.setItem(THEME_KEY, cur === 'dark' ? 'light' : 'dark');
        applySpatialState();
      });
    }

    // 3. Workspace Switcher
    const wsSelect = document.getElementById('sp-workspace-select');
    if (wsSelect) {
      wsSelect.addEventListener('change', function () {
        const val = this.value;
        localStorage.setItem(WS_KEY, val);
        applySpatialState();
        // Optional quick jump if user explicitly picks a client workspace
        const targetUrl = this.options[this.selectedIndex].dataset.url;
        if (targetUrl && targetUrl !== '') {
          window.location.href = targetUrl;
        }
      });
    }

    // 4. Mega-Panel Interactions
    const domainBtns = document.querySelectorAll('.sp-domain-btn[data-panel]');
    const panels = document.querySelectorAll('.sp-megapanel');

    function closeAllPanels() {
      domainBtns.forEach(b => b.classList.remove('is-open'));
      panels.forEach(p => p.classList.remove('is-visible'));
    }

    domainBtns.forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        const targetId = btn.dataset.panel;
        const targetPanel = document.getElementById(targetId);
        const alreadyOpen = targetPanel && targetPanel.classList.contains('is-visible');
        closeAllPanels();
        if (!alreadyOpen && targetPanel) {
          btn.classList.add('is-open');
          targetPanel.classList.add('is-visible');
        }
      });
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest('#synapse-spatial-shell')) {
        closeAllPanels();
      }
    });

    // 5. Command Palette (Ctrl+K / Cmd+K)
    const cmdModal = document.getElementById('synapse-cmd-modal');
    const cmdInput = document.getElementById('sp-cmd-input');
    const cmdResults = document.getElementById('sp-cmd-results');
    const cmdTriggers = document.querySelectorAll('[data-sp-open-cmd]');
    let searchTimer = null;

    function openCmdPalette() {
      if (!cmdModal) return;
      closeAllPanels();
      cmdModal.classList.add('is-open');
      if (cmdInput) {
        cmdInput.value = '';
        renderCmdResults('');
        setTimeout(() => cmdInput.focus(), 40);
      }
    }

    function closeCmdPalette() {
      if (cmdModal) cmdModal.classList.remove('is-open');
    }

    cmdTriggers.forEach(btn => btn.addEventListener('click', openCmdPalette));

    if (cmdModal) {
      cmdModal.addEventListener('click', function (e) {
        if (e.target === cmdModal) closeCmdPalette();
      });
    }

    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        if (document.body.classList.contains('synapse-spatial')) {
          e.preventDefault();
          if (cmdModal && cmdModal.classList.contains('is-open')) {
            closeCmdPalette();
          } else {
            openCmdPalette();
          }
        }
      } else if (e.key === 'Escape') {
        closeAllPanels();
        closeCmdPalette();
      }
    });

    function renderCmdResults(query) {
      if (!cmdResults) return;
      const routes = window.SYNAPSE_SPATIAL_ROUTES || [];
      const q = query.trim().toLowerCase();
      const matched = q === ''
        ? routes.slice(0, 8)
        : routes.filter(r =>
            r.title.toLowerCase().includes(q) ||
            r.desc.toLowerCase().includes(q) ||
            r.domain.toLowerCase().includes(q)
          ).slice(0, 8);

      let html = '';
      if (matched.length > 0) {
        html += '<div class="sp-cmd-group-label">Módulos y Accesos Rápidos</div>';
        matched.forEach(r => {
          html += `
            <a href="${r.url}" class="sp-cmd-item">
              <div class="sp-mega-icon"><i class="${r.icon}"></i></div>
              <div>
                <div class="sp-mega-card-title">${r.title}</div>
                <div class="sp-cmd-item-meta">${r.domain} · ${r.desc}</div>
              </div>
            </a>`;
        });
      }

      if (q.length >= 2) {
        html += '<div id="sp-cmd-live-zone"><div class="sp-cmd-group-label">Buscando en CMDB / Portmapping...</div></div>';
      } else if (matched.length === 0) {
        html += '<div class="p-3 text-center sp-cmd-item-meta">Sin coincidencias</div>';
      }

      cmdResults.innerHTML = html;

      if (q.length >= 2) {
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
          const prefix = window.SYNAPSE_PUBLIC_PREFIX || '/public';
          fetch(prefix + '/api_search.php?q=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(data => {
              const zone = document.getElementById('sp-cmd-live-zone');
              if (!zone || !data || !data.success) return;
              const res = data.results || {};
              let liveHtml = '';
              if (res.ci_instances && res.ci_instances.length) {
                liveHtml += '<div class="sp-cmd-group-label">CMDB (CIs)</div>';
                res.ci_instances.slice(0, 5).forEach(item => {
                  liveHtml += `
                    <a href="${prefix}/ci_list.php?category_id=${item.category_id}&show_ci_id=${item.id}" class="sp-cmd-item">
                      <div class="sp-mega-icon"><i class="fas fa-cube"></i></div>
                      <div>
                        <div class="sp-mega-card-title">${item.hostname} ${item.ip_address ? '(' + item.ip_address + ')' : ''}</div>
                        <div class="sp-cmd-item-meta">${item.category_name || 'CI'} · ${item.location || ''}</div>
                      </div>
                    </a>`;
                });
              }
              if (res.port_mappings && res.port_mappings.length) {
                liveHtml += '<div class="sp-cmd-group-label">Portmapping</div>';
                res.port_mappings.slice(0, 5).forEach(item => {
                  liveHtml += `
                    <a href="${prefix}/portmapping.php?device_id=${item.source_device_id}" class="sp-cmd-item">
                      <div class="sp-mega-icon"><i class="fas fa-network-wired"></i></div>
                      <div>
                        <div class="sp-mega-card-title">${item.source_device} [${item.source_port}] → ${item.target_device} [${item.target_port}]</div>
                        <div class="sp-cmd-item-meta">${item.location || ''}</div>
                      </div>
                    </a>`;
                });
              }
              zone.innerHTML = liveHtml || '';
            })
            .catch(() => {});
        }, 250);
      }
    }

    if (cmdInput) {
      cmdInput.addEventListener('input', function () {
        renderCmdResults(this.value);
      });
    }
  });
})();
