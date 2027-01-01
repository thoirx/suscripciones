(() => {
  'use strict';
  const root = document.documentElement;
  const switchers = document.querySelectorAll('[data-zs-switch]');
  function setLocale(lang) {
    if (!['es', 'en'].includes(lang)) return;
    root.lang = lang;
    document.querySelectorAll('body span[lang]').forEach((el) => {
      el.hidden = el.lang !== lang;
    });
    document.querySelectorAll('[data-zs-only]').forEach((el) => {
      el.hidden = el.dataset.zsOnly !== lang;
    });
    document.querySelectorAll('[data-zs-lang]').forEach((el) => {
      el.setAttribute('aria-pressed', String(el.dataset.zsLang === lang));
    });
    const title = document.querySelector('title');
    const text = title?.getAttribute('data-title-' + lang);
    if (text) document.title = text;
    document.querySelectorAll('[data-label-es]').forEach((el) => {
      el.setAttribute('aria-label', el.getAttribute('data-label-' + lang));
    });
    document.dispatchEvent(new CustomEvent('zs:language', { detail: lang }));
  }
  switchers.forEach((group) => {
    group.hidden = false;
    group
      .querySelectorAll('[data-zs-lang]')
      .forEach((el) => el.addEventListener('click', () => setLocale(el.dataset.zsLang)));
  });
  // El menú usa el control nativo. Escape lo cierra y recupera su punto de entrada.
  const menu = document.querySelector('.pub-error .pub-menu');
  if (menu) {
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !menu.open) return;
      menu.open = false;
      menu.querySelector('summary').focus();
    });
  }
  setLocale(root.lang);
})();
