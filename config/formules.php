<?php
return [
    'gratuit' => ['name'=>'Gratuit', 'monthly'=>0, 'limit'=>2, 'commission'=>10, 'features'=>['Jusqu’à 2 annonces actives', 'Visibilité standard', 'Statistiques essentielles']],
    'standard' => ['name'=>'Standard', 'monthly'=>5000, 'limit'=>10, 'commission'=>7, 'features'=>['Jusqu’à 10 annonces actives', 'Statistiques de base', 'Commission réduite à 7 %']],
    'premium' => ['name'=>'Premium', 'monthly'=>15000, 'limit'=>null, 'commission'=>5, 'features'=>['Annonces illimitées', 'Statistiques avancées', 'Commission réduite à 5 %']],
];
