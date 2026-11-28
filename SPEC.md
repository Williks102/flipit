# SPEC.md — Spécifications Produit & Architecture Technique

## 1. Vision & Parcours Utilisateur (UX Flow)

### 1.1 Onglet "Explore" (Point d'entrée thématique)
Inspiré de l'onglet *Explore* de Tinder, cet écran remplace les listes textuelles classiques par une expérience visuelle immersive :
- **Collections à la une (Bannières dynamiques) :** Univers éditoriaux ou promotionnels (ex: *"Pépites à moins de 10 000 FCFA"*, *"Vintage 90s Abidjan"*, *"Sneakers Addict"*).
- **Grille de Catégories :** Cartes visuelles (Mode Homme, Mode Femme, Chaussures, Tech & Gadgets, Maison & Déco, Beauté).
- **Action :** Un tap sur une carte ouvre immédiatement le **Deck de Swipe** filtré sur cet univers.

### 1.2 L'Écran de Swipe (Le Cœur de l'App)
- **Carte Produit :** Photo plein écran (ratio 4:5), badge prix en FCFA, titre court, taille, état (*Neuf avec étiquette*, *Très bon état*, *Bon état*), commune/ville du vendeur et note vendeur.
- **Interactions :**
  - **Swipe Droite (❤️) :** Ajoute l'article aux Favoris (`wishlist`) et incrémente le compteur de likes.
  - **Swipe Gauche (❌) :** Masque l'article (`pass`).
  - **Swipe Haut (⭐ Super Like / Offre) :** Ouvre directement une modale rapide *"Acheter maintenant"* ou *"Faire une offre"*.
  - **Tap sur la carte :** Ouvre la fiche produit complète (carrousel photos HD, description, profil vendeur, bouton d'achat).
  - **Bouton Retour (⏪ Rewind) :** Permet d'annuler le dernier swipe à gauche (fonctionnalité freemium ou limitée).

### 1.3 Tunnel d'Achat, Messagerie & Séquestre (Escrow)
1. Depuis ses **Favoris** ou la fiche produit, l'acheteur peut soit **Acheter directement**, soit **Discuter / Faire une offre** au vendeur.
2. **Paiement Sécurisé (Paystack) :** L'acheteur paie `Prix de l'article + Frais de protection acheteur (ex: 5% + 300 FCFA) + Frais de livraison`.
3. **Rétention des fonds :** L'argent est bloqué sur le compte séquestre de la plateforme. Le statut de l'article passe à `reserved`.
4. **Validation de réception :** À la livraison (ou remise en main propre via scan QR Code / code PIN à 4 chiffres), l'acheteur confirme la conformité. Les fonds sont libérés vers le portefeuille du vendeur (retrait Mobile Money / virement).

---

## 2. Modèle de Données (PostgreSQL)

```sql
-- Utilisateurs
CREATE TABLE users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    phone VARCHAR(30) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    avatar_url TEXT,
    city VARCHAR(80) NOT NULL DEFAULT 'Abidjan',
    commune VARCHAR(80), -- ex: Cocody, Yopougon, Marcory
    rating NUMERIC(2,1) DEFAULT 5.0,
    reviews_count INT DEFAULT 0,
    wallet_balance NUMERIC(12,2) DEFAULT 0.00,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- Catégories hiérarchiques
CREATE TABLE categories (
    id SERIAL PRIMARY KEY,
    parent_id INT REFERENCES categories(id) ON DELETE SET NULL,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    cover_image_url TEXT,
    sort_order INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE
);

-- Articles en vente
CREATE TABLE items (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    category_id INT NOT NULL REFERENCES categories(id),
    title VARCHAR(150) NOT NULL,
    description TEXT,
    price NUMERIC(10, 2) NOT NULL,
    currency VARCHAR(10) DEFAULT 'XOF',
    condition VARCHAR(30) NOT NULL, -- 'new_with_tags', 'like_new', 'good', 'fair'
    size VARCHAR(30),
    brand VARCHAR(80),
    city VARCHAR(80) NOT NULL,
    commune VARCHAR(80),
    status VARCHAR(20) DEFAULT 'available', -- 'available', 'reserved', 'sold'
    tags TEXT[] DEFAULT '{}',
    images JSONB NOT NULL, -- [{"thumb_url": "...", "full_url": "..."}]
    likes_count INT DEFAULT 0,
    views_count INT DEFAULT 0,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX idx_items_feed ON items (status, category_id, city, price, created_at DESC);
CREATE INDEX idx_items_tags ON items USING GIN (tags);

-- Historique des Swipes
CREATE TABLE swipes (
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    item_id UUID NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    action VARCHAR(15) NOT NULL, -- 'like', 'pass', 'super_like'
    created_at TIMESTAMPTZ DEFAULT NOW(),
    PRIMARY KEY (user_id, item_id)
);

-- Collections Thématiques ("Explore")
CREATE TABLE discovery_collections (
    id SERIAL PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    subtitle VARCHAR(150),
    slug VARCHAR(100) UNIQUE NOT NULL,
    banner_image_url TEXT NOT NULL,
    theme_color VARCHAR(7) DEFAULT '#111827',
    filter_rules JSONB NOT NULL,
    /* Exemple :
       {
         "category_ids": [2, 5],
         "max_price": 10000,
         "tags": ["vintage", "streetwear"],
         "conditions": ["new_with_tags", "like_new"]
       }
    */
    is_featured BOOLEAN DEFAULT FALSE,
    expires_at TIMESTAMPTZ,
    sort_order INT DEFAULT 0
);

-- Conversations & Offres
CREATE TABLE conversations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    item_id UUID NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    buyer_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    seller_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    last_message_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (item_id, buyer_id)
);

CREATE TABLE messages (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    conversation_id UUID NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    sender_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    type VARCHAR(20) DEFAULT 'text', -- 'text', 'offer', 'system'
    content TEXT,
    offer_amount NUMERIC(10, 2),
    offer_status VARCHAR(20), -- 'pending', 'accepted', 'rejected'
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- Commandes & Séquestre (Escrow)
CREATE TABLE orders (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    item_id UUID NOT NULL REFERENCES items(id),
    buyer_id UUID NOT NULL REFERENCES users(id),
    seller_id UUID NOT NULL REFERENCES users(id),
    item_price NUMERIC(10, 2) NOT NULL,
    buyer_protection_fee NUMERIC(10, 2) NOT NULL,
    delivery_fee NUMERIC(10, 2) NOT NULL DEFAULT 0,
    total_paid NUMERIC(10, 2) NOT NULL,
    status VARCHAR(30) DEFAULT 'pending_payment',
    -- 'pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded'
    delivery_pin VARCHAR(4), -- Code à 4 chiffres remis par l'acheteur au livreur/vendeur
    paystack_reference VARCHAR(120) UNIQUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    completed_at TIMESTAMPTZ
);
```

---

## 3. Spécifications de l'API REST

### 3.1 Découverte & Feed
- `GET /api/explore`
  - Retourne les `featured_collections` actives et l'arbre des `categories` avec le compteur d'articles disponibles.
- `GET /api/feed`
  - Query params : `collection_slug`, `category_slug`, `city`, `commune`, `max_price`, `size`, `limit` (défaut: 15).
  - Logique : Exclut les articles de l'utilisateur connecté et ceux déjà présents dans `swipes`. Applique un score hybride : `(likes_count * 2 + fraîcheur_en_heures)`.
  - Cas limite (Deck vide) : Si moins de 5 articles correspondent, retourne `is_exhausted: true` et complète avec des articles similaires de la même ville.

### 3.2 Interactions (Swipes & Favoris)
- `POST /api/swipes`
  - Body : `{ "item_id": "uuid", "action": "like" | "pass" | "super_like" }`
  - Enregistre le swipe (`ON CONFLICT DO UPDATE`) et incrémente `items.likes_count` si `action === 'like'`.
- `DELETE /api/swipes/last` (Rewind)
  - Supprime le dernier swipe de type `pass` datant de moins de 5 minutes pour réafficher la carte.
- `GET /api/wishlist`
  - Liste les articles likés (`action IN ('like', 'super_like')`) dont le statut est toujours `available`.

### 3.3 Messagerie & Négociation
- `POST /api/conversations` : Initialise ou récupère une conversation autour d'un `item_id`.
- `POST /api/conversations/:id/messages` : Envoie un message texte ou une offre de prix (`type: 'offer'`).
- `PATCH /api/messages/:id/offer` : Permet au vendeur d'accepter ou refuser une offre (`accepted` / `rejected`).

### 3.4 Paiement & Séquestre (Paystack)
- `POST /api/orders/checkout`
  - Vérifie que `item.status === 'available'`.
  - Crée la commande en `pending_payment`, génère un `delivery_pin` aléatoire à 4 chiffres, et initialise la transaction auprès de l'API Paystack (retourne `authorization_url` et `reference`).
- `POST /api/webhooks/paystack`
  - Vérifie la signature HMAC-SHA512.
  - Sur l'événement `charge.success` : passe la commande à `paid_in_escrow`, verrouille l'article (`items.status = 'reserved'`), et notifie le vendeur.
- `POST /api/orders/:id/confirm-delivery`
  - Body : `{ "pin": "1234" }`
  - Valide le code PIN de l'acheteur, passe la commande à `completed`, marque l'article `sold`, et crédite `users.wallet_balance` du vendeur.

---

## 4. Roadmap MVP (Découpage par Sprints)
- **Sprint 1 (Fondations & Auth) :** Setup Expo + Backend + PostgreSQL, inscription/connexion utilisateur (téléphone/email), upload d'articles avec compression Cloudinary.
- **Sprint 2 (Explore & Swipe Engine) :** Écran Explore, algorithme de feed SQL, composant SwipeDeck à 60 FPS avec préchargement d'images et historique des swipes.
- **Sprint 3 (Wishlist & Chat) :** Écran Favoris, messagerie temps réel/polling avec système d'offres de prix intégrées.
- **Sprint 4 (Paiement & Séquestre) :** Intégration Paystack, webhook HMAC-SHA512, validation de livraison par code PIN et portefeuille vendeur.
