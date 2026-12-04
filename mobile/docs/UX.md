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
    │   ├── Swipe             1er onglet, ouverture de l'app : deck (tous les articles, ou filtré par catégorie / collection)
    │   ├── Explore           point d'entrée thématique → ouvre le deck filtré
    │   ├── Favoris           articles likés (grille)
    │   ├── Messages          conversations (acheteur ou vendeur)
    │   └── Profil            identité, portefeuille, accès à Mes articles
    ├── item/[id]             fiche article : Discuter / Faire une offre
    ├── chat/[id]             conversation : messages, offres, réponse du vendeur
    ├── sell                  publier un article (modale)
    ├── edit-item/[id]        modifier ou supprimer son article
    ├── checkout/[itemId]     récapitulatif et paiement
    ├── orders/index          Mes commandes (achats / ventes)
    ├── orders/[id]           suivi d'une commande : PIN de l'acheteur, saisie du PIN par le vendeur
    └── my-items              Mes articles et leur statut
```

Parcours principal : **Explore → (catégorie) → Swipe → like → toast « Ajouté à vos favoris » → Favoris → fiche → Discuter / Faire une offre → chat → (achat)**.

### Après avoir choisi un article

1. **Fiche article** : en bas, deux actions pour l'acheteur : **Discuter** (ouvre ou retrouve la conversation) et **Faire une offre** (fenêtre avec 3 montants suggérés à 90 / 80 / 70 % du prix, ou un montant libre). Sur son propre article : « C'est votre article » ; sur un article réservé ou vendu : « N'est plus disponible ».
2. **Chat** : l'acheteur envoie un message ou une offre ; le vendeur voit « Offre reçue » avec **Accepter** / **Refuser** et le bouton **Faire une offre** (montant entre l'offre de l'acheteur et le prix, suggestions au quart, à la moitié et aux trois quarts). L'acheteur répond de la même façon à l'offre du vendeur ; une nouvelle offre marque l'ancienne « Remplacée ». L'écran s'actualise tout seul toutes les 4 secondes (pas de temps réel côté serveur). Le serveur ajoute un message système (« Offre acceptée. »).
3. **Règles** : une seule offre en attente par auteur, strictement inférieure au prix, 6 offres au maximum par conversation, tant que l'article est disponible ; c'est toujours l'autre partie qui répond. Une offre acceptée devient le prix de la commande au moment de l'achat.
4. **Achat** : bouton **Acheter** sur la fiche (au prix affiché) ou **Acheter à ce prix** dans le chat après une offre acceptée.

### Acheter et payer

1. **Récapitulatif** : article, frais de protection acheteur (5 % + 300 FCFA), total. Les montants viennent du serveur (aperçu identique à ce qui sera facturé, prix négocié compris) : l'application ne recalcule jamais les frais. Rien n'est créé tant que l'acheteur n'a pas touché « Payer ».
2. **Paiement** : la page Paystack s'ouvre dans le navigateur du téléphone (Mobile Money ou carte). Au retour, l'écran de la commande interroge le serveur toutes les 3 secondes : **c'est le webhook Paystack qui confirme le paiement**, pas le retour du navigateur.
3. **Paiement reçu** : l'argent est bloqué en séquestre, l'article passe en « réservé ». L'acheteur voit son **code PIN à 4 chiffres** ; le vendeur voit « Article payé : à remettre » (et « 1 à remettre » dans son profil).
4. **Remise en main propre** : l'acheteur vérifie l'article, puis donne son PIN au vendeur. Le vendeur le saisit : la vente est terminée, il est crédité du **prix de l'article** (sans les frais de l'acheteur). Après 5 PIN erronés, la saisie est bloquée.
5. **Fin** : l'écran de l'acheteur passe à « Commande terminée » tout seul (interrogation toutes les 8 secondes).

Règles de sécurité visibles : le PIN n'est montré qu'à l'acheteur et seulement tant que la commande n'est pas terminée ; un avertissement rappelle de ne le donner qu'après vérification de l'article ; le vendeur ne voit jamais ni le PIN ni les frais.

### Publier un article

Accessible par le bouton **Vendre** (Explore), la ligne « Vendre un article » (Profil) et le « + » de Mes articles. Un seul écran, de haut en bas : photos, titre, catégorie, prix, état, taille/marque, description, mots-clés, lieu.

- **Photos** (1 à 8) : « Prendre une photo » ou « Choisir dans la galerie ». Chaque photo est **réduite (1600 px max) et compressée** (une photo de téléphone pèse 4 à 12 Mo) puis envoyée **directement à Cloudinary** dès qu'elle est choisie, pendant que le vendeur remplit le formulaire. En cas d'échec, la photo propose « Réessayer ». La première photo est la couverture (touchez une autre photo pour la mettre en couverture).
- **Prix** : chiffres uniquement ; un rappel indique ce que le vendeur recevra (le prix entier : les frais de protection sont payés par l'acheteur).
- **Validation** : les erreurs s'affichent sous le champ concerné, en français, et disparaissent dès que le champ est corrigé. Les erreurs renvoyées par le serveur sont affichées au même endroit, et la saisie est conservée.
- **Publication** : bouton désactivé tant qu'une photo est en cours d'envoi ; succès → « Votre article est en ligne » et ouverture de la fiche.

### Le deck, en plein cadre (référence : Tinder)

La carte occupe tout l'espace entre l'en-tête et la barre d'onglets. La photo est plein cadre ; le prix, le titre, la taille/l'état, le lieu et la note du vendeur se lisent sur un dégradé sombre en bas. Les boutons (annuler, passer, super like, j'aime) sont posés sur la carte et restent fixes pendant le swipe. En haut, des segments indiquent le nombre de photos : toucher le bord droit/gauche de la carte passe à la photo suivante/précédente ; toucher le centre, ou la flèche ⌃ en bas à droite, ouvre la fiche détaillée. Les vignettes sont servies en 800×1200 (recalculées aussi pour les articles déjà publiés).

### Gérer ses articles (CRUD)

Sur la fiche de son propre article (tant qu'il est disponible), **Modifier ou supprimer** ouvre le même formulaire que la publication, pré-rempli (photos déjà en ligne incluses, rien à renvoyer). Enregistrer met à jour l'article ; **Supprimer l'article** demande confirmation. Un article réservé ou vendu n'est plus modifiable.

### Messages non lus

Une pastille orange sur l'onglet **Messages** indique le nombre de messages non lus (« 9+ » au-delà), mise à jour toutes les 15 s. Dans la liste, une conversation non lue est en gras avec son compteur. Ouvrir la conversation la marque lue ; un message reçu pendant qu'elle est ouverte est lu aussitôt (interrogation toutes les 4 s). Répondre vaut lecture.

### Notifications push

À la première connexion, Android demande l'autorisation d'envoyer des notifications. Ensuite, un nouveau message, une offre, une réponse à une offre, un paiement reçu ou un changement sur une commande déclenche une notification ; la toucher ouvre la conversation concernée (même application fermée). Au premier plan, une bannière s'affiche et la pastille se met à jour aussitôt. À la déconnexion, le téléphone cesse de recevoir les notifications du compte.

### Un problème avec une commande

Sur une commande payée, un encadré « Un problème ? » propose : **Demander l'annulation** (vendeur : motif obligatoire ; rien n'est remboursé, la remise est suspendue et l'équipe tranche ; l'acheteur voit « Annulation demandée par le vendeur » et peut signaler un problème) et **Signaler un problème** (les deux : motif de 10 caractères minimum, remise suspendue, PIN masqué, l'équipe tranche). Une offre acceptée n'est valable que 24 h : le chat l'indique.

### Administration

**Barre dédiée** : un compte administrateur arrive sur son tableau de bord et a sa propre barre d'onglets, à la place de Swipe/Explore/Favoris/Messages : **Tableau de bord**, **Litiges** (pastille = litiges ouverts), **Remboursements** (demandes d'annulation, remboursements échoués, historique ; pastille = à traiter), **Retraits** (pastille = retraits à payer) et **Profil**. Les tuiles du tableau de bord et les notifications ouvrent l'onglet concerné ; les pastilles se rafraîchissent chaque minute. Les autres sections (utilisateurs, articles, collections, catégories, journal) restent dans le menu du tableau de bord.

Ligne **Administration** du Profil, visible du seul administrateur (les autres sont renvoyés au Profil). Sections : tableau de bord (litiges, commandes bloquées, argent en séquestre), commandes (rembourser l'acheteur, refuser une demande d'annulation, voir les remboursements FeexPay échoués, valider la vente et payer le vendeur, débloquer le PIN), utilisateurs (suspendre/réactiver), articles (créer, modifier même vendu, retirer avec raison), collections Explore (créer, masquer, modifier, supprimer), catégories, journal des décisions. Chaque décision grave passe par une feuille qui exige une raison.

### Paiement : choix du moyen
Quand le serveur propose plusieurs moyens, « Payer avec » affiche des pastilles (Carte ou Mobile Money / Mobile Money). Mobile Money direct demande le réseau (MTN, Orange, Moov, Wave) et le numéro (prérempli) ; aucune page externe ne s'ouvre : l'écran de la commande indique « En attente de votre validation sur le téléphone… » et passe seul à « Paiement reçu ». Un numéro invalide est signalé sous le champ avant ou après l'appel.

### Retrait du portefeuille
Le bloc bleu du Profil est un bouton « Retirer » vers `/wallet`. Un seul retrait en attente à la fois : le formulaire (montant, « Tout retirer », opérateur, numéro prérempli) laisse place à un bandeau « Retrait en cours » avec annulation. Historique avec statuts En attente / Envoyé / Refusé (motif visible) / Annulé. Côté admin : « Retraits vendeurs » (À payer / Payés / Refusés / Tous), tuile « Retraits à payer » sur le tableau de bord ; « Marquer payé » demande une référence facultative. Les notifications ouvrent l'écran concerné.

### À venir (ordre prévu)

| Écran | Emplacement prévu | Dépend de |
|---|---|---|
| Super like → « Acheter maintenant / Faire une offre » | Fenêtre modale depuis le deck | Achat et chat (prêts) |
| Retrait du portefeuille vendeur | Profil → portefeuille | Transferts Paystack (compte validé) |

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
- **Photos** : jamais de photo brute envoyée ; réduction avant envoi, envoi en arrière-plan, 2 envois simultanés au maximum pour ménager la connexion.
- **Accessibilité** : tout élément interactif a un `accessibilityRole` et un libellé ; les boutons d'action ont une zone de toucher d'au moins 48 px.
