(() => {
  const body = document.body;
  const form = document.getElementById('accountForm');
  let mode = body.dataset.startMode;
  const title = document.getElementById('formHeading');
  const subtitle = document.getElementById('formSubheading');
  const submitLabel = document.getElementById('submitLabel');
  const switchPrompt = document.getElementById('accountSwitch');

  function setMode(nextMode, updateUrl = true) {
    mode = nextMode === 'inscription' ? 'inscription' : 'connexion';
    body.classList.toggle('is-signup', mode === 'inscription');
    document.querySelectorAll('.account-tab').forEach(tab => {
      const active = tab.dataset.mode === mode;
      tab.classList.toggle('active', active);
      tab.setAttribute('aria-selected', String(active));
    });
    const signup = mode === 'inscription';
    title.textContent = signup ? 'Créons votre compte.' : 'Ravi de vous revoir.';
    subtitle.textContent = signup ? 'Quelques détails et vous êtes prêt à commencer.' : 'Connectez-vous pour continuer votre expérience.';
    submitLabel.textContent = signup ? 'Créer mon compte' : 'Se connecter';
    switchPrompt.innerHTML = signup
      ? 'Vous avez déjà un compte ? <button data-switch-mode="connexion">Se connecter</button>'
      : 'Nouveau sur Olano ? <button data-switch-mode="inscription">Créer un compte</button>';
    form.querySelector('[name="password"]').autocomplete = signup ? 'new-password' : 'current-password';
    form.querySelector('[name="prenom"]').required = signup;
    form.querySelector('[name="nom"]').required = signup;
    form.querySelector('[name="terms"]').required = true;
    form.querySelector('[name="mode"]').value = mode;
    form.classList.remove('was-validated');
    if (updateUrl) history.replaceState({}, '', `connexion.php?mode=${mode}`);
  }
  setMode(mode, false);
  document.querySelectorAll('.account-tab').forEach(tab => tab.addEventListener('click', () => setMode(tab.dataset.mode)));
  switchPrompt.addEventListener('click', event => {
    const button = event.target.closest('[data-switch-mode]');
    if (button) setMode(button.dataset.switchMode);
  });
  document.querySelectorAll('.role-option input').forEach(input => input.addEventListener('change', () => {
    const url = new URL(location.href);
    url.searchParams.set('mode', 'inscription');
    url.searchParams.set('profil', input.value);
    history.replaceState({}, '', url);
  }));
  document.querySelector('.password-toggle').addEventListener('click', event => {
    const input = form.querySelector('[name="password"]');
    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    event.currentTarget.innerHTML = `<i class="bi bi-eye${reveal ? '-slash' : ''}"></i>`;
    event.currentTarget.setAttribute('aria-label', reveal ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    form.classList.add('was-validated');
    if (!form.checkValidity()) return;
    form.submit();
  });
})();
