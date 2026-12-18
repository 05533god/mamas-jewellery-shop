/**
 * Mama's Jewelry Shop Management System - PWA Registration & Install Prompt
 */
(() => {
  const manifestLink = document.querySelector('link[rel="manifest"]');
  if (!manifestLink) {
    return;
  }

  const baseUrl = new URL('.', manifestLink.href);

  // Register Service Worker
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      const swUrl = new URL('sw.js', baseUrl).href;
      navigator.serviceWorker
        .register(swUrl, { scope: baseUrl.pathname })
        .catch((err) => {
          console.warn('Service worker registration failed:', err);
        });
    });
  }

  // Handle Install App prompt
  let deferredPrompt = null;
  const installBtn = document.getElementById('mjsInstallBtn');

  function toggleInstallBtn(show) {
    if (!installBtn) return;
    installBtn.classList.toggle('d-none', !show);
    installBtn.classList.toggle('d-inline-flex', show);
  }

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    toggleInstallBtn(true);
  });

  installBtn?.addEventListener('click', async () => {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    try {
      await deferredPrompt.userChoice;
    } finally {
      deferredPrompt = null;
      toggleInstallBtn(false);
    }
  });

  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    toggleInstallBtn(false);
  });

  // Sync theme-color meta tag with light/dark mode
  const themeMeta = document.querySelector('meta[name="theme-color"]');
  function syncThemeColor() {
    if (!themeMeta) return;
    const isLight = document.documentElement.getAttribute('data-bs-theme') === 'light';
    themeMeta.setAttribute('content', isLight ? '#F1F5F9' : '#060A17');
  }
  syncThemeColor();

  const observer = new MutationObserver(syncThemeColor);
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });

  // Lightweight offline status banner
  let offlineBanner = null;
  function updateOnlineStatus() {
    if (navigator.onLine) {
      offlineBanner?.remove();
      offlineBanner = null;
      return;
    }
    if (offlineBanner) return;
    offlineBanner = document.createElement('div');
    offlineBanner.setAttribute('role', 'status');
    offlineBanner.style.cssText =
      'position:fixed;bottom:1rem;right:1rem;z-index:1080;padding:.55rem 1rem;' +
      'border-radius:999px;background:rgba(15,23,42,.92);color:#F5D76E;' +
      'border:1px solid rgba(212,175,55,.45);font-size:.82rem;font-weight:600;' +
      'box-shadow:0 8px 24px rgba(0,0,0,.35);backdrop-filter:blur(8px);';
    offlineBanner.textContent = 'Offline mode — changes require connection';
    document.body.appendChild(offlineBanner);
  }

  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  if (!navigator.onLine) {
    window.addEventListener('DOMContentLoaded', updateOnlineStatus);
  }
})();
