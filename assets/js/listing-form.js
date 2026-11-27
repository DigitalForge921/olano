(() => {
  const body = document.body;
  const form = document.getElementById('listingForm');
  const toast = bootstrap.Toast.getOrCreateInstance(document.getElementById('publishToast'), { delay: 3000 });
  const showNotice = text => { document.querySelector('#publishToast .toast-body span').textContent = text; toast.show(); };
  const titleInput = form.querySelector('[maxlength]');
  const typeSelect = document.getElementById('propertyType');
  const priceInput = form.querySelector('[type="number"]');
  const priceUnitSelect = document.getElementById('priceUnitSelect');
  const photoInput = document.getElementById('photosInput');
  const previewGrid = document.getElementById('photoPreview');
  let selectedPhotos = [];

  typeSelect.name = 'type';
  titleInput.name = 'title';
  form.querySelector('textarea').name = 'description';
  const formSelects = form.querySelectorAll('select');
  formSelects[1].name = 'city';
  form.querySelector('input[placeholder="Ex. Fidjrossè"]').name = 'district';
  form.querySelector('input[placeholder="Rue, repère ou point de référence"]').name = 'address';
  form.querySelectorAll('[name="stayType"]').forEach(input => input.name = 'stay');
  const quantitySelects = form.querySelectorAll('.room-fields select');
  ['rooms', 'baths', 'guests'].forEach((name, index) => {
    quantitySelects[index].name = name;
    [...quantitySelects[index].options].forEach((option, optionIndex) => option.value = String(optionIndex + 1));
  });
  document.querySelectorAll('.equipment-option').forEach(option => {
    const checkbox = option.querySelector('input');
    checkbox.name = 'equipment[]';
    checkbox.value = option.querySelector('span').textContent.trim();
  });
  document.getElementById('furnished').name = 'furnished';
  photoInput.name = 'photos[]';
  priceInput.name = 'price';
  priceUnitSelect.name = 'price_unit';
  const csrfInput = document.createElement('input');
  csrfInput.type = 'hidden'; csrfInput.name = 'csrf_token'; csrfInput.value = body.dataset.csrf || '';
  form.append(csrfInput);

  function updatePreview() {
    document.getElementById('previewTitle').textContent = titleInput.value.trim() || 'Le titre de votre annonce';
    document.getElementById('previewType').textContent = typeSelect.value || 'Votre logement';
    const city = form.querySelectorAll('select')[1].value;
    const district = form.querySelector('input[placeholder="Ex. Fidjrossè"]').value.trim();
    document.getElementById('previewPlace').innerHTML = `<i class="bi bi-geo-alt"></i> ${[city, district].filter(Boolean).join(' · ') || 'Ville, quartier'}`;
    const price = Number(priceInput.value);
    const unit = priceUnitSelect.selectedOptions[0]?.textContent.toLowerCase() || 'nuit';
    document.getElementById('previewPrice').innerHTML = `${price ? price.toLocaleString('fr-FR') : 'Votre prix'} <small>FCFA / ${unit}</small>`;
  }
  function updateStay() {
    const isLongStay = form.querySelector('[name="stayType"]:checked').value === 'Long séjour';
    [...priceUnitSelect.options].forEach(option => { option.hidden = isLongStay ? option.value !== 'mois' : option.value === 'mois'; });
    if (isLongStay) priceUnitSelect.value = 'mois';
    else if (priceUnitSelect.value === 'mois') priceUnitSelect.value = 'nuit';
    document.getElementById('priceUnitLabel').textContent = priceUnitSelect.selectedOptions[0].textContent.toUpperCase();
    priceInput.min = priceUnitSelect.value === 'mois' ? '5000' : '500';
    updatePreview();
  }
  function updateEquipment() {
    const type = typeSelect.value;
    const simpleRoom = type === 'Chambre';
    document.querySelectorAll('.equipment-option').forEach(option => {
      const group = option.dataset.for;
      option.classList.toggle('d-none', simpleRoom ? group === 'home' : false);
    });
    document.querySelector('.room-fields').classList.toggle('d-none', simpleRoom);
    updatePreview();
  }
  titleInput.addEventListener('input', updatePreview);
  typeSelect.addEventListener('change', updateEquipment);
  priceInput.addEventListener('input', updatePreview);
  form.querySelectorAll('select').forEach(select => select.addEventListener('change', updatePreview));
  form.querySelector('input[placeholder="Ex. Fidjrossè"]').addEventListener('input', updatePreview);
  form.querySelectorAll('[name="stayType"]').forEach(input => input.addEventListener('change', updateStay));
  priceUnitSelect.addEventListener('change', updateStay);
  document.getElementById('furnished').addEventListener('change', event => { document.getElementById('furnishedLabel').textContent = event.target.checked ? 'Oui' : 'Non'; });
  photoInput.addEventListener('change', () => {
    selectedPhotos = [...photoInput.files].slice(0, 8);
    if (photoInput.files.length > 8) {
      const transfer = new DataTransfer();
      selectedPhotos.forEach(file => transfer.items.add(file));
      photoInput.files = transfer.files;
      showNotice('La sélection est limitée à 8 photos. Les 8 premières ont été gardées.');
    }
    previewGrid.replaceChildren();
    selectedPhotos.forEach((file, index) => {
      const url = URL.createObjectURL(file);
      const image = document.createElement('img'); image.src = url; image.alt = `Photo du logement ${index + 1}`;
      previewGrid.append(image);
      if (index === 0) document.getElementById('previewImage').style.backgroundImage = `linear-gradient(0deg,#1e2a1d24,#1e2a1d05),url("${url}")`;
    });
    if (!selectedPhotos.length) document.getElementById('previewImage').style.backgroundImage = '';
    photoInput.classList.toggle('has-photos', selectedPhotos.length > 0);
  });
  document.querySelector('.photo-upload').addEventListener('dragover', event => { event.preventDefault(); event.currentTarget.classList.add('dragging'); });
  document.querySelector('.photo-upload').addEventListener('dragleave', event => event.currentTarget.classList.remove('dragging'));
  document.querySelector('.photo-upload').addEventListener('drop', event => {
    event.preventDefault(); event.currentTarget.classList.remove('dragging');
    const files = [...event.dataTransfer.files].filter(file => file.type.startsWith('image/')).slice(0, 8);
    if (files.length) { const transfer = new DataTransfer(); files.forEach(file => transfer.items.add(file)); photoInput.files = transfer.files; photoInput.dispatchEvent(new Event('change')); }
  });
  form.addEventListener('submit', event => {
    event.preventDefault(); form.classList.add('was-validated');
    const photosValid = selectedPhotos.length > 0;
    document.querySelector('.photo-error').style.display = photosValid ? 'none' : 'block';
    if (!form.checkValidity() || !photosValid) { form.querySelector(':invalid')?.focus(); return; }
    form.submit();
  });
  updateStay();
  if (body.dataset.error) showNotice(body.dataset.error);
})();
