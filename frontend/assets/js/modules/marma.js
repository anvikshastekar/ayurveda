/* AyurLearn Module 3 (Marma Sharira) — Standardized 8-Section Helper & Lazy Iframe Loader */
(function (window) {
  'use strict';

  function ensureMarmaExplorerLoaded() {
    var frame = document.getElementById('marmaExplorerFrame');
    var statusEl = document.getElementById('marmaFrameStatus');
    if (!frame) return;

    if (state.role !== 'admin' && !TOPICS_DATA.some(function (t) { return t.id === 'topic-3'; })) {
      if (statusEl) {
        statusEl.style.display = 'block';
        statusEl.textContent = 'Access restricted: Marma Sharira is not currently assigned or published to your account.';
      }
      return;
    }

    var targetSrc = frame.getAttribute('data-src') || 'marma_explorer.html';
    if (frame.getAttribute('src') !== targetSrc) {
      if (statusEl) {
        statusEl.style.display = 'block';
        statusEl.textContent = 'Loading Interactive Marma Explorer...';
      }
      frame.onload = function () {
        if (statusEl) statusEl.style.display = 'none';
      };
      frame.setAttribute('src', targetSrc);
    }
  }

  function unloadMarmaExplorer() {
    var frame = document.getElementById('marmaExplorerFrame');
    if (frame && frame.getAttribute('src') && frame.getAttribute('src') !== 'about:blank') {
      stopMarmaExplorerAudio();
      frame.setAttribute('src', 'about:blank');
    }
  }

  function stopMarmaExplorerAudio() {
    var frame = document.getElementById('marmaExplorerFrame');
    try {
      if (frame && frame.contentWindow && typeof frame.contentWindow.stopMarmaSpeech === 'function') {
        frame.contentWindow.stopMarmaSpeech();
      }
    } catch (e) { /* ignore cross-frame */ }
  }

  function renderTopic3() {
    var t3 = TOPICS_DATA.find(function (t) { return t.id === 'topic-3'; });
    if (!t3) return;

    // 1. Introduction
    var introHost = document.getElementById('topic3IntroPane');
    if (introHost) {
      var objs = (t3.learningObjectives || []).map(function (o) { return '<li>' + escapeHtml(o) + '</li>'; }).join('');
      introHost.innerHTML =
        '<div class="card" style="padding:22px;">' +
        '  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px; align-items:center;">' +
        '    <div>' +
        '      <span class="badge badge-teal" style="margin-bottom:8px; display:inline-block;">Introduction</span>' +
        '      <h3 style="margin:0 0 8px; color:var(--maroon);">Marma Sharira (107 Vital Points)</h3>' +
        '      <p style="font-size:0.92rem; color:var(--ink-secondary); line-height:1.6;">' + escapeHtml(t3.description || '') + '</p>' +
        '      <ul style="font-size:0.88rem; color:var(--ink-primary); padding-left:18px; line-height:1.65; margin:10px 0 0;">' + objs + '</ul>' +
        '    </div>' +
        '    <div style="text-align:center;">' +
        '      <img src="assets/images/marma_points_chart.jpg" alt="Marma Sharira Chart" style="width:100%; max-width:340px; border-radius:10px; border:1px solid var(--gold-border);">' +
        '    </div>' +
        '  </div>' +
        '</div>';
    }

    var sh = t3.shloka || {};
    // 2. Shloka
    var shlokaHost = document.getElementById('topic3ShlokaPane');
    if (shlokaHost) {
      shlokaHost.innerHTML =
        '<div class="shloka-card">' +
        '  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">' +
        '    <span class="badge badge-maroon">' + escapeHtml(sh.topic || 'Regional Distribution of 107 Marmas') + '</span>' +
        '    <span class="badge badge-saffron">' + escapeHtml(sh.ref || 'Sushruta Samhita, Sharira Sthana 6/5') + '</span>' +
        '  </div>' +
        '  <div class="shloka-sanskrit">' + (sh.lines || []).map(escapeHtml).join('<br>') + '</div>' +
        '  <p style="font-size:0.84rem; color:var(--ink-secondary); margin:10px 0 0;">Interactive word-by-word recitation is also available inside the Marma Explorer ("Regions &amp; shloka" tab).</p>' +
        '</div>';
    }

    // 3. Simple Meaning
    var meaningHost = document.getElementById('topic3MeaningPane');
    if (meaningHost) {
      meaningHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h4 style="margin:0 0 6px; color:var(--maroon);">' + escapeHtml(sh.ref || 'Su. Sha. 6/5') + ' — Simple Meaning</h4>' +
        '  <p style="font-size:0.9rem; font-style:italic; color:var(--saffron); margin:0 0 10px;">' + escapeHtml((sh.phoneticLines || []).join(' ')) + '</p>' +
        '  <p style="font-size:0.95rem; color:var(--ink-primary); line-height:1.65; margin:0;">' + escapeHtml(sh.connectedMeaning || '') + '</p>' +
        '</div>';
    }

    // 5. Important Points (Regional Distribution)
    var pointsHost = document.getElementById('topic3PointsPane');
    if (pointsHost) {
      var regs = t3.regionsSummary || [];
      pointsHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="margin:0 0 10px; color:var(--maroon);">Regional Distribution of 107 Marmas</h3>' +
        '  <table class="ayur-table">' +
        '    <thead><tr><th>Region</th><th>Count</th><th>Classical Breakdown</th></tr></thead>' +
        '    <tbody>' +
        regs.map(function (r) {
          return '<tr><td><b>' + escapeHtml(r.name) + '</b></td><td>' + r.count + '</td><td>' + escapeHtml(r.formula) + '</td></tr>';
        }).join('') +
        '    </tbody>' +
        '  </table>' +
        '</div>';
    }

    // 6. Quick Revision
    var revHost = document.getElementById('topic3RevisionPane');
    if (revHost) {
      var spokes = (t3.mindMap && t3.mindMap.spokes) ? t3.mindMap.spokes : [];
      revHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="margin:0 0 10px; color:var(--maroon);">Quick Revision — Marma Enumeration</h3>' +
        '  <div style="padding:10px 14px; border-left:4px solid var(--maroon); background:#fffdf7; border-radius:6px; margin-bottom:12px; font-family:var(--font-devanagari); font-size:1rem;">' +
        escapeHtml(sh.recallCue || '') +
        '  </div>' +
        '  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:10px;">' +
        spokes.map(function (sp) {
          return '<div style="padding:10px 12px; border:1px solid var(--gold-border); border-radius:8px; background:#fffdf7;"><b>' + escapeHtml(sp.title) + '</b><br><span style="font-size:0.84rem; color:var(--ink-secondary);">' + escapeHtml(sp.sub) + ': <b>' + sp.count + '</b></span></div>';
        }).join('') +
        '  </div>' +
        '</div>';
    }

    // 7. Practice Quiz
    var quizHost = document.getElementById('topic3QuizPane');
    if (quizHost) {
      var score = state.progress['topic-3_score'] || 0;
      quizHost.innerHTML =
        '<div class="card" style="padding:24px; text-align:center;">' +
        '  <h3 style="color:var(--maroon); margin:0 0 8px;">Marma Sharira Practice Quiz</h3>' +
        '  <p style="font-size:0.9rem; color:var(--ink-secondary); margin:0 0 14px;">Test your knowledge of the 107 Marmas with 10 BAMS exam-oriented questions. Best score: <b>' + score + '%</b></p>' +
        '  <button type="button" class="btn btn-primary" onclick="navigate(\'topic-3-quiz\')">Start Marma Practice Quiz →</button>' +
        '</div>';
    }
  }

  window.ensureMarmaExplorerLoaded = ensureMarmaExplorerLoaded;
  window.unloadMarmaExplorer = unloadMarmaExplorer;
  window.stopMarmaExplorerAudio = stopMarmaExplorerAudio;
  window.renderTopic3 = renderTopic3;
})(window);
