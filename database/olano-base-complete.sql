-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: olano
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `abonnements`
--

DROP TABLE IF EXISTS `abonnements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `abonnements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned NOT NULL,
  `formule` enum('gratuit','standard','premium') NOT NULL,
  `periode` enum('mensuel','trimestriel','annuel') NOT NULL DEFAULT 'mensuel',
  `montant` decimal(12,2) NOT NULL DEFAULT 0.00,
  `statut` enum('actif','en_attente_paiement','expire','annule') NOT NULL DEFAULT 'en_attente_paiement',
  `date_debut` date DEFAULT NULL,
  `date_fin` date DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_abonnements_utilisateur_statut` (`utilisateur_id`,`statut`,`date_creation`),
  KEY `idx_abonnements_echeance` (`statut`,`date_fin`),
  CONSTRAINT `fk_abonnements_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `abonnements`
--

LOCK TABLES `abonnements` WRITE;
/*!40000 ALTER TABLE `abonnements` DISABLE KEYS */;
INSERT INTO `abonnements` VALUES (1,1,'gratuit','mensuel',0.00,'expire','2026-10-20','2026-10-21','2026-10-20 11:17:36','2026-10-22 08:46:43'),(2,4,'gratuit','mensuel',0.00,'expire','2026-10-20','2026-10-19','2026-10-20 11:17:36','2026-10-20 11:43:49'),(4,4,'premium','trimestriel',45000.00,'annule',NULL,NULL,'2026-10-20 11:27:32','2026-10-20 11:27:48'),(5,4,'premium','mensuel',15000.00,'annule',NULL,NULL,'2026-10-20 11:27:48','2026-10-20 11:29:55'),(6,4,'standard','mensuel',5000.00,'annule',NULL,NULL,'2026-10-20 11:29:55','2026-10-20 11:41:23'),(7,4,'premium','mensuel',15000.00,'expire','2026-10-20','2026-10-21','2026-10-20 11:41:23','2026-10-22 08:46:50'),(8,4,'standard','mensuel',5000.00,'actif','2026-10-22','2026-11-22','2026-10-20 12:01:26','2026-10-22 08:46:50'),(9,1,'standard','mensuel',5000.00,'expire','2026-10-22','2026-10-22','2026-10-22 07:51:52','2026-10-22 11:33:14'),(10,1,'gratuit','mensuel',0.00,'expire','2026-10-22','2026-10-21','2026-10-22 11:33:14','2026-10-22 15:51:25'),(11,1,'standard','mensuel',5000.00,'expire','2026-10-22','2026-10-23','2026-10-22 11:33:19','2026-10-24 10:11:47'),(12,6,'gratuit','mensuel',0.00,'expire','2026-10-23','2026-10-23','2026-10-23 07:38:51','2026-10-24 10:11:34'),(34,6,'standard','mensuel',5000.00,'annule',NULL,NULL,'2026-10-23 07:42:37','2026-10-23 07:43:42'),(35,6,'premium','mensuel',15000.00,'actif','2026-10-24','2026-11-24','2026-10-23 07:43:42','2026-10-24 10:11:34'),(36,1,'standard','mensuel',5000.00,'actif','2026-10-24','2026-11-24','2026-10-23 07:58:43','2026-10-24 10:11:47'),(37,7,'gratuit','mensuel',0.00,'actif','2026-10-24',NULL,'2026-10-24 09:19:08','2026-10-24 09:19:08'),(38,8,'gratuit','mensuel',0.00,'actif','2026-10-24',NULL,'2026-10-24 10:33:05','2026-10-24 10:33:05');
/*!40000 ALTER TABLE `abonnements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `avis`
--

DROP TABLE IF EXISTS `avis`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `avis` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `logement_id` bigint(20) unsigned NOT NULL,
  `locataire_id` bigint(20) unsigned NOT NULL,
  `note` tinyint(3) unsigned NOT NULL,
  `commentaire` varchar(1000) NOT NULL,
  `statut` enum('publie','masque') NOT NULL DEFAULT 'publie',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_avis_reservation` (`reservation_id`),
  KEY `idx_avis_logement` (`logement_id`,`statut`,`date_creation`),
  KEY `fk_avis_locataire` (`locataire_id`),
  CONSTRAINT `fk_avis_locataire` FOREIGN KEY (`locataire_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_avis_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_avis_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `avis`
--

LOCK TABLES `avis` WRITE;
/*!40000 ALTER TABLE `avis` DISABLE KEYS */;
/*!40000 ALTER TABLE `avis` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories_logements`
--

DROP TABLE IF EXISTS `categories_logements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories_logements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(60) NOT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_logements_nom` (`nom`),
  KEY `idx_categories_logements_actif` (`actif`,`nom`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories_logements`
--

LOCK TABLES `categories_logements` WRITE;
/*!40000 ALTER TABLE `categories_logements` DISABLE KEYS */;
INSERT INTO `categories_logements` VALUES (1,'Chambre',1,'2026-10-24 10:02:14'),(2,'Studio',1,'2026-10-24 10:02:14'),(3,'Appartement',1,'2026-10-24 10:02:14'),(4,'Maison',1,'2026-10-24 10:02:14'),(5,'Villa',1,'2026-10-24 10:02:14'),(6,'Autre',1,'2026-10-24 10:02:14'),(7,'Hotel',0,'2026-10-24 10:48:25'),(8,'Motel',0,'2026-10-24 10:48:41');
/*!40000 ALTER TABLE `categories_logements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `conversations_logements`
--

DROP TABLE IF EXISTS `conversations_logements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `conversations_logements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `logement_id` bigint(20) unsigned NOT NULL,
  `locataire_id` bigint(20) unsigned NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `derniere_activite` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conversation_logement_locataire` (`logement_id`,`locataire_id`),
  KEY `idx_conversations_locataire` (`locataire_id`,`derniere_activite`),
  KEY `idx_conversations_logement` (`logement_id`,`derniere_activite`),
  CONSTRAINT `fk_conversations_locataire` FOREIGN KEY (`locataire_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conversations_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `conversations_logements`
--

LOCK TABLES `conversations_logements` WRITE;
/*!40000 ALTER TABLE `conversations_logements` DISABLE KEYS */;
INSERT INTO `conversations_logements` VALUES (1,4,3,'2026-11-16 08:09:04','2026-11-16 08:09:04');
/*!40000 ALTER TABLE `conversations_logements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `demandes_visite`
--

DROP TABLE IF EXISTS `demandes_visite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `demandes_visite` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `logement_id` bigint(20) unsigned NOT NULL,
  `locataire_id` bigint(20) unsigned NOT NULL,
  `message` varchar(1000) DEFAULT NULL,
  `disponibilite_souhaitee` datetime NOT NULL,
  `rendez_vous` datetime DEFAULT NULL,
  `statut` enum('demandee','acceptee','refusee','payee','annulee') NOT NULL DEFAULT 'demandee',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_demandes_visite_hote` (`logement_id`,`statut`,`date_creation`),
  KEY `idx_demandes_visite_locataire` (`locataire_id`,`date_creation`),
  CONSTRAINT `fk_demandes_visite_locataire` FOREIGN KEY (`locataire_id`) REFERENCES `utilisateurs` (`id`),
  CONSTRAINT `fk_demandes_visite_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `demandes_visite`
--

LOCK TABLES `demandes_visite` WRITE;
/*!40000 ALTER TABLE `demandes_visite` DISABLE KEYS */;
/*!40000 ALTER TABLE `demandes_visite` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `favoris`
--

DROP TABLE IF EXISTS `favoris`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `favoris` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned NOT NULL,
  `logement_ref` varchar(40) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_favori_utilisateur_logement` (`utilisateur_id`,`logement_ref`),
  CONSTRAINT `fk_favori_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `favoris`
--

LOCK TABLES `favoris` WRITE;
/*!40000 ALTER TABLE `favoris` DISABLE KEYS */;
INSERT INTO `favoris` VALUES (1,3,'2','2026-10-20 10:35:30'),(3,3,'db-3','2026-11-15 22:26:24');
/*!40000 ALTER TABLE `favoris` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `journal_activite_admin`
--

DROP TABLE IF EXISTS `journal_activite_admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journal_activite_admin` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `administrateur_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entite_type` varchar(40) NOT NULL,
  `entite_id` bigint(20) unsigned DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_journal_admin_date` (`date_creation`),
  KEY `idx_journal_admin_entite` (`entite_type`,`entite_id`),
  KEY `fk_journal_admin_user` (`administrateur_id`),
  CONSTRAINT `fk_journal_admin_user` FOREIGN KEY (`administrateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `journal_activite_admin`
--

LOCK TABLES `journal_activite_admin` WRITE;
/*!40000 ALTER TABLE `journal_activite_admin` DISABLE KEYS */;
INSERT INTO `journal_activite_admin` VALUES (1,2,'proprietaire_verifie','utilisateur',1,NULL,'2026-10-24 10:00:54'),(2,2,'abonnement_active','abonnement',35,'{\"utilisateur_id\":6,\"formule\":\"premium\",\"periode\":\"mensuel\"}','2026-10-24 10:11:34'),(3,2,'abonnement_active','abonnement',36,'{\"utilisateur_id\":1,\"formule\":\"standard\",\"periode\":\"mensuel\"}','2026-10-24 10:11:47'),(4,2,'rapport_exporte','rapport',NULL,'{\"rapport\":\"utilisateurs\",\"format\":\"csv\"}','2026-10-24 10:20:41'),(5,2,'compte_suspendu','utilisateur',7,'{\"profil\":\"proprietaire\"}','2026-10-24 10:23:06'),(6,2,'compte_reactive','utilisateur',7,'{\"profil\":\"proprietaire\"}','2026-10-24 10:27:30'),(7,2,'proprietaire_verifie','utilisateur',8,NULL,'2026-10-24 10:35:10'),(8,2,'rapport_exporte','rapport',NULL,'{\"rapport\":\"utilisateurs\",\"format\":\"pdf\"}','2026-10-24 10:35:43'),(9,2,'categorie_ajoutee','categorie',7,'{\"nom\":\"Hotel\"}','2026-10-24 10:48:25'),(10,2,'categorie_ajoutee','categorie',8,'{\"nom\":\"Motel\"}','2026-10-24 10:48:41'),(11,2,'categorie_desactivee','categorie',8,'{\"nom\":\"Motel\"}','2026-10-24 10:48:48'),(12,2,'categorie_desactivee','categorie',7,'{\"nom\":\"Hotel\"}','2026-10-24 10:49:04'),(13,2,'annonce_approuvee','logement',4,NULL,'2026-10-24 10:56:58');
/*!40000 ALTER TABLE `journal_activite_admin` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `logements`
--

DROP TABLE IF EXISTS `logements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `logements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `proprietaire_id` bigint(20) unsigned NOT NULL,
  `type` varchar(40) NOT NULL,
  `titre` varchar(120) NOT NULL,
  `description` text NOT NULL,
  `ville` varchar(100) NOT NULL,
  `quartier` varchar(120) NOT NULL,
  `adresse` varchar(255) NOT NULL,
  `duree` enum('Courte durée','Long séjour') NOT NULL,
  `chambres` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `salles_bain` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `voyageurs` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `equipe` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`equipe`)),
  `meuble` tinyint(1) NOT NULL DEFAULT 0,
  `prix` decimal(12,2) NOT NULL,
  `unite_prix` enum('heure','3_heures','journee','nuit','semaine','mois') NOT NULL,
  `statut` enum('en_attente','publie','suspendu','archive') NOT NULL DEFAULT 'en_attente',
  `abonnement_suspendu` tinyint(1) NOT NULL DEFAULT 0,
  `statut_avant_abonnement` enum('en_attente','publie') DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_logements_proprietaire` (`proprietaire_id`),
  KEY `idx_logements_statut` (`statut`),
  KEY `idx_logements_ville_type` (`ville`,`type`),
  CONSTRAINT `fk_logements_proprietaire` FOREIGN KEY (`proprietaire_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `logements`
--

LOCK TABLES `logements` WRITE;
/*!40000 ALTER TABLE `logements` DISABLE KEYS */;
INSERT INTO `logements` VALUES (1,1,'Appartement','APPARTEMENT','APPARTEMENT COTONOU SITUER A AGLA A QUELQUE METTRE DU BAR CHOCOZI','Cotonou','AGLA','123','Courte durée',1,1,2,'[\"Wi-Fi\",\"Piscine\",\"Télévision\",\"Réfrigérateur\",\"Électricité permanente\",\"Parking\",\"Sécurité 24h\\/24\"]',1,45000.00,'nuit','suspendu',0,NULL,'2026-10-20 08:27:32','2026-10-20 09:00:23'),(2,1,'Appartement','APPARTEMENT MEUBLÉ À LOUER À COTONOU FIDJROSSÈ','Il est mis en location à Cotonou, au quartier Fidjrossè-centre à 50m du nouveau goudron et 5 minutes du Carrefour après Erevan, un appartement duplex de 3 chambres salon meublés avec :\r\n\r\nTrois chambres salon équipés\r\ndont chacune avec sa salle de bain\r\nToilette visiteurs\r\nUne vaste cuisine bien équipée\r\nChauffe-eau, machine à laver / balcon privé\r\nLa résidence dispose de:\r\nConnexion internet fibre optique\r\nUn abonnement Canal+ & Netflix\r\nUn groupe électrogène,\r\nCaméra de vidéo-surveillance\r\nAgent sécurité permanent\r\nUn vaste parking surveillé au sous-sol\r\nTarif journalier: 80.000 FCFA la nuitée (5 au minimum)\r\nLoyer mensuel : 950.000 FCFA\r\n\r\nHonoraires immobiliers à payer par le client','Cotonou','FIDJROSSE','Fidjrossè-centre à 50m du nouveau goudron et 5 minutes du Carrefour après Erevan','Courte durée',3,2,4,'[\"Wi-Fi\",\"Climatisation\",\"Piscine\",\"Cuisine équipée\",\"Télévision\",\"Réfrigérateur\",\"Machine à laver\",\"Eau courante\",\"Électricité permanente\",\"Groupe électrogène\",\"Parking\",\"Jardin ou terrasse\",\"Sécurité 24h\\/24\",\"Caméras\",\"Balcon\"]',1,80000.00,'nuit','publie',0,NULL,'2026-10-20 09:23:27','2026-10-20 09:26:17'),(3,4,'Autre','MAISON A LOUER','MAISON A LA OUER A PORTO NOVO NON LOINS DU CEG MALE','Porto-Novo','MALE','MALE','Long séjour',2,1,4,'[]',0,50000.00,'mois','publie',0,NULL,'2026-10-20 11:15:57','2026-10-22 08:48:53'),(4,8,'Maison','APPARTEMENT MEUBLE D’UNE CHAMBRE ET UN SALON A AKASSATO','Découvrez le joyau intemporel qu’est l’appartement meublé T2 « SAINT PIERRE ET PAUL » de KEONA RESIDENCE. Chaque détail de cet appartement exceptionnel a été conçu pour offrir à ses invités un confort sensoriel incomparable. Profitez de journées enchanteresses, de moments de détente pétillants et détendez-vous dans un cadre au design exceptionnel fait pour vous.\r\nSitué dans le centre d’Akassato au BENIN, à moins de cinq minutes du supermarché EREVAN CALAVI (SUPER U CALAVI), cet appartement est situé sur une rue animée, juste en face du Bar Restaurant chez ADE.\r\nLes commodités offertes par cet appartement de standing sont tout simplement incroyables. Un salon moderne, une décoration de bon goût, un agent de sécurité 24h/24 et 7j/7, une smart TV, une machine à eau FIFA gratuite, un abonnement Canal Plus, un lit entièrement fait, des serviettes, une salle de bain moderne avec chauffe-eau, une cuisine moderne entièrement équipée avec tous les ustensiles nécessaires, un excellent éclairage de la maison, et bien plus encore. De plus, il y a de nombreux restaurants, supermarchés, pharmacies, et autres commodités à proximité de l’appartement.','Abomey-Calavi','akassato','akassato','Courte durée',1,1,3,'[\"Wi-Fi\",\"Climatisation\",\"Piscine\",\"Cuisine équipée\",\"Télévision\",\"Réfrigérateur\",\"Machine à laver\",\"Eau courante\",\"Électricité permanente\",\"Groupe électrogène\",\"Parking\",\"Jardin ou terrasse\",\"Sécurité 24h\\/24\",\"Caméras\",\"Balcon\",\"Ascenseur\"]',1,17000.00,'nuit','publie',0,NULL,'2026-10-24 10:56:30','2026-10-24 10:56:58');
/*!40000 ALTER TABLE `logements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `messages_contact`
--

DROP TABLE IF EXISTS `messages_contact`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `messages_contact` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned DEFAULT NULL,
  `nom` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `sujet` varchar(160) NOT NULL,
  `categorie` enum('contact','signalement') NOT NULL DEFAULT 'contact',
  `logement_id` bigint(20) unsigned DEFAULT NULL,
  `message` text NOT NULL,
  `statut` enum('nouveau','traite') NOT NULL DEFAULT 'nouveau',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_traitement` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_messages_contact_statut_date` (`statut`,`date_creation`),
  KEY `idx_messages_contact_email` (`email`),
  KEY `fk_messages_contact_utilisateur` (`utilisateur_id`),
  KEY `idx_messages_contact_logement` (`logement_id`),
  CONSTRAINT `fk_messages_contact_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_messages_contact_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `messages_contact`
--

LOCK TABLES `messages_contact` WRITE;
/*!40000 ALTER TABLE `messages_contact` DISABLE KEYS */;
INSERT INTO `messages_contact` VALUES (1,3,'PENIEL GBEGODO','judegbegodo03@gmail.com','Signalement d’une annonce','signalement',3,'Bonjour, je souhaite signaler l’annonce « MAISON A LOUER » (référence db-3).\r\n\r\nVoici le problème constaté :','nouveau','2026-11-16 12:09:42',NULL);
/*!40000 ALTER TABLE `messages_contact` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `messages_conversation`
--

DROP TABLE IF EXISTS `messages_conversation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `messages_conversation` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `auteur_id` bigint(20) unsigned NOT NULL,
  `contenu` varchar(3000) NOT NULL,
  `lu_at` datetime DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_messages_conversation_date` (`conversation_id`,`date_creation`),
  KEY `idx_messages_non_lus` (`auteur_id`,`lu_at`,`conversation_id`),
  CONSTRAINT `fk_messages_auteur` FOREIGN KEY (`auteur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations_logements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `messages_conversation`
--

LOCK TABLES `messages_conversation` WRITE;
/*!40000 ALTER TABLE `messages_conversation` DISABLE KEYS */;
INSERT INTO `messages_conversation` VALUES (1,1,3,'bonjour','2026-11-16 12:22:47','2026-11-16 08:09:04');
/*!40000 ALTER TABLE `messages_conversation` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `visite_id` bigint(20) unsigned DEFAULT NULL,
  `conversation_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(40) NOT NULL,
  `titre` varchar(160) NOT NULL,
  `message` varchar(500) NOT NULL,
  `lien` varchar(255) NOT NULL,
  `lu_at` datetime DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notification_evenement` (`utilisateur_id`,`type`,`reservation_id`),
  UNIQUE KEY `uq_notification_visite` (`utilisateur_id`,`type`,`visite_id`),
  UNIQUE KEY `uq_notification_conversation` (`utilisateur_id`,`conversation_id`,`type`),
  KEY `idx_notifications_utilisateur` (`utilisateur_id`,`lu_at`,`date_creation`),
  KEY `fk_notifications_reservation` (`reservation_id`),
  KEY `idx_notifications_visite` (`visite_id`),
  KEY `idx_notifications_conversation` (`conversation_id`),
  CONSTRAINT `fk_notifications_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations_logements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_visite` FOREIGN KEY (`visite_id`) REFERENCES `demandes_visite` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,1,2,NULL,NULL,'reservation_demandee','Nouvelle demande de réservation','PENIEL GBEGODO souhaite réserver « APPARTEMENT MEUBLÉ À LOUER À COTONOU FIDJROSSÈ ».','reservations-professionnel.php?id=2','2026-10-20 12:08:10','2026-10-20 11:07:35'),(2,3,2,NULL,NULL,'reservation_acceptee','Réservation acceptée','Votre demande pour « APPARTEMENT MEUBLÉ À LOUER À COTONOU FIDJROSSÈ » a été acceptée.','espace-locataire.php#reservations','2026-10-22 12:05:02','2026-10-20 11:08:17'),(3,4,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Premium est active jusqu’au 20/11/2026.','formules.php','2026-10-20 12:55:18','2026-10-20 11:43:49'),(4,1,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Standard est active jusqu’au 22/11/2026.','formules.php','2026-10-22 12:32:56','2026-10-22 08:46:43'),(5,4,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Standard est active jusqu’au 22/11/2026.','formules.php',NULL,'2026-10-22 08:46:50'),(6,4,NULL,NULL,NULL,'annonce_publiee','Annonce publiée','Votre annonce « MAISON A LOUER » est maintenant visible.','dashboard-proprietaire.php#annonces',NULL,'2026-10-22 08:48:53'),(7,1,3,NULL,NULL,'reservation_demandee','Nouvelle demande de réservation','toto arar souhaite réserver « APPARTEMENT MEUBLÉ À LOUER À COTONOU FIDJROSSÈ ».','reservations-professionnel.php?id=3','2026-10-23 09:13:30','2026-10-22 12:17:07'),(8,4,4,NULL,NULL,'reservation_demandee','Nouvelle demande de réservation','toto arar souhaite réserver « MAISON A LOUER ».','reservations-professionnel.php?id=4',NULL,'2026-10-22 12:18:04'),(9,5,3,NULL,NULL,'reservation_acceptee','Réservation acceptée','Votre demande pour « APPARTEMENT MEUBLÉ À LOUER À COTONOU FIDJROSSÈ » a été acceptée.','espace-locataire.php#reservations',NULL,'2026-10-22 12:19:42'),(10,1,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Standard est active jusqu’au 22/11/2026.','formules.php','2026-10-23 08:58:31','2026-10-22 15:51:25'),(11,1,NULL,NULL,NULL,'verification_a_corriger','Correction demandée','Votre justificatif doit être corrigé : photo non identique','verification-proprietaire.php',NULL,'2026-10-24 09:25:19'),(12,1,NULL,NULL,NULL,'compte_verifie','Compte propriétaire vérifié','Votre compte propriétaire est vérifié. Vous pouvez maintenant publier des annonces.','verification-proprietaire.php',NULL,'2026-10-24 10:00:54'),(13,6,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Premium est active jusqu’au 24/11/2026.','formules.php',NULL,'2026-10-24 10:11:34'),(14,1,NULL,NULL,NULL,'abonnement_active','Formule activée','Votre formule Standard est active jusqu’au 24/11/2026.','formules.php',NULL,'2026-10-24 10:11:47'),(15,8,NULL,NULL,NULL,'compte_verifie','Compte propriétaire vérifié','Votre compte propriétaire est vérifié. Vous pouvez maintenant publier des annonces.','verification-proprietaire.php',NULL,'2026-10-24 10:35:10'),(16,8,NULL,NULL,NULL,'annonce_publiee','Annonce publiée','Votre annonce « APPARTEMENT MEUBLE D’UNE CHAMBRE ET UN SALON A AKASSATO » est maintenant visible.','dashboard-proprietaire.php#annonces',NULL,'2026-10-24 10:56:58'),(17,8,NULL,NULL,1,'message_1','Nouveau message','bonjour','messagerie.php?conversation=1',NULL,'2026-11-16 08:09:04');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `paiements`
--

DROP TABLE IF EXISTS `paiements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `paiements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `abonnement_id` bigint(20) unsigned DEFAULT NULL,
  `visite_id` bigint(20) unsigned DEFAULT NULL,
  `reference` varchar(40) NOT NULL,
  `montant` decimal(12,2) NOT NULL,
  `commission_taux` decimal(5,2) NOT NULL DEFAULT 0.00,
  `commission_montant` decimal(12,2) NOT NULL DEFAULT 0.00,
  `frais_prestataire` decimal(12,2) NOT NULL DEFAULT 0.00,
  `montant_net_proprietaire` decimal(12,2) NOT NULL DEFAULT 0.00,
  `devise` char(3) NOT NULL DEFAULT 'XOF',
  `statut` enum('prepare','en_attente','paye','echec','annule','rembourse') NOT NULL DEFAULT 'prepare',
  `fournisseur` varchar(40) DEFAULT NULL,
  `reference_fournisseur` varchar(120) DEFAULT NULL,
  `url_paiement` varchar(500) DEFAULT NULL,
  `date_paiement` datetime DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_paiements_reference` (`reference`),
  UNIQUE KEY `uq_paiements_reservation` (`reservation_id`),
  UNIQUE KEY `uq_paiements_abonnement` (`abonnement_id`),
  UNIQUE KEY `uq_paiements_visite` (`visite_id`),
  KEY `idx_paiements_utilisateur_statut` (`utilisateur_id`,`statut`,`date_creation`),
  CONSTRAINT `fk_paiements_abonnement` FOREIGN KEY (`abonnement_id`) REFERENCES `abonnements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_paiements_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_paiements_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_paiements_visite` FOREIGN KEY (`visite_id`) REFERENCES `demandes_visite` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `paiements`
--

LOCK TABLES `paiements` WRITE;
/*!40000 ALTER TABLE `paiements` DISABLE KEYS */;
INSERT INTO `paiements` VALUES (1,4,NULL,8,NULL,'OLN-261020-4C842568',5000.00,0.00,0.00,0.00,0.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-20 12:01:26','2026-10-20 12:01:26'),(2,1,NULL,9,NULL,'OLN-261022-3493133B',5000.00,0.00,0.00,0.00,0.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-22 07:51:52','2026-10-22 07:51:52'),(3,3,2,NULL,NULL,'OLN-261022-88AB0D28',8080000.00,7.00,565600.00,0.00,7514400.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-22 11:04:41','2026-10-22 11:04:41'),(4,1,NULL,11,NULL,'OLN-261022-CC011661',5000.00,0.00,0.00,0.00,0.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-22 11:33:19','2026-10-22 11:33:19'),(5,5,3,NULL,NULL,'OLN-261022-952CF32A',720000.00,10.00,72000.00,0.00,648000.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-22 12:20:24','2026-10-22 12:20:24'),(6,6,NULL,34,NULL,'OLN-261023-3C7E2149',5000.00,0.00,0.00,0.00,0.00,'XOF','en_attente','fedapay','113837388','https://process.fedapay.com/eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJzdWIiOjExMzgzNzM4OCwiZXhwIjoxNzkyODI3NzY1fQ.f0wY2CZvNB4Nek6RLjLwkB3PGWOdG8sxSKDvNJpzGdI',NULL,'2026-10-23 07:42:37','2026-10-23 07:42:45'),(7,6,NULL,35,NULL,'OLN-261023-B5D31780',15000.00,0.00,0.00,0.00,0.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-23 07:43:42','2026-10-23 07:43:42'),(8,1,NULL,36,NULL,'OLN-261023-15BE0A5A',5000.00,0.00,0.00,0.00,0.00,'XOF','prepare',NULL,NULL,NULL,NULL,'2026-10-23 07:58:43','2026-10-23 07:58:43');
/*!40000 ALTER TABLE `paiements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parametres_formules`
--

DROP TABLE IF EXISTS `parametres_formules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `parametres_formules` (
  `formule` varchar(20) NOT NULL,
  `montant_mensuel` decimal(12,2) NOT NULL,
  `commission_taux` decimal(5,2) NOT NULL,
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`formule`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parametres_formules`
--

LOCK TABLES `parametres_formules` WRITE;
/*!40000 ALTER TABLE `parametres_formules` DISABLE KEYS */;
INSERT INTO `parametres_formules` VALUES ('gratuit',0.00,10.00,'2026-10-24 10:02:14'),('premium',15000.00,5.00,'2026-10-24 10:02:14'),('standard',5000.00,7.00,'2026-10-24 10:02:14');
/*!40000 ALTER TABLE `parametres_formules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `photos_logements`
--

DROP TABLE IF EXISTS `photos_logements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `photos_logements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `logement_id` bigint(20) unsigned NOT NULL,
  `chemin` varchar(255) NOT NULL,
  `ordre` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_photos_logement` (`logement_id`),
  CONSTRAINT `fk_photos_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `photos_logements`
--

LOCK TABLES `photos_logements` WRITE;
/*!40000 ALTER TABLE `photos_logements` DISABLE KEYS */;
INSERT INTO `photos_logements` VALUES (1,1,'uploads/logements/bcfb340deaa0157c90302e39184e5e66e086fa1b.jpg',0,'2026-10-20 08:27:32'),(2,2,'uploads/logements/36f409cde48b5ae99a8b9635b3c9067de219df2d.jpg',0,'2026-10-20 09:23:27'),(3,2,'uploads/logements/b252cf4d5d3e4dfa222b429d19fdcd43821be32b.jpg',1,'2026-10-20 09:23:27'),(4,2,'uploads/logements/1b099a681d28d9bfca9925691edfca1f090df95b.jpg',2,'2026-10-20 09:23:27'),(5,3,'uploads/logements/42f3d8d845081f67ca77773a111be10001fc2270.jpg',0,'2026-10-20 11:15:57'),(6,4,'uploads/logements/afa738fe0d3b27013bfed6fcc8fc1ac4ae6271b2.jpg',0,'2026-10-24 10:56:30'),(7,4,'uploads/logements/bb402a74a282a59f850bdc62eef882d8d216030a.jpg',1,'2026-10-24 10:56:30'),(8,4,'uploads/logements/c31360846ca99d6c98801835669a668f67905702.jpg',2,'2026-10-24 10:56:30'),(9,4,'uploads/logements/4bb20893b5ed4041960731b53596d6b1714cac1d.jpg',3,'2026-10-24 10:56:30');
/*!40000 ALTER TABLE `photos_logements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservations`
--

DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `logement_id` bigint(20) unsigned NOT NULL,
  `locataire_id` bigint(20) unsigned NOT NULL,
  `date_debut` datetime NOT NULL,
  `date_fin` datetime NOT NULL,
  `voyageurs` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `message` varchar(1000) DEFAULT NULL,
  `montant_estime` decimal(12,2) NOT NULL,
  `unite_prix` enum('heure','3_heures','journee','nuit','semaine','mois') NOT NULL DEFAULT 'nuit',
  `statut` enum('demandee','acceptee','refusee','annulee','terminee') NOT NULL DEFAULT 'demandee',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reservations_logement_dates` (`logement_id`,`date_debut`,`date_fin`,`statut`),
  KEY `idx_reservations_locataire` (`locataire_id`,`date_creation`),
  CONSTRAINT `fk_reservations_locataire` FOREIGN KEY (`locataire_id`) REFERENCES `utilisateurs` (`id`),
  CONSTRAINT `fk_reservations_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
INSERT INTO `reservations` VALUES (1,2,3,'2026-12-12 00:00:00','2026-12-31 00:00:00',3,NULL,1520000.00,'nuit','annulee','2026-10-20 09:35:40','2026-10-20 12:18:27'),(2,2,3,'2026-11-12 00:00:00','2027-02-21 00:00:00',1,'BONJOUR',8080000.00,'nuit','acceptee','2026-10-20 11:07:35','2026-10-20 12:18:27'),(3,2,5,'2026-10-22 19:16:00','2026-10-31 13:23:00',1,NULL,720000.00,'nuit','acceptee','2026-10-22 12:17:07','2026-10-22 12:19:42'),(4,3,5,'2026-10-23 13:17:00','2026-10-27 13:17:00',1,NULL,50000.00,'mois','demandee','2026-10-22 12:18:04','2026-10-22 12:18:04');
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `retraits`
--

DROP TABLE IF EXISTS `retraits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `retraits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `utilisateur_id` bigint(20) unsigned NOT NULL,
  `montant` decimal(12,2) NOT NULL,
  `telephone_destination` varchar(30) NOT NULL,
  `operateur` varchar(40) NOT NULL,
  `statut` enum('demandee','en_cours','payee','refusee') NOT NULL DEFAULT 'demandee',
  `reference_paiement` varchar(120) DEFAULT NULL,
  `note_admin` varchar(500) DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_traitement` datetime DEFAULT NULL,
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_retraits_utilisateur_statut` (`utilisateur_id`,`statut`,`date_creation`),
  KEY `idx_retraits_statut_date` (`statut`,`date_creation`),
  CONSTRAINT `fk_retraits_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `retraits`
--

LOCK TABLES `retraits` WRITE;
/*!40000 ALTER TABLE `retraits` DISABLE KEYS */;
/*!40000 ALTER TABLE `retraits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `utilisateurs`
--

DROP TABLE IF EXISTS `utilisateurs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `utilisateurs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `prenom` varchar(80) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `email` varchar(190) NOT NULL,
  `mot_de_passe` varchar(255) NOT NULL,
  `profil` enum('locataire','proprietaire','agent','administrateur') NOT NULL DEFAULT 'locataire',
  `telephone` varchar(30) DEFAULT NULL,
  `statut` enum('actif','suspendu') NOT NULL DEFAULT 'actif',
  `verification_statut` enum('non_concerne','a_verifier','en_attente','verifie','a_corriger') NOT NULL DEFAULT 'non_concerne',
  `verification_document` varchar(255) DEFAULT NULL,
  `verification_note` varchar(500) DEFAULT NULL,
  `verification_date` datetime DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `date_modification` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_utilisateurs_email` (`email`),
  KEY `idx_utilisateurs_profil` (`profil`),
  KEY `idx_utilisateurs_statut` (`statut`),
  KEY `idx_utilisateurs_verification` (`verification_statut`,`profil`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `utilisateurs`
--

LOCK TABLES `utilisateurs` WRITE;
/*!40000 ALTER TABLE `utilisateurs` DISABLE KEYS */;
INSERT INTO `utilisateurs` VALUES (1,'Marihel','Mich','marihelmich25@gmail.com','$2y$10$6OBLHVWXEwD78Cvsaf4Hpem8q2ek5ZM/LwltvdXEIm2ctLb6M7Mc.','proprietaire','0151549442','actif','verifie',NULL,NULL,'2026-10-24 11:00:54','2026-10-20 07:46:26','2026-10-24 10:00:54'),(2,'jude','gbegodo','jjude6403@gmail.com','$2y$10$XOVbhefLf7pVmCESeUeOlOq2.BfqQlPxpcooqifRlJ.BG0mf2ak9.','administrateur',NULL,'actif','non_concerne',NULL,NULL,NULL,'2026-10-20 08:57:20','2026-10-20 08:58:38'),(3,'PENIEL','GBEGODO','judegbegodo03@gmail.com','$2y$10$4cjpHvgpLnlh7RB0K9LPUuMFIrbitkw7C/lX/.sOWi5UXWiSx07iG','locataire',NULL,'actif','non_concerne',NULL,NULL,NULL,'2026-10-20 09:29:37','2026-10-20 09:29:37'),(4,'GBEGODO','DONATIEN','souroudonatien10@gmail.com','$2y$10$SbDnUZudaY6v3VRHJ/MJcuTNgUZ0JmE6r9462Vo457OGS1TTVqbla','agent',NULL,'actif','non_concerne',NULL,NULL,NULL,'2026-10-20 11:13:03','2026-10-20 11:13:03'),(5,'toto','arar','toto@gmail.com','$2y$10$4k4FVo5hDOC6cnyE3I7Fvufow0tDYu6OB9XP3Os/l8yyCpu3SBdAC','locataire',NULL,'actif','non_concerne',NULL,NULL,NULL,'2026-10-22 12:04:00','2026-10-22 12:04:00'),(6,'OLA','OLA','ola@gmail.com','$2y$10$ywEb//RpxQBxJIFujEvIH.JhA3ozCYbBGXEjjGRRUWYLLkdSVX656','agent',NULL,'actif','non_concerne',NULL,NULL,NULL,'2026-10-23 07:38:51','2026-10-23 07:38:51'),(7,'judo','judo','judo@gmail.com','$2y$10$YuoDq2otm4vsR0k7G8j5CeusiyfNxzz12hChnHbO.3it5fBw00ZBm','proprietaire',NULL,'actif','a_verifier',NULL,NULL,NULL,'2026-10-24 09:19:08','2026-10-24 10:27:30'),(8,'Nylle','carelle','nyllecarelle@gmail.com','$2y$10$zGQVLVQ/aQjRAa2RPWF25O8cg33acg62ewZ96OMudYwoJBCXCIq/K','proprietaire','0151549442','actif','verifie',NULL,NULL,'2026-10-24 11:35:10','2026-10-24 10:33:05','2026-10-24 10:35:10');
/*!40000 ALTER TABLE `utilisateurs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vues_logements`
--

DROP TABLE IF EXISTS `vues_logements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vues_logements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `logement_id` bigint(20) unsigned NOT NULL,
  `date_vue` date NOT NULL,
  `visiteur_hash` char(64) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vue_logement_jour` (`logement_id`,`date_vue`,`visiteur_hash`),
  KEY `idx_vues_logement` (`logement_id`,`date_vue`),
  CONSTRAINT `fk_vues_logement` FOREIGN KEY (`logement_id`) REFERENCES `logements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vues_logements`
--

LOCK TABLES `vues_logements` WRITE;
/*!40000 ALTER TABLE `vues_logements` DISABLE KEYS */;
INSERT INTO `vues_logements` VALUES (1,2,'2026-10-20','c27afcb8957a28641be406948139643ffafbd09d085d918f26b9793ca3bbb2f4','2026-10-20 10:50:03'),(2,2,'2026-10-20','b267a7188faf72c62967e9616cf90aa73acbfb90e895fc0bf0986a399537c14d','2026-10-20 11:05:00'),(3,3,'2026-10-22','84ffee4d57d7958ec7c5a68494acff617aa7205db565d74b72d13c5703b9557e','2026-10-22 11:22:58'),(4,2,'2026-10-22','87ec8742b3abdb45c965378e9e9907eb1f2944b3086bd639a4bfb4e4ae3497ca','2026-10-22 12:01:58'),(5,2,'2026-10-22','20a75c2191d83221b73e7237637cd9cedb92e2a44a26d81554ca4140014b7bd3','2026-10-22 12:14:25'),(16,3,'2026-10-22','20a75c2191d83221b73e7237637cd9cedb92e2a44a26d81554ca4140014b7bd3','2026-10-22 12:17:38'),(17,2,'2026-10-22','9abd18ec2714f75d920a86330eeff0c8effab5c5ecbbbb6e928b7eb94c899c50','2026-10-22 16:50:17'),(18,2,'2026-10-23','b0a7cf8c2c7bf88e97069f6c08db8d79a62d00ed2521c8ea2e5566c2e380aa8e','2026-10-23 07:56:29'),(19,4,'2026-10-24','efc738e490074e274b50a5ca08f62ad9beabe34d320efdbcd36f71f681b5b504','2026-10-24 19:48:37'),(20,3,'2026-11-15','77acc5e453a0fee73e0c400f09cfcb121a5c78594bb421a5bb75607ad48fdf4a','2026-11-15 22:25:59'),(21,4,'2026-11-15','77acc5e453a0fee73e0c400f09cfcb121a5c78594bb421a5bb75607ad48fdf4a','2026-11-15 22:32:18'),(22,4,'2026-11-16','77acc5e453a0fee73e0c400f09cfcb121a5c78594bb421a5bb75607ad48fdf4a','2026-11-16 08:05:05'),(23,3,'2026-11-16','3e2d16730a5309fc82562147eb181f030e2f8b98116f380dcc1d37af2a62c2ea','2026-11-16 12:08:54'),(24,3,'2026-11-16','0673f41285393670486c0cfa7717acb9742a655f8bf52562417ae9c7fd7d4b46','2026-11-16 12:20:06'),(25,3,'2026-11-20','805b614581f83645986c6ecc7815ed61a4f58592ea62122064461b81d59a0358','2026-11-20 07:23:55');
/*!40000 ALTER TABLE `vues_logements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'olano'
--

--
-- Dumping routines for database 'olano'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-23  8:26:42
