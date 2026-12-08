/**
 * Login and Student Registration controller.
 */
(function (window, document) {
  'use strict';

  document.addEventListener('DOMContentLoaded', async () => {
    const page = document.body.getAttribute('data-page');
    if (page !== 'login') return;

    const { AppPaths, apiRequest, initPageShell, showAlert } = window.MarmaApp;
    const alertBox = document.getElementById('authAlerts');

    try {
      const user = await initPageShell({ requireAuth: false });
      if (user) {
        redirectByRole(user.role);
        return;
      }
    } catch (err) {
      showAlert(alertBox, err.message);
    }

    function redirectByRole(role) {
      if (role === 'admin' || role === 'teacher') {
        window.location.href = AppPaths.frontendUrl('pages/admin-dashboard.html');
      } else {
        window.location.href = AppPaths.frontendUrl('pages/student-dashboard.html');
      }
    }

    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
      loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('loginEmail').value.trim();
        const password = document.getElementById('loginPassword').value;

        if (!email || !password) {
          showAlert(alertBox, 'Please enter both email and password.', 'warning');
          return;
        }

        try {
          const data = await apiRequest('auth/login.php', {
            method: 'POST',
            body: { email, password },
          });
          redirectByRole(data.user.role);
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }

    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
      registerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fullName = document.getElementById('regFullName').value.trim();
        const email = document.getElementById('regEmail').value.trim();
        const password = document.getElementById('regPassword').value;
        const confirmPassword = document.getElementById('regConfirmPassword').value;

        if (fullName.length < 2) {
          showAlert(alertBox, 'Please enter your full name.', 'warning');
          return;
        }
        if (password.length < 8) {
          showAlert(alertBox, 'Password must be at least 8 characters long.', 'warning');
          return;
        }
        if (password !== confirmPassword) {
          showAlert(alertBox, 'Passwords do not match.', 'warning');
          return;
        }

        try {
          const data = await apiRequest('auth/register.php', {
            method: 'POST',
            body: { full_name: fullName, email, password },
          });
          showAlert(alertBox, data.message, 'success');
          registerForm.reset();
        } catch (err) {
          showAlert(alertBox, err.message);
        }
      });
    }
  });
})(window, document);


