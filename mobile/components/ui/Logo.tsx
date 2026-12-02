import { Image } from 'expo-image';

/** Logo complet (icône de l'application), pour les écrans d'accueil. */
export function Logo({ size = 120 }: { size?: number }) {
  return (
    <Image
      source={require('@/assets/images/logo.png')}
      alt="Logo Flip'it"
      accessibilityLabel="Logo Flip'it"
      contentFit="contain"
      style={{ width: size, height: size }}
    />
  );
}
