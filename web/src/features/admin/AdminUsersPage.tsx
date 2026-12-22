import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { Loading } from '../../components/loading/Loading';
import { TableSkeleton } from '../../components/loading/Skeleton';
import { errorText } from '../../api/errors';
import type { UserPage, UserView } from '../../api/types';
import { ConfirmButton } from '../../components/ConfirmButton';

export function AdminUsersPage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);

  const users = useQuery({
    queryKey: ['admin-users', q, page],
    queryFn: () => apiFetch<UserPage>(`/api/admin/users?q=${encodeURIComponent(q)}&page=${page}`),
  });

  const change = useMutation({
    mutationFn: ({ id, action, value }: { id: string; action: 'admin' | 'blocked'; value: boolean }) =>
      apiFetch(`/api/admin/users/${id}/${action}`, { method: 'POST', body: { [action]: value } }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-users'] }),
  });

  function submitSearch(event: FormEvent) {
    event.preventDefault();
    setPage(1);
    setQ(search.trim());
  }

  const data = users.data;
  const lastPage = data ? Math.max(1, Math.ceil(data.total / data.perPage)) : 1;

  function row(user: UserView) {
    const isAdmin = user.roles.includes('ROLE_ADMIN');
    return (
      <tr key={user.id}>
        <td>{user.email}</td>
        <td>
          {user.displayName} {isAdmin && <span className="badge">{t('admin.role')}</span>}
        </td>
        <td>{t(`admin.status.${user.status}`, { defaultValue: user.status })}</td>
        <td>{user.lastLoginAt ? new Date(user.lastLoginAt).toLocaleString('fr-FR') : t('admin.never')}</td>
        <td>
          <div className="row-actions">
            <ConfirmButton
              onConfirm={() => change.mutate({ id: user.id, action: 'admin', value: !isAdmin })}
              disabled={change.isPending}
              busy={change.isPending && change.variables.id === user.id && change.variables.action === 'admin'}
            >
              {isAdmin ? t('admin.revoke') : t('admin.grant')}
            </ConfirmButton>
            <ConfirmButton
              onConfirm={() => change.mutate({ id: user.id, action: 'blocked', value: user.status !== 'blocked' })}
              disabled={change.isPending}
              busy={change.isPending && change.variables.id === user.id && change.variables.action === 'blocked'}
            >
              {user.status === 'blocked' ? t('admin.unblock') : t('admin.block')}
            </ConfirmButton>
          </div>
        </td>
      </tr>
    );
  }

  return (
    <>
      <h1>{t('admin.title')}</h1>
      <form className="toolbar" onSubmit={submitSearch} role="search">
        <label className="field">
          <span>{t('admin.search')}</span>
          <input className="input" type="search" value={search} onChange={(e) => setSearch(e.target.value)} />
        </label>
        <button className="btn" type="submit">
          {t('admin.searchSubmit')}
        </button>
      </form>

      {change.error && (
        <p className="form-err" role="alert">
          {errorText(t, change.error)}
        </p>
      )}
      {users.error && (
        <p className="form-err" role="alert">
          {errorText(t, users.error)}
        </p>
      )}

      {users.isPending && !users.error && (
        <section className="card">
          <Loading label={t('app.loading')}>
            <TableSkeleton columns={5} />
          </Loading>
        </section>
      )}
      {data && (
        <section className="card">
          <p className="note">{t('admin.total', { count: data.total })}</p>
          {data.items.length === 0 ? (
            <p>{t('admin.empty')}</p>
          ) : (
            <div className="table-wrap">
              <table className="users">
                <thead>
                  <tr>
                    <th>{t('admin.col.email')}</th>
                    <th>{t('admin.col.name')}</th>
                    <th>{t('admin.col.status')}</th>
                    <th>{t('admin.col.lastLogin')}</th>
                    <th>{t('admin.col.actions')}</th>
                  </tr>
                </thead>
                <tbody>{data.items.map(row)}</tbody>
              </table>
            </div>
          )}
          <div className="row-actions">
            <button className="btn ghost" type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
              {t('common.previous')}
            </button>
            <span className="note">{t('admin.page', { page })}</span>
            <button className="btn ghost" type="button" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
              {t('common.next')}
            </button>
          </div>
        </section>
      )}
    </>
  );
}
