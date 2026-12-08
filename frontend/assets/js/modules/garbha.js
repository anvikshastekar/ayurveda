/* AyurLearn Module 1 (Garbha Sharira) — Standardized 8-Section Helper */
(function (window) {
  'use strict';

  function renderGarbhaStandardSections() {
    var t1 = TOPICS_DATA.find(function (t) { return t.id === 'topic-1'; });
    if (!t1 || !Array.isArray(t1.slokas)) return;

    // 1. Introduction
    var introHost = document.getElementById('topic1IntroPane');
    if (introHost) {
      var objs = (t1.learningObjectives || []).map(function (o) {
        return '<li>' + escapeHtml(o) + '</li>';
      }).join('');
      introHost.innerHTML =
        '<div class="card" style="padding:22px;">' +
        '  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px; align-items:center;">' +
        '    <div>' +
        '      <span class="badge badge-maroon" style="margin-bottom:8px; display:inline-block;">Introduction</span>' +
        '      <h3 style="margin:0 0 8px; color:var(--maroon);">Garbha Sharira</h3>' +
        '      <p style="font-size:0.92rem; color:var(--ink-secondary); line-height:1.6;">' + escapeHtml(t1.description || '') + '</p>' +
        '      <ul style="font-size:0.88rem; color:var(--ink-primary); padding-left:18px; line-height:1.65; margin:10px 0 0;">' + objs + '</ul>' +
        '    </div>' +
        '    <div style="text-align:center;">' +
        '      <img src="assets/images/ayurvedic_garbha_formation.jpg" alt="Garbha Sharira Illustration" style="width:100%; max-width:340px; border-radius:10px; border:1px solid var(--gold-border);">' +
        '    </div>' +
        '  </div>' +
        '</div>';
    }

    // 2. Shloka (all 5 verses with pronunciation controls)
    var shlokaHost = document.getElementById('topic1ShlokaPane');
    if (shlokaHost) {
      shlokaHost.innerHTML = t1.slokas.map(function (s, idx) {
        var wordsHtml = (typeof formatShlokaLinesWithSpans === 'function')
          ? formatShlokaLinesWithSpans(s.lines || [], s.id)
          : escapeHtml((s.lines || []).join(' '));
        return (
          '<div class="shloka-card" style="margin-bottom:14px;">' +
          '  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">' +
          '    <span class="badge badge-maroon">' + (idx + 1) + '. ' + escapeHtml(s.topic) + '</span>' +
          '    <span class="badge badge-saffron">' + escapeHtml(s.ref) + '</span>' +
          '  </div>' +
          '  <div class="shloka-sanskrit" id="sec-shloka-' + escapeHtml(s.id) + '">' + wordsHtml + '</div>' +
          '  <div class="audio-action-row" style="margin-top:10px;">' +
          '    <button type="button" class="btn-recite" onclick="reciteShloka(\'' + escapeHtml(s.id) + '\')">Listen (Browser Speech · Unverified)</button>' +
          '    <button type="button" class="btn-pause" onclick="stopSpeech()">Stop</button>' +
          '  </div>' +
          '</div>'
        );
      }).join('');
    }

    // 3. Simple Meaning (transliteration + word meanings + connected meaning)
    var meaningHost = document.getElementById('topic1MeaningPane');
    if (meaningHost) {
      meaningHost.innerHTML = t1.slokas.map(function (s) {
        var wordBadges = (s.words || []).map(function (w) {
          return '<div style="padding:6px 10px; border:1px solid rgba(200,159,88,0.45); border-radius:6px; background:#fffdf7; font-size:0.84rem;"><b>' + escapeHtml(w.sa) + '</b>: ' + escapeHtml(w.en) + '</div>';
        }).join('');
        return (
          '<div class="card" style="padding:18px; margin-bottom:14px;">' +
          '  <h4 style="margin:0 0 6px; color:var(--maroon);">' + escapeHtml(s.topic) + ' (' + escapeHtml(s.ref) + ')</h4>' +
          '  <p style="font-size:0.88rem; font-style:italic; color:var(--saffron); margin:0 0 8px;">' + escapeHtml((s.phoneticLines || []).join(' ')) + '</p>' +
          '  <p style="font-size:0.94rem; color:var(--ink-primary); margin:0 0 10px;"><b>Simple Meaning:</b> ' + escapeHtml(s.connectedMeaning || '') + '</p>' +
          '  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:8px;">' + wordBadges + '</div>' +
          '</div>'
        );
      }).join('');
    }

    // 5. Important Points
    var pointsHost = document.getElementById('topic1PointsPane');
    if (pointsHost) {
      pointsHost.innerHTML = t1.slokas.map(function (s) {
        var pts = (s.examPoints || []).map(function (p) { return '<li>' + escapeHtml(p) + '</li>'; }).join('');
        var terms = (s.terminology || []).map(function (tm) {
          return '<li><b>' + escapeHtml(tm.term) + ':</b> ' + escapeHtml(tm.desc) + '</li>';
        }).join('');
        return (
          '<div class="card" style="padding:18px; margin-bottom:14px;">' +
          '  <h4 style="margin:0 0 8px; color:var(--maroon);">' + escapeHtml(s.topic) + '</h4>' +
          (pts ? '<ul style="font-size:0.88rem; padding-left:18px; margin:0 0 8px;">' + pts + '</ul>' : '') +
          (terms ? '<ul style="font-size:0.86rem; color:var(--ink-secondary); padding-left:18px; margin:0;">' + terms + '</ul>' : '') +
          '</div>'
        );
      }).join('');
    }

    // 6. Quick Revision
    var revHost = document.getElementById('topic1RevisionPane');
    if (revHost) {
      revHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="margin:0 0 12px; color:var(--maroon);">Quick Revision — Garbha Sharira</h3>' +
        t1.slokas.map(function (s, idx) {
          return (
            '<div style="padding:10px 12px; border-left:3px solid var(--maroon); background:#fffdf7; border-radius:6px; margin-bottom:10px;">' +
            '  <div style="font-weight:700; font-size:0.9rem; color:var(--maroon);">' + (idx + 1) + '. ' + escapeHtml(s.topic) + ' (' + escapeHtml(s.ref) + ')</div>' +
            '  <div style="font-size:0.92rem; font-family:var(--font-devanagari); margin:4px 0;">' + escapeHtml(s.recallCue || '') + '</div>' +
            '  <div style="font-size:0.85rem; color:var(--ink-secondary);">' + escapeHtml(s.connectedMeaning || '') + '</div>' +
            '</div>'
          );
        }).join('') +
        '</div>';
    }

    // 7. Practice Quiz
    var quizHost = document.getElementById('topic1QuizPane');
    if (quizHost) {
      var score = state.progress['topic-1_score'] || 0;
      quizHost.innerHTML =
        '<div class="card" style="padding:24px; text-align:center;">' +
        '  <h3 style="color:var(--maroon); margin:0 0 8px;">Garbha Sharira Practice Quiz</h3>' +
        '  <p style="font-size:0.9rem; color:var(--ink-secondary); margin:0 0 14px;">Test your understanding with 10 BAMS exam-oriented multiple choice questions. Best score: <b>' + score + '%</b></p>' +
        '  <button type="button" class="btn btn-primary" onclick="navigate(\'topic-1-quiz\')">Start Garbha Practice Quiz →</button>' +
        '</div>';
    }
  }

  window.renderGarbhaStandardSections = renderGarbhaStandardSections;
})(window);
