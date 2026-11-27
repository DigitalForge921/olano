(() => {
  document.querySelectorAll('.property-image-wrap[data-photo-list]').forEach(wrap => {
    let photos;
    try { photos = JSON.parse(wrap.dataset.photoList || '[]'); }
    catch { photos = []; }
    if (!Array.isArray(photos) || photos.length < 2) return;

    const image = wrap.querySelector('.property-image');
    const next = wrap.querySelector('.image-next');
    const dots = [...wrap.querySelectorAll('.image-count button')];
    if (!image || !next || !dots.length) return;
    let activeIndex = 0;

    const showPhoto = index => {
      activeIndex = (index + photos.length) % photos.length;
      image.src = photos[activeIndex];
      dots.forEach((dot, dotIndex) => {
        const active = dotIndex === activeIndex;
        dot.classList.toggle('active', active);
        dot.setAttribute('aria-pressed', String(active));
      });
    };

    next.addEventListener('click', event => {
      event.preventDefault();
      event.stopPropagation();
      showPhoto(activeIndex + 1);
    });
    dots.forEach((dot, index) => dot.addEventListener('click', event => {
      event.preventDefault();
      event.stopPropagation();
      showPhoto(index);
    }));
  });
})();
