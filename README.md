# NetForfait Tchad

Boutique mobile-first de forfaits Airtel et Moov au Tchad. Le projet utilise PHP natif, PDO, SQLite pour l’aperçu local et MySQL pour l’hébergement Hostinger. Aucun paquet PHP ni compilation frontend ne sont nécessaires. Bootstrap et les polices sont chargés depuis leurs CDN.

## Lancer l’aperçu Replit

Le workflow démarre le serveur PHP intégré sur le port 5000. Les forfaits de démonstration sont créés automatiquement dans `storage/gooddeal.sqlite`.

Pour créer le premier compte administrateur dans l’aperçu, ajoutez temporairement un secret `ADMIN_INITIAL_PASSWORD` d’au moins 12 caractères, puis ouvrez `/admin/login.php`. Le mot de passe est immédiatement haché dans la base. Retirez ensuite ce secret si vous ne souhaitez plus le conserver.

L’aperçu Replit utilise le mode `LIVE` dans sa configuration actuelle. Une commande peut donc lancer une vraie demande de paiement; aucun paiement réel n’est lancé automatiquement par le projet.

## Paiements BizConnectPay

La documentation officielle indique que `GET /api/v1/services` est la source de vérité pour les combinaisons pays, devise, opération et moyen de paiement activées pour une application et son environnement. Configurez d’abord les identifiants SANDBOX et le secret webhook SANDBOX :

- `BIZCONNECTPAY_CLIENT_ID`
- `BIZCONNECTPAY_CLIENT_SECRET`
- `BIZCONNECTPAY_WEBHOOK_SECRET`

L’application filtre le catalogue sur `TD` / `XAF` / `COLLECTION` / `MOBILE_MONEY` / `available=true`, puis ne propose que les moyens Airtel Money et Moov Money retournés. Les méthodes exactes doivent être confirmées par le catalogue de l’application; leur disponibilité au Tchad ne peut pas être déduite de celle d’un autre pays. Si aucun service admissible n’est retourné, les achats restent désactivés.

Les numéros mobiles du Tchad utilisent l’indicatif `+235` et huit chiffres nationaux. L’intégration envoie le pays `TD`, la devise `XAF` et le code de moyen de paiement exact retourné par BizConnectPay. Les identifiants restent côté serveur.

Configurez la souscription webhook de la même application BizConnectPay à l’URL HTTPS `https://netforfait-tchad.top/webhook.php` avec les événements de paiement terminé et échoué. Le secret de signature doit correspondre à cette application et à son environnement.

Les commandes ne sont confirmées qu’après une vérification valide auprès de BizConnectPay ou un webhook valide, signé, dédupliqué et correspondant à l’environnement. Une réponse de création ou un statut intermédiaire ne confirme pas le paiement.

### Passage en LIVE

Ne passez à `LIVE` qu’après avoir confirmé dans le catalogue LIVE de l’application la disponibilité des collectes Airtel Money et Moov Money au Tchad/XAF, créé sa souscription webhook, et configuré les trois secrets LIVE :

- `BIZCONNECTPAY_LIVE_CLIENT_ID`
- `BIZCONNECTPAY_LIVE_CLIENT_SECRET`
- `BIZCONNECTPAY_LIVE_WEBHOOK_SECRET`

Un test réel contrôlé peut déplacer des fonds; ne le lancez qu’après avoir vérifié les identifiants LIVE, le catalogue et le webhook. L’aperçu Replit et Hostinger ont des configurations indépendantes. Aucun test de paiement réel n’est effectué automatiquement par le projet.

L’aperçu Replit utilise SQLite, tandis que Hostinger utilise MySQL. Le webhook LIVE configuré pour Hostinger ne met donc pas à jour les commandes de l’aperçu Replit. La page de suivi et l’action admin de vérification peuvent relire leur statut directement auprès de BizConnectPay; pour les encaissements de production, privilégiez le site Hostinger et son webhook.

## Déploiement sur Hostinger

1. Créez une base MySQL et un utilisateur depuis le panneau Hostinger.
2. Copiez le contenu du projet dans `public_html`, en conservant `.htaccess`.
3. Copiez `config.local.example.php` vers `config.local.php`, gardez `DB_DRIVER=mysql`, puis renseignez les paramètres MySQL. Pour les tests, utilisez `BIZCONNECTPAY_ENVIRONMENT=SANDBOX` avec les identifiants SANDBOX; pour la production, utilisez `BIZCONNECTPAY_ENVIRONMENT=LIVE` avec les trois identifiants LIVE. Ne publiez jamais `config.local.php` et ne transmettez pas ses secrets par chat.
4. Choisissez un nouveau mot de passe administrateur d’au moins 12 caractères, placez-le temporairement dans `ADMIN_INITIAL_PASSWORD`, puis retirez cette valeur après la première initialisation. La base ne conserve que le hash PHP.
5. Configurez l’URL webhook `https://netforfait-tchad.top/webhook.php` dans la souscription de la même application BizConnectPay.
6. Vérifiez que l’hébergement dispose de PHP 8.1+ avec PDO MySQL, PDO SQLite, cURL et HTTPS. Les tables se créent automatiquement au premier chargement. Aucun changement ni remplacement de la base MySQL existante n’est requis pour ce rebranding.
7. Dans l’administration, vérifiez le mode, le pays et les méthodes effectivement retournées par BizConnectPay avant d’activer les achats.

SQLite reste disponible pour les aperçus locaux. MySQL reste le moteur recommandé pour le site Hostinger publié.

## Pages

- `/` : catalogue public et achat sans compte.
- `/commandes.php` : recherche du statut des commandes avec le numéro tchadien à recharger.
- `/commande.php?ref=...` : état d’une commande.
- `/admin/login.php` : connexion de l’administration.
- `/admin/index.php` : indicateurs et historique des ventes confirmées.
- `/admin/forfaits.php` : création, modification, activation, désactivation et suppression de forfaits.
- `/admin/commandes.php` : commandes payées et action de livraison.
- `/admin/parametres.php` : état du paiement et URL du webhook.
- `/webhook.php` : réception des événements de paiement.

L’accès rapide à la page de connexion admin est caché derrière cinq clics rapides sur l’étape 3 de « Comment ça marche ». L’authentification et la limitation des tentatives restent requises.

## Assistance

`support@netforfait-tchad.top`
