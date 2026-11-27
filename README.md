# 🏠 OLANO — Plateforme de recherche et de location de logements au Bénin

> Trouver, réserver et louer un logement (chambre, studio, appartement, villa…) en quelques clics, pour une **courte** comme pour une **longue durée**.

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.x-7952B3?logo=bootstrap&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-ES6-F7DF1E?logo=javascript&logoColor=black)
![Statut](https://img.shields.io/badge/version-1.0-green)

Projet de fin de formation en **Développement Web** — Institut de Multimédia Appliqué (IMA), Campus de Porto-Novo, promotion Octobre 2025.

---

## 📌 Contexte

Au Bénin, et notamment à Cotonou, la recherche d'un logement passe encore surtout par le bouche-à-oreille, les démarcheurs et les réseaux sociaux. Conséquences : perte de temps, déplacements inutiles, annonces obsolètes ou trompeuses, et aucune solution fiable pour les **réservations de courte durée** (à l'heure, à la journée, à la semaine).

**OLANO** centralise l'offre et la demande sur une seule plateforme, accessible depuis un ordinateur ou un smartphone.

## ✨ Fonctionnalités

### 👤 Locataire
- Création de compte et connexion
- Recherche multicritères : ville, quartier, type de logement, prix, nombre de chambres, disponibilité, équipements
- Consultation détaillée d'une annonce (photos, description, localisation, équipements, avis)
- Réservation en ligne avec dates d'arrivée et de départ
- Facture et paiement en ligne
- Suivi du statut de la réservation et notifications
- Avis et notes après le séjour

### 🏘️ Propriétaire (bailleur)
- Création de compte et gestion du profil
- Publication, modification et suppression d'annonces avec photos
- Formulaire adapté au type de bien (chambre, appartement, villa…)
- Définition du prix et des disponibilités
- Acceptation ou refus des demandes de réservation
- Tableau de bord : logements, réservations, demandes en attente

### 🛡️ Administrateur
- Gestion des utilisateurs (suspension, réactivation)
- Modération des annonces, des réservations et des avis
- Traitement des signalements et réclamations

### 🔁 Cycle de vie d'une réservation

```
Demande créée → En attente → Acceptée / Refusée → Confirmée (après paiement) → En cours → Terminée
                                                                    ↘ Annulée
```

Règles clés : pas de chevauchement de réservations sur un même logement, confirmation uniquement après paiement, avis possibles uniquement après un séjour terminé.

## 🧰 Technologies utilisées

| Couche | Technologie |
| --- | --- |
| Structure | HTML5 |
| Style | CSS3, Bootstrap 5.x |
| Interactivité | JavaScript |
| Serveur | PHP 8.x |
| Base de données | MySQL 8.x |
| Environnement local | XAMPP (Apache + PHP + MySQL), phpMyAdmin |
| Modélisation | MERISE (MCD, MLD, SLR) avec AnalyseSI |
| Versionnement | Git / GitHub |
| Éditeur | Visual Studio Code |

## 🗄️ Base de données

La base a été conçue avec la méthode **MERISE**. Elle comprend les tables suivantes :

| Table | Rôle |
| --- | --- |
| `Utilisateur` | Comptes propriétaires, locataires, administrateurs (distingués par un attribut `rôle`) |
| `Logement` | Annonces publiées par les propriétaires |
| `Catégorie` | Classement des logements (studio, appartement, villa, chambre…) |
| `Équipement` | Commodités (Wi-Fi, climatisation, parking…) |
| `Image` | Photos de chaque logement, avec ordre d'affichage |
| `Réservation` | Demandes d'occupation sur une période donnée |
| `Facture` | Facture émise pour chaque réservation |
| `Paiement` | Règlement d'une facture |
| `Avis` | Notes et commentaires des locataires |
| `Notification` | Messages envoyés aux utilisateurs |

## 🚀 Installation en local

### Prérequis
- [XAMPP](https://www.apachefriends.org/) (ou tout serveur Apache + PHP 8.x + MySQL 8.x)
- Un navigateur récent (Chrome, Firefox, Edge)
- Git

### Étapes

1. **Cloner le dépôt** dans le dossier `htdocs` de XAMPP
   ```bash
   cd C:/xampp/htdocs
   git clone https://github.com/<votre-compte>/<nom-du-depot>.git olano
   ```

2. **Démarrer** Apache et MySQL depuis le panneau de contrôle XAMPP.

3. **Créer la base de données** via phpMyAdmin (`http://localhost/phpmyadmin`) :
   - créer une base nommée `olano` (nom à adapter selon votre script) ;
   - importer le fichier SQL du projet (`database/olano.sql` — chemin à adapter).

4. **Configurer la connexion** à la base dans le fichier de configuration PHP (chemin à adapter) :
   ```php
   $host = 'localhost';
   $dbname = 'olano';
   $user = 'root';
   $password = '';
   ```

5. **Ouvrir l'application** : `http://localhost/olano`

## 📁 Structure du projet

```
olano/
├── ...            # à compléter avec l'arborescence réelle de votre projet
└── README.md
```

## 📸 Aperçu

<!-- Ajoutez vos captures d'écran dans un dossier /screenshots puis décommentez -->
<!--
![Page d'accueil](screenshots/accueil.png)
![Recherche](screenshots/recherche.png)
![Détail d'un logement](screenshots/detail.png)
-->

## 🔭 Perspectives

- Agent immobilier (gestion des logements pour le compte des propriétaires)
- Abonnements propriétaires (Gratuit / Standard / Premium) et commission sur les réservations
- Paiement Mobile Money (MTN, Moov) et carte bancaire
- Carte interactive pour la localisation des logements
- Connexion via Google / Facebook
- Extension à d'autres villes du Bénin

## 📚 Documentation

- **Cahier des charges** : plateforme de recherche et de location de logement, version 1.0 (juin 2026)
- **Rapport de fin de formation** : *Conception et réalisation d'une plateforme web de recherche de logements* (juillet 2026)

## 👨‍💻 Auteur

**Jude GBEGODO** — Étudiant en Développement Web, IMA Porto-Novo

Encadré par **M. Briand SAÏZONOU**, Professeur en Développement Web.

## 📄 Licence

Projet académique réalisé dans le cadre d'une formation professionnelle. Tous droits réservés © 2026 Jude GBEGODO.
