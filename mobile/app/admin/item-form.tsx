import { useQueryClient } from '@tanstack/react-query';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { ADMIN_KEY } from '@/hooks/useAdmin';
import { ItemForm } from '@/components/sell/ItemForm';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { useItem } from '@/hooks/useItem';
import { useToast } from '@/hooks/useToast';
import { adminService } from '@/services/admin';

/** Création (sans id) ou modification (avec id) d'un article par l'administrateur, quel que soit son statut. */
export default function AdminItemFormScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const editing = !!id;
  const { data: item, isLoading, isError, error, refetch } = useItem(id);
  const toast = useToast();
  const queryClient = useQueryClient();
  const [confirmDelete, setConfirmDelete] = useState(false);

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    void queryClient.invalidateQueries({ queryKey: ['explore'] });
    void queryClient.invalidateQueries({ queryKey: ['item', id] });
    void queryClient.invalidateQueries({ queryKey: ['my-items'] });
  };

  if (editing && isLoading) return <LoadingView />;
  if (editing && (isError || !item)) return <ErrorState message={error?.message ?? 'Article introuvable.'} onRetry={() => void refetch()} />;

  return (
    <>
      <Stack.Screen options={{ title: editing ? 'Modifier l’article' : 'Nouvel article' }} />
      <ItemForm
        initial={editing ? item : undefined}
        submitLabel={editing ? 'Enregistrer les modifications' : 'Publier l’article'}
        onSubmit={async (payload) => {
          if (editing && item) await adminService.updateItem(item.id, payload);
          else await adminService.createItem(payload);
          refresh();
          toast.show({ message: editing ? 'Article modifié' : 'Article publié', icon: 'checkmark-circle', iconColor: '#22c55e' });
          router.back();
        }}
        footer={editing ? <Button title="Retirer l’article" variant="danger" icon="trash-outline" onPress={() => setConfirmDelete(true)} /> : null}
      />
      <ReasonSheet
        visible={confirmDelete}
        title="Retirer cet article ?"
        message="Il sera supprimé définitivement. Impossible s’il a une commande payée."
        confirmLabel="Retirer l’article"
        destructive
        reasonLabel="Raison du retrait"
        onClose={() => setConfirmDelete(false)}
        onSubmit={async (reason) => {
          if (!item) return;
          await adminService.removeItem(item.id, reason);
          refresh();
          setConfirmDelete(false);
          toast.show({ message: 'Article retiré', icon: 'checkmark-circle', iconColor: '#22c55e' });
          router.back();
        }}
      />
    </>
  );
}
