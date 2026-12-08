/**
 * Interactive 2D SVG Anatomy Controller.
 * Supports front/back/hand views, SVG sanitization, hover highlighting,
 * click & keyboard selection, region filtering, search, and dynamic detail loading.
 */
(function (window, document) {
  'use strict';

  const SVG_NS = 'http://www.w3.org/2000/svg';
  const ALLOWED_VIEWS = {
    front: 'assets/svg/front-body.svg',
    back: 'assets/svg/back-body.svg',
    hand: 'assets/svg/hand.svg',
  };

  function sanitizeSvgElement(svgRoot) {
    const forbiddenTags = ['script', 'foreignObject', 'iframe', 'object', 'embed'];
    forbiddenTags.forEach((tag) => {
      svgRoot.querySelectorAll(tag).forEach((node) => node.remove());
    });

    svgRoot.querySelectorAll('*').forEach((el) => {
      Array.from(el.attributes).forEach((attr) => {
        const name = attr.name.toLowerCase();
        const val = attr.value.trim().toLowerCase();
        if (name.startsWith('on')) {
          el.removeAttribute(attr.name);
        } else if ((name === 'href' || name === 'xlink:href') && val.startsWith('javascript:')) {
          el.removeAttribute(attr.name);
        }
      });
    });
    return svgRoot;
  }

  function createHotspotSvgNode(hotspot) {
    const coords = hotspot.coordinates || {};
    let shape = null;

    if (hotspot.shape_type === 'circle') {
      shape = document.createElementNS(SVG_NS, 'circle');
      shape.setAttribute('cx', String(coords.cx ?? 0));
      shape.setAttribute('cy', String(coords.cy ?? 0));
      shape.setAttribute('r', String(coords.r ?? 8));
    } else if (hotspot.shape_type === 'ellipse') {
      shape = document.createElementNS(SVG_NS, 'ellipse');
      shape.setAttribute('cx', String(coords.cx ?? 0));
      shape.setAttribute('cy', String(coords.cy ?? 0));
      shape.setAttribute('rx', String(coords.rx ?? 8));
      shape.setAttribute('ry', String(coords.ry ?? 8));
    } else if (hotspot.shape_type === 'polygon') {
      shape = document.createElementNS(SVG_NS, 'polygon');
      shape.setAttribute('points', String(coords.points ?? ''));
    } else if (hotspot.shape_type === 'path') {
      shape = document.createElementNS(SVG_NS, 'path');
      shape.setAttribute('d', String(coords.d ?? ''));
    }

    if (!shape) return null;
    shape.classList.add('marma-hotspot');
    shape.setAttribute('data-hotspot-uid', hotspot.hotspot_uid);
    shape.setAttribute('data-marma-id', String(hotspot.marma_id));
    shape.setAttribute('data-marma-code', hotspot.marma_code || '');
    return shape;
  }

  document.addEventListener('DOMContentLoaded', async () => {
    if (document.body.getAttribute('data-page') !== 'anatomy') return;

    const { AppPaths, apiRequest, initPageShell, clearChildren, createEl, showAlert } = window.MarmaApp;
    const user = await initPageShell({ requireAuth: true });
    if (!user) return;

    const alertBox = document.getElementById('anatomyAlerts');
    const stageEl = document.getElementById('anatomyStage');
    const svgContainer = document.getElementById('anatomySvgContainer');
    const tooltipEl = document.getElementById('anatomyTooltip');
    const regionFilter = document.getElementById('anatomyRegionFilter');
    const searchInput = document.getElementById('anatomySearchInput');
    const listContainer = document.getElementById('anatomyMarmaList');
    const detailPanel = document.getElementById('anatomyDetailPanel');
    const emptyOverlay = document.getElementById('anatomyEmptyNotice');

    let currentView = 'front';
    let selectedMarmaId = null;
    let currentHotspots = [];
    let currentMarmas = [];

    function updateTooltip(text, clientX, clientY) {
      if (!tooltipEl || !stageEl) return;
      if (!text) {
        tooltipEl.classList.add('d-none');
        return;
      }
      const rect = stageEl.getBoundingClientRect();
      tooltipEl.textContent = text;
      tooltipEl.style.left = `${Math.max(8, clientX - rect.left + 12)}px`;
      tooltipEl.style.top = `${Math.max(8, clientY - rect.top - 12)}px`;
      tooltipEl.classList.remove('d-none');
    }

    function bindHotspotInteraction(el, meta) {
      el.classList.add('marma-hotspot');
      el.setAttribute('tabindex', '0');
      el.setAttribute('role', 'button');
      const label = `${meta.name_translit}${meta.name_sa ? ' (' + meta.name_sa + ')' : ''}`;
      el.setAttribute('aria-label', `Select Marma: ${label}`);

      if (selectedMarmaId && Number(meta.marma_id) === Number(selectedMarmaId)) {
        el.classList.add('is-selected');
      }

      const onEnter = (evt) => {
        el.classList.add('is-hovered');
        if (evt.clientX !== undefined) {
          updateTooltip(label, evt.clientX, evt.clientY);
        }
      };
      const onMove = (evt) => {
        updateTooltip(label, evt.clientX, evt.clientY);
      };
      const onLeave = () => {
        el.classList.remove('is-hovered');
        updateTooltip('');
      };
      const onSelect = () => {
        selectMarma(meta.marma_id).catch((err) => showAlert(alertBox, err.message));
      };

      el.addEventListener('mouseenter', onEnter);
      el.addEventListener('mousemove', onMove);
      el.addEventListener('mouseleave', onLeave);
      el.addEventListener('focus', () => el.classList.add('is-hovered'));
      el.addEventListener('blur', () => el.classList.remove('is-hovered'));
      el.addEventListener('click', onSelect);
      el.addEventListener('keydown', (evt) => {
        if (evt.key === 'Enter' || evt.key === ' ') {
          evt.preventDefault();
          onSelect();
        }
      });
    }

    async function renderSvgView() {
      if (!svgContainer) return;
      const svgPath = ALLOWED_VIEWS[currentView] || ALLOWED_VIEWS.front;
      const resp = await fetch(AppPaths.frontendUrl(svgPath), { credentials: 'same-origin' });
      if (!resp.ok) {
        throw new Error(`Unable to load SVG diagram (${currentView}).`);
      }

      const svgText = await resp.text();
      const parser = new DOMParser();
      const doc = parser.parseFromString(svgText, 'image/svg+xml');
      const parsedSvg = doc.querySelector('svg');
      if (!parsedSvg) {
        throw new Error('Invalid SVG illustration format.');
      }

      sanitizeSvgElement(parsedSvg);
      clearChildren(svgContainer);
      const importedSvg = document.importNode(parsedSvg, true);
      svgContainer.appendChild(importedSvg);

      let hotspotsLayer = importedSvg.querySelector('#marma-hotspots-layer');
      if (!hotspotsLayer) {
        hotspotsLayer = document.createElementNS(SVG_NS, 'g');
        hotspotsLayer.id = 'marma-hotspots-layer';
        importedSvg.appendChild(hotspotsLayer);
      }

      const viewHotspots = currentHotspots.filter((h) => h.view_type === currentView);

      if (emptyOverlay) {
        emptyOverlay.classList.toggle('d-none', viewHotspots.length > 0);
      }

      viewHotspots.forEach((h) => {
        // Bind to existing named SVG element if present, otherwise draw from DB coordinates
        let targetEl = h.svg_element_id ? importedSvg.getElementById(h.svg_element_id) : null;
        if (!targetEl) {
          targetEl = importedSvg.querySelector(`[data-hotspot-uid="${CSS.escape(h.hotspot_uid)}"]`);
        }
        if (!targetEl) {
          targetEl = createHotspotSvgNode(h);
          if (targetEl) {
            hotspotsLayer.appendChild(targetEl);
          }
        }
        if (targetEl) {
          bindHotspotInteraction(targetEl, h);
        }
      });
    }

    function renderMarmaList() {
      if (!listContainer) return;
      clearChildren(listContainer);

      if (currentMarmas.length === 0) {
        listContainer.appendChild(createEl('div', 'p-3 text-muted small', 'No Marmas match the current filter.'));
        return;
      }

      currentMarmas.forEach((m) => {
        const item = createEl('button', 'list-group-item list-group-item-action d-flex justify-content-between align-items-center');
        item.type = 'button';
        if (selectedMarmaId && Number(selectedMarmaId) === Number(m.id)) {
          item.classList.add('active');
        }

        const labelWrap = createEl('div', 'text-start');
        labelWrap.appendChild(createEl('div', 'fw-semibold', m.name_translit));
        labelWrap.appendChild(createEl('small', 'sanskrit-heading d-block', m.name_sa));
        item.appendChild(labelWrap);

        item.appendChild(createEl('span', 'badge badge-marma', m.region_name_en));
        item.addEventListener('click', () => {
          selectMarma(m.id).catch((err) => showAlert(alertBox, err.message));
        });
        listContainer.appendChild(item);
      });
    }

    async function selectMarma(marmaId) {
      selectedMarmaId = Number(marmaId);

      if (svgContainer) {
        svgContainer.querySelectorAll('.marma-hotspot').forEach((el) => {
          const idAttr = Number(el.getAttribute('data-marma-id'));
          el.classList.toggle('is-selected', idAttr === selectedMarmaId);
        });
      }
      renderMarmaList();

      const data = await apiRequest(`api/get-marma.php?id=${encodeURIComponent(selectedMarmaId)}`);
      const m = data.marma;
      if (!detailPanel) return;

      clearChildren(detailPanel);

      const header = createEl('div', 'd-flex justify-content-between align-items-start gap-2 mb-2');
      const titleBox = createEl('div');
      titleBox.appendChild(createEl('h2', 'h4 sanskrit-heading mb-0', m.name_sa));
      titleBox.appendChild(createEl('div', 'fw-semibold text-success-emphasis', m.name_translit + (m.name_en ? ` (${m.name_en})` : '')));
      header.appendChild(titleBox);
      header.appendChild(createEl('span', 'badge badge-accent', m.region_name_en));
      detailPanel.appendChild(header);

      const badges = createEl('div', 'd-flex flex-wrap gap-2 mb-3');
      if (m.classification_type) badges.appendChild(createEl('span', 'badge badge-marma', m.classification_type));
      if (m.prognosis_type) badges.appendChild(createEl('span', 'badge text-bg-secondary', m.prognosis_type));
      if (m.pramana) badges.appendChild(createEl('span', 'badge text-bg-light border text-dark', `Pramana: ${m.pramana}`));
      detailPanel.appendChild(badges);

      detailPanel.appendChild(createEl('h3', 'h6 text-muted mb-1', 'Anatomical Location'));
      detailPanel.appendChild(createEl('p', 'small mb-3', m.anatomical_location));

      if (m.clinical_significance) {
        detailPanel.appendChild(createEl('h3', 'h6 text-muted mb-1', 'Clinical Significance'));
        detailPanel.appendChild(createEl('p', 'small mb-3', m.clinical_significance));
      }

      const fullLink = createEl('a', 'btn btn-sm btn-outline-marma mb-3', 'Open Full Marma Study Page');
      fullLink.href = AppPaths.frontendUrl(`pages/marma-details.html?id=${encodeURIComponent(m.id)}`);
      detailPanel.appendChild(fullLink);

      detailPanel.appendChild(createEl('hr'));
      detailPanel.appendChild(createEl('h3', 'h6 text-uppercase text-muted mb-2', 'Shlokas & Pronunciation Audio'));

      if (!data.shlokas || data.shlokas.length === 0) {
        detailPanel.appendChild(createEl('p', 'small text-muted mb-0', 'No verified shloka attached to this Marma yet.'));
      } else {
        data.shlokas.forEach((shloka) => {
          detailPanel.appendChild(window.MarmaAudio.createShlokaCard(shloka));
        });
      }
    }

    async function loadRegions() {
      const data = await apiRequest('api/get-regions.php');
      if (!regionFilter) return;
      clearChildren(regionFilter);
      const allOpt = createEl('option', '', 'All Regions');
      allOpt.value = '';
      regionFilter.appendChild(allOpt);
      data.regions.forEach((r) => {
        const opt = createEl('option', '', `${r.name_en}${r.name_sa ? ' (' + r.name_sa + ')' : ''}`);
        opt.value = String(r.id);
        regionFilter.appendChild(opt);
      });
    }

    async function refreshAnatomyData() {
      const params = new URLSearchParams();
      if (regionFilter && regionFilter.value !== '') {
        params.set('region_id', regionFilter.value);
      }
      if (searchInput && searchInput.value.trim() !== '') {
        params.set('search', searchInput.value.trim());
      }
      const data = await apiRequest(`api/get-marma.php?${params.toString()}`);
      currentMarmas = data.marmas || [];
      currentHotspots = data.hotspots || [];
      renderMarmaList();
      await renderSvgView();
    }

    document.querySelectorAll('[data-view-switch]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const nextView = btn.getAttribute('data-view-switch');
        if (!ALLOWED_VIEWS[nextView]) return;
        currentView = nextView;
        document.querySelectorAll('[data-view-switch]').forEach((b) => {
          b.classList.toggle('btn-marma', b === btn);
          b.classList.toggle('btn-outline-marma', b !== btn);
        });
        try {
          await renderSvgView();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    });

    if (regionFilter) {
      regionFilter.addEventListener('change', () => {
        refreshAnatomyData().catch((err) => showAlert(alertBox, err.message));
      });
    }

    if (searchInput) {
      let timer = null;
      searchInput.addEventListener('input', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
          refreshAnatomyData().catch((err) => showAlert(alertBox, err.message));
        }, 250);
      });
    }

    try {
      await loadRegions();
      await refreshAnatomyData();
    } catch (err) {
      showAlert(alertBox, err.message);
    }
  });
})(window, document);
