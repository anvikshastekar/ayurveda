/* AyurLearn Shared UI Utilities — Toast, Alerts, Modals, Pagination, Session Timer */
    function showToast(msg) {
      var t = document.getElementById('toast');
      if (!t) return;
      t.textContent = msg;
      t.classList.add('show');
      setTimeout(function () { t.classList.remove('show'); }, 2600);
    }

    function showAuthFeedback(msg, kind) {
      var box = document.getElementById('authFeedback');
      if (!box) return;
      if (!msg) {
        box.style.display = 'none';
        box.textContent = '';
        return;
      }
      box.style.display = 'block';
      box.textContent = msg;
      if (kind === 'success') {
        box.style.background = 'rgba(22,163,74,0.1)';
        box.style.borderLeft = '3px solid #16a34a';
        box.style.color = '#166534';
      } else {
        box.style.background = 'rgba(220,38,38,0.08)';
        box.style.borderLeft = '3px solid #dc2626';
        box.style.color = '#991b1b';
      }
    }

    var isRegisterMode = false;

    function renderPaginationBar(parentEl, totalItems, pageSize, currentPage, onPageChange) {
      if (!parentEl || totalItems <= pageSize) return;
      var totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
      var bar = document.createElement('div');
      bar.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:8px; font-size:0.76rem; color:var(--ink-secondary);';
      var startIdx = (currentPage - 1) * pageSize + 1;
      var endIdx = Math.min(totalItems, currentPage * pageSize);
      var info = document.createElement('span');
      info.textContent = startIdx + '–' + endIdx + ' of ' + totalItems;
      var btns = document.createElement('div');
      btns.style.cssText = 'display:flex; gap:4px;';
      var prev = document.createElement('button');
      prev.type = 'button';
      prev.className = 'btn btn-secondary';
      prev.style.cssText = 'font-size:0.72rem; padding:2px 8px;';
      prev.textContent = '‹ Prev';
      prev.disabled = currentPage <= 1;
      prev.onclick = function () { onPageChange(currentPage - 1); };
      var next = document.createElement('button');
      next.type = 'button';
      next.className = 'btn btn-secondary';
      next.style.cssText = 'font-size:0.72rem; padding:2px 8px;';
      next.textContent = 'Next ›';
      next.disabled = currentPage >= totalPages;
      next.onclick = function () { onPageChange(currentPage + 1); };
      btns.appendChild(prev);
      btns.appendChild(next);
      bar.appendChild(info);
      bar.appendChild(btns);
      parentEl.appendChild(bar);
    }

    function renderTopicProgressTracker(containerEl, data, isAdminView) {
      if (!containerEl) return;


    function startAdminSessionTimer() {
      if (adminTimerInterval) clearInterval(adminTimerInterval);
      function tick() {
        var el = document.getElementById('adminSessionTimer');
        if (!el) {
          clearInterval(adminTimerInterval);
          adminTimerInterval = null;
          return;
        }
        var started = (state.sessionMeta && state.sessionMeta.started_at) ? Number(state.sessionMeta.started_at) : Math.floor(Date.now() / 1000);
        var elapsed = Math.max(0, Math.floor(Date.now() / 1000) - started);
        var hrs = String(Math.floor(elapsed / 3600)).padStart(2, '0');
        var mins = String(Math.floor((elapsed % 3600) / 60)).padStart(2, '0');
        var secs = String(elapsed % 60).padStart(2, '0');
        el.textContent = '⏱️ Session Time: ' + hrs + ':' + mins + ':' + secs;
      }
      tick();
      adminTimerInterval = setInterval(tick, 1000);
    }


    function openModal(title, body) {
      var m = document.getElementById('appModal');
      var t = document.getElementById('modalTitle');
      var b = document.getElementById('modalBody');
      if (t) t.textContent = title;
      if (b) b.textContent = body;
      if (m) m.classList.add('active');
    }

    function closeModal() {
      var m = document.getElementById('appModal');
      if (m) m.classList.remove('active');
    }

    function closeModalOnBackdrop(e) {
      if (e.target.id === 'appModal') closeModal();
    }
