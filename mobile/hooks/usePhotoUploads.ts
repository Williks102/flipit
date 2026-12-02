import { useCallback, useRef, useState } from 'react';

import type { ItemImage } from '@/lib/types';
import { prepareImage, uploadPhoto } from '@/services/upload';

export interface PhotoEntry {
  id: string;
  /** Aperçu local, affiché tout de suite. */
  uri: string;
  width: number;
  height: number;
  status: 'uploading' | 'done' | 'error';
  publicId?: string;
  error?: string;
}

export interface PickedAsset {
  uri: string;
  width: number;
  height: number;
}

/** Nombre d'envois simultanés : on ménage la connexion mobile. */
const MAX_PARALLEL = 2;

/**
 * Gère les photos d'un article : chaque photo est réduite puis envoyée à Cloudinary dès qu'elle est
 * choisie (pendant que le vendeur remplit le formulaire), avec un nouvel essai possible en cas d'échec.
 */
export function usePhotoUploads(max: number, initial: ItemImage[] = []) {
  // Photos déjà en ligne (modification d'un article) : déjà envoyées, elles n'ont rien à renvoyer
  const [initialEntries] = useState<PhotoEntry[]>(() =>
    initial.map((image) => ({ id: image.public_id, uri: image.thumb_url, width: 0, height: 0, status: 'done' as const, publicId: image.public_id })),
  );
  const [photos, setPhotos] = useState<PhotoEntry[]>(initialEntries);
  const photosRef = useRef<PhotoEntry[]>(initialEntries);
  const removed = useRef(new Set<string>());
  const active = useRef(0);
  const waiting = useRef<(() => void)[]>([]);

  const update = useCallback((id: string, patch: Partial<PhotoEntry>) => {
    photosRef.current = photosRef.current.map((p) => (p.id === id ? { ...p, ...patch } : p));
    setPhotos(photosRef.current);
  }, []);

  const acquire = () =>
    new Promise<void>((resolve) => {
      if (active.current < MAX_PARALLEL) {
        active.current += 1;
        resolve();
      } else {
        waiting.current.push(() => {
          active.current += 1;
          resolve();
        });
      }
    });

  const release = () => {
    active.current -= 1;
    waiting.current.shift()?.();
  };

  const start = useCallback(
    async (entry: PhotoEntry) => {
      await acquire();
      try {
        if (removed.current.has(entry.id)) return;
        update(entry.id, { status: 'uploading', error: undefined });
        const prepared = await prepareImage(entry.uri, entry.width, entry.height);
        const publicId = await uploadPhoto(prepared);
        if (!removed.current.has(entry.id)) update(entry.id, { status: 'done', publicId });
      } catch (error) {
        if (!removed.current.has(entry.id)) {
          update(entry.id, { status: 'error', error: error instanceof Error ? error.message : 'Envoi impossible.' });
        }
      } finally {
        release();
      }
    },
    [update],
  );

  const add = useCallback(
    (assets: PickedAsset[]) => {
      const room = max - photosRef.current.length;
      const entries: PhotoEntry[] = assets.slice(0, Math.max(0, room)).map((asset) => ({
        ...asset,
        id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        status: 'uploading',
      }));
      if (entries.length === 0) return 0;
      photosRef.current = [...photosRef.current, ...entries];
      setPhotos(photosRef.current);
      entries.forEach((entry) => void start(entry));
      return entries.length;
    },
    [max, start],
  );

  const retry = useCallback(
    (id: string) => {
      const entry = photosRef.current.find((p) => p.id === id);
      if (entry) void start(entry);
    },
    [start],
  );

  const remove = useCallback((id: string) => {
    removed.current.add(id);
    photosRef.current = photosRef.current.filter((p) => p.id !== id);
    setPhotos(photosRef.current);
  }, []);

  /** Place une photo en première position : c'est la photo de couverture affichée dans le deck. */
  const makeCover = useCallback((id: string) => {
    const entry = photosRef.current.find((p) => p.id === id);
    if (!entry) return;
    photosRef.current = [entry, ...photosRef.current.filter((p) => p.id !== id)];
    setPhotos(photosRef.current);
  }, []);

  return {
    photos,
    add,
    retry,
    remove,
    makeCover,
    uploading: photos.some((p) => p.status === 'uploading'),
    failed: photos.some((p) => p.status === 'error'),
    ready: photos.length > 0 && photos.every((p) => p.status === 'done'),
  };
}
