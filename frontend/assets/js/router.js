/* AyurLearn SPA Router & Navigation Helpers */
    function toggleModulesDropdown(event) {
      if (event) event.stopPropagation();
      var dropdown = document.getElementById('modulesDropdown');
      var btn = document.getElementById('navModulesBtn');
      if (!dropdown) return;
      var isOpen = dropdown.classList.toggle('open');
      if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    function closeModulesDropdown() {
      var dropdown = document.getElementById('modulesDropdown');
      var btn = document.getElementById('navModulesBtn');
      if (dropdown) dropdown.classList.remove('open');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    function selectModuleFromNav(route) {
      closeModulesDropdown();
      navigate(route);
    }

    document.addEventListener('click', function (event) {
      var dropdown = document.getElementById('modulesDropdown');
      if (dropdown && !dropdown.contains(event.target)) {
        closeModulesDropdown();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeModulesDropdown();
    });

    function navigate(route) {
      closeModulesDropdown();
      window.location.hash = route;
    }

    function handleRoute() {
      var hash = (window.location.hash || '#dashboard').replace('#', '');
      if (!state.user && hash !== 'login') {
        window.location.hash = 'login';
        return;
      }

      var viewName = hash;
      var requestedTopicId = null;
      if (hash === 'topic-1' || hash.startsWith('topic-1/')) {
        requestedTopicId = 'topic-1';
      } else if (hash === 'topic-2' || hash.startsWith('topic-2-detail')) {
        requestedTopicId = 'topic-2';
      } else if (hash === 'topic-3') {
        requestedTopicId = 'topic-3';
      } else if (hash.endsWith('-quiz')) {
        requestedTopicId = hash.replace('-quiz', '');
      }

      if (requestedTopicId && state.role !== 'admin') {
        var hasAccess = TOPICS_DATA.some(function (t) { return t.id === requestedTopicId; });
        if (!hasAccess) {
          showToast('Access restricted: this topic is not currently assigned or allocated to you.');
          window.location.hash = 'dashboard';
          return;
        }
      }

      if (hash === 'topic-1') {
        viewName = 'topic-1';
        state.focusedSlokaId = null;
      } else if (hash.startsWith('topic-1/')) {
        viewName = 'topic-1';
        state.focusedSlokaId = hash.split('/')[1] || null;
      } else if (hash.startsWith('topic-2-detail')) {
        viewName = 'topic-2-detail';
        var parts = hash.split('/');
        if (parts.length > 1) state.currentAcharyaId = parts[1];
      } else if (hash.endsWith('-quiz')) {
        viewName = 'quiz-runner';
        var qTopicId = hash.replace('-quiz', '');
        startQuiz(qTopicId);
      }

      if (typeof stopSpeech === 'function' && activeRecitation && activeRecitation.state !== 'idle') {
        stopSpeech();
      }

      document.querySelectorAll('.view').forEach(function (v) { v.classList.remove('active'); });
      var target = document.getElementById('view-' + viewName);
      if (target) {
        target.classList.add('active');
      } else {
        var dash = document.getElementById('view-dashboard');
        if (dash) dash.classList.add('active');
      }

      closeModulesDropdown();
      document.querySelectorAll('.web-nav-item').forEach(function (item) { item.classList.remove('active'); });
      var navModulesBtn = document.getElementById('navModulesBtn');
      var navModulesLabel = document.getElementById('navModulesLabel');
      if (navModulesLabel) navModulesLabel.textContent = '📚 Modules';

      if (hash === 'topic-1' || hash.startsWith('topic-1/') || hash === 'topic-1-quiz') {
        var el = document.getElementById('navLinkTopic1'); if (el) el.classList.add('active');
        if (navModulesBtn) navModulesBtn.classList.add('active');
        if (navModulesLabel) navModulesLabel.textContent = '🌿 Module 1: Garbha';
      } else if (hash === 'topic-3' || hash === 'topic-3-quiz') {
        var el = document.getElementById('navLinkTopic3'); if (el) el.classList.add('active');
        if (navModulesBtn) navModulesBtn.classList.add('active');
        if (navModulesLabel) navModulesLabel.textContent = '🎯 Module 3: Marma';
      } else if (hash.startsWith('topic-2')) {
        var el = document.getElementById('navLinkTopic2'); if (el) el.classList.add('active');
        if (navModulesBtn) navModulesBtn.classList.add('active');
        if (navModulesLabel) navModulesLabel.textContent = '🦴 Module 2: Asthi';
      } else if (hash === 'roles') {
        var el = document.getElementById('navLinkRoles'); if (el) el.classList.add('active');
      }

      if (viewName === 'dashboard') {
        renderDashboard();
      } else if (viewName === 'topic-1') {
        renderTopic1();
      } else if (viewName === 'topic-2') {
        renderTopic2Overview();
      } else if (viewName === 'topic-2-detail') {
        renderAcharyaDetail(state.currentAcharyaId || 'charaka');
      } else if (viewName === 'roles') {
        switchRoleTab(state.role);
      }

      window.scrollTo(0, 0);
      if (typeof showNavbar === 'function') showNavbar();
    }

    window.addEventListener('hashchange', function() { handleRoute(); });

