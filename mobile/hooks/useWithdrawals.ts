import { useQuery } from '@tanstack/react-query';

import { walletService } from '@/services/wallet';

export const WITHDRAWALS_KEY = ['withdrawals'] as const;

export const useWithdrawals = () => useQuery({ queryKey: WITHDRAWALS_KEY, queryFn: () => walletService.list(), refetchOnMount: 'always' });
