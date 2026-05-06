<?php
/**
 * 主题切换组件（可在任意页面 require）
 * 三档：跟随系统 / 亮色 / 暗色
 * 实际状态由 JS 在加载时根据 localStorage 设定 aria-pressed。
 */
declare(strict_types=1);
?>
<div class="theme-toggle" role="group" aria-label="主题切换">
  <button type="button" data-theme-value="auto" aria-pressed="false" title="跟随系统">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
      <line x1="8" y1="21" x2="16" y2="21"></line>
      <line x1="12" y1="17" x2="12" y2="21"></line>
    </svg>
    <span class="sr-only">跟随系统</span>
  </button>
  <button type="button" data-theme-value="light" aria-pressed="false" title="亮色主题">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="4"></circle>
      <line x1="12" y1="2" x2="12" y2="4"></line>
      <line x1="12" y1="20" x2="12" y2="22"></line>
      <line x1="4.93" y1="4.93" x2="6.34" y2="6.34"></line>
      <line x1="17.66" y1="17.66" x2="19.07" y2="19.07"></line>
      <line x1="2" y1="12" x2="4" y2="12"></line>
      <line x1="20" y1="12" x2="22" y2="12"></line>
      <line x1="4.93" y1="19.07" x2="6.34" y2="17.66"></line>
      <line x1="17.66" y1="6.34" x2="19.07" y2="4.93"></line>
    </svg>
    <span class="sr-only">亮色主题</span>
  </button>
  <button type="button" data-theme-value="dark" aria-pressed="false" title="暗色主题">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
    </svg>
    <span class="sr-only">暗色主题</span>
  </button>
</div>
