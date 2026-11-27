(() => {
  const galleryButtons = [...document.querySelectorAll('[data-photo]')];
  const modal = document.getElementById('photoModal');
  if (!modal) return;
  const images = galleryButtons.map(button => button.querySelector('img').src.replace(/w=\d+/, 'w=1600'));
  const modalImage = document.getElementById('modalImage');
  const counter = document.getElementById('photoCounter');
  let activePhoto = 0;
  const toast = bootstrap.Toast.getOrCreateInstance(document.getElementById('detailToast'), { delay: 2600 });
  const message = text => { document.querySelector('#detailToast .toast-body span').textContent = text; toast.show(); };
  function showPhoto(index) {
    activePhoto = (index + images.length) % images.length;
    modalImage.src = images[activePhoto];
    counter.textContent = `${activePhoto + 1} / ${images.length}`;
  }
  function openPhoto(index) { showPhoto(index); modal.classList.add('visible'); modal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open'); }
  function closePhoto() { modal.classList.remove('visible'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); }
  galleryButtons.forEach(button => button.addEventListener('click', () => openPhoto(Number(button.dataset.photo))));
  document.getElementById('allPhotos')?.addEventListener('click', () => openPhoto(0));
  document.getElementById('closePhoto').addEventListener('click', closePhoto);
  document.getElementById('previousPhoto').addEventListener('click', () => showPhoto(activePhoto - 1));
  document.getElementById('nextPhoto').addEventListener('click', () => showPhoto(activePhoto + 1));
  modal.addEventListener('click', event => { if (event.target === modal) closePhoto(); });
  document.addEventListener('keydown', event => { if (!modal.classList.contains('visible')) return; if (event.key === 'Escape') closePhoto(); if (event.key === 'ArrowRight') showPhoto(activePhoto + 1); if (event.key === 'ArrowLeft') showPhoto(activePhoto - 1); });
  document.getElementById('shareButton').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(location.href); message('Lien copié dans le presse-papiers'); }
    catch { message('Copiez le lien depuis la barre d’adresse de votre navigateur'); }
  });
  const reservationForm = document.getElementById('reservationForm');
  if (!reservationForm) return;
  const arrivalInput = document.getElementById('arrivalDate');
  const departureInput = document.getElementById('departureDate');
  const localDateTimeValue = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}T${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
  const bookingMessage = document.getElementById('bookingMessage');
  const bookingMessageCount = document.getElementById('bookingMessageCount');
  bookingMessage.addEventListener('input', () => { bookingMessageCount.textContent = bookingMessage.value.length.toLocaleString('fr-FR'); });
  const guestsInput = reservationForm.querySelector('[name="guests"]');
  const estimate = document.getElementById('bookingEstimate');
  const unitPrice = Number(reservationForm.dataset.price || 0);
  const priceUnit = reservationForm.dataset.priceUnit || 'nuit';
  const unitSeconds = { heure:3600, '3_heures':10800, journee:86400, nuit:86400, semaine:604800 }[priceUnit] || 86400;
  const unitLabels = { heure:['heure','heures'], '3_heures':['forfait de 3 heures','forfaits de 3 heures'], journee:['journée','journées'], nuit:['nuit','nuits'], semaine:['semaine','semaines'], mois:['mois','mois'] };
  const bookingCaption = document.getElementById('bookingCaption');
  const priceUnitText = { heure:'à l’heure', '3_heures':'par forfait de 3 heures', journee:'à la journée (24 h)', nuit:'à la nuit', semaine:'à la semaine', mois:'au mois' }[priceUnit] || 'selon la durée';
  bookingCaption.textContent = `Tarif ${priceUnitText} · toute unité entamée est comptée`;
  const money = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
  const addCalendarMonths = (date, count) => {
    const target = new Date(date.getFullYear(), date.getMonth() + count, 1, date.getHours(), date.getMinutes());
    target.setDate(Math.min(date.getDate(), new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate()));
    return target;
  };
  const availabilityFeedback = document.getElementById('availabilityFeedback');
  const bookingButton = document.getElementById('bookingButton');
  let availabilityController = null;
  const updateEstimate = () => {
    arrivalInput.min = localDateTimeValue(new Date());
    departureInput.min = arrivalInput.value || arrivalInput.min;
    if (!arrivalInput.value || !departureInput.value) {
      estimate.textContent = 'Choisissez les dates et heures';
      return;
    }
    const arrival = new Date(arrivalInput.value);
    const departure = new Date(departureInput.value);
    const seconds = Math.round((departure - arrival) / 1000);
    if (seconds <= 0) {
      estimate.textContent = 'Choisissez un départ après l’arrivée';
      return;
    }
    let units;
    if (priceUnit === 'mois') {
      let completeMonths = Math.max(0, (departure.getFullYear() - arrival.getFullYear()) * 12 + departure.getMonth() - arrival.getMonth());
      while (completeMonths > 0 && addCalendarMonths(arrival, completeMonths) > departure) completeMonths--;
      while (addCalendarMonths(arrival, completeMonths + 1) <= departure) completeMonths++;
      units = Math.max(1, completeMonths + (departure > addCalendarMonths(arrival, completeMonths) ? 1 : 0));
    } else {
      units = Math.max(1, Math.ceil(seconds / unitSeconds));
    }
    const unitLabel = (unitLabels[priceUnit] || ['unité','unités'])[units === 1 ? 0 : 1];
    estimate.textContent = `${money.format(units * unitPrice)} FCFA · ${units} ${unitLabel}`;
  };
  const checkAvailability = async () => {
    const listingRef = reservationForm.querySelector('[name="listing_id"]').value;
    if (!listingRef.startsWith('db-') || !arrivalInput.value || !departureInput.value || departureInput.value <= arrivalInput.value) {
      availabilityFeedback.textContent = '';
      availabilityFeedback.className = 'availability-feedback';
      bookingButton.disabled = false;
      availabilityController?.abort();
      return;
    }
    availabilityController?.abort();
    availabilityController = new AbortController();
    availabilityFeedback.textContent = 'Vérification des disponibilités…';
    availabilityFeedback.className = 'availability-feedback checking';
    bookingButton.disabled = true;
    const query = new URLSearchParams({ logement_id: listingRef.slice(3), arrivee: arrivalInput.value, depart: departureInput.value });
    try {
      const response = await fetch(`disponibilite-api.php?${query}`, { signal: availabilityController.signal, cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'unavailable');
      if (result.available) {
        availabilityFeedback.textContent = 'Ces dates semblent disponibles. La confirmation finale sera vérifiée à l’envoi.';
        availabilityFeedback.className = 'availability-feedback available';
        bookingButton.disabled = false;
      } else {
        availabilityFeedback.textContent = 'Ces dates sont déjà demandées ou réservées. Choisissez une autre période.';
        availabilityFeedback.className = 'availability-feedback unavailable';
        bookingButton.disabled = true;
      }
    } catch (error) {
      if (error.name === 'AbortError') return;
      availabilityFeedback.textContent = 'Vérification indisponible pour le moment. Vous pouvez envoyer la demande, elle sera contrôlée.';
      availabilityFeedback.className = 'availability-feedback checking';
      bookingButton.disabled = false;
    }
  };
  arrivalInput.min = localDateTimeValue(new Date());
  departureInput.min = arrivalInput.min;
  arrivalInput.addEventListener('change', () => {
    if (departureInput.value && departureInput.value <= arrivalInput.value) departureInput.value = '';
    updateEstimate();
    checkAvailability();
  });
  departureInput.addEventListener('change', () => { updateEstimate(); checkAvailability(); });
  guestsInput.addEventListener('change', updateEstimate);
  reservationForm.addEventListener('submit', event => {
    if (departureInput.value && arrivalInput.value && departureInput.value <= arrivalInput.value) {
      event.preventDefault();
      message('La date de départ doit être après la date d’arrivée.');
      return;
    }
    if (!reservationForm.querySelector('[name="listing_id"]').value.startsWith('db-')) {
      event.preventDefault();
      message('Cette fiche de démonstration ne peut pas recevoir de demande. Choisissez une annonce publiée par un hôte.');
    }
  });
  document.getElementById('descriptionToggle')?.addEventListener('click', event => {
    const paragraph = document.querySelector('.detail-description p:nth-of-type(2)');
    const expanded = paragraph.classList.toggle('extra-description');
    event.currentTarget.innerHTML = expanded ? 'Réduire la description <i class="bi bi-arrow-up"></i>' : 'Afficher la description complète <i class="bi bi-arrow-right"></i>';
  });
})();
