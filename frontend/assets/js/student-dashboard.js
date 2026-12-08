/* AyurLearn Student Dashboard — Welcome, Continue Learning, Authorized Topic Cards, Quick Access */
(function (window) {
  'use strict';

  var TOPIC_IMAGES = {
    'topic-1': 'assets/images/garbha_hub.jpg',
    'topic-2': 'assets/images/skeleton_anatomy.png',
    'topic-3': 'assets/images/marma_points_chart.jpg'
  };

  var NEUTRAL_TOPIC_ICON = 'assets/svg/topic-neutral.svg';

  function getTopicCardImage(topicId, topicObj) {
    var obj = topicObj || (Array.isArray(TOPICS_DATA) ? TOPICS_DATA.find(function (t) { return t.id === topicId; }) : null);
    if (obj) {
      var metaImg = obj.thumbnail || obj.image || obj.heroImage || obj.hero_image || obj.image_url || '';
      if (typeof metaImg === 'string') {
        metaImg = metaImg.trim();
        if (metaImg && /^(assets\/|https?:\/\/)/i.test(metaImg)) {
          return metaImg;
        }
      }
    }
    return TOPIC_IMAGES[topicId] || NEUTRAL_TOPIC_ICON;
  }

  function getLastStateStorageKey() {
    if (!state || !state.user || !state.user.id) return null;
    return 'ayurlearn_last_learning_' + String(state.user.id);
  }

  function readStoredLearningPayload() {
    var key = getLastStateStorageKey();
    if (!key) return null;
    try {
      var raw = localStorage.getItem(key);
      if (!raw) return null;
      var parsed = JSON.parse(raw);
      return (parsed && typeof parsed === 'object') ? parsed : null;
    } catch (e) {
      return null;
    }
  }

  function saveLastLearningState(topicId, sectionKey) {
    var key = getLastStateStorageKey();
    if (!key || !topicId) return;
    if (state.role !== 'admin' && Array.isArray(TOPICS_DATA) && !TOPICS_DATA.some(function (t) { return t.id === topicId; })) {
      return;
    }
    try {
      var existing = readStoredLearningPayload() || {};
      var sectionsByTopic = (existing.sectionsByTopic && typeof existing.sectionsByTopic === 'object')
        ? existing.sectionsByTopic
        : {};
      if (existing.topicId && existing.section && !sectionsByTopic[existing.topicId]) {
        sectionsByTopic[existing.topicId] = existing.section;
      }
      var safeSec = (typeof isValidLearningSection === 'function' && isValidLearningSection(sectionKey))
        ? String(sectionKey)
        : String(sectionKey || 'intro');
      sectionsByTopic[String(topicId)] = safeSec;
      var payload = {
        topicId: String(topicId),
        section: safeSec,
        sectionsByTopic: sectionsByTopic,
        updatedAt: Date.now()
      };
      localStorage.setItem(key, JSON.stringify(payload));
    } catch (e) { /* storage optional */ }
  }

  function getLastSectionForTopic(topicId) {
    if (!topicId || !state || !state.user || !Array.isArray(TOPICS_DATA)) return null;
    if (state.role !== 'admin' && !TOPICS_DATA.some(function (t) { return t.id === topicId; })) {
      return null;
    }
    var parsed = readStoredLearningPayload();
    if (!parsed) return null;
    var sec = null;
    if (parsed.sectionsByTopic && typeof parsed.sectionsByTopic === 'object' && parsed.sectionsByTopic[topicId]) {
      sec = parsed.sectionsByTopic[topicId];
    } else if (parsed.topicId === topicId && parsed.section) {
      sec = parsed.section;
    }
    if (!sec) return null;
    if (typeof isValidLearningSection === 'function' && !isValidLearningSection(sec)) return null;
    return sec;
  }

  function getLastLearningState() {
    if (!state || !state.user || !Array.isArray(TOPICS_DATA) || !TOPICS_DATA.length) return null;
    var parsed = readStoredLearningPayload();
    if (parsed && parsed.topicId && TOPICS_DATA.some(function (t) { return t.id === parsed.topicId; })) {
      return {
        topicId: parsed.topicId,
        section: getLastSectionForTopic(parsed.topicId) || parsed.section || 'intro'
      };
    }
    // Fallback to most recently progressed authorized topic (students only)
    if (state.role === 'student') {
      var best = null;
      TOPICS_DATA.forEach(function (t) {
        var st = getModuleConceptStats(t);
        if (st.studiedCount > 0 && !best) {
          best = { topicId: t.id, section: 'intro' };
        }
      });
      return best;
    }
    return null;
  }

  function getModuleConceptStats(topic) {
    var role = (state && state.role) ? state.role : 'student';
    var taught = Array.isArray(topic && topic.taughtConcepts) ? topic.taughtConcepts : [];
    var studied = Array.isArray(topic && topic.studiedConcepts) ? topic.studiedConcepts : [];
    var clickable = Array.isArray(topic && topic.clickableConcepts) ? topic.clickableConcepts : [];

    if (role === 'admin') {
      return {
        mode: 'admin',
        totalCount: 0,
        completedCount: 0,
        taughtCount: taught.length,
        studiedCount: 0,
        pct: 0
      };
    }

    if (role === 'teacher') {
      var availableCount = clickable.length ? clickable.length : taught.length;
      var coveredCount = taught.length;
      var facPct = availableCount ? Math.round((coveredCount / availableCount) * 100) : 0;
      return {
        mode: 'faculty',
        totalCount: availableCount,
        completedCount: coveredCount,
        taughtCount: availableCount,
        studiedCount: coveredCount,
        pct: facPct
      };
    }

    var studiedInTaught = taught.filter(function (k) { return studied.indexOf(k) !== -1; });
    var pct = taught.length ? Math.round((studiedInTaught.length / taught.length) * 100) : 0;
    return {
      mode: 'student',
      totalCount: taught.length,
      completedCount: studiedInTaught.length,
      taughtCount: taught.length,
      studiedCount: studiedInTaught.length,
      pct: pct
    };
  }

  function recordConceptStudied(moduleId, conceptKey) {
    if (!state.user || state.role !== 'student' || !moduleId || !conceptKey) return;
    var t = TOPICS_DATA.find(function (item) { return item.id === moduleId; });
    if (!t) return;
    if (!Array.isArray(t.studiedConcepts)) t.studiedConcepts = [];
    var alreadyRecorded = t.studiedConcepts.indexOf(conceptKey) !== -1;
    if (!alreadyRecorded) {
      t.studiedConcepts.push(conceptKey);
      updateOverallProgress();
    }
    apiFetch('api/concept-progress.php', {
      method: 'POST',
      body: { module_id: moduleId, concept_key: conceptKey }
    }).catch(function () { /* silent background sync */ });
  }

  function renderContinueLearning() {
    var box = document.getElementById('continueLearningCard');
    if (!box) return;
    box.textContent = '';

    var role = (state && state.role) ? state.role : 'student';

    // Administrator: compact Administrative Overview action bar (never student Continue Learning)
    if (role === 'admin') {
      box.style.display = 'block';
      var adminWrap = document.createElement('div');
      adminWrap.className = 'continue-learning-inner';
      adminWrap.style.justifyContent = 'space-between';

      var adminInfo = document.createElement('div');
      adminInfo.style.cssText = 'display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
      var adminTag = document.createElement('span');
      adminTag.className = 'continue-learning-eyebrow';
      adminTag.textContent = 'ADMINISTRATIVE OVERVIEW';
      var adminHint = document.createElement('span');
      adminHint.style.cssText = 'font-size:0.82rem; color:var(--ink-secondary);';
      adminHint.textContent = 'Manage users, topic assignments, cohort progress, and educational content.';
      adminInfo.appendChild(adminTag);
      adminInfo.appendChild(adminHint);

      var adminBtns = document.createElement('div');
      adminBtns.style.cssText = 'display:flex; align-items:center; gap:6px; flex-wrap:wrap;';
      [
        { label: 'Manage Users', fn: function () { navigate('roles'); if (typeof setAdminTab === 'function') setAdminTab('users'); } },
        { label: 'Assignments', fn: function () { navigate('roles'); if (typeof setAdminTab === 'function') setAdminTab('assign'); } },
        { label: 'Manage Topics', fn: function () { navigate('roles'); if (typeof setAdminTab === 'function') setAdminTab('progress'); } },
        { label: 'Content Studio', fn: function () { navigate('studio'); } }
      ].forEach(function (item) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-secondary';
        btn.style.cssText = 'font-size:0.76rem; padding:4px 10px; height:28px;';
        btn.textContent = item.label;
        btn.onclick = item.fn;
        adminBtns.appendChild(btn);
      });

      adminWrap.appendChild(adminInfo);
      adminWrap.appendChild(adminBtns);
      box.appendChild(adminWrap);
      return;
    }

    if (!TOPICS_DATA.length) {
      box.style.display = 'none';
      return;
    }
    box.style.display = 'block';

    var last = getLastLearningState();
    var topic = last
      ? TOPICS_DATA.find(function (t) { return t.id === last.topicId; })
      : TOPICS_DATA[0];
    if (!topic) topic = TOPICS_DATA[0];

    var secKey = (last && last.section) ? last.section : 'intro';
    var secMeta = (typeof getLearningSectionMeta === 'function') ? getLearningSectionMeta(secKey) : { label: 'Introduction' };
    var stats = getModuleConceptStats(topic);
    var isNew = !last || (stats.studiedCount === 0 && !(state.progress[topic.id + '_score'] > 0));

    var wrap = document.createElement('div');
    wrap.className = 'continue-learning-inner';

    var img = document.createElement('img');
    img.src = getTopicCardImage(topic.id, topic);
    img.alt = topic.title;
    img.className = 'continue-learning-img';

    var info = document.createElement('div');
    info.style.cssText = 'flex:1; min-width:160px; display:flex; align-items:center; flex-wrap:wrap; gap:8px 14px;';

    var textGroup = document.createElement('div');
    textGroup.style.minWidth = '140px';

    var tag = document.createElement('div');
    tag.className = 'continue-learning-eyebrow';
    tag.textContent = role === 'teacher'
      ? ('FACULTY TEACHING · ' + secMeta.label.toUpperCase())
      : (isNew ? 'START YOUR STUDY' : ('CONTINUE LEARNING · ' + secMeta.label.toUpperCase()));

    var title = document.createElement('h3');
    title.className = 'continue-learning-title';
    title.textContent = topic.title;

    textGroup.appendChild(tag);
    textGroup.appendChild(title);

    var progRow = document.createElement('div');
    progRow.style.cssText = 'display:flex; align-items:center; gap:8px; flex:1; max-width:240px; min-width:130px;';
    var pBar = document.createElement('div');
    pBar.className = 'module-progress-bar';
    pBar.style.cssText = 'flex:1; height:5px; margin:0;';
    var pFill = document.createElement('div');
    pFill.className = 'module-progress-fill';
    pFill.style.width = stats.pct + '%';
    pBar.appendChild(pFill);
    var pTxt = document.createElement('span');
    pTxt.style.cssText = 'font-size:0.74rem; font-weight:700; color:var(--maroon); white-space:nowrap;';
    pTxt.textContent = stats.pct + '% (' + stats.studiedCount + '/' + stats.taughtCount + ')';
    progRow.appendChild(pBar);
    progRow.appendChild(pTxt);

    info.appendChild(textGroup);
    info.appendChild(progRow);

    var cta = document.createElement('button');
    cta.type = 'button';
    cta.className = 'btn btn-primary';
    cta.style.cssText = 'white-space:nowrap; height:28px; padding:0 14px; font-size:0.78rem;';
    cta.textContent = role === 'teacher'
      ? 'Start Teaching →'
      : (isNew ? 'Start →' : 'Continue →');
    cta.onclick = function () {
      if (typeof openTopicAtSection === 'function') {
        openTopicAtSection(topic.id, secKey);
      } else {
        navigate(topic.id);
      }
    };

    wrap.appendChild(img);
    wrap.appendChild(info);
    wrap.appendChild(cta);
    box.appendChild(wrap);
  }

  function renderQuickAccess() {
    var wrap = document.getElementById('studentQuickAccess');
    if (!wrap) return;
    wrap.textContent = '';

    if (!TOPICS_DATA.length || (state && state.role !== 'student')) {
      wrap.style.display = 'none';
      return;
    }
    wrap.style.display = 'flex';

    [
      { label: 'Quick Revision', onClick: function () { openTopicQuickAction('revision'); } },
      { label: 'Practice Quiz', onClick: function () { openTopicQuickAction('quiz'); } },
      { label: 'My Notes', onClick: function () { openMyNotes(); } },
      { label: 'My Progress', onClick: function () { navigate('roles'); } }
    ].forEach(function (btnDef) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn btn-secondary';
      b.style.cssText = 'font-size:0.84rem; padding:7px 14px;';
      b.textContent = btnDef.label;
      b.onclick = btnDef.onClick;
      wrap.appendChild(b);
    });
  }

  function bindDashboardFilters() {
    var searchEl = document.getElementById('topicSearchInput');
    var filterEl = document.getElementById('topicProgressFilter');
    if (searchEl && !searchEl.dataset.bound) {
      searchEl.dataset.bound = '1';
      searchEl.addEventListener('input', function () { renderDashboard(); });
    }
    if (filterEl && !filterEl.dataset.bound) {
      filterEl.dataset.bound = '1';
      filterEl.addEventListener('change', function () { renderDashboard(); });
    }
  }

  function renderDashboard() {
    var grid = document.getElementById('modulesGrid');
    if (!grid) return;

    bindDashboardFilters();
    renderContinueLearning();
    renderQuickAccess();

    var role = (state && state.role) ? state.role : 'student';
    var countBadge = document.getElementById('dashboardTopicCountBadge');
    if (countBadge) {
      countBadge.textContent = TOPICS_DATA.length + (TOPICS_DATA.length === 1 ? ' Topic' : ' Topics');
    }

    var headingEl = document.getElementById('dashboardTopicsHeading');
    if (headingEl) {
      headingEl.textContent = role === 'admin'
        ? 'Learning Content Preview'
        : (role === 'teacher' ? 'My Teaching Topics' : 'My Learning Topics');
    }

    var progWrap = document.getElementById('dashboardOverallProgWrap');
    var progLabel = document.getElementById('overallProgressLabel');
    var filterEl = document.getElementById('topicProgressFilter');
    if (progWrap) progWrap.style.display = (role === 'admin') ? 'none' : 'flex';
    if (filterEl) filterEl.style.display = (role === 'admin') ? 'none' : '';
    if (progLabel) {
      progLabel.textContent = role === 'teacher' ? 'Concepts Covered' : 'Overall Progress';
    }

    if (!TOPICS_DATA.length) {
      var emptyTitle = role === 'teacher'
        ? 'No Topics Assigned Yet'
        : 'No Learning Topics Available';
      var emptyDesc = role === 'teacher'
        ? 'An Administrator must assign one or more curriculum modules to your faculty account before they appear here.'
        : 'No learning topics are available yet. Please contact your faculty.';
      grid.innerHTML =
        '<div class="card" style="grid-column:1 / -1; text-align:center; padding:24px;">' +
        '  <h3 style="color:var(--maroon); margin-bottom:6px;">' + escapeHtml(emptyTitle) + '</h3>' +
        '  <p style="color:var(--ink-secondary); max-width:56ch; margin:0 auto;">' + escapeHtml(emptyDesc) + '</p>' +
        '</div>';
      updateOverallProgress();
      return;
    }

    var searchEl = document.getElementById('topicSearchInput');
    var query = searchEl ? String(searchEl.value || '').trim().toLowerCase() : '';
    var filterVal = (filterEl && role !== 'admin') ? String(filterEl.value || 'all') : 'all';

    var indexedTopics = TOPICS_DATA.map(function (t, idx) {
      var stats = getModuleConceptStats(t);
      return { topic: t, num: idx + 1, stats: stats };
    }).filter(function (item) {
      var t = item.topic;
      var numStr = (item.num < 10 ? '0' : '') + item.num;
      if (query) {
        var hay = (numStr + ' ' + item.num + ' ' + (t.title || '') + ' ' + (t.subtitle || '') + ' ' + (t.id || '')).toLowerCase();
        if (hay.indexOf(query) === -1) return false;
      }
      if (filterVal === 'not_started') return item.stats.studiedCount === 0;
      if (filterVal === 'in_progress') return item.stats.studiedCount > 0 && item.stats.pct < 100;
      if (filterVal === 'completed') return item.stats.taughtCount > 0 && item.stats.pct >= 100;
      return true;
    });

    if (!indexedTopics.length) {
      grid.innerHTML =
        '<div class="card" style="grid-column:1 / -1; text-align:center; padding:20px;">' +
        '  <div style="font-weight:700; color:var(--maroon); margin-bottom:4px;">No matching topics found</div>' +
        '  <div style="font-size:0.84rem; color:var(--ink-secondary);">Try clearing the search box or switching the filter to All Topics.</div>' +
        '</div>';
      updateOverallProgress();
      return;
    }

    var html = '';
    indexedTopics.forEach(function (item) {
      var t = item.topic;
      var stats = item.stats;
      var numLabel = (item.num < 10 ? '0' : '') + item.num;
      var lastTopicSec = getLastSectionForTopic(t.id);
      var hasStarted = !!lastTopicSec || stats.completedCount > 0 || (role === 'student' && state.progress[t.id + '_score'] > 0);
      var targetSection = (role === 'student' && lastTopicSec) ? lastTopicSec : 'intro';
      var ctaLabel = role === 'admin'
        ? 'Preview'
        : (role === 'teacher' ? (hasStarted ? 'Resume Teaching' : 'Start Teaching') : (hasStarted ? 'Continue' : 'Start'));
      var tooltipText = t.title + (t.subtitle ? (' — ' + t.subtitle) : '');
      var footerMeta = role === 'admin'
        ? '<span>Module ' + numLabel + '</span><span>Preview</span>'
        : '<span>' + stats.pct + '%</span><span>' + stats.completedCount + '/' + stats.totalCount + '</span>';
      var ariaDesc = 'Topic ' + numLabel + ': ' + t.title + ' (' + ctaLabel + ')';

      html += '<button type="button" class="module-card mod-' + escapeHtml(t.id) + '" title="' + escapeHtml(tooltipText) + '" aria-label="' + escapeHtml(ariaDesc) + '" onclick="openTopicAtSection(\'' + escapeHtml(t.id) + '\', \'' + escapeHtml(targetSection) + '\')">';
      html += '  <div class="module-card-top-row">';
      html += '    <span class="module-card-num">' + numLabel + '</span>';
      html += '    <div class="module-card-thumb-wrap">';
      html += '      <img src="' + escapeHtml(getTopicCardImage(t.id, t)) + '" alt="" class="module-card-thumb">';
      html += '    </div>';
      html += '  </div>';
      html += '  <h3 class="module-title">' + escapeHtml(t.title) + '</h3>';
      html += '  <div class="module-card-footer">';
      if (role !== 'admin') {
        html += '    <div class="module-card-prog-row">' + footerMeta + '</div>';
        html += '    <div class="module-progress-bar" style="height:4px; margin:0;">';
        html += '      <div class="module-progress-fill" style="width:' + stats.pct + '%;"></div>';
        html += '    </div>';
      }
      html += '    <span class="btn btn-primary module-card-cta" aria-hidden="true">';
      html += ctaLabel;
      html += '    </span>';
      html += '  </div>';
      html += '</button>';
    });

    grid.innerHTML = html;
    updateOverallProgress();
  }

  function updateOverallProgress() {
    var role = (state && state.role) ? state.role : 'student';
    var progWrap = document.getElementById('dashboardOverallProgWrap');
    if (role === 'admin') {
      if (progWrap) progWrap.style.display = 'none';
      return;
    }

    var totalCount = 0;
    var completedCount = 0;
    TOPICS_DATA.forEach(function (t) {
      var st = getModuleConceptStats(t);
      totalCount += st.totalCount;
      completedCount += st.completedCount;
    });
    var pct = totalCount > 0 ? Math.round((completedCount / totalCount) * 100) : 0;
    var pFill = document.getElementById('overallProgressBar');
    var pText = document.getElementById('overallProgressText');
    if (pFill) pFill.style.width = pct + '%';
    if (pText) pText.textContent = pct + '% (' + completedCount + '/' + totalCount + ')';
  }

  window.getTopicCardImage = getTopicCardImage;
  window.saveLastLearningState = saveLastLearningState;
  window.getLastSectionForTopic = getLastSectionForTopic;
  window.getLastLearningState = getLastLearningState;
  window.getModuleConceptStats = getModuleConceptStats;
  window.recordConceptStudied = recordConceptStudied;
  window.renderContinueLearning = renderContinueLearning;
  window.renderQuickAccess = renderQuickAccess;
  window.renderDashboard = renderDashboard;
  window.updateOverallProgress = updateOverallProgress;
})(window);
