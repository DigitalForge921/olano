# Configuration FedaPay pour Olano

Les parcours de paiement concernés sont les séjours acceptés et les abonnements professionnels payants. Les montants proviennent de la commande en base de données. Olano redirige vers la page FedaPay, puis confirme le résultat auprès de l’API avant de marquer la commande comme réglée.

## Clés serveur

Ne placez jamais une clé secrète dans une page PHP publique, un fichier JavaScript ou un dépôt Git. Dans Apache/XAMPP, définissez ces variables dans la configuration serveur, puis redémarrez Apache :

```apache
SetEnv FEDAPAY_MODE sandbox
SetEnv FEDAPAY_SECRET_KEY "votre_cle_secrete_sandbox"
SetEnv FEDAPAY_WEBHOOK_SECRET "votre_secret_webhook_sandbox"
SetEnv OLANO_BASE_URL "https://votre-domaine.tld"
```

`FEDAPAY_MODE` accepte `sandbox` ou `live`. Gardez `sandbox` pendant la mise au point; passez à `live` uniquement avec la clé secrète live. `OLANO_BASE_URL` est l’adresse publique de l’application, sans slash final. Si elle est absente, l’URL de retour est déduite de la requête courante.

## Webhook

Dans le tableau de bord FedaPay du même environnement, ajoutez un webhook HTTPS pointant vers `https://votre-domaine.tld/fedapay-webhook.php`. Abonnez-le aux événements `transaction.approved`, `transaction.declined`, `transaction.canceled`, `transaction.transferred` et `transaction.refunded`. Copiez le secret propre à ce webhook dans `FEDAPAY_WEBHOOK_SECRET`. Chaque environnement et chaque endpoint ont un secret distinct.

Pour un site local XAMPP, le navigateur peut revenir sur `localhost`, mais le webhook ne peut pas joindre votre ordinateur. Il faudra un domaine public HTTPS (ou un tunnel HTTPS de développement) pour recevoir les confirmations automatiques. En attendant, la page de retour vérifie le paiement par l’API FedaPay. Dans l’administration, le bouton « Actualiser » permet également de récupérer le statut d’une transaction auprès de l’API.

## Remboursements

Le remboursement doit être effectué par un administrateur dans le tableau marchand FedaPay, après recherche de l’ID de transaction affiché dans la section Paiements d’Olano. Une fois FedaPay passé au statut « Remboursé », le webhook `transaction.refunded` ou le bouton « Actualiser » synchronise le statut dans Olano. Le bouton d’actualisation ne lance pas le remboursement. Selon les consignes FedaPay actuelles, le remboursement depuis le tableau marchand n’est disponible que pour MTN Mobile Money; vérifiez les moyens disponibles dans votre compte marchand avant de le promettre au client.

## Activation

La page de paiement est `checkout.php`; les traitements FedaPay utilisent `fedapay-demarrer.php`, `fedapay-retour.php` et `fedapay-webhook.php`. La base doit avoir les migrations `010_paiements.sql` et `011_durees_et_commissions.sql` appliquées. Le serveur PHP doit avoir cURL activé.

Les encaissements sont versés au compte marchand FedaPay configuré. Ce raccordement ne met pas en place un reversement automatique vers chaque propriétaire; la commission et le net propriétaire restent calculés et suivis dans Olano.
