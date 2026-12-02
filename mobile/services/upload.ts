import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import { Platform } from 'react-native';

import { ApiError, api } from './api';

/** Plus grand côté d'une photo envoyée : assez net pour la fiche détail, léger pour les données mobiles. */
const MAX_SIDE = 1600;
const JPEG_QUALITY = 0.8;
const UPLOAD_TIMEOUT_MS = 90_000;

interface UploadSignature {
  api_key: string;
  timestamp: number;
  folder: string;
  signature: string;
  upload_url: string;
}

export class UploadError extends Error {}

/** Raccourcit un message technique (ex. celui de Cloudinary) pour l'afficher sans noyer l'écran. */
const short = (text: string) => (text.length > 140 ? `${text.slice(0, 140)}…` : text);

/** Réduit et compresse une photo (une photo de téléphone pèse 4 à 12 Mo) ; renvoie l'URI du fichier allégé. */
export async function prepareImage(uri: string, width: number, height: number): Promise<string> {
  try {
    const context = ImageManipulator.manipulate(uri);
    if (Math.max(width, height) > MAX_SIDE) {
      context.resize(width >= height ? { width: MAX_SIDE } : { height: MAX_SIDE });
    }
    const rendered = await context.renderAsync();
    const saved = await rendered.saveAsync({ compress: JPEG_QUALITY, format: SaveFormat.JPEG });
    return saved.uri;
  } catch (error) {
    console.warn('[upload] préparation de la photo échouée', error);
    throw new UploadError(`Photo impossible à préparer : ${short(error instanceof Error ? error.message : String(error))}`);
  }
}

/**
 * Envoie une photo directement à Cloudinary avec une signature fournie par l'API Flipit
 * (la photo ne passe pas par notre serveur). Renvoie le `public_id` à joindre à l'article.
 */
export async function uploadPhoto(uri: string): Promise<string> {
  let signature: UploadSignature;
  try {
    signature = await api<UploadSignature>('/uploads/signature', { method: 'POST' });
  } catch (error) {
    console.warn('[upload] signature refusée', error);
    if (error instanceof ApiError) {
      throw new UploadError(
        error.status === 503
          ? 'Le serveur n’a pas la configuration Cloudinary (variables manquantes sur Render).'
          : error.status === 404
            ? 'Le serveur en ligne n’a pas encore l’envoi de photos (déploiement à faire).'
            : `Signature refusée par le serveur (${error.status || 'réseau'}) : ${short(error.message)}`,
      );
    }
    throw error;
  }

  const form = new FormData();
  if (Platform.OS === 'web') {
    form.append('file', await (await fetch(uri)).blob(), 'photo.jpg');
  } else {
    // React Native accepte un objet { uri, name, type } à la place d'un Blob
    form.append('file', { uri, name: 'photo.jpg', type: 'image/jpeg' } as unknown as Blob);
  }
  form.append('api_key', signature.api_key);
  form.append('timestamp', String(signature.timestamp));
  form.append('folder', signature.folder);
  form.append('signature', signature.signature);

  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), UPLOAD_TIMEOUT_MS);

  try {
    const response = await fetch(signature.upload_url, { method: 'POST', body: form, signal: controller.signal });
    const data = await response.json().catch(() => null);

    if (!response.ok || !data?.public_id) {
      console.warn('[upload] Cloudinary a refusé', response.status, data);
      throw new UploadError(`Cloudinary a refusé l’envoi (${response.status}) : ${short(data?.error?.message ?? 'réponse inattendue')}`);
    }
    return data.public_id as string;
  } catch (error) {
    if (error instanceof UploadError) throw error;
    console.warn('[upload] envoi vers Cloudinary impossible', error);
    throw new UploadError('Impossible de joindre Cloudinary. Vérifiez votre connexion.');
  } finally {
    clearTimeout(timeout);
  }
}
