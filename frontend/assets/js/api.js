/* AyurLearn API Client, State & Escaping Utilities */
    var BACKEND_BASE = '../backend/';
    var TOPICS_DATA = [];
    var SUSHRUTA_DOC_SECTIONS = {};

    var state = {
      user: null,
      role: 'student',
      csrfToken: '',
      currentTopicId: 'topic-1',
      focusedSlokaId: null,
      currentAcharyaId: 'sushruta',
      speechRate: 1.0,
      activeVoice: null,
      selectedMarmaId: null,
      marmaView: 'anterior',
      marmaRegion: 'all',
      marmaSearch: '',
      zoomScale: 1.0,
      progress: {},
      quizState: {
        topicId: null,
        currentIndex: 0,
        userAnswers: [],
        feedback: {},
        questions: [],
        quizMeta: null,
        serverResult: null,
        loading: false,
        isFinished: false
      }
    };

    function escapeHtml(value) {
      if (value === null || value === undefined) return '';
      return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    function apiFetch(endpoint, options) {
      options = options || {};
      var method = (options.method || 'GET').toUpperCase();
      var headers = { 'Accept': 'application/json' };
      var body = options.body;

      if (method !== 'GET' && method !== 'HEAD') {
        if (state.csrfToken) {
          headers['X-CSRF-Token'] = state.csrfToken;
        }
        if (body !== undefined && !(body instanceof FormData)) {
          headers['Content-Type'] = 'application/json; charset=utf-8';
          body = JSON.stringify(body);
        }
      }

      return fetch(BACKEND_BASE + endpoint, {
        method: method,
        headers: headers,
        body: body,
        credentials: 'same-origin'
      }).then(function (resp) {
        var ct = resp.headers.get('Content-Type') || '';
        if (ct.indexOf('application/json') !== -1) {
          return resp.json().then(function (data) {
            if (!resp.ok || (data && data.success === false)) {
              var err = new Error((data && data.error) || ('HTTP ' + resp.status));
              err.status = resp.status;
              throw err;
            }
            return data;
          });
        }
        return resp.text().then(function (txt) {
          if (!resp.ok) throw new Error(txt || ('HTTP ' + resp.status));
          return { success: true, text: txt };
        });
      });
    }
