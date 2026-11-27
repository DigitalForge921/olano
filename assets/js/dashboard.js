(() => {
  const sidebar = document.getElementById('dashSidebar');
  const scrim = document.getElementById('sidebarScrim');
  const toggle = document.getElementById('sidebarToggle');
  const toast = bootstrap.Toast.getOrCreateInstance(document.getElementById('dashboardToast'), { delay: 2600 });
  const listingsCount = document.querySelector('.listings-total')?.textContent || '0';
  const listingsNavCount = document.querySelector('.dash-nav-link[href="#annonces"] .nav-count');
  if (listingsNavCount) listingsNavCount.textContent = listingsCount;
  if (new URLSearchParams(location.search).get('annonce') === 'envoyee') {
    document.querySelector('#dashboardToast .toast-body span').textContent = 'Votre annonce a bien été enregistrée. Elle est en attente de validation.';
    toast.show();
  }
  const requestState = new URLSearchParams(location.search).get('demande');
  if (requestState) {
    const statusMessages = { acceptee: 'La réservation a été acceptée.', refusee: 'La demande a été refusée.', erreur: 'La demande n’a pas pu être mise à jour.' };
    document.querySelector('#dashboardToast .toast-body span').textContent = statusMessages[requestState] || 'La demande a été mise à jour.';
    toast.show();
  }
  function setMenu(open) { sidebar.classList.toggle('open', open); scrim.classList.toggle('visible', open); document.body.classList.toggle('sidebar-open', open); }
  toggle.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
  scrim.addEventListener('click', () => setMenu(false));
  sidebar.querySelectorAll('.dash-nav-link').forEach(link => link.addEventListener('click', () => { sidebar.querySelector('.dash-nav-link.active')?.classList.remove('active'); link.classList.add('active'); setMenu(false); }));
  const accountOptions = document.querySelector('.sidebar-user-options');
  accountOptions?.querySelectorAll('.sidebar-user-menu a').forEach(link => link.addEventListener('click', () => { accountOptions.open = false; }));
  document.addEventListener('click', event => { if (accountOptions?.open && !accountOptions.contains(event.target)) accountOptions.open = false; });
  document.addEventListener('keydown', event => { if (event.key === 'Escape' && accountOptions) accountOptions.open = false; });
})();
