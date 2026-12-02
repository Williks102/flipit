import { useQueryClient } from '@tanstack/react-query';
import { router, Stack } from 'expo-router';

import { ItemForm } from '@/components/sell/ItemForm';
import { useToast } from '@/hooks/useToast';
import { itemsService } from '@/services/items';

export default function SellScreen() {
  const toast = useToast();
  const queryClient = useQueryClient();

  return (
    <>
      <Stack.Screen options={{ title: 'Vendre un article' }} />
      <ItemForm
        submitLabel="Publier l’article"
        onSubmit={async (payload) => {
          const item = await itemsService.create(payload);
          void queryClient.invalidateQueries({ queryKey: ['my-items'] });
          void queryClient.invalidateQueries({ queryKey: ['explore'] });
          toast.show({ message: 'Votre article est en ligne', icon: 'checkmark-circle', iconColor: '#22c55e' });
          router.replace({ pathname: '/item/[id]', params: { id: item.id } });
        }}
      />
    </>
  );
}
