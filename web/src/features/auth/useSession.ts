import { useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch, ApiError } from '../../api/client';
import type { Me } from '../../api/types';

export const ME_KEY = ['me'] as const;

async function fetchMe(): Promise<Me | null> {
  try {
    return await apiFetch<Me>('/api/me');
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      return null;
    }
    throw error;
  }
}

export interface Session {
  me: Me | null;
  isLoading: boolean;
  login(email: string, password: string): Promise<void>;
  logout(): Promise<void>;
}

export function useSession(): Session {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ME_KEY, queryFn: fetchMe, retry: false, staleTime: Infinity });

  return {
    me: query.data ?? null,
    isLoading: query.isPending,
    async login(email, password) {
      const me = await apiFetch<Me>('/api/auth/login', { method: 'POST', body: { email, password } });
      queryClient.setQueryData(ME_KEY, me);
    },
    async logout() {
      try {
        await apiFetch('/api/auth/logout', { method: 'POST', body: {} });
      } finally {
        queryClient.clear();
        queryClient.setQueryData(ME_KEY, null);
      }
    },
  };
}
