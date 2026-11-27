(() => {
  const cards = [...document.querySelectorAll('.listing-card')];
  const locationInput = document.getElementById('locationSearch');
  const durationSelect = document.getElementById('durationFilter');
  const priceSelect = document.getElementById('priceFilter');
  const count = document.getElementById('resultCount');
  const emptyState = document.getElementById('emptyState');
  const grid = document.getElementById('listingGrid');
  let selectedCategory = '';
  let visibleLimit = 6;
  const loadMoreButton = document.getElementById('loadMore');

  function filterListings(resetVisible = true) {
    if (resetVisible) visibleLimit = 6;
    const location = locationInput.value.trim().toLocaleLowerCase('fr');
    const duration = durationSelect.value;
    const maxPrice = Number(priceSelect.value || Infinity);
    let visible = 0;
    cards.forEach(card => {
      const matches = (!location || card.dataset.city.includes(location)) &&
        (!duration || card.dataset.mode === duration) && Number(card.dataset.price) <= maxPrice &&
        (!selectedCategory || card.dataset.category === selectedCategory);
      card.classList.toggle('is-hidden', !matches);
      card.classList.toggle('is-paged', matches && visible >= visibleLimit);
      if (matches) visible++;
    });
    count.textContent = visible;
    emptyState.classList.toggle('d-none', visible !== 0);
    grid.classList.toggle('d-none', visible === 0);
    const remaining = Math.max(0, visible - visibleLimit);
    loadMoreButton.closest('.load-more-wrap').classList.toggle('d-none', remaining === 0);
    if (remaining > 0) {
      const nextBatch = Math.min(6, remaining);
      document.getElementById('loadMoreLabel').textContent = `Afficher ${nextBatch} logement${nextBatch > 1 ? 's' : ''} de plus`;
    }
  }
  document.getElementById('homeSearchForm').addEventListener('submit', event => {
    event.preventDefault();
    filterListings();
    document.getElementById('logements').scrollIntoView({ behavior: 'smooth' });
  });
  [locationInput, durationSelect, priceSelect].forEach(control => {
    control.addEventListener(control === locationInput ? 'input' : 'change', filterListings);
  });
  document.querySelectorAll('.category-chip').forEach(button => button.addEventListener('click', () => {
    document.querySelector('.category-chip.active')?.classList.remove('active');
    button.classList.add('active');
    selectedCategory = button.dataset.category;
    filterListings();
  }));

  function resetFilters() {
    locationInput.value = '';
    durationSelect.value = '';
    priceSelect.value = '';
    selectedCategory = '';
    document.querySelector('.category-chip.active')?.classList.remove('active');
    document.querySelector('.category-chip[data-category=""]')?.classList.add('active');
    filterListings();
  }
  document.getElementById('clearFilters').addEventListener('click', resetFilters);
  document.getElementById('resetSearch').addEventListener('click', resetFilters);
  loadMoreButton.addEventListener('click', () => {
    visibleLimit += 6;
    filterListings(false);
  });
  filterListings(false);
  document.getElementById('sortButton').addEventListener('click', event => {
    const button = event.currentTarget;
    const ascending = button.dataset.sort !== 'price-asc';
    button.dataset.sort = ascending ? 'price-asc' : 'popular';
    button.innerHTML = `${ascending ? 'Prix les plus bas' : 'Les plus populaires'} <i class="bi bi-chevron-down"></i>`;
    const reviewCount = card => Number(card.querySelector('.review-count')?.textContent.match(/\d+/)?.[0] || 0);
    cards.sort((a, b) => ascending ? Number(a.dataset.price) - Number(b.dataset.price) : reviewCount(b) - reviewCount(a));
    cards.forEach(card => grid.append(card));
    filterListings();
  });

  const nav = document.querySelector('.site-nav');
  window.addEventListener('scroll', () => nav.classList.toggle('scrolled', window.scrollY > 14), { passive: true });
})();
