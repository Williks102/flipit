import { Text } from 'react-native';

/** Nom de l'application aux couleurs du logo : « Flip » en bleu marine, « 'it » en orange. */
export function Wordmark({ size = 'md' }: { size?: 'md' | 'lg' }) {
  return (
    <Text className={`font-extrabold ${size === 'lg' ? 'text-5xl' : 'text-3xl'}`} accessibilityLabel="Flip'it">
      <Text className="text-navy">Flip</Text>
      <Text className="text-brand">’it</Text>
    </Text>
  );
}
