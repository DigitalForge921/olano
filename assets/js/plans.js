(() => {
  const buttons = [...document.querySelectorAll('[data-period]')];
  const multipliers = { mensuel: 1, trimestriel: 3, annuel: 12 };
  const labels = { mensuel: ['par mois', 'chaque mois'], trimestriel: ['par trimestre', 'tous les 3 mois'], annuel: ['par an', 'tous les 12 mois'] };
  const money = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
  const update = period => {
    if (!multipliers[period]) return;
    buttons.forEach(button => {
      const active = button.dataset.period === period;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
    document.querySelectorAll('[data-plan-price]').forEach(node => {
      node.textContent = money.format(Number(node.dataset.monthly || 0) * multipliers[period]);
    });
    document.querySelectorAll('[data-period-label]').forEach(node => { node.textContent = labels[period][0]; });
    document.querySelectorAll('[data-billing-total]').forEach(node => {
      const amount = Number(node.dataset.monthly || 0) * multipliers[period];
      node.textContent = `Facturé ${money.format(amount)} FCFA ${labels[period][1]}`;
    });
    document.querySelectorAll('input[name="periode"]').forEach(input => { input.value = period; });
  };
  buttons.forEach(button => button.addEventListener('click', () => update(button.dataset.period)));
  update(document.querySelector('[data-period].active')?.dataset.period || 'mensuel');
})();
