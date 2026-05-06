/**
 * 打卡系统 - 前端交互
 * 负责：主题切换、实时计时器、防双击、API 调用、Toast、确认弹窗、自动刷新
 */
(function () {
  'use strict';

  // ===== 主题切换 =====
  // 必须尽早执行（在 header.php 内已用内联脚本预先设置 html[data-theme]，避免 FOUC）
  // 这里只做：监听切换、跨标签同步
  const THEME_KEY = 'daka.theme';
  const VALID_THEMES = ['auto', 'light', 'dark'];

  function getStoredTheme() {
    try {
      const v = localStorage.getItem(THEME_KEY);
      return VALID_THEMES.includes(v) ? v : 'auto';
    } catch (e) { return 'auto'; }
  }

  function setStoredTheme(theme) {
    try { localStorage.setItem(THEME_KEY, theme); } catch (e) {}
  }

  function applyTheme(theme) {
    const html = document.documentElement;
    if (theme === 'auto') {
      html.removeAttribute('data-theme');
    } else {
      html.setAttribute('data-theme', theme);
    }
    document.querySelectorAll('.theme-toggle').forEach((wrap) => {
      wrap.querySelectorAll('button[data-theme-value]').forEach((btn) => {
        const isActive = btn.getAttribute('data-theme-value') === theme;
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      });
    });
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
      const isDark =
        theme === 'dark' ||
        (theme === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
      meta.content = isDark ? '#1a1f2e' : '#7B5CFF';
    }
  }

  function bindThemeToggle() {
    document.querySelectorAll('.theme-toggle button[data-theme-value]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const theme = btn.getAttribute('data-theme-value');
        if (!VALID_THEMES.includes(theme)) return;

        if (document.startViewTransition) {
          document.startViewTransition(() => {
            setStoredTheme(theme);
            applyTheme(theme);
          });
        } else {
          setStoredTheme(theme);
          applyTheme(theme);
        }
      });
    });

    window.addEventListener('storage', (e) => {
      if (e.key === THEME_KEY && VALID_THEMES.includes(e.newValue)) {
        applyTheme(e.newValue);
      }
    });

    if (window.matchMedia) {
      const mq = window.matchMedia('(prefers-color-scheme: dark)');
      const onChange = () => {
        if (getStoredTheme() === 'auto') applyTheme('auto');
      };
      if (mq.addEventListener) mq.addEventListener('change', onChange);
      else if (mq.addListener) mq.addListener(onChange);
    }

    applyTheme(getStoredTheme());
  }
  window.appGetTheme = getStoredTheme;
  window.appApplyTheme = applyTheme;

  // ===== Toast =====
  function toast(message, type) {
    let el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'polite');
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

  // ===== Auto refresh (admin dashboard) =====
  function bindAutoRefresh() {
    const node = document.querySelector('[data-auto-refresh]');
    if (!node) return;
    const seconds = Math.max(10, parseInt(node.getAttribute('data-auto-refresh'), 10) || 30);
    let lastTick = Date.now();

    function refresh() {
      if (document.visibilityState !== 'visible') return;
      lastTick = Date.now();
      location.reload();
    }
    let timer = setInterval(() => {
      if (document.visibilityState === 'visible') refresh();
    }, seconds * 1000);

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        const now = Date.now();
        if (now - lastTick > seconds * 1000) {
          refresh();
        }
      }
    });

    const counter = node.querySelector('[data-refresh-countdown]');
    if (counter) {
      let remaining = seconds;
      counter.textContent = remaining + 's';
      setInterval(() => {
        if (document.visibilityState !== 'visible') return;
        remaining--;
        if (remaining <= 0) remaining = seconds;
        counter.textContent = remaining + 's';
      }, 1000);
    }
  }

  // ===== Theme-aware Chart helpers (exposed for inline scripts) =====
  function getCssVar(name) {
    const v = getComputedStyle(document.documentElement).getPropertyValue(name);
    return (v || '').trim();
  }
  window.appGetCssVar = getCssVar;

  // ===== Login form: prevent submit when no employee picked =====
  function bindLoginGuards() {
    document.querySelectorAll('form[data-login-guard]').forEach((form) => {
      form.addEventListener('submit', (e) => {
        const sel = form.querySelector('select[name="employee_id"]');
        if (sel && !sel.value) {
          e.preventDefault();
          toast('请先选择你的名字', 'error');
          sel.focus();
        }
      });
    });
  }

  // ===== Keyboard shortcuts =====
  function bindKeys() {
    document.addEventListener('keydown', (e) => {
      const tag = (e.target && e.target.tagName) || '';
      const isInput = /^(INPUT|TEXTAREA|SELECT)$/i.test(tag) || (e.target && e.target.isContentEditable);
      if (e.ctrlKey || e.metaKey || e.altKey) return;

      if (e.key === 'Escape') {
        const t = document.querySelector('.toast.show');
        if (t) t.classList.remove('show');
      }

      if (isInput) return;

      if (e.key === 't' || e.key === 'T') {
        const cur = window.appGetTheme ? window.appGetTheme() : 'auto';
        const next = cur === 'auto' ? 'light' : (cur === 'light' ? 'dark' : 'auto');
        const btn = document.querySelector('.theme-toggle button[data-theme-value="' + next + '"]');
        if (btn) btn.click();
      }
    });
  }

  // ===== DOM ready =====
  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else { fn(); }
  }

  ready(function () {
    bindThemeToggle();
    startTimer();
    bindActions();
    bindForms();
    bindAutoRefresh();
    bindLoginGuards();
    bindKeys();
  });
})();
