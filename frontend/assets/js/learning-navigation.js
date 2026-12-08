/* AyurLearn Standardized 8-Section Learning Navigation Controller */
(function (window) {
  'use strict';

  var LEARNING_SECTIONS = [
    { key: 'intro', label: 'Introduction', num: 1 },
    { key: 'shloka', label: 'Shloka', num: 2 },
    { key: 'meaning', label: 'Simple Meaning', num: 3 },
    { key: 'visualization', label: 'Interactive Visualization', num: 4 },
    { key: 'points', label: 'Important Points', num: 5 },
    { key: 'revision', label: 'Quick Revision', num: 6 },
    { key: 'quiz', label: 'Practice Quiz', num: 7 },
    { key: 'notes', label: 'Personal Notes', num: 8 }
  ];

  var moduleSectionState = {};

  function resetLearningNavigationState() {
    moduleSectionState = {};
  }

  function isValidLearningSection(key) {
    for (var i = 0; i < LEARNING_SECTIONS.length; i++) {
      if (LEARNING_SECTIONS[i].key === key) return true;
    }
    return false;
  }

  function getLearningSectionMeta(key) {
    for (var i = 0; i < LEARNING_SECTIONS.length; i++) {
      if (LEARNING_SECTIONS[i].key === key) return LEARNING_SECTIONS[i];
    }
    return LEARNING_SECTIONS[0];
  }

  function getActiveModuleSection(topicId) {
    return moduleSectionState[topicId] || 'intro';
  }

  function openTopicAtSection(topicId, sectionKey) {
    if (state.role !== 'admin') {
      var allowed = TOPICS_DATA.some(function (t) { return t.id === topicId; });
      if (!allowed) {
        showToast('Access restricted: this topic is not currently available to you.');
        navigate('dashboard');
        return;
      }
    }
    moduleSectionState[topicId] = getLearningSectionMeta(sectionKey).key;
    saveLastLearningState(topicId, moduleSectionState[topicId]);
    if (window.location.hash === '#' + topicId) {
      setModuleSection(topicId, moduleSectionState[topicId]);
    } else {
      navigate(topicId);
    }
  }

  function setModuleSection(topicId, sectionKey) {
    var meta = getLearningSectionMeta(sectionKey);
    moduleSectionState[topicId] = meta.key;
    saveLastLearningState(topicId, meta.key);

    if (meta.key !== 'shloka' && typeof stopSpeech === 'function' && window.activeRecitation && window.activeRecitation.state !== 'idle') {
      stopSpeech();
    }

    var viewEl = document.getElementById('view-' + topicId) || document.getElementById('view-topic-generic');
    if (viewEl) {
      viewEl.querySelectorAll('[data-section-pane]').forEach(function (pane) {
        var isMatch = pane.getAttribute('data-section-pane') === meta.key;
        pane.style.display = isMatch ? 'block' : 'none';
      });
    }

    renderModuleLearningNav(topicId);

    if (meta.key === 'visualization' && topicId === 'topic-1' && typeof updateGarbhaMindmapArrows === 'function') {
      setTimeout(updateGarbhaMindmapArrows, 40);
    }
    if (meta.key === 'visualization' && topicId === 'topic-3' && typeof ensureMarmaExplorerLoaded === 'function') {
      ensureMarmaExplorerLoaded();
    }
    if (meta.key === 'notes') {
      var numId = topicId.replace('topic-', '');
      if (typeof initCanvas === 'function' && typeof syncCanvasContext === 'function') {
        setTimeout(function () {
          initCanvas(numId);
          syncCanvasContext(numId);
        }, 50);
      }
    }
  }

  function renderModuleLearningNav(topicId) {
    var host = document.getElementById('learningNav-' + topicId) || document.getElementById('learningNav-generic');
    if (!host) return;
    host.textContent = '';

    var topic = TOPICS_DATA.find(function (t) { return t.id === topicId; });
    var curKey = getActiveModuleSection(topicId);
    var curMeta = getLearningSectionMeta(curKey);
    var curIdx = curMeta.num - 1;
    var stats = topic && typeof getModuleConceptStats === 'function' ? getModuleConceptStats(topic) : { pct: 0, studiedCount: 0, taughtCount: 0 };

    var card = document.createElement('div');
    card.className = 'learning-nav-shell';

    // Top row: Back to Topics + Topic Title + Section Indicator + Progress
    var topRow = document.createElement('div');
    topRow.className = 'learning-nav-top';

    var leftGrp = document.createElement('div');
    leftGrp.style.cssText = 'display:flex; align-items:center; gap:10px; flex-wrap:wrap;';
    var backBtn = document.createElement('button');
    backBtn.type = 'button';
    backBtn.className = 'btn-back';
    backBtn.style.margin = '0';
    backBtn.textContent = '← Back to Topics';
    backBtn.onclick = function () { navigate('dashboard'); };

    var titleEl = document.createElement('span');
    titleEl.className = 'learning-nav-title';
    titleEl.textContent = topic ? topic.title : topicId;
    leftGrp.appendChild(backBtn);
    leftGrp.appendChild(titleEl);

    var rightGrp = document.createElement('div');
    rightGrp.style.cssText = 'display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
    var secBadge = document.createElement('span');
    secBadge.className = 'badge badge-maroon';
    secBadge.textContent = 'Section ' + curMeta.num + ' of ' + LEARNING_SECTIONS.length + ': ' + curMeta.label;
    var progBadge = document.createElement('span');
    progBadge.className = 'badge badge-teal';
    if (stats.mode === 'admin') {
      progBadge.textContent = 'Content Preview';
    } else if (stats.mode === 'faculty') {
      progBadge.textContent = 'Covered: ' + stats.pct + '% (' + stats.completedCount + '/' + stats.totalCount + ')';
    } else {
      progBadge.textContent = 'Progress: ' + stats.pct + '% (' + stats.studiedCount + '/' + stats.taughtCount + ')';
    }
    rightGrp.appendChild(secBadge);
    rightGrp.appendChild(progBadge);

    topRow.appendChild(leftGrp);
    topRow.appendChild(rightGrp);
    card.appendChild(topRow);

    // 8-Section Pill Bar (direct access to any section)
    var pillsRow = document.createElement('div');
    pillsRow.className = 'learning-section-pills';
    pillsRow.setAttribute('role', 'tablist');
    LEARNING_SECTIONS.forEach(function (sec) {
      var b = document.createElement('button');
      b.type = 'button';
      b.role = 'tab';
      b.setAttribute('aria-selected', sec.key === curKey ? 'true' : 'false');
      b.className = 'learning-pill' + (sec.key === curKey ? ' active' : '');
      b.textContent = sec.num + '. ' + sec.label;
      b.onclick = function () { setModuleSection(topicId, sec.key); };
      pillsRow.appendChild(b);
    });
    card.appendChild(pillsRow);

    // Bottom Prev / Next row
    var footerRow = document.createElement('div');
    footerRow.className = 'learning-nav-footer';
    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'btn btn-secondary';
    prevBtn.style.cssText = 'font-size:0.82rem; padding:6px 14px;';
    prevBtn.disabled = curIdx <= 0;
    prevBtn.textContent = curIdx > 0 ? ('← Previous: ' + LEARNING_SECTIONS[curIdx - 1].label) : '← Previous';
    prevBtn.onclick = function () {
      if (curIdx > 0) setModuleSection(topicId, LEARNING_SECTIONS[curIdx - 1].key);
    };

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'btn btn-primary';
    nextBtn.style.cssText = 'font-size:0.82rem; padding:6px 14px;';
    nextBtn.disabled = curIdx >= LEARNING_SECTIONS.length - 1;
    nextBtn.textContent = curIdx < LEARNING_SECTIONS.length - 1 ? ('Next: ' + LEARNING_SECTIONS[curIdx + 1].label + ' →') : 'End of Topic';
    nextBtn.onclick = function () {
      if (curIdx < LEARNING_SECTIONS.length - 1) setModuleSection(topicId, LEARNING_SECTIONS[curIdx + 1].key);
    };

    footerRow.appendChild(prevBtn);
    footerRow.appendChild(nextBtn);
    card.appendChild(footerRow);

    host.appendChild(card);
  }

  window.LEARNING_SECTIONS = LEARNING_SECTIONS;
  window.getLearningSectionMeta = getLearningSectionMeta;
  window.isValidLearningSection = isValidLearningSection;
  window.resetLearningNavigationState = resetLearningNavigationState;
  window.getActiveModuleSection = getActiveModuleSection;
  window.openTopicAtSection = openTopicAtSection;
  window.setModuleSection = setModuleSection;
  window.renderModuleLearningNav = renderModuleLearningNav;
})(window);
