/**
 * 打卡系统 - 前端交互
 * 负责：实时计时器、防双击、API 调用、Toast、确认弹窗
 */
(function () {
  'use strict';

  // ===== Toast =====
  function toast(message, type) {
    let el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = message;
    el.classList.remove('is-error', 'is-success');
    if (type === 'error') el.classList.add('is-error');
    if (type === 'success') el.classList.add('is-success');
    el.classList.add('show');
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.remove('show'), 2400);
  }
  window.appToast = toast;

  // ===== Live Timer =====
  function startTimer() {
    const node = document.querySelector('[data-timer]');
    if (!node) return;
    const startTs = parseInt(node.getAttribute('data-start-ts'), 10);
    const breakSec = parseInt(node.getAttribute('data-break-sec') || '0', 10);
    const breakStartTs = parseInt(node.getAttribute('data-break-start-ts') || '0', 10);
    const isOnBreak = node.getAttribute('data-on-break') === '1';

    function tick() {
      const now = Math.floor(Date.now() / 1000);
      let extraBreak = 0;
      if (isOnBreak && breakStartTs > 0) {
        extraBreak = Math.max(0, now - breakStartTs);
      }
      const elapsed = Math.max(0, now - startTs - breakSec - extraBreak);
      const h = Math.floor(elapsed / 3600);
      const m = Math.floor((elapsed % 3600) / 60);
      const s = elapsed % 60;
      node.textContent =
        String(h).padStart(2, '0') + ':' +
        String(m).padStart(2, '0') + ':' +
        String(s).padStart(2, '0');
    }
    tick();
    setInterval(tick, 1000);

    if (isOnBreak) {
      node.classList.add('is-paused');
    }
  }

  // ===== AJAX action helper =====
  function postAction(url, payload) {
    const fd = new FormData();
    Object.entries(payload || {}).forEach(([k, v]) => fd.append(k, v));
    return fetch(url, {
      method: 'POST',
      body: fd,
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    }).then(async (res) => {
      let data;
      try { data = await res.json(); }
      catch (e) { throw new Error('服务器返回了非 JSON 数据'); }
      if (!res.ok || !data.ok) {
        throw new Error(data && data.error ? data.error : '请求失败');
      }
      return data;
    });
  }
  window.appPost = postAction;

  // ===== Action buttons (Check In / Check Out / Break) =====
  function bindActions() {
    document.querySelectorAll('[data-action]').forEach((btn) => {
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        if (btn.dataset.busy === '1') return;

        const action = btn.getAttribute('data-action');
        const confirmText = btn.getAttribute('data-confirm');
        if (confirmText && !confirm(confirmText)) return;

        const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';
        const url = btn.getAttribute('data-url') || (baseUrl + '/api/' + action + '.php');
        const csrf = document.querySelector('meta[name="csrf"]')?.content || '';

        btn.dataset.busy = '1';
        btn.disabled = true;
        const originalText = btn.textContent;
        btn.textContent = '处理中...';

        try {
          const data = await postAction(url, { csrf });
          toast(data.message || '完成', 'success');
          setTimeout(() => location.reload(), 600);
        } catch (err) {
          toast(err.message || '操作失败', 'error');
          btn.dataset.busy = '0';
          btn.disabled = false;
          btn.textContent = originalText;
        }
      });
    });
  }

  // ===== Form double-submit guard =====
  function bindForms() {
    document.querySelectorAll('form[data-guard]').forEach((form) => {
      form.addEventListener('submit', () => {
        const submit = form.querySelector('button[type="submit"]');
        if (submit) {
          submit.disabled = true;
          submit.dataset.original = submit.textContent;
          submit.textContent = '处理中...';
          setTimeout(() => {
            submit.disabled = false;
            if (submit.dataset.original) submit.textContent = submit.dataset.original;
          }, 5000);
        }
      });
    });
  }

  // ===== DOM ready =====
  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else { fn(); }
  }

  ready(function () {
    startTimer();
    bindActions();
    bindForms();
  });
})();
