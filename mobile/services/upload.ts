import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as FileSystem from 'expo-file-system/legacy';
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
  /** « authenticated » pour une pièce d'identité (livraison privée). */
  type?: string;
}

export class UploadError extends Error {}

/** Raccourcit un message technique (ex. celui de Cloudinary) pour l'afficher sans noyer l'écran. */
const short = (text: string) => (text.length > 140 ? `${text.slice(0, 140)}…` : text);

/** « TypeError : Network request failed » : le type de l'erreur aide à comprendre sa cause. */
const describe = (error: unknown) =>
  error instanceof Error ? `${error.name} : ${short(error.message)}` : short(String(error));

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
    throw new UploadError(`Photo impossible à préparer : ${describe(error)}`);
  }
}

interface UploadResult {
  status: number;
  body: string;
}

/** Envoi natif du fichier en multipart (sans passer par le FormData de React Native). */
async function uploadNative(url: string, uri: string, signature: UploadSignature): Promise<UploadResult> {
  const result = await FileSystem.uploadAsync(url, uri, {
    httpMethod: 'POST',
    uploadType: FileSystem.FileSystemUploadType.MULTIPART,
    fieldName: 'file',
    mimeType: 'image/jpeg',
    parameters: {
      api_key: signature.api_key,
      timestamp: String(signature.timestamp),
      folder: signature.folder,
      signature: signature.signature,
      ...(signature.type ? { type: signature.type } : {}),
    },
  });
  return { status: result.status, body: result.body };
}

/** Envoi classique par fetch + FormData (seule option sur le web). */
async function uploadFetch(url: string, uri: string, signature: UploadSignature): Promise<UploadResult> {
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
  if (signature.type) form.append('type', signature.type);

  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), UPLOAD_TIMEOUT_MS);
  try {
    const response = await fetch(url, { method: 'POST', body: form, signal: controller.signal });
    return { status: response.status, body: await response.text() };
  } catch (error) {
    if (controller.signal.aborted) throw new Error(`délai dépassé (${UPLOAD_TIMEOUT_MS / 1000} s)`);
    throw error;
  } finally {
    clearTimeout(timeout);
  }
}

/**
 * Envoie une photo directement à Cloudinary avec une signature fournie par l'API Flipit
 * (la photo ne passe pas par notre serveur). Renvoie le `public_id` à joindre à l'article.
 *
 * Sur téléphone, deux moyens indépendants sont essayés (envoi natif, puis fetch) : si le premier
 * échoue à cause du téléphone ou de React Native, le second prend le relais.
 */
export async function uploadPhoto(uri: string, purpose?: 'identity'): Promise<string> {
  let signature: UploadSignature;
  try {
    signature = await api<UploadSignature>('/uploads/signature', { method: 'POST', ...(purpose ? { body: { purpose } } : {}) });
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

  // Une adresse avec un espace ou un retour à la ligne (variable mal saisie sur le serveur) est réparée ;
  // si elle reste invalide, on l'affiche : c'est la cause à corriger.
  const url = signature.upload_url.replace(/\s+/g, '');
  try {
    new URL(url);
  } catch {
    throw new UploadError(`Adresse d’envoi invalide : « ${short(signature.upload_url)} ». Vérifiez CLOUDINARY_CLOUD_NAME sur Render.`);
  }

  const attempts: [string, () => Promise<UploadResult>][] =
    Platform.OS === 'web'
      ? [['fetch', () => uploadFetch(url, uri, signature)]]
      : [
          ['envoi natif', () => uploadNative(url, uri, signature)],
          ['fetch', () => uploadFetch(url, uri, signature)],
        ];

  const failures: string[] = [];
  for (const [label, attempt] of attempts) {
    try {
      const { status, body } = await attempt();
      let data: { public_id?: string; error?: { message?: string } } | null = null;
      try {
        data = JSON.parse(body);
      } catch {
        data = null;
      }

      if (status >= 200 && status < 300 && data?.public_id) return data.public_id;

      // Cloudinary a répondu : inutile d'essayer l'autre moyen, la raison vient de Cloudinary
      console.warn('[upload] Cloudinary a refusé', status, body);
      throw new UploadError(`Cloudinary a refusé l’envoi (${status}) : ${short(data?.error?.message ?? 'réponse inattendue')}`);
    } catch (error) {
      if (error instanceof UploadError) throw error;
      console.warn(`[upload] ${label} impossible`, error);
      failures.push(`${label} : ${describe(error)}`);
    }
  }

  const host = (() => {
    try {
      return new URL(url).host;
    } catch {
      return url;
    }
  })();
  throw new UploadError(`Impossible de joindre Cloudinary (${host}). ${failures.join(' · ')}`);
}
