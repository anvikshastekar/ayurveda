/**
 * Core platform utilities: path resolution, CSRF-aware fetch, component loader,
 * session guard, and page controllers for Student Dashboard, Marma Details,
 * and Admin / Teacher Studio.
 */
(function (window, document) {
  'use strict';

  const pathname = window.location.pathname;
  const inPagesDir = pathname.includes('/pages/');

  const AppPaths = {
    frontendBase: inPagesDir ? '../' : './',
    backendBase: inPagesDir ? '../../backend/' : '../backend/',
    frontendUrl(relPath) {
      return this.frontendBase + String(relPath).replace(/^\/+/, '');
    },
    backendUrl(relPath) {
      return this.backendBase + String(relPath).replace(/^\/+/, '');
    },
  };

  const AppState = {
    user: null,
    csrfToken: '',
  };

  function clearChildren(el) {
    while (el && el.firstChild) {
      el.removeChild(el.firstChild);
    }
  }

  function createEl(tag, className, textContent) {
    const el = document.createElement(tag);
    if (className) {
      el.className = className;
    }
    if (textContent !== undefined && textContent !== null) {
      el.textContent = String(textContent);
    }
    return el;
  }

  function showAlert(container, message, type = 'danger') {
    if (!container) return;
    clearChildren(container);
    const alertDiv = createEl('div', `alert alert-${type} alert-dismissible fade show`, null);
    alertDiv.setAttribute('role', 'alert');
    alertDiv.appendChild(createEl('span', '', message));
    const closeBtn = createEl('button', 'btn-close', null);
    closeBtn.type = 'button';
    closeBtn.setAttribute('data-bs-dismiss', 'alert');
    closeBtn.setAttribute('aria-label', 'Close');
    alertDiv.appendChild(closeBtn);
    container.appendChild(alertDiv);
  }

  async function apiRequest(endpoint, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');

    let body = options.body;
    if (method !== 'GET' && method !== 'HEAD') {
      if (AppState.csrfToken) {
        headers.set('X-CSRF-Token', AppState.csrfToken);
      }
      if (body && !(body instanceof FormData) && typeof body === 'object') {
        headers.set('Content-Type', 'application/json; charset=utf-8');
        body = JSON.stringify(body);
      }
    }

    const response = await fetch(AppPaths.backendUrl(endpoint), {
      method,
      headers,
      body,
      credentials: 'same-origin',
    });

    const contentType = response.headers.get('Content-Type') || '';
    let data = null;
    if (contentType.includes('application/json')) {
      data = await response.json();
    } else {
      const text = await response.text();
      data = { success: response.ok, error: text || `HTTP ${response.status}` };
    }

    if (!response.ok || (data && data.success === false)) {
      const err = new Error((data && data.error) || `Request failed (${response.status})`);
      err.status = response.status;
      err.data = data;
      throw err;
    }

    return data;
  }

  async function refreshSession() {
    const data = await apiRequest('auth/login.php', { method: 'GET' });
    AppState.user = data.authenticated ? data.user : null;
    AppState.csrfToken = data.csrf_token || '';
    return AppState.user;
  }

  async function loadComponent(targetId, componentFile) {
    const host = document.getElementById(targetId);
    if (!host) return;

    const resp = await fetch(AppPaths.frontendUrl(`components/${componentFile}`), {
      credentials: 'same-origin',
    });
    if (!resp.ok) return;

    const html = await resp.text();
    const parser = new DOMParser();
    const doc = parser.parseFromString(html, 'text/html');
    clearChildren(host);
    Array.from(doc.body.childNodes).forEach((node) => {
      host.appendChild(document.importNode(node, true));
    });

    hydrateNavigation(host);
  }

  function hydrateNavigation(root) {
    const user = AppState.user;

    root.querySelectorAll('[data-nav-link]').forEach((link) => {
      const target = link.getAttribute('data-nav-link');
      link.setAttribute('href', AppPaths.frontendUrl(target));
      if (window.location.pathname.endsWith('/' + target) || window.location.pathname.endsWith(target)) {
        link.classList.add('active');
        link.setAttribute('aria-current', 'page');
      }
    });

    root.querySelectorAll('[data-auth-only="true"]').forEach((el) => {
      el.classList.toggle('d-none', !user);
    });

    root.querySelectorAll('[data-role-only]').forEach((el) => {
      const roles = (el.getAttribute('data-role-only') || '').split(',').map((r) => r.trim());
      const allowed = Boolean(user && roles.includes(user.role));
      el.classList.toggle('d-none', !allowed);
    });

    const userBadge = root.querySelector('#navUserBadge');
    const loginBtn = root.querySelector('#navLoginBtn');
    const logoutBtn = root.querySelector('#navLogoutBtn');

    if (userBadge && loginBtn && logoutBtn) {
      if (user) {
        userBadge.textContent = `${user.full_name} (${user.role})`;
        userBadge.classList.remove('d-none');
        loginBtn.classList.add('d-none');
        logoutBtn.classList.remove('d-none');
        logoutBtn.addEventListener('click', handleLogout);
      } else {
        userBadge.classList.add('d-none');
        loginBtn.classList.remove('d-none');
        logoutBtn.classList.add('d-none');
      }
    }
  }

  async function handleLogout() {
    try {
      await apiRequest('auth/logout.php', { method: 'POST', body: {} });
    } catch (_) {
      // Proceed to login page even if session already expired
    }
    window.location.href = AppPaths.frontendUrl('login.html');
  }

  async function initPageShell(options = {}) {
    await refreshSession();

    if (options.requireAuth && !AppState.user) {
      window.location.href = AppPaths.frontendUrl('login.html');
      return null;
    }

    if (Array.isArray(options.allowedRoles) && AppState.user) {
      if (!options.allowedRoles.includes(AppState.user.role)) {
        window.location.href = AppPaths.frontendUrl('pages/student-dashboard.html');
        return null;
      }
    }

    await Promise.all([
      loadComponent('site-header', 'header.html'),
      loadComponent('site-footer', 'footer.html'),
      loadComponent('site-sidebar', 'sidebar.html'),
    ]);

    return AppState.user;
  }

  // -------------------------------------------------------------------------
  // Student Dashboard Controller
  // -------------------------------------------------------------------------
  async function initStudentDashboard() {
    const user = await initPageShell({ requireAuth: true });
    if (!user) return;

    const welcomeEl = document.getElementById('studentWelcome');
    if (welcomeEl) {
      welcomeEl.textContent = `Welcome, ${user.full_name}`;
    }

    const regionSelect = document.getElementById('dashboardRegionFilter');
    const searchInput = document.getElementById('dashboardSearchInput');
    const searchForm = document.getElementById('dashboardSearchForm');
    const regionsRow = document.getElementById('regionsSummaryRow');
    const marmaListContainer = document.getElementById('marmaDirectoryContainer');
    const alertBox = document.getElementById('dashboardAlerts');

    async function loadRegions() {
      const data = await apiRequest('api/get-regions.php');
      if (regionSelect) {
        clearChildren(regionSelect);
        regionSelect.appendChild(createEl('option', '', 'All Body Regions'));
        regionSelect.firstChild.value = '';
        data.regions.forEach((region) => {
          const opt = createEl('option', '', `${region.name_en}${region.name_sa ? ' (' + region.name_sa + ')' : ''}`);
          opt.value = String(region.id);
          regionSelect.appendChild(opt);
        });
      }

      if (regionsRow) {
        clearChildren(regionsRow);
        if (data.regions.length === 0) {
          const emptyCol = createEl('div', 'col-12');
          emptyCol.appendChild(createEl('p', 'text-muted mb-0', 'No body regions have been published yet. Administrators or teachers can add verified regions and Marma records from the Content & Admin Studio.'));
          regionsRow.appendChild(emptyCol);
          return;
        }

        data.regions.forEach((region) => {
          const col = createEl('div', 'col-sm-6 col-lg-4');
          const card = createEl('div', 'card card-marma h-100 p-3');
          const title = createEl('h3', 'h6 mb-1', region.name_en);
          card.appendChild(title);
          if (region.name_sa) {
            card.appendChild(createEl('div', 'sanskrit-heading text-muted small mb-2', region.name_sa));
          }
          const badge = createEl('span', 'badge badge-marma align-self-start mb-2', `${region.marma_count} Marma(s)`);
          card.appendChild(badge);
          const btn = createEl('button', 'btn btn-sm btn-outline-marma mt-auto', 'Filter Region');
          btn.type = 'button';
          btn.addEventListener('click', () => {
            if (regionSelect) {
              regionSelect.value = String(region.id);
              loadMarmas();
            }
          });
          card.appendChild(btn);
          col.appendChild(card);
          regionsRow.appendChild(col);
        });
      }
    }

    async function loadMarmas() {
      const params = new URLSearchParams();
      if (searchInput && searchInput.value.trim() !== '') {
        params.set('search', searchInput.value.trim());
      }
      if (regionSelect && regionSelect.value !== '') {
        params.set('region_id', regionSelect.value);
      }

      const data = await apiRequest(`api/get-marma.php?${params.toString()}`);
      if (!marmaListContainer) return;
      clearChildren(marmaListContainer);

      if (data.marmas.length === 0) {
        const card = createEl('div', 'card card-marma p-4 text-center text-muted');
        card.textContent = 'No matching Marma records found.';
        marmaListContainer.appendChild(card);
        return;
      }

      const row = createEl('div', 'row g-3');
      data.marmas.forEach((marma) => {
        const col = createEl('div', 'col-md-6');
        const card = createEl('article', 'card card-marma h-100 p-3');

        const header = createEl('div', 'd-flex justify-content-between align-items-start gap-2 mb-2');
        const titleWrap = createEl('div');
        titleWrap.appendChild(createEl('h3', 'h5 sanskrit-heading mb-0', marma.name_sa));
        titleWrap.appendChild(createEl('div', 'fw-semibold text-success-emphasis', marma.name_translit));
        header.appendChild(titleWrap);
        header.appendChild(createEl('span', 'badge badge-accent', marma.region_name_en));
        card.appendChild(header);

        if (marma.name_en) {
          card.appendChild(createEl('p', 'small text-muted mb-2', marma.name_en));
        }

        const loc = createEl('p', 'small mb-3', marma.anatomical_location);
        card.appendChild(loc);

        const footer = createEl('div', 'mt-auto d-flex justify-content-between align-items-center pt-2 border-top');
        footer.appendChild(createEl('span', 'small text-muted', `${marma.shloka_count} shloka(s) · ${marma.audio_count} audio`));

        const link = createEl('a', 'btn btn-sm btn-marma', 'Study Marma');
        link.href = AppPaths.frontendUrl(`pages/marma-details.html?id=${encodeURIComponent(marma.id)}`);
        footer.appendChild(link);

        card.appendChild(footer);
        col.appendChild(card);
        row.appendChild(col);
      });

      marmaListContainer.appendChild(row);
    }

    if (searchForm) {
      searchForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadMarmas().catch((err) => showAlert(alertBox, err.message));
      });
    }
    if (regionSelect) {
      regionSelect.addEventListener('change', () => {
        loadMarmas().catch((err) => showAlert(alertBox, err.message));
      });
    }

    try {
      await loadRegions();
      await loadMarmas();
    } catch (err) {
      showAlert(alertBox, err.message);
    }
  }

  // -------------------------------------------------------------------------
  // Marma Details Controller
  // -------------------------------------------------------------------------
  async function initMarmaDetails() {
    const user = await initPageShell({ requireAuth: true });
    if (!user) return;

    const alertBox = document.getElementById('marmaDetailsAlerts');
    const contentBox = document.getElementById('marmaDetailsContent');
    const shlokasBox = document.getElementById('marmaShlokasList');

    const params = new URLSearchParams(window.location.search);
    const id = params.get('id');
    const slug = params.get('slug');

    if (!id && !slug) {
      showAlert(alertBox, 'No Marma specified. Select a Marma from the Student Dashboard or Interactive Anatomy.', 'warning');
      return;
    }

    try {
      const query = id ? `id=${encodeURIComponent(id)}` : `slug=${encodeURIComponent(slug)}`;
      const data = await apiRequest(`api/get-marma.php?${query}`);
      const m = data.marma;

      if (contentBox) {
        clearChildren(contentBox);

        const header = createEl('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-3');
        const titles = createEl('div');
        titles.appendChild(createEl('h1', 'h2 sanskrit-heading mb-1', m.name_sa));
        titles.appendChild(createEl('p', 'h5 text-success-emphasis mb-0', m.name_translit + (m.name_en ? ` — ${m.name_en}` : '')));
        header.appendChild(titles);

        const badges = createEl('div', 'd-flex flex-wrap gap-2');
        badges.appendChild(createEl('span', 'badge badge-marma', m.region_name_en));
        if (m.classification_type) badges.appendChild(createEl('span', 'badge badge-accent', m.classification_type));
        if (m.prognosis_type) badges.appendChild(createEl('span', 'badge text-bg-secondary', m.prognosis_type));
        header.appendChild(badges);
        contentBox.appendChild(header);

        const metaTable = createEl('dl', 'row mb-0');
        const fields = [
          ['Marma Code', m.code],
          ['Pramana (Dimension)', m.pramana || 'Not specified'],
          ['Anatomical Location', m.anatomical_location],
          ['Clinical Significance', m.clinical_significance || 'Not specified'],
          ['Injury Effects (Viddha Lakshana)', m.injury_effects || 'Not specified'],
          ['Approved Source Reference', m.source_title ? `${m.source_title}${m.source_reference ? ' (' + m.source_reference + ')' : ''}` : 'Not linked'],
        ];

        fields.forEach(([label, value]) => {
          metaTable.appendChild(createEl('dt', 'col-sm-4 text-muted', label));
          metaTable.appendChild(createEl('dd', 'col-sm-8', value));
        });
        contentBox.appendChild(metaTable);
      }

      if (shlokasBox) {
        clearChildren(shlokasBox);
        if (!data.shlokas || data.shlokas.length === 0) {
          shlokasBox.appendChild(createEl('p', 'text-muted mb-0', 'No shloka verses have been added for this Marma yet.'));
        } else {
          data.shlokas.forEach((shloka) => {
            if (window.MarmaAudio && typeof window.MarmaAudio.createShlokaCard === 'function') {
              shlokasBox.appendChild(window.MarmaAudio.createShlokaCard(shloka));
            }
          });
        }
      }
    } catch (err) {
      showAlert(alertBox, err.message);
    }
  }

  // -------------------------------------------------------------------------
  // Admin & Teacher Studio Controller
  // -------------------------------------------------------------------------
  async function initAdminDashboard() {
    const user = await initPageShell({ requireAuth: true, allowedRoles: ['teacher', 'admin'] });
    if (!user) return;

    const isAdmin = user.role === 'admin';
    document.querySelectorAll('[data-admin-only="true"]').forEach((el) => {
      el.classList.toggle('d-none', !isAdmin);
    });

    const alertBox = document.getElementById('adminAlerts');
    let cachedRegions = [];
    let cachedSources = [];
    let cachedMarmas = [];
    let cachedShlokas = [];

    async function refreshReferenceData() {
      const [regRes, marmaRes, shlokaRes] = await Promise.all([
        apiRequest('api/get-regions.php?include_sources=1&include_unpublished=1'),
        apiRequest('api/get-marma.php?include_unpublished=1'),
        apiRequest('api/get-shloka.php'),
      ]);

      cachedRegions = regRes.regions || [];
      cachedSources = regRes.sources || [];
      cachedMarmas = marmaRes.marmas || [];
      cachedShlokas = shlokaRes.shlokas || [];

      populateSelect('marmaRegionId', cachedRegions, 'id', (r) => `${r.name_en}${r.name_sa ? ' (' + r.name_sa + ')' : ''}`);
      populateSelect('marmaSourceId', cachedSources, 'id', (s) => s.title, 'Optional source');
      populateSelect('shlokaMarmaId', cachedMarmas, 'id', (m) => `${m.code} — ${m.name_translit}`);
      populateSelect('shlokaSourceId', cachedSources, 'id', (s) => s.title, 'Optional source');
      populateSelect('audioShlokaId', cachedShlokas, 'id', (s) => `${s.marma_code} — ${s.title || ('Shloka #' + s.id)}`);

      renderRegionsTable();
      renderMarmasTable();
      renderShlokasTable();
      renderSourcesTable();
    }

    function populateSelect(id, items, valueKey, labelFn, emptyLabel = null) {
      const sel = document.getElementById(id);
      if (!sel) return;
      clearChildren(sel);
      if (emptyLabel !== null) {
        const emptyOpt = createEl('option', '', emptyLabel);
        emptyOpt.value = '';
        sel.appendChild(emptyOpt);
      }
      items.forEach((item) => {
        const opt = createEl('option', '', labelFn(item));
        opt.value = String(item[valueKey]);
        sel.appendChild(opt);
      });
    }

    function renderRegionsTable() {
      const tbody = document.getElementById('adminRegionsBody');
      if (!tbody) return;
      clearChildren(tbody);
      cachedRegions.forEach((r) => {
        const tr = createEl('tr');
        tr.appendChild(createEl('td', '', r.name_en));
        tr.appendChild(createEl('td', 'sanskrit-heading', r.name_sa || '-'));
        tr.appendChild(createEl('td', '', r.slug));
        tr.appendChild(createEl('td', '', String(r.marma_count)));
        const actions = createEl('td');
        if (isAdmin) {
          const delBtn = createEl('button', 'btn btn-sm btn-outline-danger', 'Delete');
          delBtn.type = 'button';
          delBtn.addEventListener('click', () => deleteResource('region', r.id));
          actions.appendChild(delBtn);
        } else {
          actions.appendChild(createEl('span', 'text-muted small', 'Admin only'));
        }
        tr.appendChild(actions);
        tbody.appendChild(tr);
      });
    }

    function renderMarmasTable() {
      const tbody = document.getElementById('adminMarmasBody');
      if (!tbody) return;
      clearChildren(tbody);
      cachedMarmas.forEach((m) => {
        const tr = createEl('tr');
        tr.appendChild(createEl('td', '', m.code));
        tr.appendChild(createEl('td', 'sanskrit-heading', m.name_sa));
        tr.appendChild(createEl('td', '', m.name_translit));
        tr.appendChild(createEl('td', '', m.region_name_en));
        tr.appendChild(createEl('td', '', Number(m.is_published) === 1 ? 'Published' : 'Draft'));

        const actions = createEl('td', 'd-flex gap-1');
        const editBtn = createEl('button', 'btn btn-sm btn-outline-marma', 'Edit');
        editBtn.type = 'button';
        editBtn.addEventListener('click', () => loadMarmaIntoForm(m));
        actions.appendChild(editBtn);

        if (isAdmin) {
          const delBtn = createEl('button', 'btn btn-sm btn-outline-danger', 'Delete');
          delBtn.type = 'button';
          delBtn.addEventListener('click', () => deleteResource('marma', m.id));
          actions.appendChild(delBtn);
        }
        tr.appendChild(actions);
        tbody.appendChild(tr);
      });
    }

    function loadMarmaIntoForm(m) {
      document.getElementById('marmaEditId').value = String(m.id);
      document.getElementById('marmaRegionId').value = String(m.region_id);
      document.getElementById('marmaSourceId').value = m.content_source_id ? String(m.content_source_id) : '';
      document.getElementById('marmaCode').value = m.code;
      document.getElementById('marmaNameSa').value = m.name_sa;
      document.getElementById('marmaNameTranslit').value = m.name_translit;
      document.getElementById('marmaNameEn').value = m.name_en || '';
      document.getElementById('marmaClassification').value = m.classification_type || '';
      document.getElementById('marmaPrognosis').value = m.prognosis_type || '';
      document.getElementById('marmaPramana').value = m.pramana || '';
      document.getElementById('marmaLocation').value = m.anatomical_location || '';
      document.getElementById('marmaSignificance').value = m.clinical_significance || '';
      document.getElementById('marmaInjury').value = m.injury_effects || '';
      document.getElementById('marmaPublished').checked = Number(m.is_published) === 1;
      document.getElementById('marmaSubmitBtn').textContent = 'Update Marma';
    }

    function renderShlokasTable() {
      const tbody = document.getElementById('adminShlokasBody');
      if (!tbody) return;
      clearChildren(tbody);
      cachedShlokas.forEach((s) => {
        const tr = createEl('tr');
        tr.appendChild(createEl('td', '', `${s.marma_code} (${s.marma_name_translit})`));
        tr.appendChild(createEl('td', '', s.title || '-'));
        tr.appendChild(createEl('td', '', s.has_audio ? (s.audio_original_name || 'Attached MP3') : 'No audio'));
        tr.appendChild(createEl('td', '', s.verified_teacher_name || '-'));
        const actions = createEl('td');
        if (isAdmin) {
          const delBtn = createEl('button', 'btn btn-sm btn-outline-danger', 'Delete');
          delBtn.type = 'button';
          delBtn.addEventListener('click', () => deleteResource('shloka', s.id));
          actions.appendChild(delBtn);
        }
        tr.appendChild(actions);
        tbody.appendChild(tr);
      });
    }

    function renderSourcesTable() {
      const tbody = document.getElementById('adminSourcesBody');
      if (!tbody) return;
      clearChildren(tbody);
      cachedSources.forEach((src) => {
        const tr = createEl('tr');
        tr.appendChild(createEl('td', '', src.title));
        tr.appendChild(createEl('td', '', src.author_or_tradition || '-'));
        tr.appendChild(createEl('td', '', src.reference_code || '-'));
        const actions = createEl('td');
        if (isAdmin) {
          const delBtn = createEl('button', 'btn btn-sm btn-outline-danger', 'Delete');
          delBtn.type = 'button';
          delBtn.addEventListener('click', () => deleteResource('source', src.id));
          actions.appendChild(delBtn);
        }
        tr.appendChild(actions);
        tbody.appendChild(tr);
      });
    }

    async function deleteResource(resource, id) {
      if (!window.confirm(`Delete this ${resource} record?`)) return;
      try {
        await apiRequest('admin/delete-marma.php', {
          method: 'POST',
          body: { resource, id },
        });
        showAlert(alertBox, `${resource} deleted.`, 'success');
        await refreshReferenceData();
      } catch (err) {
        showAlert(alertBox, err.message);
      }
    }

    async function loadUsersTable() {
      if (!isAdmin) return;
      const tbody = document.getElementById('adminUsersBody');
      if (!tbody) return;
      const data = await apiRequest('admin/manage-users.php');
      clearChildren(tbody);

      data.users.forEach((u) => {
        const tr = createEl('tr');
        tr.appendChild(createEl('td', '', u.full_name));
        tr.appendChild(createEl('td', '', u.email));
        tr.appendChild(createEl('td', '', u.role));
        tr.appendChild(createEl('td', '', Number(u.is_active) === 1 ? 'Active' : 'Disabled'));

        const actions = createEl('td', 'd-flex gap-1');
        const toggleBtn = createEl('button', 'btn btn-sm btn-outline-secondary', Number(u.is_active) === 1 ? 'Disable' : 'Enable');
        toggleBtn.type = 'button';
        toggleBtn.addEventListener('click', async () => {
          try {
            await apiRequest('admin/manage-users.php', {
              method: 'POST',
              body: {
                action: 'update',
                id: u.id,
                full_name: u.full_name,
                role: u.role,
                is_active: Number(u.is_active) === 1 ? 0 : 1,
              },
            });
            showAlert(alertBox, 'User status updated.', 'success');
            await loadUsersTable();
          } catch (err) {
            showAlert(alertBox, err.message);
          }
        });
        actions.appendChild(toggleBtn);

        if (u.id !== user.id) {
          const delBtn = createEl('button', 'btn btn-sm btn-outline-danger', 'Delete');
          delBtn.type = 'button';
          delBtn.addEventListener('click', async () => {
            if (!window.confirm(`Delete user ${u.email}?`)) return;
            try {
              await apiRequest('admin/manage-users.php', {
                method: 'POST',
                body: { action: 'delete', id: u.id },
              });
              showAlert(alertBox, 'User deleted.', 'success');
              await loadUsersTable();
            } catch (err) {
              showAlert(alertBox, err.message);
            }
          });
          actions.appendChild(delBtn);
        }

        tr.appendChild(actions);
        tbody.appendChild(tr);
      });
    }

    // Bind Forms
    const marmaForm = document.getElementById('adminMarmaForm');
    if (marmaForm) {
      marmaForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('marmaEditId').value;
        const payload = {
          resource: 'marma',
          id: editId ? Number(editId) : undefined,
          region_id: Number(document.getElementById('marmaRegionId').value),
          content_source_id: document.getElementById('marmaSourceId').value || null,
          code: document.getElementById('marmaCode').value,
          name_sa: document.getElementById('marmaNameSa').value,
          name_translit: document.getElementById('marmaNameTranslit').value,
          name_en: document.getElementById('marmaNameEn').value,
          classification_type: document.getElementById('marmaClassification').value,
          prognosis_type: document.getElementById('marmaPrognosis').value,
          pramana: document.getElementById('marmaPramana').value,
          anatomical_location: document.getElementById('marmaLocation').value,
          clinical_significance: document.getElementById('marmaSignificance').value,
          injury_effects: document.getElementById('marmaInjury').value,
          is_published: document.getElementById('marmaPublished').checked ? 1 : 0,
        };
        try {
          const endpoint = editId ? 'admin/edit-marma.php' : 'admin/add-marma.php';
          const res = await apiRequest(endpoint, { method: 'POST', body: payload });
          showAlert(alertBox, res.message, 'success');
          marmaForm.reset();
          document.getElementById('marmaEditId').value = '';
          document.getElementById('marmaSubmitBtn').textContent = 'Save Marma';
          await refreshReferenceData();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const regionForm = document.getElementById('adminRegionForm');
    if (regionForm) {
      regionForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const res = await apiRequest('admin/add-marma.php', {
            method: 'POST',
            body: {
              resource: 'region',
              name_en: document.getElementById('regionNameEn').value,
              name_sa: document.getElementById('regionNameSa').value,
              description: document.getElementById('regionDescription').value,
              display_order: Number(document.getElementById('regionOrder').value || 0),
            },
          });
          showAlert(alertBox, res.message, 'success');
          regionForm.reset();
          await refreshReferenceData();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const shlokaForm = document.getElementById('adminShlokaForm');
    if (shlokaForm) {
      shlokaForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const res = await apiRequest('admin/add-marma.php', {
            method: 'POST',
            body: {
              resource: 'shloka',
              marma_id: Number(document.getElementById('shlokaMarmaId').value),
              content_source_id: document.getElementById('shlokaSourceId').value || null,
              title: document.getElementById('shlokaTitle').value,
              sanskrit_text: document.getElementById('shlokaSanskrit').value,
              transliteration: document.getElementById('shlokaTranslit').value,
              meaning: document.getElementById('shlokaMeaning').value,
              verse_reference: document.getElementById('shlokaVerseRef').value,
              verified_teacher_name: document.getElementById('shlokaTeacher').value,
            },
          });
          showAlert(alertBox, res.message, 'success');
          shlokaForm.reset();
          await refreshReferenceData();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const audioForm = document.getElementById('adminAudioUploadForm');
    if (audioForm) {
      audioForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fileInput = document.getElementById('audioFileInput');
        if (!fileInput.files || fileInput.files.length === 0) {
          showAlert(alertBox, 'Please choose an .mp3 file.', 'warning');
          return;
        }
        const formData = new FormData();
        formData.append('shloka_id', document.getElementById('audioShlokaId').value);
        formData.append('verified_teacher_name', document.getElementById('audioTeacherName').value);
        formData.append('audio', fileInput.files[0]);

        try {
          const res = await apiRequest('api/upload-audio.php', {
            method: 'POST',
            body: formData,
          });
          showAlert(alertBox, res.message, 'success');
          audioForm.reset();
          await refreshReferenceData();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const sourceForm = document.getElementById('adminSourceForm');
    if (sourceForm) {
      sourceForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const res = await apiRequest('admin/add-marma.php', {
            method: 'POST',
            body: {
              resource: 'source',
              title: document.getElementById('sourceTitle').value,
              author_or_tradition: document.getElementById('sourceAuthor').value,
              reference_code: document.getElementById('sourceRefCode').value,
              notes: document.getElementById('sourceNotes').value,
            },
          });
          showAlert(alertBox, res.message, 'success');
          sourceForm.reset();
          await refreshReferenceData();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const userForm = document.getElementById('adminCreateUserForm');
    if (userForm && isAdmin) {
      userForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const res = await apiRequest('admin/manage-users.php', {
            method: 'POST',
            body: {
              action: 'create',
              full_name: document.getElementById('newUserFullName').value,
              email: document.getElementById('newUserEmail').value,
              role: document.getElementById('newUserRole').value,
              password: document.getElementById('newUserPassword').value,
            },
          });
          showAlert(alertBox, res.message, 'success');
          userForm.reset();
          await loadUsersTable();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    try {
      await refreshReferenceData();
      await loadUsersTable();
    } catch (err) {
      showAlert(alertBox, err.message);
    }
  }

  window.MarmaApp = {
    AppPaths,
    AppState,
    clearChildren,
    createEl,
    showAlert,
    apiRequest,
    refreshSession,
    initPageShell,
  };

  document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.getAttribute('data-page');
    if (page === 'home') {
      initPageShell({ requireAuth: false }).catch(() => {});
    } else if (page === 'student-dashboard') {
      initStudentDashboard().catch(() => {});
    } else if (page === 'marma-details') {
      initMarmaDetails().catch(() => {});
    } else if (page === 'admin-dashboard') {
      initAdminDashboard().catch(() => {});
    }
  });
})(window, document);
