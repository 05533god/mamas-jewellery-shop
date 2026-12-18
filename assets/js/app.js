/**
 * Mama's Jewelry Shop Management System - Frontend Utilities
 */
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('mjsSidebar');
  const backdrop = document.getElementById('mjsSidebarBackdrop');
  const toggleBtn = document.getElementById('mjsSidebarToggle');

  function closeSidebar() {
    sidebar?.classList.remove('show');
    backdrop?.classList.remove('show');
  }

  toggleBtn?.addEventListener('click', () => {
    sidebar?.classList.toggle('show');
    backdrop?.classList.toggle('show');
  });

  backdrop?.addEventListener('click', closeSidebar);

  // Light / Dark Theme Toggle
  const themeBtn = document.getElementById('mjsThemeToggle');
  const sunIcon = document.getElementById('mjsSunIcon');
  const moonIcon = document.getElementById('mjsMoonIcon');
  const themeText = document.getElementById('mjsThemeText');

  function syncThemeUI() {
    const isLight = document.body.classList.contains('mjs-light');
    document.documentElement.setAttribute('data-bs-theme', isLight ? 'light' : 'dark');
    if (sunIcon && moonIcon && themeText) {
      sunIcon.classList.toggle('d-none', isLight);
      moonIcon.classList.toggle('d-none', !isLight);
      themeText.textContent = isLight ? 'Dark' : 'Light';
    }
  }

  syncThemeUI();

  themeBtn?.addEventListener('click', () => {
    document.body.classList.toggle('mjs-light');
    const isLight = document.body.classList.contains('mjs-light');
    localStorage.setItem('mjs_theme', isLight ? 'light' : 'dark');
    syncThemeUI();
  });

  // Auto-dismiss non-persistent alerts after 6 seconds
  document.querySelectorAll('.alert-auto-dismiss').forEach((el) => {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
      bsAlert.close();
    }, 6000);
  });

  // Floating Sidebar Icon Tooltips (title + short description)
  if (sidebar) {
    const tooltipEl = document.createElement('div');
    tooltipEl.id = 'mjsRailTooltip';
    tooltipEl.className = 'mjs-floating-tooltip';
    tooltipEl.setAttribute('role', 'tooltip');
    tooltipEl.setAttribute('aria-hidden', 'true');

    const titleEl = document.createElement('div');
    titleEl.className = 'mjs-floating-tooltip-title';
    const descEl = document.createElement('div');
    descEl.className = 'mjs-floating-tooltip-desc';
    tooltipEl.appendChild(titleEl);
    tooltipEl.appendChild(descEl);
    document.body.appendChild(tooltipEl);

    function showRailTooltip(target) {
      if (window.innerWidth < 992) return;
      const title = target.getAttribute('data-tooltip');
      if (!title) return;
      const desc = target.getAttribute('data-tooltip-desc') || '';

      titleEl.textContent = title;
      descEl.textContent = desc;
      descEl.style.display = desc ? 'block' : 'none';

      const rect = target.getBoundingClientRect();
      const centerY = Math.max(28, Math.min(window.innerHeight - 28, rect.top + rect.height / 2));
      tooltipEl.style.left = `${rect.right + 12}px`;
      tooltipEl.style.top = `${centerY}px`;
      tooltipEl.classList.add('show');
      tooltipEl.setAttribute('aria-hidden', 'false');
    }

    function hideRailTooltip() {
      tooltipEl.classList.remove('show');
      tooltipEl.setAttribute('aria-hidden', 'true');
    }

    sidebar.querySelectorAll('[data-tooltip]').forEach((item) => {
      item.addEventListener('mouseenter', () => showRailTooltip(item));
      item.addEventListener('focusin', () => showRailTooltip(item));
      item.addEventListener('mouseleave', hideRailTooltip);
      item.addEventListener('focusout', hideRailTooltip);
    });

    sidebar.querySelector('.mjs-sidebar-nav')?.addEventListener('scroll', hideRailTooltip);
  }
});
