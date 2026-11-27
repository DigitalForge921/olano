(() => {
  const body = document.body;
  const toggle = document.getElementById('adminMenuToggle');
  const backdrop = document.getElementById('adminSidebarBackdrop');
  const sidebar = document.getElementById('adminSidebar');
  if (!toggle || !backdrop || !sidebar) return;
  const setOpen = open => {
    body.classList.toggle('admin-menu-open', open);
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
    toggle.innerHTML = `<i class="bi ${open ? 'bi-x-lg' : 'bi-list'}"></i>`;
  };
  toggle.addEventListener('click', () => setOpen(!body.classList.contains('admin-menu-open')));
  backdrop.addEventListener('click', () => setOpen(false));
  sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
    if (link.getAttribute('href').startsWith('#')) {
      sidebar.querySelectorAll('a.is-current').forEach(active => active.classList.remove('is-current'));
      link.classList.add('is-current');
    }
    setOpen(false);
  }));
  document.addEventListener('keydown', event => { if (event.key === 'Escape') setOpen(false); });
})();
