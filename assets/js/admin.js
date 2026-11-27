(() => {
  const modal = document.getElementById('adminPhotoModal');
  if (!modal) return;
  const image = document.getElementById('adminPhoto');
  document.querySelectorAll('.view-images').forEach(link => link.addEventListener('click', event => {
    event.preventDefault();
    const source = link.dataset.image;
    if (!source) return;
    image.src = source;
    modal.classList.add('visible');
    modal.setAttribute('aria-hidden', 'false');
  }));
  function closeModal() { modal.classList.remove('visible'); modal.setAttribute('aria-hidden', 'true'); }
  document.getElementById('closeAdminPhoto').addEventListener('click', closeModal);
  modal.addEventListener('click', event => { if (event.target === modal) closeModal(); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });
})();
