import { useQueryClient } from '@tanstack/react-query';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, Switch, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { LoadingView } from '@/components/ui/LoadingView';
import { TextField } from '@/components/ui/TextField';
import { ADMIN_KEY, useAdminCategories, useAdminCollections } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { CONDITION_LABELS } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminCollection, ItemCondition } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

const THEME_COLORS = ['#01195f', '#ff6c02', '#7c3aed', '#0f766e', '#e11d48', '#111827'];

/** Création et modification d'une collection (bannière thématique de l'écran Explore). */
export default function CollectionFormScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const collections = useAdminCollections();
  const categories = useAdminCategories();
  const existing = id ? collections.data?.find((c) => String(c.id) === id) : undefined;

  if (id && (collections.isLoading || categories.isLoading)) return <LoadingView />;

  return <Form existing={existing} categories={categories.data ?? []} />;
}

function Form({ existing, categories }: { existing?: AdminCollection; categories: { id: number; name: string }[] }) {
  const queryClient = useQueryClient();
  const toast = useToast();
  const rules = existing?.filter_rules ?? {};

  const [title, setTitle] = useState(existing?.title ?? '');
  const [subtitle, setSubtitle] = useState(existing?.subtitle ?? '');
  const [banner, setBanner] = useState(existing?.banner_image_url ?? '');
  const [color, setColor] = useState(existing?.theme_color ?? THEME_COLORS[0]);
  const [maxPrice, setMaxPrice] = useState(rules.max_price ? String(rules.max_price) : '');
  const [tags, setTags] = useState((rules.tags ?? []).join(', '));
  const [conditions, setConditions] = useState<ItemCondition[]>(rules.conditions ?? []);
  const [categoryIds, setCategoryIds] = useState<number[]>(rules.category_ids ?? []);
  const [featured, setFeatured] = useState(existing?.is_featured ?? true);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const toggle = <T,>(list: T[], value: T) => (list.includes(value) ? list.filter((v) => v !== value) : [...list, value]);

  async function save() {
    const found: Record<string, string> = {};
    const tagList = [...new Set(tags.split(',').map((t) => t.trim().toLowerCase()).filter(Boolean))];
    const filter_rules: AdminCollection['filter_rules'] = {
      ...(Number(maxPrice) > 0 ? { max_price: Number(maxPrice) } : {}),
      ...(tagList.length ? { tags: tagList } : {}),
      ...(conditions.length ? { conditions } : {}),
      ...(categoryIds.length ? { category_ids: categoryIds } : {}),
    };

    if (!title.trim()) found.title = 'Donnez un titre à la collection.';
    if (!/^https?:\/\/\S+$/.test(banner.trim())) found.banner = 'Indiquez l’adresse (https://…) de l’image de bannière.';
    if (Object.keys(filter_rules).length === 0) found.rules = 'Ajoutez au moins une règle : prix maximum, mots-clés, état ou catégorie.';
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    setSaving(true);
    const body = { title: title.trim(), subtitle: subtitle.trim() || null, banner_image_url: banner.trim(), theme_color: color, filter_rules, is_featured: featured };
    try {
      if (existing) await adminService.updateCollection(existing.id, body);
      else await adminService.createCollection(body);
      void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
      void queryClient.invalidateQueries({ queryKey: ['explore'] });
      toast.show({ message: existing ? 'Collection enregistrée' : 'Collection créée', icon: 'checkmark-circle', iconColor: '#22c55e' });
      router.back();
    } catch (e) {
      if (e instanceof ApiError && e.errors) {
        setErrors({
          title: e.fieldError('title') ?? '',
          banner: e.fieldError('banner_image_url') ?? '',
          rules: Object.keys(e.errors).find((k) => k.startsWith('filter_rules')) ? e.message : '',
        });
      } else {
        setErrors({ general: e instanceof ApiError ? e.message : 'Enregistrement impossible. Réessayez.' });
      }
    } finally {
      setSaving(false);
    }
  }

  const clear = (key: string) => setErrors((current) => (current[key] ? { ...current, [key]: '' } : current));

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 bg-white">
      <Stack.Screen options={{ title: existing ? 'Modifier la collection' : 'Nouvelle collection' }} />

      <ScrollView contentContainerClassName="gap-5 p-4 pb-10" keyboardShouldPersistTaps="handled">
        <TextField label="Titre" value={title} onChangeText={(t) => { setTitle(t); clear('title'); }} maxLength={100} placeholder="Pépites à moins de 10 000 FCFA" error={errors.title || undefined} />
        <TextField label="Sous-titre (facultatif)" value={subtitle} onChangeText={setSubtitle} maxLength={150} placeholder="Les bons plans du moment" />
        <TextField label="Image de bannière (adresse https)" value={banner} onChangeText={(t) => { setBanner(t); clear('banner'); }} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://…" error={errors.banner || undefined} />

        <View className="gap-2">
          <Text className="text-sm font-medium text-navy">Couleur de la bannière</Text>
          <View className="flex-row gap-3">
            {THEME_COLORS.map((c) => (
              <Pressable
                key={c}
                accessibilityRole="radio"
                accessibilityLabel={`Couleur ${c}`}
                accessibilityState={{ selected: c === color }}
                onPress={() => setColor(c)}
                className={`h-10 w-10 rounded-full ${c === color ? 'border-4 border-brand' : 'border border-line'}`}
                style={{ backgroundColor: c }}
              />
            ))}
          </View>
        </View>

        <View className="gap-3 rounded-2xl border border-line p-4">
          <Text className="text-base font-bold text-navy">Quels articles ?</Text>
          <Text className="text-xs text-muted">Un article apparaît dans la collection s’il respecte toutes les règles renseignées.</Text>

          <TextField label="Prix maximum (FCFA)" value={maxPrice} onChangeText={(t) => { setMaxPrice(t.replace(/[^0-9]/g, '')); clear('rules'); }} keyboardType="number-pad" placeholder="10000" />
          <TextField label="Mots-clés (au moins un)" value={tags} onChangeText={(t) => { setTags(t); clear('rules'); }} autoCapitalize="none" placeholder="vintage, 90s" />

          <Chips
            label="État"
            options={(Object.keys(CONDITION_LABELS) as ItemCondition[]).map((c) => ({ value: c, label: CONDITION_LABELS[c] }))}
            selected={conditions}
            onToggle={(c) => { setConditions((cur) => toggle(cur, c)); clear('rules'); }}
          />
          <Chips
            label="Catégories"
            options={categories.map((c) => ({ value: c.id, label: c.name }))}
            selected={categoryIds}
            onToggle={(c) => { setCategoryIds((cur) => toggle(cur, c)); clear('rules'); }}
          />
          {errors.rules ? <Text className="text-sm text-danger">{errors.rules}</Text> : null}
        </View>

        <View className="flex-row items-center justify-between gap-3 rounded-2xl border border-line p-4">
          <View className="flex-1">
            <Text className="text-base font-semibold text-ink">À la une</Text>
            <Text className="text-xs text-muted">Affichée en bannière sur l’écran Explore.</Text>
          </View>
          <Switch accessibilityLabel="À la une" value={featured} onValueChange={setFeatured} trackColor={{ true: colors.brand, false: colors.line }} />
        </View>

        {errors.general ? <Text className="text-sm text-danger">{errors.general}</Text> : null}
        <Button title={existing ? 'Enregistrer' : 'Créer la collection'} onPress={save} loading={saving} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

/** Choix multiple en pastilles. */
function Chips<T extends string | number>({ label, options, selected, onToggle }: { label: string; options: { value: T; label: string }[]; selected: T[]; onToggle: (value: T) => void }) {
  if (options.length === 0) return null;
  return (
    <View className="gap-2">
      <Text className="text-sm font-medium text-navy">{label}</Text>
      <View className="flex-row flex-wrap gap-2">
        {options.map((o) => {
          const on = selected.includes(o.value);
          return (
            <Pressable
              key={String(o.value)}
              accessibilityRole="checkbox"
              accessibilityState={{ checked: on }}
              accessibilityLabel={o.label}
              onPress={() => onToggle(o.value)}
              className={`rounded-full border px-4 py-2 ${on ? 'border-brand bg-brand' : 'border-line bg-white'}`}>
              <Text className={`text-sm font-semibold ${on ? 'text-white' : 'text-navy'}`}>{o.label}</Text>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}
