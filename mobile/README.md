# Flipit mobile

Application Expo (SDK 58) / React Native en TypeScript strict, avec Expo Router, NativeWind v5, React Query, Reanimated et Gesture Handler.

## Lancer

```bash
cd mobile
cp .env.example .env     # EXPO_PUBLIC_API_URL : URL de l'API Laravel (par défaut : l'API Render)
npm install
npx expo start           # puis scanner le QR code avec Expo Go, ou « a » pour un émulateur Android
```

Vérifications : `npx tsc --noEmit` (typage), `npx expo export --platform android` (build Metro/Hermes).

## Structure

| Dossier | Contenu |
|---|---|
| `app/` | Routes Expo Router : `(auth)/login`, `(auth)/register`, `(tabs)/explore`, `(tabs)/profile` |
| `components/` | `ui/` (Button, TextField, ErrorState), `explore/` (CollectionBanner, CategoryGrid), `swipe/` (à venir) |
| `hooks/` | `useAuth` (session), `useExplore` (React Query) |
| `services/` | `api.ts` (client HTTP), `auth.ts`, `storage.ts` (token dans le coffre sécurisé) |
| `lib/` | Types de l'API, formatage des prix |

## Points d'attention

- **Authentification** : le token Sanctum est stocké avec `expo-secure-store`. Un 401 sur une route protégée renvoie à l'écran de connexion ; une erreur réseau au démarrage n'efface pas la session et propose de réessayer.
- **Délai réseau de 60 s** : l'offre gratuite de Render s'endort et met jusqu'à une minute à se réveiller.
- **NativeWind v5 est une préversion** (`5.0.0-rc.2`, avec `react-native-css` `4.0.0-rc.1`). `lightningcss` est volontairement figé à `1.30.1` (champ `overrides` de `package.json`) : les versions plus récentes font échouer le build (« failed to deserialize »).
- `expo install` ne fonctionne pas dans l'environnement de développement cloud (service Expo bloqué) : les versions viennent de `node_modules/expo/bundledNativeModules.json`.
