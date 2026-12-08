/* AyurLearn Module 2 (Asthi Sankhya) — Standardized 8-Section Helper */
(function (window) {
  'use strict';

  function renderAsthiStandardSections() {
    var t2 = TOPICS_DATA.find(function (t) { return t.id === 'topic-2'; });
    if (!t2 || !t2.acharyasDetail) return;

    var coreKeys = ['charaka', 'ashtanga_hridaya', 'sushruta'];
    var coreAcharyas = coreKeys.map(function (k) { return t2.acharyasDetail[k]; }).filter(Boolean);

    // 2. Shloka
    var shlokaHost = document.getElementById('topic2ShlokaPane');
    if (shlokaHost) {
      shlokaHost.innerHTML = coreAcharyas.map(function (d) {
        return (
          '<div class="shloka-card" style="margin-bottom:14px;">' +
          '  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">' +
          '    <span class="badge badge-maroon">' + escapeHtml(d.name || d.acharya) + ' — ' + d.count + ' Asthi</span>' +
          '    <span class="badge badge-saffron">' + escapeHtml(d.ref || '') + '</span>' +
          '  </div>' +
          '  <div class="shloka-sanskrit">' + escapeHtml((d.shlokaLines || []).join(' ')) + '</div>' +
          '  <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap;">' +
          '    <button type="button" class="btn btn-secondary" style="font-size:0.8rem;" onclick="navigate(\'topic-2-detail/' + escapeHtml(d.id) + '\')">Open Full Acharya Study View →</button>' +
          '  </div>' +
          '</div>'
        );
      }).join('');
    }

    // 3. Simple Meaning
    var meaningHost = document.getElementById('topic2MeaningPane');
    if (meaningHost) {
      meaningHost.innerHTML = coreAcharyas.map(function (d) {
        var wordBadges = (d.words || []).map(function (w) {
          return '<div style="padding:6px 10px; border:1px solid rgba(200,159,88,0.45); border-radius:6px; background:#fffdf7; font-size:0.84rem;"><b>' + escapeHtml(w.sa) + '</b>: ' + escapeHtml(w.en) + '</div>';
        }).join('');
        return (
          '<div class="card" style="padding:18px; margin-bottom:14px;">' +
          '  <h4 style="margin:0 0 6px; color:var(--maroon);">' + escapeHtml(d.name || d.acharya) + ' (' + d.count + ' Asthi)</h4>' +
          '  <p style="font-size:0.88rem; font-style:italic; color:var(--saffron); margin:0 0 8px;">' + escapeHtml(d.phonetic || '') + '</p>' +
          '  <p style="font-size:0.94rem; color:var(--ink-primary); margin:0 0 10px;"><b>Simple Meaning:</b> ' + escapeHtml(d.meaning || d.connectedMeaning || '') + '</p>' +
          (wordBadges ? '<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:8px;">' + wordBadges + '</div>' : '') +
          '</div>'
        );
      }).join('');
    }

    // 5. Important Points (Numerical Bone-Count Breakdown with expandable details)
    var pointsHost = document.getElementById('topic2PointsPane');
    if (pointsHost) {
      pointsHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="margin:0 0 10px; color:var(--maroon);">Numerical Bone-Count Comparison</h3>' +
        '  <table class="ayur-table" style="margin-bottom:14px;">' +
        '    <thead><tr><th>Acharya</th><th>Total Asthi</th><th>Tradition</th><th>Reference</th></tr></thead>' +
        '    <tbody>' +
        Object.keys(t2.acharyasDetail).map(function (k) {
          var a = t2.acharyasDetail[k];
          return '<tr><td><b>' + escapeHtml(a.name || a.acharya) + '</b></td><td>' + a.count + '</td><td>' + escapeHtml(a.tradition || '-') + '</td><td>' + escapeHtml(a.ref || '-') + '</td></tr>';
        }).join('') +
        '    </tbody>' +
        '  </table>' +
        coreAcharyas.map(function (d) {
          var rd = d.regionalDivisions || {};
          var summary = Object.keys(rd).map(function (rk) {
            var item = rd[rk];
            return '<li><b>' + escapeHtml(item.label || rk) + ':</b> ' + escapeHtml(String(item.count || '')) + ' — ' + escapeHtml(item.description || '') + '</li>';
          }).join('');
          return (
            '<details style="margin-bottom:8px; padding:10px 12px; border:1px solid var(--gold-border); border-radius:8px; background:#fffdf7;">' +
            '  <summary style="cursor:pointer; font-weight:700; color:var(--maroon);">' + escapeHtml(d.name || d.acharya) + ' Regional Breakdown (' + d.count + ' Asthi)</summary>' +
            '  <ul style="font-size:0.86rem; margin:8px 0 0; padding-left:18px;">' + summary + '</ul>' +
            '</details>'
          );
        }).join('') +
        '</div>';
    }

    // 6. Quick Revision
    var revHost = document.getElementById('topic2RevisionPane');
    if (revHost) {
      revHost.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="margin:0 0 10px; color:var(--maroon);">Quick Revision — Seven Acharyas</h3>' +
        '  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px;">' +
        '    <div style="padding:12px; border-left:4px solid #1b5e3a; background:#f0fdf4; border-radius:6px;"><b>360 Asthi (Medical):</b><br>Charaka, Ashtanga Hridaya, Ashtanga Sangraha, Kashyapa, Bhela</div>' +
        '    <div style="padding:12px; border-left:4px solid #92400e; background:#fffbeb; border-radius:6px;"><b>300 Asthi (Surgical):</b><br>Sushruta Samhita (Shalya Tantra), Bhavaprakasha</div>' +
        '  </div>' +
        '  <div style="margin-top:12px; display:grid; gap:8px;">' +
        coreAcharyas.map(function (d) {
          return '<div style="padding:8px 12px; border:1px solid rgba(200,159,88,0.45); border-radius:6px; background:#fffdf7; font-size:0.88rem;"><b>' + escapeHtml(d.name || d.acharya) + ' (' + d.count + '):</b> ' + escapeHtml(d.recallCue || d.meaning || '') + '</div>';
        }).join('') +
        '  </div>' +
        '</div>';
    }

    // 7. Practice Quiz
    var quizHost = document.getElementById('topic2QuizPane');
    if (quizHost) {
      var score = state.progress['topic-2_score'] || 0;
      quizHost.innerHTML =
        '<div class="card" style="padding:24px; text-align:center;">' +
        '  <h3 style="color:var(--maroon); margin:0 0 8px;">Asthi Sankhya Practice Quiz</h3>' +
        '  <p style="font-size:0.9rem; color:var(--ink-secondary); margin:0 0 14px;">Test your osteology recall with 10 BAMS exam-oriented questions. Best score: <b>' + score + '%</b></p>' +
        '  <button type="button" class="btn btn-primary" onclick="navigate(\'topic-2-quiz\')">Start Asthi Practice Quiz →</button>' +
        '</div>';
    }
  }

  window.renderAsthiStandardSections = renderAsthiStandardSections;
})(window);
