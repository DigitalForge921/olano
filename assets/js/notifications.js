(() => {
  const toggle = document.getElementById('notificationToggle');
  const panel = document.getElementById('notificationPanel');
  if (!toggle || !panel) return;
  const csrf = toggle.dataset.csrf || '';
  const setOpen = open => {
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
  };
  const addHidden = (form, name, value) => {
    const input = document.createElement('input');
    input.type = 'hidden'; input.name = name; input.value = value;
    form.append(input);
  };
  const render = data => {
    const count = Number(data.non_lues || 0);
    let badge = toggle.querySelector('.notification-count');
    if (count && !badge) { badge = document.createElement('span'); badge.className = 'notification-count'; toggle.append(badge); }
    if (badge) { badge.textContent = count > 99 ? '99+' : String(count); if (!count) badge.remove(); }
    toggle.setAttribute('aria-label', `Notifications non lues : ${count}`);
    const headingCount = panel.querySelector('.notification-panel-heading small');
    if (headingCount) headingCount.textContent = `${count} non lue${count > 1 ? 's' : ''}`;
    const heading = panel.querySelector('.notification-panel-heading');
    if (heading) {
      let allForm = heading.querySelector('form');
      if (count && !allForm) {
        allForm = document.createElement('form'); allForm.method = 'post'; allForm.action = 'notification-lire.php';
        addHidden(allForm, 'csrf_token', csrf); addHidden(allForm, 'action', 'tout_lire');
        const allButton = document.createElement('button'); allButton.type = 'submit'; allButton.textContent = 'Tout lire'; allForm.append(allButton); heading.append(allForm);
      } else if (!count && allForm) allForm.remove();
    }
    const list = panel.querySelector('.notification-list');
    const empty = panel.querySelector('.notification-empty');
    const items = data.notifications || [];
    if (!items.length) {
      if (list) list.remove();
      if (!empty) { const note = document.createElement('p'); note.className = 'notification-empty'; note.textContent = 'Aucune notification pour le moment.'; panel.append(note); }
      return;
    }
    if (empty) empty.remove();
    const nextList = document.createElement('div'); nextList.className = 'notification-list';
    for (const item of items) {
      const form = document.createElement('form'); form.className = `notification-item${item.non_lue ? ' unread' : ''}`; form.method = 'post'; form.action = 'notification-lire.php';
      addHidden(form, 'csrf_token', csrf); addHidden(form, 'notification_id', String(item.id));
      const button = document.createElement('button'); button.type = 'submit';
      const icon = document.createElement('span'); icon.className = 'notification-item-icon';
      const iconGlyph = document.createElement('i'); iconGlyph.className = 'bi bi-calendar2-check'; icon.append(iconGlyph);
      const copy = document.createElement('span'); copy.className = 'notification-item-copy';
      const title = document.createElement('strong'); title.textContent = item.titre;
      const message = document.createElement('small'); message.textContent = item.message;
      const date = document.createElement('time'); date.textContent = item.date;
      copy.append(title, message, date); button.append(icon, copy);
      if (item.non_lue) { const dot = document.createElement('i'); dot.className = 'bi bi-circle-fill notification-unread-dot'; dot.setAttribute('aria-label', 'Non lue'); button.append(dot); }
      form.append(button); nextList.append(form);
    }
    if (list) list.replaceWith(nextList); else panel.append(nextList);
  };
  const refresh = async () => {
    try {
      const response = await fetch('notifications-api.php', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (response.ok) render(await response.json());
    } catch (_) { /* La cloche garde son dernier état si la connexion est indisponible. */ }
  };
  toggle.addEventListener('click', event => { event.stopPropagation(); setOpen(panel.hidden); if (!panel.hidden) refresh(); });
  document.addEventListener('click', event => { if (!panel.hidden && !panel.contains(event.target) && !toggle.contains(event.target)) setOpen(false); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') setOpen(false); });
  window.setInterval(refresh, 30000);
})();
