<?php
session_start();
$connectedUser = $_SESSION['olano_user'] ?? null;
$founderPhotoAvailable = is_file(__DIR__ . '/assets/images/jude.jpg');
$accountUrl = $connectedUser ? ([
    'locataire' => 'espace-locataire.php',
    'proprietaire' => 'dashboard-proprietaire.php',
    'agent' => 'dashboard-proprietaire.php',
    'administrateur' => 'administration.php',
][$connectedUser['profil']] ?? 'index.php') : 'connexion.php?mode=connexion';
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Découvrez l’histoire de Jude, fondateur d’Olano, et l’expérience à Lokossa qui l’a inspiré à faciliter la recherche de logement au Bénin.">
  <title>À propos — Olano</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/about.css" rel="stylesheet"><link href="assets/css/about-founder.css" rel="stylesheet"><link href="assets/css/footer-layout.css" rel="stylesheet">
<link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head>
<body class="about-page">
<nav class="navbar navbar-expand-lg site-nav">
  <div class="container-xl">
    <a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#aboutNav" aria-label="Ouvrir le menu"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="aboutNav">
      <div class="navbar-nav mx-auto nav-links"><a class="nav-link" href="index.php#logements">Explorer</a><a class="nav-link" href="index.php#comment-ca-marche">Comment ça marche</a><a class="nav-link active" href="a-propos.php">À propos</a><a class="nav-link" href="index.php#hotes">Devenir hôte</a><a class="nav-link" href="formules.php">Formules</a><a class="nav-link" href="contact.php">Contact</a></div>
      <div class="nav-actions"><a class="host-link" href="index.php#logements">Trouver un logement</a><a class="profile-btn" href="<?= htmlspecialchars($accountUrl, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= $connectedUser ? 'Mon espace' : 'Mon compte' ?>"><i class="bi <?= $connectedUser ? 'bi-person-check' : 'bi-person' ?>"></i></a></div>
    </div>
  </div>
