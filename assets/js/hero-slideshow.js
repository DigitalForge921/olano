(() => {
  const slides = [...document.querySelectorAll('.hero-slide')];
  const current = document.getElementById('heroSlideCurrent');
  const nextButton = document.getElementById('heroNext');
  const hero = document.getElementById('accueil');
  if (slides.length < 2 || !current || !nextButton || !hero) return;

  let activeIndex = 0;
  let timer;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const updateSlide = index => {
    activeIndex = (index + slides.length) % slides.length;
    slides.forEach((slide, slideIndex) => slide.classList.toggle('is-active', slideIndex === activeIndex));
    current.textContent = String(activeIndex + 1).padStart(2, '0');
  };
  const stop = () => window.clearInterval(timer);
  const start = () => {
    stop();
    if (!reducedMotion.matches && !document.hidden) timer = window.setInterval(() => updateSlide(activeIndex + 1), 5200);
  };

  nextButton.addEventListener('click', () => { updateSlide(activeIndex + 1); start(); });
  hero.addEventListener('mouseenter', stop);
  hero.addEventListener('mouseleave', start);
  hero.addEventListener('focusin', stop);
  hero.addEventListener('focusout', start);
  document.addEventListener('visibilitychange', start);
  reducedMotion.addEventListener?.('change', start);
  start();
})();
