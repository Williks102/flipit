import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Text, View } from 'react-native';

import { ChipSelect } from '@/components/sell/ChipSelect';
import { PhotoPicker } from '@/components/sell/PhotoPicker';
import { Button } from '@/components/ui/Button';
import { LoadingView } from '@/components/ui/LoadingView';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { useExplore } from '@/hooks/useExplore';
import { usePhotoUploads } from '@/hooks/usePhotoUploads';
import { CONDITION_LABELS, formatPrice } from '@/lib/format';
import type { Item, ItemCondition } from '@/lib/types';
import { ApiError } from '@/services/api';
import type { NewItem } from '@/services/items';

const MAX_PHOTOS = 8;
const MAX_TAGS = 10;

type Errors = Partial<Record<'photos' | 'title' | 'category' | 'price' | 'condition' | 'city' | 'general', string>>;

interface ItemFormProps {
  /** Article à modifier ; absent = création. */
  initial?: Item;
  submitLabel: string;
  /** Envoie l'article ; peut lever une ApiError dont les erreurs de champs sont affichées sous les champs. */
  onSubmit: (payload: NewItem) => Promise<void>;
  /** Contenu sous le bouton d'envoi (ex. « Supprimer l'article »). */
  footer?: ReactNode;
}

/** Formulaire d'article partagé : publication, modification par le vendeur, création/modification par l'administrateur. */
export function ItemForm({ initial, submitLabel, onSubmit, footer }: ItemFormProps) {
  const { user } = useAuth();
  const explore = useExplore();
  const uploads = usePhotoUploads(MAX_PHOTOS, initial?.images ?? []);

  const [title, setTitle] = useState(initial?.title ?? '');
  const [categoryId, setCategoryId] = useState<number | null>(initial?.category_id ?? null);
  const [price, setPrice] = useState(initial ? String(Math.round(Number(initial.price))) : '');
  const [condition, setCondition] = useState<ItemCondition | null>(initial?.condition ?? null);
  const [size, setSize] = useState(initial?.size ?? '');
  const [brand, setBrand] = useState(initial?.brand ?? '');
  const [description, setDescription] = useState(initial?.description ?? '');
  const [tags, setTags] = useState(initial?.tags.join(', ') ?? '');
  const [city, setCity] = useState(initial?.city ?? user?.city ?? 'Abidjan');
  const [commune, setCommune] = useState(initial?.commune ?? user?.commune ?? '');
  const [errors, setErrors] = useState<Errors>({});
  const [submitting, setSubmitting] = useState(false);

  // Catégories de la grille Explore ; les sous-catégories (si elles existent) sont proposées à la place du parent
  const categoryOptions = useMemo(
    () =>
      (explore.data?.categories ?? []).flatMap((category) =>
        category.children && category.children.length > 0
          ? category.children.map((child) => ({ value: child.id, label: child.name }))
          : [{ value: category.id, label: category.name }],
      ),
    [explore.data],
  );

  const priceNumber = Number(price);

  /** Une erreur disparaît dès que l'utilisateur modifie le champ concerné. */
  const clearError = (key: keyof Errors) => setErrors((current) => (current[key] || current.general ? { ...current, [key]: undefined, general: undefined } : current));
  const edit = <T,>(setter: (value: T) => void, key: keyof Errors) => (value: T) => {
    setter(value);
    clearError(key);
  };

  // Ajouter, retirer ou renvoyer une photo efface le message sur les photos
  useEffect(() => {
    clearError('photos');
  }, [uploads.photos]); // eslint-disable-line react-hooks/exhaustive-deps

  function validate(): Errors {
    const next: Errors = {};
    if (uploads.photos.length === 0) next.photos = 'Ajoutez au moins une photo.';
    else if (uploads.failed) next.photos = 'Une photo n’a pas pu être envoyée : touchez-la pour réessayer ou retirez-la.';
    else if (uploads.uploading) next.photos = 'Patientez : vos photos sont en cours d’envoi.';
    if (!title.trim()) next.title = 'Donnez un titre à votre article.';
    if (categoryId === null) next.category = 'Choisissez une catégorie.';
    if (!price || !(priceNumber > 0)) next.price = 'Indiquez un prix supérieur à 0.';
    else if (priceNumber > 99_999_999) next.price = 'Ce prix est trop élevé.';
    if (!condition) next.condition = 'Indiquez l’état de l’article.';
    if (!city.trim()) next.city = 'Indiquez votre ville.';
    return next;
  }

  async function submit() {
    const found = validate();
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    const tagList = [...new Set(tags.split(',').map((t) => t.trim().toLowerCase()).filter(Boolean))].slice(0, MAX_TAGS);

    setSubmitting(true);
    try {
      await onSubmit({
        category_id: categoryId as number,
        title: title.trim(),
        description: description.trim() || null,
        price: Math.round(priceNumber),
        condition: condition as ItemCondition,
        size: size.trim() || null,
        brand: brand.trim() || null,
        city: city.trim(),
        commune: commune.trim() || null,
        tags: tagList,
        images: uploads.photos.map((p) => ({ public_id: p.publicId as string })),
      });
    } catch (error) {
      if (error instanceof ApiError && error.errors) {
        // Erreurs de validation du serveur : on les affiche sous les bons champs
        const imageKey = Object.keys(error.errors).find((k) => k.startsWith('images'));
        setErrors({
          title: error.fieldError('title'),
          category: error.fieldError('category_id'),
          price: error.fieldError('price'),
          condition: error.fieldError('condition'),
          city: error.fieldError('city'),
          photos: imageKey ? error.fieldError(imageKey) : undefined,
          general: error.message,
        });
      } else {
        setErrors({ general: error instanceof ApiError ? error.message : 'Enregistrement impossible. Réessayez.' });
      }
    } finally {
      setSubmitting(false);
    }
  }

  if (explore.isLoading) return <LoadingView />;

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90} className="flex-1 bg-white">
      <ScrollView contentContainerClassName="gap-5 p-4 pb-8" keyboardShouldPersistTaps="handled">
        <PhotoPicker
          photos={uploads.photos}
          max={MAX_PHOTOS}
          onAdd={uploads.add}
          onRemove={uploads.remove}
          onRetry={uploads.retry}
          onMakeCover={uploads.makeCover}
          error={errors.photos}
        />

        <TextField label="Titre" value={title} onChangeText={edit(setTitle, 'title')} maxLength={150} placeholder="ex. Veste en jean vintage" error={errors.title} />

        {categoryOptions.length > 0 ? (
          <ChipSelect label="Catégorie" options={categoryOptions} value={categoryId} onChange={edit(setCategoryId, 'category')} error={errors.category} />
        ) : (
          <Text className="text-sm text-danger">Impossible de charger les catégories. Revenez en arrière et réessayez.</Text>
        )}

        <View className="gap-1">
          <TextField
            label="Prix (FCFA)"
            value={price}
            onChangeText={(text) => edit(setPrice, 'price')(text.replace(/[^0-9]/g, ''))}
            keyboardType="number-pad"
            placeholder="ex. 8000"
            error={errors.price}
          />
          {priceNumber > 0 ? (
            <Text className="text-xs text-muted">
              Vous recevrez {formatPrice(priceNumber)} à la remise de l’article. Les frais de protection acheteur (5 % + 300 FCFA) sont payés par l’acheteur.
            </Text>
          ) : null}
        </View>

        <ChipSelect
          label="État"
          options={(Object.keys(CONDITION_LABELS) as ItemCondition[]).map((value) => ({ value, label: CONDITION_LABELS[value] }))}
          value={condition}
          onChange={edit(setCondition, 'condition')}
          error={errors.condition}
        />

        <View className="flex-row gap-3">
          <View className="flex-1">
            <TextField label="Taille (facultatif)" value={size} onChangeText={setSize} maxLength={30} placeholder="M, 42…" />
          </View>
          <View className="flex-1">
            <TextField label="Marque (facultatif)" value={brand} onChangeText={setBrand} maxLength={80} placeholder="Nike, Zara…" />
          </View>
        </View>

        <TextField
          label="Description (facultatif)"
          value={description}
          onChangeText={setDescription}
          maxLength={2000}
          multiline
          numberOfLines={4}
          placeholder="État, défauts, matière, raison de la vente…"
          style={{ minHeight: 96, textAlignVertical: 'top', paddingTop: 12, height: undefined }}
        />

        <TextField
          label="Mots-clés (facultatif)"
          value={tags}
          onChangeText={setTags}
          autoCapitalize="none"
          placeholder="vintage, wax, cuir (séparés par des virgules)"
        />

        <View className="flex-row gap-3">
          <View className="flex-1">
            <TextField label="Ville" value={city} onChangeText={edit(setCity, 'city')} maxLength={80} error={errors.city} />
          </View>
          <View className="flex-1">
            <TextField label="Commune (facultatif)" value={commune} onChangeText={setCommune} maxLength={80} placeholder="Cocody…" />
          </View>
        </View>

        {errors.general && Object.keys(errors).length === 1 ? <Text className="text-sm text-danger">{errors.general}</Text> : null}

        <Button
          title={uploads.uploading ? 'Envoi des photos…' : submitLabel}
          icon="cloud-upload-outline"
          onPress={submit}
          loading={submitting}
          disabled={uploads.uploading}
        />
        {footer}
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
