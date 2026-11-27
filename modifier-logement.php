<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'], ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_listing_csrf'] ??= bin2hex(random_bytes(32));
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$id = filter_var($_POST['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) { header('Location: dashboard-proprietaire.php#annonces'); exit; }
$error = '';
$allowedTypes = ['Chambre', 'Studio', 'Appartement', 'Maison', 'Villa', 'Autre'];
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $query = $pdo->prepare('SELECT id, type, titre, description, ville, quartier, adresse, duree, chambres, salles_bain, voyageurs, prix, unite_prix FROM logements WHERE id = :id AND proprietaire_id = :owner AND statut <> \'archive\'');
    $query->execute(['id'=>$id, 'owner'=>(int)$_SESSION['olano_user']['id']]);
    $listing = $query->fetch();
    if (!$listing) { header('Location: dashboard-proprietaire.php?annonce=introuvable#annonces'); exit; }
    try {
        require_once __DIR__ . '/config/categories-logements.php';
        $categoryRows = olanoCategoriesLogements($pdo);
        if ($categoryRows) $allowedTypes = array_column($categoryRows, 'nom');
        if (!in_array($listing['type'], $allowedTypes, true)) $allowedTypes[] = $listing['type'];
    } catch (Throwable $categoryException) {
        error_log('Olano edit categories fallback: ' . $categoryException->getMessage());
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['olano_listing_csrf'], (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Votre session a expiré. Rechargez la page.');
        $type = trim((string)($_POST['type'] ?? ''));
        $title = trim((string)($_POST['titre'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $city = trim((string)($_POST['ville'] ?? ''));
        $district = trim((string)($_POST['quartier'] ?? ''));
        $address = trim((string)($_POST['adresse'] ?? ''));
        $stay = (string)($_POST['duree'] ?? '');
        $priceUnit = $stay === 'Long séjour' ? 'mois' : (string)($_POST['unite_prix'] ?? '');
        $price = filter_var($_POST['prix'] ?? null, FILTER_VALIDATE_FLOAT);
        if (mb_strlen($title) < 8 || mb_strlen($title) > 120 || mb_strlen($description) < 30 || $district === '' || $address === '' || !in_array($type, $allowedTypes, true) || !in_array($city, ['Cotonou','Abomey-Calavi','Porto-Novo','Grand-Popo','Ouidah','Parakou','Autre'], true) || !in_array($stay, ['Courte durée','Long séjour'], true) || !in_array($priceUnit, ['heure','3_heures','journee','nuit','semaine','mois'], true) || ($stay === 'Long séjour' && $priceUnit !== 'mois') || ($stay === 'Courte durée' && $priceUnit === 'mois') || $price === false || $price < ($priceUnit === 'mois' ? 5000 : 500)) throw new RuntimeException('Vérifiez les champs obligatoires et le tarif minimum.');
        $statement = $pdo->prepare("UPDATE logements SET type=:type, titre=:title, description=:description, ville=:city, quartier=:district, adresse=:address, duree=:stay, chambres=:rooms, salles_bain=:baths, voyageurs=:guests, prix=:price, unite_prix=:unit, statut='en_attente' WHERE id=:id AND proprietaire_id=:owner");
        $statement->execute(['type'=>$type,'title'=>$title,'description'=>$description,'city'=>$city,'district'=>$district,'address'=>$address,'stay'=>$stay,'rooms'=>max(1,(int)($_POST['chambres']??1)),'baths'=>max(1,(int)($_POST['salles_bain']??1)),'guests'=>max(1,(int)($_POST['voyageurs']??1)),'price'=>$price,'unit'=>$priceUnit,'id'=>$id,'owner'=>(int)$_SESSION['olano_user']['id']]);
        try {
            require_once __DIR__ . '/config/journal-evenement.php';
            olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'annonce_modifiee', 'logement', (int)$id, ['ancien_titre' => $listing['titre'], 'nouveau_titre' => $title, 'ancienne_categorie' => $listing['type'], 'nouvelle_categorie' => $type, 'ancienne_ville' => $listing['ville'], 'nouvelle_ville' => $city, 'ancien_prix' => $listing['prix'], 'nouveau_prix' => $price, 'statut' => 'en_attente']);
        } catch (Throwable $journalException) { error_log('Olano listing edit journal error: ' . $journalException->getMessage()); }
        header('Location: dashboard-proprietaire.php?annonce=modifiee#annonces'); exit;
    }
} catch (RuntimeException $exception) { $error = $exception->getMessage(); }
catch (Throwable $exception) { error_log('Olano listing edit error: '.$exception->getMessage()); $error='La modification n’a pas pu être enregistrée. Réessayez.'; }
if (isset($_POST['titre'])) {
    $listing = array_merge($listing, ['type'=>$_POST['type']??$listing['type'],'titre'=>$_POST['titre']??$listing['titre'],'description'=>$_POST['description']??$listing['description'],'ville'=>$_POST['ville']??$listing['ville'],'quartier'=>$_POST['quartier']??$listing['quartier'],'adresse'=>$_POST['adresse']??$listing['adresse'],'duree'=>$_POST['duree']??$listing['duree'],'chambres'=>$_POST['chambres']??$listing['chambres'],'salles_bain'=>$_POST['salles_bain']??$listing['salles_bain'],'voyageurs'=>$_POST['voyageurs']??$listing['voyageurs'],'prix'=>$_POST['prix']??$listing['prix']]);
}
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Modifier une annonce — Olano</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/edit-listing.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="edit-listing-page"><nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="edit-back" href="dashboard-proprietaire.php#annonces"><i class="bi bi-arrow-left"></i> Retour à mes logements</a></div></nav><main class="edit-listing-main"><span class="eyebrow">GESTION DE VOTRE ANNONCE</span><h1>Modifier le logement</h1><p class="edit-intro">Mettez à jour les informations. Toute modification renvoie l’annonce en vérification avant sa remise en ligne.</p><?php if ($error): ?><div class="edit-error"><i class="bi bi-exclamation-circle"></i><?= e($error) ?></div><?php endif; ?><form method="post" class="edit-listing-form"><input type="hidden" name="id" value="<?= (int)$listing['id'] ?>"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_listing_csrf']) ?>"><div class="edit-field-grid"><label>Type<select name="type" required><?php foreach ($allowedTypes as $option): ?><option <?= $listing["type"]===$option?"selected":"" ?>><?= e($option) ?></option><?php endforeach; ?></select></label><label>Titre<input name="titre" required minlength="8" maxlength="120" value="<?= e($listing['titre']) ?>"></label><label>Ville<select name="ville" required><?php foreach (['Cotonou','Abomey-Calavi','Porto-Novo','Grand-Popo','Ouidah','Parakou','Autre'] as $option): ?><option <?= $listing['ville']===$option?'selected':'' ?>><?= e($option) ?></option><?php endforeach; ?></select></label><label>Quartier<input name="quartier" required value="<?= e($listing['quartier']) ?>"></label><label class="full">Adresse ou indications<input name="adresse" required value="<?= e($listing['adresse']) ?>"></label><label>Séjour<select name="duree" id="editStay"><option <?= $listing['duree']==='Courte durée'?'selected':'' ?>>Courte durée</option><option <?= $listing['duree']==='Long séjour'?'selected':'' ?>>Long séjour</option></select></label><label>Unité du tarif<select name="unite_prix" id="editPriceUnit"><?php foreach (['heure'=>'À l’heure','3_heures'=>'Forfait 3 heures','journee'=>'À la journée (24 h)','nuit'=>'À la nuit','semaine'=>'À la semaine','mois'=>'Au mois'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $listing['unite_prix']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><label>Prix (FCFA)<input type="number" name="prix" required min="<?= $listing['unite_prix']==='mois'?5000:500 ?>" step="500" value="<?= e($listing['prix']) ?>"></label><label>Chambres<input type="number" name="chambres" min="1" max="30" value="<?= (int)$listing['chambres'] ?>"></label><label>Salles de bain<input type="number" name="salles_bain" min="1" max="30" value="<?= (int)$listing['salles_bain'] ?>"></label><label>Voyageurs maximum<input type="number" name="voyageurs" min="1" max="50" value="<?= (int)$listing['voyageurs'] ?>"></label><label class="full">Description<textarea name="description" required minlength="30" rows="6"><?= e($listing['description']) ?></textarea></label></div><div class="edit-actions"><a href="dashboard-proprietaire.php#annonces">Annuler</a><button type="submit">Enregistrer les modifications <i class="bi bi-arrow-right"></i></button></div></form></main><script>const stay=document.getElementById("editStay"),unit=document.getElementById("editPriceUnit"),price=document.querySelector("[name=prix]");function syncPriceUnit(){const monthly=stay.value==="Long séjour";[...unit.options].forEach(option=>{option.hidden=monthly?option.value!=="mois":option.value==="mois"});if(monthly)unit.value="mois";else if(unit.value==="mois")unit.value="nuit";price.min=unit.value==="mois"?"5000":"500"}stay.addEventListener("change",syncPriceUnit);unit.addEventListener("change",syncPriceUnit);syncPriceUnit();</script></body></html>
