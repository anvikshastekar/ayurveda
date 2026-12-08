/* AyurLearn Reusable Topic Registry & Generic 8-Section Module Renderer */
(function (window) {
  'use strict';

  var topicRenderers = {};

  function registerTopicRenderer(topicId, renderFn) {
    if (topicId && typeof renderFn === 'function') {
      topicRenderers[String(topicId)] = renderFn;
    }
  }

  function getTopicRenderer(topicId) {
    return topicRenderers[String(topicId)] || null;
  }

  function renderGenericTopic(topicId) {
    var topic = Array.isArray(TOPICS_DATA)
      ? TOPICS_DATA.find(function (t) { return t.id === topicId; })
      : null;

    var introPane = document.getElementById('topicGenericIntroPane');
    var shlokaPane = document.getElementById('topicGenericShlokaPane');
    var meaningPane = document.getElementById('topicGenericMeaningPane');
    var vizPane = document.getElementById('topicGenericVisualizationPane');
    var pointsPane = document.getElementById('topicGenericPointsPane');
    var revisionPane = document.getElementById('topicGenericRevisionPane');
    var quizPane = document.getElementById('topicGenericQuizPane');
    var notesPane = document.getElementById('topicGenericNotesPane');

    if (!topic) {
      if (introPane) {
        introPane.innerHTML = '<div class="card" style="padding:20px;"><p style="margin:0; color:var(--ink-secondary);">Topic content is not available.</p></div>';
      }
      return;
    }

    var safeTitle = escapeHtml(topic.title || 'Ayurveda Topic');
    var safeSub = escapeHtml(topic.subtitle || topic.description || '');
    var safeId = escapeHtml(topic.id);

    if (introPane) {
      introPane.innerHTML =
        '<div class="page-hero-banner" style="padding:20px;">' +
        '  <span class="badge badge-maroon" style="margin-bottom:6px; display:inline-block;">' + escapeHtml(topic.code || 'BAMS Module') + '</span>' +
        '  <h2 style="font-size:1.65rem; color:var(--maroon); margin:4px 0;">' + safeTitle + '</h2>' +
        '  <p style="font-size:0.94rem; color:var(--ink-secondary); margin:4px 0 0 0;">' + safeSub + '</p>' +
        '</div>';
    }

    if (shlokaPane) {
      var shlokas = Array.isArray(topic.slokas) ? topic.slokas : [];
      if (shlokas.length) {
        var sHtml = '';
        shlokas.forEach(function (s) {
          var lines = Array.isArray(s.lines) ? s.lines : [];
          sHtml += '<div class="card" style="padding:18px; margin-bottom:12px;">';
          sHtml += '<div style="font-weight:700; color:var(--maroon); margin-bottom:6px;">' + escapeHtml(s.acharya || s.topic || '') + (s.ref ? (' — ' + escapeHtml(s.ref)) : '') + '</div>';
          sHtml += '<div class="sloka-box">' + lines.map(function (l) { return '<div class="sa">' + escapeHtml(l) + '</div>'; }).join('') + '</div>';
          sHtml += '</div>';
        });
        shlokaPane.innerHTML = sHtml;
      } else {
        shlokaPane.innerHTML = '<div class="card" style="padding:20px;"><h3 style="color:var(--maroon); margin-top:0;">Classical Shloka</h3><p style="color:var(--ink-secondary); margin:0;">Sanskrit shlokas for this topic will appear here once approved and published by faculty.</p></div>';
      }
    }

    if (meaningPane) {
      meaningPane.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="color:var(--maroon); margin-top:0;">Simple Meaning &amp; Conceptual Overview</h3>' +
        '  <p style="color:var(--ink-primary); line-height:1.6; margin:0;">' + safeSub + '</p>' +
        '</div>';
    }

    if (vizPane) {
      var thumb = typeof getTopicCardImage === 'function' ? getTopicCardImage(topic.id, topic) : 'assets/svg/topic-neutral.svg';
      vizPane.innerHTML =
        '<div class="card" style="padding:20px; text-align:center;">' +
        '  <h3 style="color:var(--maroon); margin-top:0;">Interactive Visualization</h3>' +
        '  <img src="' + escapeHtml(thumb) + '" alt="' + safeTitle + '" style="max-width:340px; width:100%; max-height:240px; object-fit:contain; margin:8px auto; display:block;">' +
        '  <p style="font-size:0.86rem; color:var(--ink-secondary); margin:8px 0 0 0;">Visual learning diagram for ' + safeTitle + '.</p>' +
        '</div>';
    }

    if (pointsPane) {
      var pts = Array.isArray(topic.importantPoints) ? topic.importantPoints : [];
      if (pts.length) {
        pointsPane.innerHTML = '<div class="card" style="padding:20px;"><h3 style="color:var(--maroon); margin-top:0;">Important Examination Points</h3><ul style="margin:0; padding-left:18px; line-height:1.65;">' +
          pts.map(function (p) { return '<li>' + escapeHtml(p) + '</li>'; }).join('') +
          '</ul></div>';
      } else {
        pointsPane.innerHTML = '<div class="card" style="padding:20px;"><h3 style="color:var(--maroon); margin-top:0;">Important Points</h3><p style="color:var(--ink-secondary); margin:0;">Key examination points for ' + safeTitle + ' will appear here.</p></div>';
      }
    }

    if (revisionPane) {
      revisionPane.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="color:var(--maroon); margin-top:0;">Quick Revision</h3>' +
        '  <p style="color:var(--ink-secondary); margin:0;">Review ' + safeTitle + ' summary points and proceed to the Practice Quiz.</p>' +
        '</div>';
    }

    if (quizPane) {
      quizPane.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="color:var(--maroon); margin-top:0;">Practice Quiz</h3>' +
        '  <p style="color:var(--ink-secondary); margin-bottom:12px;">Test your understanding of ' + safeTitle + '.</p>' +
        '  <button type="button" class="btn btn-primary" onclick="navigate(\'' + safeId + '-quiz\')">Attempt Topic Quiz →</button>' +
        '</div>';
    }

    if (notesPane) {
      notesPane.innerHTML =
        '<div class="card" style="padding:20px;">' +
        '  <h3 style="color:var(--maroon); margin-top:0;">Personal Notes</h3>' +
        '  <p style="color:var(--ink-secondary); margin:0;">Use this space to record personal study notes for ' + safeTitle + '.</p>' +
        '</div>';
    }
  }

  window.registerTopicRenderer = registerTopicRenderer;
  window.getTopicRenderer = getTopicRenderer;
  window.renderGenericTopic = renderGenericTopic;
})(window);
