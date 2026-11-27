<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'], ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SESSION['olano_user']['profil'] === 'proprietaire') {
    try {
        require_once __DIR__ . '/config/database.php';
        $verification = olanoDatabase()->prepare('SELECT verification_statut FROM utilisateurs WHERE id = :id AND profil = \'proprietaire\'');
        $verification->execute(['id' => (int)$_SESSION['olano_user']['id']]);
        if ($verification->fetchColumn() !== 'verifie') {
            header('Location: verification-proprietaire.php?message=requis');
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Olano owner verification check error: ' . $exception->getMessage());
        http_response_code(503);
        exit('La vérification du compte est temporairement indisponible. Réessayez plus tard.');
    }
}
$_SESSION['olano_listing_csrf'] ??= bin2hex(random_bytes(32));
$allowedTypes = ['Chambre', 'Studio', 'Appartement', 'Maison', 'Villa', 'Autre'];
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/categories-logements.php';
    $categoryRows = olanoCategoriesLogements(olanoDatabase());
    if ($categoryRows) $allowedTypes = array_column($categoryRows, 'nom');
} catch (Throwable $categoryException) {
    error_log('Olano listing categories fallback: ' . $categoryException->getMessage());
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $type = trim((string)($_POST['type'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));
    $district = trim((string)($_POST['district'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $stay = (string)($_POST['stay'] ?? '');
    $priceUnit = $stay === 'Long séjour' ? 'mois' : (string)($_POST['price_unit'] ?? '');
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $allowedCities = ['Cotonou', 'Abomey-Calavi', 'Porto-Novo', 'Grand-Popo', 'Ouidah', 'Parakou', 'Autre'];
    $allowedEquipment = ['Wi-Fi', 'Climatisation', 'Piscine', 'Cuisine équipée', 'Télévision', 'Réfrigérateur', 'Machine à laver', 'Eau courante', 'Électricité permanente', 'Groupe électrogène', 'Parking', 'Jardin ou terrasse', 'Sécurité 24h/24', 'Caméras', 'Balcon', 'Ascenseur'];
    $equipment = array_values(array_intersect($allowedEquipment, (array)($_POST['equipment'] ?? [])));
    $files = $_FILES['photos'] ?? null;
    $uploadError = null;

    if (!hash_equals($_SESSION['olano_listing_csrf'], $csrf)) {
        $uploadError = 'Votre session a expiré. Rechargez le formulaire et réessayez.';
    } elseif (!in_array($type, $allowedTypes, true) || mb_strlen($title) < 8 || mb_strlen($title) > 120 || mb_strlen($description) < 30 || !in_array($city, $allowedCities, true) || $district === '' || $address === '' || !in_array($stay, ['Courte durée', 'Long séjour'], true) || !in_array($priceUnit, ['heure','3_heures','journee','nuit','semaine','mois'], true) || ($stay === 'Long séjour' && $priceUnit !== 'mois') || ($stay === 'Courte durée' && $priceUnit === 'mois') || $price === false || $price < ($priceUnit === 'mois' ? 5000 : 500)) {
        $uploadError = 'Vérifiez les champs obligatoires et le montant du tarif.';
    } elseif (!is_array($files) || !isset($files['name']) || count($files['name']) < 1 || count($files['name']) > 8) {
        $uploadError = 'Ajoutez entre 1 et 8 photos du logement.';
    } else {
        $validFiles = [];
        $mimeExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        foreach ($files['name'] as $index => $originalName) {
            if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($files['size'][$index] ?? 0) > 7 * 1024 * 1024) {
                $uploadError = 'Chaque photo doit faire moins de 7 Mo. Vérifiez aussi la configuration d’envoi de fichiers PHP.';
                break;
            }
            $tmpName = $files['tmp_name'][$index] ?? '';
            $mime = is_uploaded_file($tmpName) ? $finfo->file($tmpName) : false;
            if (!$mime || !isset($mimeExtensions[$mime])) {
                $uploadError = 'Utilisez uniquement des images JPG, PNG ou WEBP.';
                break;
            }
            $validFiles[] = ['tmp' => $tmpName, 'extension' => $mimeExtensions[$mime]];
        }
        if (!$uploadError) {
            $savedFiles = [];
            try {
                require_once __DIR__ . '/config/database.php';
                $pdo = olanoDatabase();
                try {
                    require_once __DIR__ . '/config/synchroniser-abonnement.php';
                    olanoSynchroniserAbonnement($pdo, (int)$_SESSION['olano_user']['id']);
                } catch (Throwable $syncException) {
                    error_log('Olano subscription sync skipped: ' . $syncException->getMessage());
                }
                require_once __DIR__ . '/config/lire-formules.php';
                $plans = olanoLireFormules($pdo);
                $planQuery = $pdo->prepare("SELECT formule FROM abonnements WHERE utilisateur_id = :user AND statut = 'actif' AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_creation DESC LIMIT 1");
                $planQuery->execute(['user' => (int)$_SESSION['olano_user']['id']]);
                $planKey = $planQuery->fetchColumn() ?: 'gratuit';
                $plan = $plans[$planKey] ?? $plans['gratuit'];
                if ($plan['limit'] !== null) {
                    $countQuery = $pdo->prepare("SELECT COUNT(*) FROM logements WHERE proprietaire_id = :user AND statut IN ('publie', 'en_attente')");
                    $countQuery->execute(['user' => (int)$_SESSION['olano_user']['id']]);
                    $listingCount = (int)$countQuery->fetchColumn();
                    if ($listingCount >= $plan['limit']) {
                        throw new DomainException('Votre formule ' . $plan['name'] . ' autorise ' . $plan['limit'] . ' annonces actives. Consultez la page Formules pour choisir une autre offre.');
                    }
                }
                $pdo->beginTransaction();
                $statement = $pdo->prepare('INSERT INTO logements (proprietaire_id, type, titre, description, ville, quartier, adresse, duree, chambres, salles_bain, voyageurs, equipe, meuble, prix, unite_prix, statut) VALUES (:owner, :type, :title, :description, :city, :district, :address, :stay, :rooms, :baths, :guests, :equipment, :furnished, :price, :price_unit, \'en_attente\')');
                $statement->execute([
                    'owner' => (int)$_SESSION['olano_user']['id'], 'type' => $type, 'title' => $title,
                    'description' => $description, 'city' => $city, 'district' => $district, 'address' => $address,
                    'stay' => $stay, 'rooms' => max(1, (int)($_POST['rooms'] ?? 1)),
                    'baths' => max(1, (int)($_POST['baths'] ?? 1)), 'guests' => max(1, (int)($_POST['guests'] ?? 1)),
                    'equipment' => json_encode($equipment, JSON_UNESCAPED_UNICODE), 'furnished' => isset($_POST['furnished']) ? 1 : 0,
                    'price' => $price, 'price_unit' => $priceUnit,
                ]);
                $listingId = (int)$pdo->lastInsertId();
                try {
                    require_once __DIR__ . '/config/journal-evenement.php';
                    olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'annonce_deposee', 'logement', $listingId, ['titre' => $title, 'statut' => 'en_attente', 'ville' => $city, 'quartier' => $district]);
                } catch (Throwable $journalException) { error_log('Olano listing creation journal error: ' . $journalException->getMessage()); }
                $uploadDir = __DIR__ . '/uploads/logements';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    throw new RuntimeException('Le dossier de photos ne peut pas être créé.');
                }
                $photoStatement = $pdo->prepare('INSERT INTO photos_logements (logement_id, chemin, ordre) VALUES (:listing_id, :path, :position)');
                foreach ($validFiles as $position => $file) {
                    $filename = bin2hex(random_bytes(20)) . '.' . $file['extension'];
                    $relativePath = 'uploads/logements/' . $filename;
                    if (!move_uploaded_file($file['tmp'], $uploadDir . '/' . $filename)) {
                        throw new RuntimeException('Une photo n’a pas pu être enregistrée.');
                    }
                    $savedFiles[] = $uploadDir . '/' . $filename;
                    $photoStatement->execute(['listing_id' => $listingId, 'path' => $relativePath, 'position' => $position]);
                }
                $pdo->commit();
                header('Location: dashboard-proprietaire.php?annonce=envoyee');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                foreach ($savedFiles as $savedFile) if (is_file($savedFile)) unlink($savedFile);
                error_log('Olano listing error: ' . $exception->getMessage());
                if ($exception instanceof DomainException) {
                    $uploadError = $exception->getMessage();
                } elseif ($exception instanceof PDOException) {
                    $mysqlError = (int)($exception->errorInfo[1] ?? 0);
                    $uploadError = 'La base de données a refusé l’annonce (erreur ' . $mysqlError . '). Rechargez le formulaire et réessayez; si le problème persiste, transmettez ce numéro à l’administrateur.';
                } elseif ($exception instanceof RuntimeException) {
                    $uploadError = $exception->getMessage();
                } else {
                    $uploadError = 'L’annonce n’a pas pu être enregistrée. Vérifiez les champs et les photos, puis réessayez.';
                }
            }
        }
    }
    if ($uploadError) {
        $_SESSION['olano_listing_error'] = $uploadError;
        header('Location: publier-logement.php?erreur=publication');
        exit;
    }
}
$listingError = $_SESSION['olano_listing_error'] ?? '';
unset($_SESSION['olano_listing_error']);
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ajouter un logement — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/listing-form.css?v=20261024-publish-errors" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head>
<body class="listing-form-page" data-error="<?= htmlspecialchars($listingError, ENT_QUOTES, 'UTF-8') ?>" data-csrf="<?= htmlspecialchars($_SESSION['olano_listing_csrf'], ENT_QUOTES, 'UTF-8') ?>"><nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><div class="publish-nav-right"><a href="dashboard-proprietaire.php"><i class="bi bi-arrow-left"></i> Retour au tableau de bord</a><span class="topbar-avatar">JG</span></div></div></nav>
<main class="publish-main"><div class="publish-header"><span class="eyebrow">ESPACE PROPRIÉTAIRE</span><h1>Faisons découvrir <em>votre logement.</em></h1><p>Quelques informations suffisent pour créer votre annonce.</p><p><a href="formules.php"><i class="bi bi-gem"></i> Voir les formules et leurs limites d’annonces</a></p></div><?php if ($listingError !== ''): ?><div class="publish-error-banner" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span><?= htmlspecialchars($listingError, ENT_QUOTES, 'UTF-8') ?></span></div><?php endif; ?><div class="publish-layout"><form id="listingForm" class="publish-form" method="post" action="publier-logement.php" enctype="multipart/form-data" novalidate>
<section class="form-section"><div class="form-section-heading"><span class="section-number">01</span><div><h2>Parlez-nous du logement</h2><p>Les informations principales de votre annonce.</p></div></div><div class="field-grid"><label class="publish-field full"><span>TYPE DE LOGEMENT</span><select id="propertyType" required><option value="">Choisissez une catégorie</option><?php foreach ($allowedTypes as $categoryName): ?><option value="<?= htmlspecialchars($categoryName, ENT_QUOTES, "UTF-8") ?>"><?= htmlspecialchars($categoryName, ENT_QUOTES, "UTF-8") ?></option><?php endforeach; ?></select><small class="form-error">Sélectionnez un type de logement.</small></label><label class="publish-field full"><span>TITRE DE L’ANNONCE</span><input required minlength="8" maxlength="80" type="text" placeholder="Ex. Studio lumineux près de la plage"><small>Choisissez un titre clair et facile à retenir.</small><small class="form-error">Ajoutez un titre d’au moins 8 caractères.</small></label><label class="publish-field full"><span>DESCRIPTION</span><textarea required minlength="30" rows="4" placeholder="Décrivez le logement, son ambiance et ce qui le rend agréable…"></textarea><small class="form-error">Votre description doit contenir au moins 30 caractères.</small></label><label class="publish-field"><span>VILLE</span><select required><option value="">Choisissez une ville</option><option>Cotonou</option><option>Abomey-Calavi</option><option>Porto-Novo</option><option>Grand-Popo</option><option>Ouidah</option><option>Parakou</option><option>Autre</option></select></label><label class="publish-field"><span>QUARTIER</span><input required type="text" placeholder="Ex. Fidjrossè"></label><label class="publish-field full"><span>ADRESSE OU INDICATIONS</span><input required type="text" placeholder="Rue, repère ou point de référence"></label></div></section>
<section class="form-section"><div class="form-section-heading"><span class="section-number">02</span><div><h2>Quel type de séjour proposez-vous ?</h2><p>Définissez le mode de location et la période de facturation.</p></div></div><div class="stay-options"><label><input type="radio" name="stayType" value="Courte durée" checked><span><i class="bi bi-clock-history"></i><strong>Courte durée</strong><small>À l’heure, à la journée, à la nuit ou à la semaine</small></span></label><label><input type="radio" name="stayType" value="Long séjour"><span><i class="bi bi-calendar3"></i><strong>Long séjour</strong><small>Tarif mensuel, logement loué au mois</small></span></label></div><label class="publish-field price-unit-field"><span>UNITÉ DE FACTURATION</span><select id="priceUnitSelect"><option value="heure">À l’heure</option><option value="3_heures">Forfait 3 heures</option><option value="journee">À la journée (24 h)</option><option value="nuit" selected>À la nuit</option><option value="semaine">À la semaine</option><option value="mois">Au mois</option></select></label><div class="field-grid room-fields"><label class="publish-field"><span>CHAMBRES</span><select><option>1 chambre</option><option>2 chambres</option><option>3 chambres</option><option>4 chambres et plus</option></select></label><label class="publish-field"><span>SALLES DE BAIN</span><select><option>1 salle de bain</option><option>2 salles de bain</option><option>3 salles de bain et plus</option></select></label><label class="publish-field"><span>VOYAGEURS MAXIMUM</span><select><option>1 personne</option><option>2 personnes</option><option>3 personnes</option><option>4 personnes</option><option>5 personnes et plus</option></select></label></div></section>
<section class="form-section"><div class="form-section-heading"><span class="section-number">03</span><div><h2>Les petits plus du logement</h2><p>Sélectionnez uniquement les équipements disponibles.</p></div></div><div class="equipment-grid" id="equipmentGrid"><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-wifi"></i> Wi-Fi</span></label><label class="equipment-option" data-for="room"><input type="checkbox"><span><i class="bi bi-snow"></i> Climatisation</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-water"></i> Piscine</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-cup-hot"></i> Cuisine équipée</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-tv"></i> Télévision</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-refrigerator"></i> Réfrigérateur</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-washing-machine"></i> Machine à laver</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-droplet"></i> Eau courante</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-lightning-charge"></i> Électricité permanente</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-lightning"></i> Groupe électrogène</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-car-front"></i> Parking</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-tree"></i> Jardin ou terrasse</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-shield-check"></i> Sécurité 24h/24</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-camera-video"></i> Caméras</span></label><label class="equipment-option" data-for="home"><input type="checkbox"><span><i class="bi bi-door-open"></i> Balcon</span></label><label class="equipment-option" data-for="all"><input type="checkbox"><span><i class="bi bi-p-circle"></i> Ascenseur</span></label></div><div class="furnishing-toggle"><span>Le logement est-il meublé ?</span><label><input type="checkbox" id="furnished"><span class="toggle-track"></span><strong id="furnishedLabel">Non</strong></label></div></section>
<section class="form-section"><div class="form-section-heading"><span class="section-number">04</span><div><h2>Ajoutez de belles photos</h2><p>Les annonces avec photos attirent davantage de voyageurs.</p></div></div><label class="photo-upload" for="photosInput"><input id="photosInput" type="file" accept="image/*" multiple><span class="upload-icon"><i class="bi bi-cloud-arrow-up"></i></span><strong>Glissez vos images ici ou <em>parcourez vos fichiers</em></strong><small>JPG, PNG ou WEBP · 8 photos maximum</small></label><div class="photo-preview-grid" id="photoPreview"></div><small class="form-error photo-error">Ajoutez au moins une photo pour continuer.</small></section>
<section class="form-section"><div class="form-section-heading"><span class="section-number">05</span><div><h2>Définissez votre tarif</h2><p>Le prix est indiqué en francs CFA (FCFA).</p></div></div><div class="price-input-row"><label class="publish-field"><span>PRIX PAR <b id="priceUnitLabel">NUIT</b></span><div class="price-input"><input required type="number" min="500" step="500" placeholder="Ex. 18 000"><span>FCFA</span></div><small class="form-error">Saisissez un prix valide.</small></label><div class="price-preview"><i class="bi bi-info-circle"></i><span>Le total sera calculé selon la durée et l’unité choisies.</span></div></div></section>
<div class="publish-actions"><a href="dashboard-proprietaire.php" class="cancel-publish">Enregistrer plus tard</a><button type="submit" class="publish-submit">Prévisualiser mon annonce <i class="bi bi-arrow-right"></i></button></div></form>
<aside class="publish-aside"><div class="preview-card"><span class="eyebrow">VOTRE ANNONCE PREND FORME</span><div class="preview-image" id="previewImage"><i class="bi bi-house"></i><span>Vos photos s’afficheront ici</span></div><div class="preview-meta"><span id="previewType">Votre logement</span><span><i class="bi bi-star-fill"></i> Nouvelle annonce</span></div><h3 id="previewTitle">Le titre de votre annonce</h3><p id="previewPlace"><i class="bi bi-geo-alt"></i> Ville, quartier</p><strong class="preview-price" id="previewPrice">Votre prix <small>FCFA / nuit</small></strong></div><div class="publish-tip"><i class="bi bi-lightbulb"></i><div><strong>Une annonce qui inspire confiance</strong><p>Ajoutez des photos lumineuses et décrivez avec précision les équipements et le quartier.</p></div></div></aside></div></main>
<div class="toast-container position-fixed bottom-0 end-0 p-3"><div class="toast border-0 shadow" id="publishToast"><div class="toast-body"><i class="bi bi-info-circle me-2"></i><span>La publication sera disponible après connexion à la base de données.</span></div></div></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/js/listing-form.js"></script></body></html>
