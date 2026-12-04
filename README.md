# Flipit

App mobile de seconde main à swipe (Côte d'Ivoire). Voir `CLAUDE.md` (règles de dev) et `SPEC.md` (spécifications).

## Initialiser le backend Laravel (une seule fois)

Le dossier `backend/` contient déjà les migrations, le `Dockerfile` et `docker/start.sh`. Il manque le squelette Laravel :

```bash
# depuis la racine du dépôt
composer create-project laravel/laravel backend-tmp
cp -rn backend-tmp/. backend/      # -n : ne pas écraser nos fichiers
rm -rf backend-tmp

cd backend
rm database/migrations/0001_01_01_000000_create_users_table.php   # remplacée par la nôtre
php artisan install:api            # installe Sanctum + routes/api.php
```

Ensuite :

1. Dans la migration `*_create_personal_access_tokens_table.php` créée par Sanctum, remplacer `$table->morphs('tokenable')` par `$table->uuidMorphs('tokenable')` (les utilisateurs ont des UUID).
2. Dans `app/Models/User.php` : ajouter le trait `HasUuids`, déclarer `password_hash` dans `$fillable`, et surcharger :
   ```php
   public function getAuthPassword() { return $this->password_hash; }
   ```
3. Dans `.env` local : `DB_CONNECTION=pgsql`, les identifiants de ta base, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`.
4. `php artisan migrate` pour tester en local.

## Déploiement sur Render

1. Render, New, Blueprint, choisir ce dépôt : `render.yaml` crée l'API.
2. Créer un projet sur [Neon](https://neon.com) (région la plus proche de Frankfurt) et copier la chaîne de connexion **directe** (hôte sans `-pooler`, avec `sslmode=require`).
3. Dans Render, renseigner `DB_URL` (chaîne Neon) et `APP_KEY` (obtenue avec `php artisan key:generate --show`).
4. Les migrations tournent automatiquement à chaque déploiement (`backend/docker/start.sh`).

## Tests backend

Les migrations utilisent des fonctions propres à PostgreSQL (`TEXT[]`, index GIN), donc les tests tournent sur PostgreSQL (voir `backend/phpunit.xml`) :

```bash
createdb flipit_test        # utilisateur postgres / mot de passe postgres par défaut, à adapter dans phpunit.xml
cd backend && php artisan test
```

## API d'authentification

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/auth/register` | Inscription (`full_name`, `email`, `phone`, `password`) → `user` + `token` |
| POST | `/api/auth/login` | Connexion (`email`, `password`) → `user` + `token` |
| GET | `/api/auth/me` | Utilisateur courant (token requis) |
| POST | `/api/auth/logout` | Révoque le token courant (token requis) |

Envoyer le token dans l'en-tête `Authorization: Bearer <token>`.

## API du deck de swipe

Toutes ces routes exigent un token (`Authorization: Bearer <token>`).

| Méthode | Route | Description |
|---|---|---|
| GET | `/api/feed` | Lot d'articles à swiper (15 par défaut, 50 max) |
| POST | `/api/swipes` | Enregistre un swipe : `{ "item_id": "uuid", "action": "like" \| "pass" \| "super_like" }` |
| DELETE | `/api/swipes/last` | Rewind : annule le dernier `pass` de moins de 5 minutes et renvoie l'article |
| GET | `/api/wishlist` | Articles likés (`like`, `super_like`) encore disponibles |

**Filtres de `/api/feed`** : `collection_slug`, `category_slug` (sous-catégories incluses), `city`, `commune`, `max_price`, `size`, `limit`, et `exclude[]` (identifiants des cartes déjà dans le deck local, pour éviter les doublons au rechargement des lots).

**Règles du feed** : jamais les articles de l'utilisateur, jamais ceux déjà swipés, uniquement `status = available`. Tri par score `likes_count × 2 + fraîcheur` (la fraîcheur vaut 168 moins l'âge en heures, minimum 0 : l'effet disparaît après 7 jours). Si moins de 5 articles correspondent, la réponse contient `is_exhausted: true` et est complétée par des articles de la même ville marqués `is_similar: true`.

**Swipes** : un second swipe sur le même article remplace le premier. Seul `like` incrémente `likes_count`.

## Publier un article (Cloudinary)

Les photos sont envoyées **directement du téléphone vers Cloudinary** (elles ne passent pas par l'API), puis l'article est créé avec leurs identifiants.

1. `POST /api/uploads/signature` → `cloud_name`, `api_key`, `timestamp`, `folder`, `signature`, `upload_url`. La signature n'est valable que pour le dossier du vendeur (`flipit/items/<user_id>`).
2. Pour chaque photo, le mobile envoie un `POST` multipart à `upload_url` avec `file`, `api_key`, `timestamp`, `folder` et `signature`. La réponse de Cloudinary contient `public_id`.
3. `POST /api/items` avec :
   ```json
   {
     "category_id": 2, "title": "Veste en jean vintage", "description": "...",
     "price": 8000, "condition": "like_new", "size": "M", "brand": "Levi's",
     "tags": ["vintage", "jean"],
     "images": [{ "public_id": "flipit/items/<user_id>/abc123" }]
   }
   ```
   Seuls les `public_id` situés dans le dossier du vendeur sont acceptés ; les URL `.webp` (vignette 600×750 pour le deck, HD plafonnée à 1600 px pour le détail) sont fabriquées par l'API. `status`, `currency` (toujours `XOF`), `seller_id` et `likes_count` ne sont jamais pris du client.
4. `GET /api/items/{id}` → fiche détaillée avec le vendeur.

**Variables d'environnement** (Render) : `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`. Sans elles, la signature renvoie 503.

## Explore et catégories

`GET /api/explore` (token requis) renvoie :
- `featured_collections` : collections à la une non expirées, triées par `sort_order` (`title`, `subtitle`, `slug`, `banner_image_url`, `theme_color`). Un tap sur une collection ouvre `GET /api/feed?collection_slug=<slug>`.
- `categories` : arbre des catégories actives avec `available_count` et `children`. Le compteur correspond au deck réel de l'utilisateur : articles disponibles, hors les siens et hors ceux déjà swipés ; celui d'une catégorie inclut ses sous-catégories. Un tap ouvre `GET /api/feed?category_slug=<slug>`.

Les 6 catégories de la spec sont créées par `CategorySeeder` (lancé à chaque déploiement par `docker/start.sh`, idempotent : il n'écrase jamais une catégorie modifiée ensuite). Les collections se gèrent pour l'instant directement en base.

## Messagerie et offres

Toutes ces routes exigent un token. Seuls l'acheteur et le vendeur d'une conversation y ont accès.

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/conversations` | `{ "item_id" }` : crée ou récupère la conversation de l'acheteur autour d'un article |
| GET | `/api/conversations` | Mes conversations (acheteur ou vendeur), avec le dernier message |
| GET | `/api/conversations/{id}/messages` | Messages ; `since=<date ISO>` pour le polling (messages plus récents) |
| POST | `/api/conversations/{id}/messages` | Texte `{ "content" }` ou offre `{ "type": "offer", "offer_amount" }` |
| GET | `/api/conversations/unread` | `{ messages, conversations }` : messages non lus (pastille de l'onglet Messages) |
| POST | `/api/conversations/{id}/read` | Marque la conversation comme lue |
| PATCH | `/api/messages/{id}/offer` | Le vendeur répond `{ "status": "accepted" \| "rejected" }` |

Règles : l'acheteur ouvre la négociation (offre strictement inférieure au prix) ; le vendeur peut répondre par **sa propre offre**, comprise entre celle de l'acheteur et le prix ; l'acheteur peut à son tour en refaire une, plus basse que celle du vendeur. Une nouvelle offre remplace l'offre en attente de l'autre partie (statut `replaced`). C'est l'autre partie qui accepte ou refuse (`PATCH /api/messages/{id}/offer`). Une seule offre en attente par auteur, 6 offres au maximum par conversation (3 allers-retours, `OFFER_MAX_PER_CONVERSATION`), et uniquement tant que l'article est disponible. L'offre acceptée, de l'un ou de l'autre, devient le prix de la commande pendant 24 h. Accepter une offre **ne réserve pas l'article** : il reste disponible, l'accord ne fixe que le prix pour cet acheteur pendant 24 h, et l'article n'est réservé qu'au paiement confirmé. Le plafond de 6 offres vaut pour la négociation en cours (un accord remet le compteur à zéro). Les réponses aux offres et l'envoi d'une offre sont sérialisés par un verrou sur la conversation. Les messages `system` sont créés par le serveur (réponse à une offre, paiement reçu).

## Paiement et séquestre (Paystack)

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/orders/checkout` | `{ "item_id" }` : crée la commande et renvoie `authorization_url` (à ouvrir dans une WebView) |
| GET | `/api/orders` | Mes commandes (`?role=buyer` ou `?role=seller`) |
| GET | `/api/orders/{id}` | Détail ; le code PIN n'est visible que par l'acheteur |
| POST | `/api/orders/{id}/confirm-delivery` | `{ "pin": "1234" }` : le **vendeur** saisit le PIN donné par l'acheteur à la remise |
| POST | `/api/orders/{id}/cancel` | `{ reason }` : le **vendeur** *demande* l'annulation d'une vente payée. Rien n'est remboursé : la commande est gelée (PIN refusé), les admins sont notifiés, seul l'admin rembourse ou refuse |
| POST | `/api/orders/{id}/dispute` | `{ "reason" }` : acheteur ou vendeur signale un problème, la remise est suspendue |
| POST | `/api/webhooks/paystack` | Webhook Paystack (sans token, signature HMAC-SHA512 obligatoire) |

**Déroulé** : checkout (`pending_payment`, article toujours disponible) → l'acheteur paie → webhook `charge.success` → `paid_in_escrow` et article `reserved`, le vendeur est prévenu dans la conversation → remise en main propre, le vendeur saisit le PIN → `completed`, article `sold`, le vendeur reçoit le **prix de l'article** dans `wallet_balance` (les frais de protection acheteur restent à la plateforme).

**Prix** : celui de l'article, ou la dernière offre acceptée de cet acheteur (jamais plus que le prix affiché). Frais de protection : 5 % + 300 FCFA (`config/flipit.php`). Aucun montant n'est jamais pris du client.

**Sécurité** : le checkout verrouille l'article (`lockForUpdate`) ; le webhook vérifie la signature sur le corps brut avant tout traitement, contrôle montant et devise, et est idempotent ; si deux acheteurs paient le même article, le second est remboursé automatiquement ; le PIN est bloqué après 5 essais erronés par commande.

**Configuration Paystack** : renseigner `PAYSTACK_SECRET_KEY` (et éventuellement `PAYSTACK_CALLBACK_URL`) dans Render, puis déclarer `https://<votre-service>.onrender.com/api/webhooks/paystack` comme URL de webhook dans le tableau de bord Paystack. Commencer avec la clé de test (`sk_test_…`).

## Notifications push (Android)

Chaque nouveau message, offre, réponse à une offre, paiement reçu ou décision sur une commande envoie une notification à l'autre participant ; toucher la notification ouvre la conversation. Envoi direct à Firebase Cloud Messaging (API HTTP v1), après la réponse HTTP, sans jamais bloquer ni faire échouer l'action. Un jeton révoqué est supprimé automatiquement.

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/devices` | `{ "token", "platform": "android" }` : enregistre le jeton FCM du téléphone (transféré au compte courant s'il appartenait à un autre) |
| DELETE | `/api/devices` | `{ "token" }` : retire le jeton (déconnexion) |

**Configuration (Firebase, gratuit)** : 1) console.firebase.google.com → créer un projet → ajouter une application Android de package `com.flipit.app` → télécharger `google-services.json` et le placer dans `mobile/` (il est ignoré par git ; l'application est reconstruite avec) ; 2) Paramètres du projet → Comptes de service → générer une clé privée (fichier JSON) → coller son contenu dans la variable Render `FIREBASE_CREDENTIALS` (jamais dans le dépôt). Sans ces deux éléments, l'application fonctionne normalement, sans notifications.

## Paiement FeexPay (Mobile Money), à côté de Paystack

Deux moyens de paiement coexistent ; `PAYMENT_PROVIDERS` (par défaut `paystack`, sur Render `paystack,feexpay`) liste ceux qui sont proposés, le premier étant celui par défaut. Un moyen dont les clés sont absentes est ignoré. L'écran de paiement propose le choix quand il y en a plusieurs.

**Pourquoi FeexPay** : les webhooks Paystack sont uniques par compte, partagés ici avec d'autres projets. FeexPay se configure **par boutique** : une boutique dédiée à Flip'it a sa clé, son secret et son webhook.

| Variable (Render, jamais dans le dépôt) | Rôle |
|---|---|
| `FEEXPAY_API_KEY` | Clé API de la boutique (`fp_...`) |
| `FEEXPAY_SHOP_ID` | Identifiant de la boutique |
| `FEEXPAY_WEBHOOK_SECRET` | Secret de signature des webhooks (tableau de bord → Webhooks) |
| `FEEXPAY_WEBHOOK_SECRET_PREVIOUS` | Ancien secret, accepté le temps d'un renouvellement |

**Sandbox (tests sans argent réel)** : la sandbox est un environnement **séparé**, avec son propre compte sur `https://sandbox-app.feexpay.me`, sa clé API (préfixe `test_key_`) et sa boutique. Il faut alors mettre `FEEXPAY_BASE_URL=https://sandbox-api.feexpay.me` en plus de la clé et de l'identifiant de boutique sandbox ; une clé sandbox envoyée à l'API de production répond `401 Unauthorized`, et inversement. Le résultat d'un paiement dépend des **2 derniers chiffres du numéro** : `00` réussit tout de suite, `05` passe par « en attente » puis réussit, `06` par « en attente » puis échoue, `01` échoue (solde insuffisant), `02` renvoie 503 ; tout autre numéro est refusé (`INVALID_SANDBOX_TEST_NUMBER`). Pour passer en production : clé live, boutique live, et retirer `FEEXPAY_BASE_URL`.

**Tableau de bord FeexPay** : déclarer le webhook `https://<api>/api/webhooks/feexpay` avec tous les événements (`transaction.*`, `payout.*`) et activer la signature.

**Flux** : `POST /api/orders/checkout` avec `{ item_id, provider: "feexpay", network: "mtn_ci|orange_ci|moov_ci|wave_ci", phone }` → le client reçoit un push USSD, valide avec son code secret, puis la commande passe en `paid_in_escrow`. La confirmation arrive par webhook **ou** par rapprochement quand l'acheteur ouvre la commande (`GET /api/orders/{id}`, toutes les 5 s au plus).

**Sécurité** : signature HMAC-SHA256 de `timestamp.delivery_id.corps brut` en temps constant ; horodatage à ±5 min (anti-rejeu) ; chaque envoi (`x-feexpay-delivery-id`) n'est appliqué qu'une fois ; le corps du webhook n'est **jamais** cru sur parole : le statut et le montant sont relus chez FeexPay (`GET /api/transactions/public/single/status/{reference}`) avant de réserver l'article. Un montant inattendu ou un double paiement déclenche un remboursement.

**Remboursement** : FeexPay n'a pas d'API de remboursement documentée ; l'acheteur est remboursé par un **transfert (payout)** vers le numéro qui a payé, avec le montant total payé (les frais du réseau de destination sont déduits par FeexPay). Les payouts exigent que l'**adresse IP sortante du serveur soit fixe et déclarée** à FeexPay (onglet « IP List » du tableau de bord) : sans cela, annulations et remboursements échouent proprement (502, rien n'est modifié). L'issue du transfert est suivie dans `orders.refund_status` (`payout.successful` / `payout.failed`) ; un échec est journalisé en `critical` pour un remboursement manuel.

## Retrait du portefeuille

Le vendeur retire ses gains vers son Mobile Money depuis **Profil → Portefeuille → Retirer**. Le paiement est **manuel** : l'administrateur envoie l'argent depuis son compte Mobile Money puis le marque comme payé (aucun transfert automatique Paystack).

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/withdrawals` | Historique + `meta` (solde, minimum, opérateurs) |
| POST | `/api/withdrawals` | `{ amount, method, phone }` : le montant est retiré du solde immédiatement ; une seule demande en attente par vendeur |
| POST | `/api/withdrawals/{id}/cancel` | Annule une demande en attente et rend le montant |
| GET | `/api/admin/withdrawals?status=` | File des demandes (en attente d'abord) |
| POST | `/api/admin/withdrawals/{id}/pay` | `{ reference? }` : marque payé, notifie le vendeur |
| POST | `/api/admin/withdrawals/{id}/reject` | `{ reason }` : refuse, rembourse le solde, notifie le vendeur |

Le solde ne peut jamais être négatif (contrainte `CHECK` + verrou `lockForUpdate`). Minimum configurable : variable `MIN_WITHDRAWAL` (1000 FCFA par défaut). Chaque paiement ou refus est inscrit au journal des décisions ; les administrateurs reçoivent une notification push à chaque nouvelle demande.

## Administration

Le compte administrateur est créé (ou promu) à chaque déploiement par `AdminSeeder` à partir de `ADMIN_EMAIL` et `ADMIN_PASSWORD` (12 caractères minimum), à renseigner dans Render ; ne jamais les écrire dans le dépôt. L'écran **Administration** apparaît alors dans le Profil de l'application, uniquement pour ce compte.

Routes `/api/admin/*` (`auth:sanctum` + rôle admin ; un compte suspendu ne peut plus se connecter) : `stats`, `orders` (liste filtrable dont `cancellation=1` et `refund_failed=1`, détail, `refund`, `decline-cancellation`, `release`, `unlock-pin`), `users` (recherche, `block`, `unblock`), `items` (liste, détail, création au nom de l'administrateur, modification de tout article, retrait), `collections` et `categories` (gestion d'Explore), `audit`. Toute décision exige une raison et est inscrite dans le journal. Un remboursement passe d'abord par Paystack ; la commande n'est marquée remboursée qu'une fois Paystack d'accord. **Seul l'administrateur rembourse** : le vendeur demande l'annulation (motif obligatoire, commande gelée) et l'admin tranche : `refund` (rembourse) ou `decline-cancellation` (dégèle, motif communiqué aux deux parties). Les remboursements automatiques du serveur (montant erroné, double paiement) restent inchangés. Les demandes d'annulation et les remboursements FeexPay échoués apparaissent dans « À traiter » et déclenchent une notification aux admins. Les commandes payées non remises depuis `stuck_order_days` (3) jours sont signalées « à traiter ».

## Données de démonstration

`DemoSeeder` crée 5 vendeurs fictifs (Cocody, Yopougon, Marcory, Plateau, Bouaké), 31 articles répartis dans les 6 catégories, 3 collections Explore (Pépites à moins de 10 000 FCFA, Vintage 90s Abidjan, Sneakers Addict) et des photos de couverture pour les catégories. Les images sont des photos de substitution (`picsum.photos`), pas de vraies photos d'articles.

- En local : `cd backend && php artisan db:seed --class=DemoSeeder`
- Sur Render : ajouter la variable `SEED_DEMO_DATA=true`, les données sont créées au prochain démarrage. Le seeder est idempotent (pas de doublons) ; remettre la variable à `false` ensuite n'efface rien.
- Les comptes vendeurs ont un mot de passe aléatoire inconnu : personne ne peut s'y connecter. Pour les retirer : supprimer les utilisateurs `*@flipit.test` (leurs articles disparaissent avec eux).

Il n'y a pas de rôles acheteur/vendeur : tout compte peut acheter et vendre.

## Suivi des paiements et des erreurs

- **Où voir les paiements en échec** : onglet admin « Remboursements » → filtre **Paiements en échec** (30 derniers jours), et tuile « Paiements en échec (7 j) » du tableau de bord. Chaque ligne indique la cause (`resolution_note`) : prestataire en panne à l'initialisation (`paystack_initialize_failed`, `feexpay_initialize_failed`), paiement refusé (`feexpay_payment_failed`), montant inattendu, double paiement, paiement sur commande annulée ou inconnue. Les commandes « Paiement en attente » restées sans suite se lisent dans le filtre « Toutes ».
- **Alertes** : une notification push part aux administrateurs quand le prestataire est indisponible, quand un paiement anormal est remboursé automatiquement, et quand un remboursement échoue.
- **Remboursement partiel** : l'admin peut saisir un montant inférieur au total (frais du réseau déduits) ; `orders.refunded_amount` le garde, Paystack reçoit `amount`, FeexPay le transfert correspondant.
- **Sentry (facultatif)** : renseigner `SENTRY_LARAVEL_DSN` sur Render. Les exceptions et tous les journaux de niveau `error` et plus (`LOG_STACK=stderr,sentry`) y remontent, sans donnée personnelle. Sans DSN, rien n'est envoyé.

## Confiance et conformité

- **Signalements** : tout membre peut signaler un article ou un utilisateur (`POST /api/reports`, un signalement ouvert par cible). Les admins les traitent dans *Administration → Signalements* (action prise + note, journalisée) et reçoivent une notification push.
- **Avis** : après une vente `completed`, acheteur et vendeur se notent une fois (`POST /api/orders/{id}/review`). La note moyenne et le nombre d'avis sont recalculés sous verrou. Profil public : `GET /api/users/{id}/reviews`.
- **Vendeur vérifié** : photo de pièce d'identité envoyée à Cloudinary en livraison privée (`type=authenticated`, dossier `flipit/ids/<userId>`), consultée par l'admin via un lien signé (journalisé), **supprimée dès la décision**. Seul le badge est conservé.
- **Légal** : textes dans `mobile/lib/legal.ts` (CGU, confidentialité) — *base de travail à faire relire par un juriste*. L'inscription exige `accept_terms` et enregistre `terms_version` (`config/flipit.php`) et la date d'acceptation. Si les CGU changent, incrémenter `terms_version`.
- **Suppression du compte** : `DELETE /api/auth/me` (mot de passe requis). Refusée si solde > 0, retrait ou commande en cours, ou compte admin. Le compte est anonymisé, les jetons révoqués, les articles sans vente supprimés ; les commandes terminées sont conservées.