/* AyurLearn SPA Session & Authentication Controller */
    function refreshServerSession() {
      return apiFetch('auth/login.php', { method: 'GET' }).then(function (data) {
        state.csrfToken = data.csrf_token || '';
        state.sessionMeta = data.session_meta || null;
        if (data.authenticated && data.user) {
          state.user = data.user;
          state.role = data.user.role || 'student';
        } else {
          state.user = null;
          state.role = 'student';
        }
        return state.user;
      });
    }

    function applyServerProgress(progressMap) {
      state.progress = {};
      Object.keys(progressMap || {}).forEach(function (mid) {
        var p = progressMap[mid];
        state.progress[mid + '_score'] = p.best_score || 0;
        state.progress[mid + '_last'] = p.last_score || 0;
        state.progress[mid + '_done'] = !!p.is_completed;
      });
    }

    function loadAppDataFromBackend() {
      return Promise.all([
        apiFetch('api/get-modules.php'),
        apiFetch('api/practice-notes.php')
      ]).then(function (results) {
        var modData = results[0];
        var notesData = results[1];

        TOPICS_DATA = modData.modules || [];
        var allowedIds = {};
        TOPICS_DATA.forEach(function (t) { allowedIds[t.id] = true; });
        var navT1 = document.getElementById('navLinkTopic1');
        var navT2 = document.getElementById('navLinkTopic2');
        var navT3 = document.getElementById('navLinkTopic3');
        if (navT1) navT1.style.display = (state.role === 'admin' || allowedIds['topic-1']) ? '' : 'none';
        if (navT2) navT2.style.display = (state.role === 'admin' || allowedIds['topic-2']) ? '' : 'none';
        if (navT3) navT3.style.display = (state.role === 'admin' || allowedIds['topic-3']) ? '' : 'none';

        var t2 = TOPICS_DATA.find(function (t) { return t.id === 'topic-2'; });
        if (t2 && t2.sushrutaDocSections) {
          SUSHRUTA_DOC_SECTIONS = t2.sushrutaDocSections;
        }
        applyServerProgress(modData.progress || {});

        canvasContexts = {};
        (notesData.notes || []).forEach(function (n) {
          canvasContexts[n.context_key] = {
            items: Array.isArray(n.items) ? n.items : [],
            strokes: Array.isArray(n.items) ? n.items.length : 0,
            history: [{ items: Array.isArray(n.items) ? n.items : [], strokes: Array.isArray(n.items) ? n.items.length : 0 }],
            historyIndex: 0,
            tool: 'pen',
            color: '#1b3a2b',
            size: 4,
            canvasHeight: n.canvas_height || 240
          };
        });

        var marmaFrame = document.querySelector('#view-topic-3 iframe');
        if (marmaFrame && marmaFrame.contentWindow && typeof marmaFrame.contentWindow.initExplorerFromBackend === 'function') {
          marmaFrame.contentWindow.initExplorerFromBackend();
        }
      });
    }

    var canvasSaveTimers = {};
    function scheduleCanvasSave(id) {
      if (!state.user) return;
      var s = canvasState[id];
      if (!s || !s.contextKey) return;
      if (canvasSaveTimers[id]) clearTimeout(canvasSaveTimers[id]);
      canvasSaveTimers[id] = setTimeout(function () {
        var moduleId = 'topic-' + id;
        apiFetch('api/practice-notes.php', {
          method: 'POST',
          body: {
            module_id: moduleId,
            context_key: s.contextKey,
            items: s.items || [],
            canvas_height: s.canvasHeight || 240
          }
        }).catch(function () {});
      }, 650);
    }


    function toggleAuthMode() {
      isRegisterMode = !isRegisterMode;
      var lForm = document.getElementById('loginForm');
      var rForm = document.getElementById('registerForm');
      var btn = document.getElementById('toggleAuthModeBtn');
      showAuthFeedback('');
      if (lForm) lForm.style.display = isRegisterMode ? 'none' : 'block';
      if (rForm) rForm.style.display = isRegisterMode ? 'block' : 'none';
      if (btn) btn.textContent = isRegisterMode ? 'Already have an account? Back to Login' : 'New BAMS Student? Create an Account';
    }

    function authPostWithCsrfRetry(endpoint, payload) {
      var ensureToken = state.csrfToken ? Promise.resolve() : refreshServerSession();
      return ensureToken.then(function () {
        return apiFetch(endpoint, { method: 'POST', body: payload });
      }).catch(function (err) {
        if (err && /CSRF/i.test(err.message || '')) {
          return refreshServerSession().then(function () {
            return apiFetch(endpoint, { method: 'POST', body: payload });
          });
        }
        throw err;
      });
    }

    function handleLogin(e) {
      if (e) e.preventDefault();
      var emailEl = document.getElementById('loginEmail');
      var passEl = document.getElementById('loginPassword');
      var email = emailEl ? emailEl.value.trim() : '';
      var password = passEl ? passEl.value : '';

      if (!email || !password) {
        showAuthFeedback('Please enter both email and password.', 'error');
        return false;
      }

      showAuthFeedback('');
      authPostWithCsrfRetry('auth/login.php', { email: email, password: password })
      .then(function (data) {
        state.user = data.user;
        state.role = (data.user && data.user.role) || 'student';
        state.sessionMeta = data.session_meta || null;
        state.csrfToken = data.csrf_token || state.csrfToken;
        return loadAppDataFromBackend();
      }).then(function () {
        updateAuthUI();
        navigate(state.role === 'admin' ? 'roles' : 'dashboard');
        showToast('Namaste, ' + (state.user ? state.user.full_name : 'Scholar') + '!');
      }).catch(function (err) {
        showAuthFeedback(err.message || 'Login failed.', 'error');
      });
      return false;
    }

    function handleRegister(e) {
      if (e) e.preventDefault();
      var fullName = (document.getElementById('regFullName').value || '').trim();
      var email = (document.getElementById('regEmail').value || '').trim();
      var password = document.getElementById('regPassword').value || '';
      var confirm = document.getElementById('regConfirmPassword').value || '';

      if (password !== confirm) {
        showAuthFeedback('Passwords do not match.', 'error');
        return false;
      }

      authPostWithCsrfRetry('auth/register.php', { full_name: fullName, email: email, password: password })
      .then(function (data) {
        toggleAuthMode();
        document.getElementById('loginEmail').value = email;
        document.getElementById('loginPassword').value = '';
        showAuthFeedback(data.message || 'Account created. Please log in.', 'success');
      }).catch(function (err) {
        showAuthFeedback(err.message || 'Registration failed.', 'error');
      });
      return false;
    }

    function handleLogout() {
      apiFetch('auth/logout.php', { method: 'POST', body: {} })
        .catch(function () { return null; })
        .then(function () {
          state.user = null;
          state.role = 'student';
          state.progress = {};
          canvasContexts = {};
          var marmaFrame = document.querySelector('#view-topic-3 iframe');
          if (marmaFrame && marmaFrame.contentWindow && typeof marmaFrame.contentWindow.initExplorerFromBackend === 'function') {
            marmaFrame.contentWindow.initExplorerFromBackend();
          }
          return refreshServerSession().catch(function () { return null; });
        })
        .then(function () {
          updateAuthUI();
          navigate('login');
          showToast('Signed out successfully');
        });
    }

    function autoFillDemo(role) {
      if (isRegisterMode) toggleAuthMode();
      var emailEl = document.getElementById('loginEmail');
      var passEl = document.getElementById('loginPassword');
      if (role === 'student') {
        if (emailEl) emailEl.value = 'demo@client.com';
        if (passEl) passEl.value = 'ayurveda123';
        handleLogin();
      } else if (role === 'teacher') {
        if (emailEl) emailEl.value = 'teacher@ayurlearn.edu';
        if (passEl) { passEl.value = ''; passEl.focus(); }
        showAuthFeedback('Enter the Teacher account password (see docs/setup-guide.md) to sign in.', 'success');
      } else if (role === 'admin') {
        if (emailEl) emailEl.value = 'admin@ayurlearn.edu';
        if (passEl) { passEl.value = ''; passEl.focus(); }
        showAuthFeedback('Enter the Administrator account password (see docs/setup-guide.md) to sign in.', 'success');
      }
    }

    function updateAuthUI() {
      var loggedIn = !!state.user;
      var nav = document.getElementById('webNavLinks');
      var pill = document.getElementById('headerUserPill');
      var nameEl = document.getElementById('headerUserName');
      var btnOut = document.getElementById('btnLogout');
      var roleBadge = document.getElementById('headerRoleBadge');
      var userPill = document.getElementById('userRolePill');
      var greeting = document.getElementById('userGreeting');
      var studioLink = document.getElementById('navLinkStudio');
      var isStaff = loggedIn && (state.role === 'teacher' || state.role === 'admin');

      if (nav) nav.style.display = loggedIn ? 'flex' : 'none';
      if (pill) pill.style.display = loggedIn ? 'inline-flex' : 'none';
      if (btnOut) btnOut.style.display = loggedIn ? 'inline-flex' : 'none';
      if (studioLink) studioLink.style.display = isStaff ? 'inline-flex' : 'none';
      if (nameEl) nameEl.textContent = loggedIn ? state.user.full_name : '';
      if (roleBadge) roleBadge.textContent = state.role.toUpperCase();
      if (userPill) userPill.textContent = state.role.toUpperCase() + ' PORTAL';
      if (greeting) greeting.textContent = loggedIn ? ('Namaste, ' + state.user.full_name) : 'Namaste';
    }
