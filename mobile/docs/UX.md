# Flip'it — structure UI/UX

Document de référence de l'application mobile : navigation, identité visuelle, composants et règles d'interaction. À tenir à jour quand on ajoute un écran.

## 1. Principes

1. **Le swipe est le cœur** : tout est pensé pour arriver au deck en un geste et pour que chaque swipe ait un résultat visible.
2. **Jamais d'attente bloquante** : le réseau travaille en arrière-plan (swipes optimistes, nouvelles tentatives), l'interface répond tout de suite.
3. **Chaque action confirme** : un message court (toast) dit ce qui s'est passé et propose la suite (« Ajouté à vos favoris — Voir »).
4. **Chaque écran gère ses 4 états** : chargement, erreur (avec « Réessayer »), vide (avec explication et action), contenu.
5. **Tout en français**, ton direct et rassurant, textes courts.

## 2. Architecture de navigation

```
Racine (pile)
├── (auth)                    si déconnecté
│   ├── login
│   └── register
└── connecté
    ├── (tabs)                barre d'onglets
    │   ├── Explore           point d'entrée thématique → ouvre le deck filtré
    │   ├── Swipe             deck (tous les articles, ou filtré par catégorie / collection)
    │   ├── Favoris           articles likés (grille)
    │   ├── Messages          conversations (acheteur ou vendeur)
    │   └── Profil            identité, portefeuille, accès à Mes articles
    ├── item/[id]             fiche article : Discuter / Faire une offre
    ├── chat/[id]             conversation : messages, offres, réponse du vendeur
    └── my-items              Mes articles et leur statut
```

Parcours principal : **Explore → (catégorie) → Swipe → like → toast « Ajouté à vos favoris » → Favoris → fiche → Discuter / Faire une offre → chat → (achat)**.

### Après avoir choisi un article

1. **Fiche article** : en bas, deux actions pour l'acheteur : **Discuter** (ouvre ou retrouve la conversation) et **Faire une offre** (fenêtre avec 3 montants suggérés à 90 / 80 / 70 % du prix, ou un montant libre). Sur son propre article : « C'est votre article » ; sur un article réservé ou vendu : « N'est plus disponible ».
2. **Chat** : l'acheteur envoie un message ou une offre ; le vendeur voit « Offre reçue » avec **Accepter** / **Refuser**. L'écran s'actualise tout seul toutes les 4 secondes (pas de temps réel côté serveur). Le serveur ajoute un message système (« Offre acceptée. »).
3. **Règles** : une seule offre en attente à la fois, strictement inférieure au prix, uniquement par l'acheteur et tant que l'article est disponible. Une offre acceptée devient le prix de la commande au moment de l'achat.
4. **Achat** (à venir) : bouton « Acheter » (au prix affiché, ou au prix négocié) → paiement Paystack → séquestre → remise en main propre → le vendeur saisit le PIN de l'acheteur.

### À venir (ordre prévu)

| Écran | Emplacement prévu | Dépend de |
|---|---|---|
| Publier un article | Bouton « Vendre » dans Mes articles et dans Explore | Upload Cloudinary |
| Achat, paiement, suivi de commande, saisie du PIN | Bouton « Acheter » sur la fiche article et dans le chat après une offre acceptée, écran `orders/[id]` | API commandes (prête), WebView Paystack |
| Super like → « Acheter maintenant / Faire une offre » | Fenêtre modale depuis le deck | Achat et chat |

## 3. Identité visuelle

Couleurs tirées du logo (source de vérité : `global.css`, doublée dans `lib/theme.ts` pour les props qui n'acceptent pas de classes).

| Rôle | Jeton | Valeur | Usage |
|---|---|---|---|
| Action principale | `brand` | `#ff6c02` | Boutons primaires, prix, liens, onglet actif |
| Action au toucher | `brand-dark` | `#e05a00` | État pressé |
| Fond d'accent | `brand-soft` | `#fff1e6` | Pastilles, icônes d'état vide, filtres |
| Titres et structure | `navy` | `#01195f` | Titres d'écran, libellés, portefeuille, toasts |
| Texte | `ink` | `#0f172a` | Corps de texte |
| Texte secondaire | `muted` | `#64748b` | Légendes, valeurs inactives |
| Séparateurs | `line` | `#e2e8f0` | Bordures |
| Fond de bloc | `surface` | `#f8fafc` | Encadrés, champs |
| Succès / danger / info | `success` `danger` `info` | `#16a34a` `#dc2626` `#0284c7` | Statuts, erreurs, super like |

**Hiérarchie typographique** : titre d'écran `text-3xl font-extrabold text-navy` · section `text-lg font-bold text-navy` · corps `text-base text-ink` · légende `text-sm text-muted`.

**Rythme** : marges d'écran 16 px (`px-4`), blocs espacés de 16 à 24 px, coins arrondis `rounded-2xl` pour les blocs, `rounded-xl` pour les boutons et champs, `rounded-full` pour les pastilles.

**Logo** : `components/ui/Logo` (écrans d'accueil), `components/ui/Wordmark` (« Flip » bleu marine + « 'it » orange, en-têtes). Icône, icône adaptative Android, version monochrome et écran de démarrage sont dans `assets/images/`.

## 4. Composants (`components/ui/`)

| Composant | Rôle |
|---|---|
| `Button` | `primary` · `secondary` · `ghost` · `danger`, tailles `md`/`sm`, icône, état de chargement |
| `TextField` | Champ avec libellé et message d'erreur |
| `ScreenHeader` | En-tête commun : titre (ou Wordmark), sous-titre, action à droite |
| `EmptyState` | Écran vide : icône, titre, explication, action |
| `ErrorState` / `LoadingView` | États d'erreur (avec « Réessayer ») et de chargement |
| `Badge` | Statut (Disponible, Réservé, Vendu…) |
| `Avatar` | Photo ou initiale |
| `hooks/useToast` | Message éphémère en haut de l'écran, avec action optionnelle |

Composants métier : `components/swipe/` (deck, carte, boutons), `components/explore/`, `components/items/` (`ItemGridCard`, `ItemRow`).

## 5. Règles d'interaction

- **Swipe** : droite = j'aime, gauche = passer, haut = super like, tap = fiche. Les quatre boutons du bas font la même chose. Les tampons J'AIME / PASSER / SUPER apparaissent pendant le glissement.
- **Retours** : j'aime → toast « Ajouté à vos favoris » + lien « Voir » ; super like → toast ; passer → silencieux (action fréquente). Vibration légère à chaque swipe.
- **Rewind** : annule le dernier « Passer » (5 minutes maximum).
- **Favoris et compteurs d'Explore** sont actualisés dès que le swipe est enregistré côté serveur.
- **Erreurs réseau** : jamais de blocage ; message clair et bouton « Réessayer » ; un swipe qui échoue est retenté 4 fois avant d'avertir l'utilisateur.
- **Accessibilité** : tout élément interactif a un `accessibilityRole` et un libellé ; les boutons d'action ont une zone de toucher d'au moins 48 px.
