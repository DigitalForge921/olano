(() => {
  const body = document.body;
  const buttons = [...document.querySelectorAll('.favorite-btn, #detailFavorite')];
  if (!buttons.length) return;
  const toastNode = document.getElementById('appToast') || document.getElementById('detailToast');
  const toast = toastNode && window.bootstrap ? bootstrap.Toast.getOrCreateInstance(toastNode, { delay: 2400 }) : null;
  const notify = text => { if (!toastNode) return; toastNode.querySelector('.toast-body span').textContent = text; toast?.show(); };
  const setButton = (button, active) => {
    button.setAttribute('aria-pressed', String(active));
    const icon = button.querySelector('i');
    if (icon) icon.className = active ? 'bi bi-heart-fill' : 'bi bi-heart';
    button.setAttribute('aria-label', active ? 'Retirer des favoris' : 'Ajouter aux favoris');
  };
  const refs = new Set();
  async function loadFavorites() {
    if (body.dataset.olanoProfile !== 'locataire') return;
    try {
      const response = await fetch('favoris-action.php?action=list', { headers: { Accept: 'application/json' } });
      if (!response.ok) return;
      const data = await response.json();
      (data.favorites || []).forEach(ref => refs.add(String(ref)));
      buttons.forEach(button => setButton(button, refs.has(String(button.dataset.listingId))));
    } catch { /* Les cartes restent utilisables si le serveur est momentanément indisponible. */ }
  }
  buttons.forEach(button => button.addEventListener('click', async event => {
    event.preventDefault();
    if (body.dataset.olanoProfile !== 'locataire') {
      const next = location.pathname.endsWith('logement.php') ? `&next=${encodeURIComponent(`logement.php?id=${button.dataset.listingId}`)}` : '';
      notify('Connectez-vous avec un compte client pour enregistrer vos favoris.');
      window.setTimeout(() => { location.href = `connexion.php?mode=connexion${next}`; }, 700);
      return;
    }
    if (button.dataset.saving === 'true') return;
    button.dataset.saving = 'true';
    try {
      const payload = new URLSearchParams({ logement_ref: button.dataset.listingId || '', csrf_token: body.dataset.olanoCsrf || '' });
      const response = await fetch('favoris-action.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: payload });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Le favori n’a pas été enregistré.');
      setButton(button, data.favorite);
      if (data.favorite) refs.add(String(button.dataset.listingId)); else refs.delete(String(button.dataset.listingId));
      notify(data.favorite ? 'Ajouté à vos favoris' : 'Retiré de vos favoris');
    } catch (error) { notify(error.message || 'Impossible d’enregistrer ce favori.'); }
    finally { button.dataset.saving = 'false'; }
  }));
  loadFavorites();
})();