</nav>
<main>
  <section class="about-hero">
    <div class="container-xl about-hero-grid">
      <div class="about-hero-copy" data-reveal>
        <span class="eyebrow"><span class="about-eyebrow-dot"></span> LE PROJET DERRIÈRE OLANO</span>
        <h1>J’ai créé Olano parce que je sais ce que signifie <em>chercher un toit.</em></h1>
        <p>À Lokossa, j’ai connu l’angoisse de ne pas trouver de logement. Cette épreuve a changé ma façon de voir la recherche d’un toit et m’a donné envie d’agir.</p>
        <a class="about-primary-link" href="#histoire">Découvrir mon histoire <i class="bi bi-arrow-down-right"></i></a>
      </div>
      <div class="about-hero-visual" data-reveal>
        <img src="https://images.unsplash.com/photo-1600566753190-17f0baa2a6c3?auto=format&fit=crop&w=1200&q=88" alt="Intérieur lumineux d’un logement accueillant" fetchpriority="high">
        <div class="about-image-caption"><span class="about-caption-icon"><i class="bi bi-house-heart"></i></span><span><strong>De cette épreuve est née Olano</strong><small>Une histoire vécue, une ambition en construction</small></span></div>
        <span class="about-visual-index">01 <i></i> 03</span>
      </div>
    </div>
    <div class="about-hero-orbit" aria-hidden="true"></div>
  </section>

  <section class="about-story" id="histoire">
    <div class="container-xl about-story-grid">
      <aside class="about-story-aside" data-reveal><span class="eyebrow">LE FONDATEUR</span><div class="about-founder-card"><div class="about-founder-photo"><?php if ($founderPhotoAvailable): ?><img src="assets/images/jude.jpg" alt="Portrait de Jude, fondateur d’Olano" loading="lazy"><?php else: ?><i class="bi bi-person"></i><span>Portrait de Jude</span><?php endif; ?></div><strong>Jude</strong><small>Fondateur d’Olano · 23 ans</small><span class="founder-location"><i class="bi bi-geo-alt"></i> Porto-Novo, Bénin</span><span class="founder-work">Développeur web<br>Importateur Chine–Bénin</span></div></aside>
      <article class="about-story-text" data-reveal>
        <span class="eyebrow">POURQUOI J’AI LANCÉ CE PROJET</span>
        <h2>Je sais ce que peut coûter <em>une recherche sans issue.</em></h2>
        <p>Je m’appelle Jude. J’ai 23 ans, je vis à Porto-Novo, je suis développeur web et importateur entre la Chine et le Bénin. Mais Olano est aussi né d’une expérience très personnelle.</p>
        <p>Quand je vivais à Lokossa, au Bénin, mon propriétaire nous a renvoyés du logement que nous occupions. Nous n’avions pas réussi à trouver un autre endroit et nous manquions d’argent. Pendant un mois, nous avons dormi dans la rue. Ceux qui étaient à mes côtés à cette période savent ce que nous avons traversé.</p>
        <p>Je connaissais aussi les longues démarches pour trouver une maison : marcher, demander, démarcher, recommencer. Les logements disponibles n’étaient pas toujours faciles à trouver ni accessibles à tous. J’ai voulu faire quelque chose face à cette réalité.</p>
        <p><strong>Olano est né de là :</strong> de l’envie de faciliter la rencontre entre les personnes qui cherchent un logement et celles qui en proposent. Ce projet commence avec le logement, mais ma vision ne s’arrête pas à cette première étape. Je veux le faire grandir et lui donner une portée bien plus grande.</p>
        <div class="about-founder-signature"><span class="signature-mark">J.</span><span><strong>Jude · Fondateur d’Olano</strong><small>Un projet imaginé à partir d’une expérience vécue</small></span></div>
      </article>
    </div>
  </section>

  <section class="about-beliefs">
    <div class="container-xl">
      <div class="about-section-heading" data-reveal><span class="eyebrow">CE QUI ME GUIDE</span><h2>Un projet construit autour <em>des personnes.</em></h2><p>Mon ambition est de rendre la recherche plus simple et de créer de meilleures possibilités pour les locataires et les hôtes.</p></div>
      <div class="row g-3 about-belief-grid">
        <div class="col-12 col-md-4" data-reveal><article class="about-belief-card"><span class="about-belief-icon"><i class="bi bi-compass"></i></span><span class="about-card-number">01</span><h3>Choisir plus facilement</h3><p>Des logements présentés clairement, avec des durées et des tarifs faciles à comprendre.</p></article></div>
        <div class="col-12 col-md-4" data-reveal><article class="about-belief-card"><span class="about-belief-icon warm"><i class="bi bi-chat-heart"></i></span><span class="about-card-number">02</span><h3>Créer un lien de confiance</h3><p>Locataires et hôtes peuvent échanger autour d’une demande de réservation.</p></article></div>
        <div class="col-12 col-md-4" data-reveal><article class="about-belief-card"><span class="about-belief-icon blue"><i class="bi bi-house-gear"></i></span><span class="about-card-number">03</span><h3>Donner de la place aux hôtes</h3><p>Propriétaires et professionnels disposent d’un espace pour présenter et suivre leurs annonces.</p></article></div>
      </div>
    </div>
  </section>

  <section class="about-next">
    <div class="container-xl about-next-inner" data-reveal>
      <div><span class="eyebrow light">LA SUITE S’ÉCRIT ENSEMBLE</span><h2>Le bon logement,<br><em>au bon moment.</em></h2><p>Explore les logements sur Olano ou rejoins le projet en proposant le tien.</p></div>
      <div class="about-next-actions"><a class="about-next-primary" href="index.php#logements">Explorer les logements <i class="bi bi-arrow-up-right"></i></a><a class="about-next-secondary" href="connexion.php?mode=inscription&profil=proprietaire">Proposer mon logement <i class="bi bi-arrow-right"></i></a></div>
      <span class="about-next-watermark" aria-hidden="true">olano.</span>
    </div>
  </section>
</main>
<footer class="site-footer about-footer"><div class="container-xl footer-main"><a class="brand footer-brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><p>Le bon logement, au bon moment.</p><div class="footer-links"><a href="index.php#logements">Explorer</a><a href="index.php#hotes">Devenir hôte</a><a href="a-propos.php">À propos</a><a href="contact.php">Nous contacter</a></div></div><div class="container-xl footer-bottom"><span>© <?= date('Y') ?> Olano. Tous droits réservés.</span><span>Fait avec soin au Bénin <i class="bi bi-heart-fill"></i></span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/js/about.js"></script>
</body></html>
