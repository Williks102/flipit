import { useQueryClient } from '@tanstack/react-query';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { ItemForm } from '@/components/sell/ItemForm';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { useItem } from '@/hooks/useItem';
import { useToast } from '@/hooks/useToast';
import { ApiError } from '@/services/api';
import { itemsService } from '@/services/items';

/** Modification d'un de ses articles (vendeur) : tant qu'il est disponible. */
export default function EditItemScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { data: item, isLoading, isError, error, refetch } = useItem(id);
  const toast = useToast();
  const queryClient = useQueryClient();
  const [confirmDelete, setConfirmDelete] = useState(false);

  const refreshLists = () => {
    void queryClient.invalidateQueries({ queryKey: ['my-items'] });
    void queryClient.invalidateQueries({ queryKey: ['explore'] });
    void queryClient.invalidateQueries({ queryKey: ['item', id] });
  };

  if (isLoading) return <LoadingView />;
  if (isError || !item) return <ErrorState message={error?.message ?? 'Article introuvable.'} onRetry={() => void refetch()} />;

  return (
    <>
      <Stack.Screen options={{ title: 'Modifier l’article' }} />
      <ItemForm
        initial={item}
        submitLabel="Enregistrer les modifications"
        onSubmit={async (payload) => {
          await itemsService.update(item.id, payload);
          refreshLists();
          toast.show({ message: 'Article modifié', icon: 'checkmark-circle', iconColor: '#22c55e' });
          router.back();
        }}
        footer={<Button title="Supprimer l’article" variant="danger" icon="trash-outline" onPress={() => setConfirmDelete(true)} />}
      />
      <ReasonSheet
        visible={confirmDelete}
        title="Supprimer cet article ?"
        message="Il disparaîtra définitivement de la vente. Cette action est irréversible."
        confirmLabel="Supprimer l’article"
        destructive
        requireReason={false}
        onClose={() => setConfirmDelete(false)}
        onSubmit={async () => {
          try {
            await itemsService.remove(item.id);
          } catch (e) {
            throw e instanceof ApiError ? e : new Error('Suppression impossible.');
          }
          refreshLists();
          setConfirmDelete(false);
          toast.show({ message: 'Article supprimé', icon: 'checkmark-circle', iconColor: '#22c55e' });
          router.dismissTo('/my-items');
        }}
      />
    </>
  );
}
