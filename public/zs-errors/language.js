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
  setLocale(root.lang);
})();
