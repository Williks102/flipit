# CLAUDE.md — Contexte & Directives du Projet

## 1. Présentation du Projet
Application mobile de **Discovery Commerce / Social Shopping** (hybride entre Vinted et Tinder) destinée au marché ouest-africain (Côte d'Ivoire en priorité, devise principale : `XOF` / FCFA).
- **Concept clé :** L'utilisateur choisit une catégorie ou un univers thématique dans un onglet **Explore**, puis fait défiler les articles sous forme de cartes à swiper (Droite = Like/Wishlist, Gauche = Passer, Tap = Fiche détaillée, Haut = Super Like / Offre rapide).
- **Modèle économique :** Commission acheteur (Protection Acheteur) + boosts vendeurs, avec paiement sécurisé par **séquestre (Escrow)** via **Paystack** (Mobile Money & Cartes).

---

## 2. Stack Technique Imposée
- **Mobile (Frontend) :** React Native avec **Expo** (TypeScript strict), Expo Router, NativeWind (Tailwind CSS).
- **Animations & Gestes :** `react-native-gesture-handler` + `react-native-reanimated` (impératif : toutes les animations de swipe doivent tourner sur le thread UI natif à 60+ FPS).
- **Data Fetching & Cache :** `@tanstack/react-query` (préchargement obligatoire des images et des lots suivants).
- **Backend (API) :** **Laravel** (PHP), dossier `/backend`, architecture RESTful découplée. Authentification par **Laravel Sanctum** (tokens d'API).
- **Base de Données :** PostgreSQL (avec support `JSONB` et tableaux `TEXT[]`).
- **Stockage Médias :** Cloudinary (transformation automatique en `.webp` : vignettes légères pour le deck de swipe, HD pour la vue détail).
- **Paiements :** Paystack (vérification stricte des webhooks via signature `HMAC-SHA512`).
- **Hébergement backend :** Render (Docker, région Frankfurt) avec PostgreSQL hébergé sur **Neon** (chaîne directe dans `DB_URL`, sans `-pooler`, car les migrations tournent au déploiement). Voir `render.yaml`. Les migrations tournent à chaque déploiement (`backend/docker/start.sh`).

---

## 3. Conventions de Code & Architecture
1. **Langue :**
   - Code (variables, fonctions, tables SQL, endpoints, commits) : **Anglais** (`snake_case` pour SQL et PHP/Laravel côté base, `camelCase` pour TS/JS, `PascalCase` pour les composants React et les classes PHP).
   - Textes UI, messages d'erreur utilisateur et documentation produit : **Français**.
2. **Performance du Deck de Swipe (Règle d'or) :**
   - Ne jamais bloquer l'interface lors d'un swipe. L'appel `POST /api/swipes` est exécuté en arrière-plan (optimistic UI).
   - Précharger systématiquement les images des cartes N+1, N+2 et N+3.
   - Déclencher le rechargement d'un nouveau lot de 15 articles dès qu'il ne reste que **5 cartes** dans le deck local.
3. **Sécurité & Intégrité des Données :**
   - Un utilisateur ne doit **jamais** voir ses propres articles dans son feed de swipe (`seller_id != current_user_id`).
   - Toujours vérifier le statut de l'article (`status = 'available'`) avant d'autoriser un paiement ou une réservation, dans une transaction SQL avec verrou (`lockForUpdate`).
   - Toute route protégée exige un token valide (`auth:sanctum`).
   - Les webhooks Paystack doivent valider le header `x-paystack-signature` en HMAC-SHA512 avant toute mise à jour de commande.
4. **Base de données :** les identifiants utilisateurs et articles sont des UUID (modèles avec `HasUuids`, tokens Sanctum avec `uuidMorphs`). Le champ mot de passe s'appelle `password_hash` (surcharger `getAuthPassword()` dans `User`).

---

## 4. Structure des Dossiers (Monorepo)
```text
/
├── CLAUDE.md
├── SPEC.md
├── README.md
├── render.yaml              # Déploiement Render (API ; base sur Neon)
├── mobile/                  # Application Expo / React Native
│   ├── app/                 # Routes Expo Router ((tabs)/explore, (tabs)/feed, item/[id], chat/[id])
│   ├── components/
│   │   ├── swipe/           # SwipeDeck.tsx, SwipeCard.tsx, ActionButtons.tsx
│   │   ├── explore/         # CollectionBanner.tsx, CategoryGrid.tsx
│   │   └── ui/              # Composants génériques (Boutons, Modales, Badges)
│   ├── hooks/               # useFeed.ts, useSwipeMutation.ts, usePrefetchImages.ts
│   └── services/            # api.ts, auth.ts, storage.ts
└── backend/                 # API Laravel & Logique métier
    ├── Dockerfile
    ├── docker/start.sh      # migrate --force puis démarrage Apache
    ├── app/
    │   ├── Http/
    │   │   ├── Controllers/ # FeedController, SwipeController, OrderController, WebhookController
    │   │   ├── Middleware/  # middlewares custom (ex: vérification signature Paystack)
    │   │   └── Requests/    # Form Requests (validation)
    │   ├── Models/
    │   └── Services/        # RecommendationEngine, PaystackService, CloudinaryService
    ├── database/            # migrations/, seeders/
    ├── routes/api.php
    └── tests/
```

## 5. Commandes Utiles
- Mobile : `cd mobile && npx expo start`
- Backend : `cd backend && php artisan serve`
- Migrations DB : `cd backend && php artisan migrate`
- Tests API : `cd backend && php artisan test`
