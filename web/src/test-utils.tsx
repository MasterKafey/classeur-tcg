import { render } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider } from 'react-router-dom';
import { vi } from 'vitest';
import './i18n';
import { createTestRouter } from './app/router';

export interface MockReply {
  status?: number;
  body?: unknown;
  problem?: { code: string; violations?: { field: string; code: string }[]; [key: string]: unknown };
}

export type Handler = MockReply | ((body: unknown) => MockReply | Promise<MockReply>);

export const reply = {
  json: (body: unknown, status = 200): MockReply => ({ status, body }),
  empty: (status = 204): MockReply => ({ status }),
  problem: (
    status: number,
    code: string,
    violations: { field: string; code: string }[] = [],
    extra: Record<string, unknown> = {},
  ): MockReply => ({
    status,
    problem: { code, violations, ...extra },
  }),
};

export const ME = {
  id: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f',
  email: 'jean@exemple.fr',
  displayName: 'Jean',
  cardLanguage: 'fr',
  roles: ['ROLE_USER'],
  createdAt: '2026-12-19T10:00:00+00:00',
};

/** Simule fetch : clés « METHODE /chemin » (requête sans chaîne) ; /api/me répond 401 par défaut. */
export function mockApi(handlers: Record<string, Handler>) {
  const calls: { key: string; body: unknown }[] = [];
  const fetchMock = vi.fn(async (input: string, init?: RequestInit) => {
    const method = init?.method ?? 'GET';
    const path = String(input).split('?')[0];
    const key = `${method} ${path}`;
    const body = init?.body ? JSON.parse(String(init.body)) : undefined;
    calls.push({ key, body });
    const handler = handlers[key] ?? (key === 'GET /api/me' ? reply.problem(401, 'unauthenticated') : undefined);
    if (!handler) {
      return new Response(JSON.stringify({ code: 'not_found' }), {
        status: 404,
        headers: { 'Content-Type': 'application/problem+json' },
      });
    }
    const r = typeof handler === 'function' ? await handler(body) : handler;
    if (r.problem) {
      return new Response(JSON.stringify({ type: 'about:blank', title: r.problem.code, status: r.status, ...r.problem }), {
        status: r.status,
        headers: { 'Content-Type': 'application/problem+json' },
      });
    }
    return new Response(r.body === undefined ? null : JSON.stringify(r.body), { status: r.status ?? 200 });
  });
  vi.stubGlobal('fetch', fetchMock);
  return { fetchMock, calls, called: (key: string) => calls.filter((c) => c.key === key) };
}

export function renderRoute(path: string) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const router = createTestRouter([path]);
  const utils = render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );
  return { ...utils, router, queryClient };
}
