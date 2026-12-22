import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText } from '../../api/errors';
import { Field } from '../../components/Field';
import { useGuarded } from '../../hooks/useGuarded';
import { BusyButton } from '../../components/BusyButton';

type State = { kind: 'pending' } | { kind: 'success' } | { kind: 'error'; error: unknown };

export function ConfirmEmailPage() {
  const { t } = useTranslation();
  const [params] = useSearchParams();
  // Le jeton est gardé en mémoire puis retiré de l'adresse (historique, Referer).
  const [token] = useState(() => params.get('token') ?? '');
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const { busy, run } = useGuarded();
  const [state, setState] = useState<State>(token ? { kind: 'pending' } : { kind: 'error', error: null });
  // Le jeton est à usage unique : un seul appel, même si React rejoue l'effet (StrictMode).
  const sentFor = useRef<string | null>(null);

  const [email, setEmail] = useState('');
  const [resent, setResent] = useState(false);
  const [resendError, setResendError] = useState<unknown>(null);

  useEffect(() => {
    if (!token || sentFor.current === token) {
      return;
    }
    sentFor.current = token;
    void navigate(pathname, { replace: true });
    apiFetch('/api/auth/confirm-email', { method: 'POST', body: { token } }).then(
      () => setState({ kind: 'success' }),
      (error: unknown) => setState({ kind: 'error', error }),
    );
  }, [token, navigate, pathname]);

  useEffect(() => {
    if (!token) {
      void navigate(pathname, { replace: true });
    }
  }, [token, navigate, pathname]);

  async function resend(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setResendError(null);
      setResent(false);
      try {
        await apiFetch('/api/auth/resend-confirmation', { method: 'POST', body: { email } });
        setResent(true);
      } catch (e) {
        setResendError(e);
      }
    });
  }

  return (
    <section className="card auth-card">
      <h1>{t('auth.confirm.title')}</h1>
      {state.kind === 'pending' && (
        <p className="note" role="status">
          {t('auth.confirm.pending')}
        </p>
      )}
      {state.kind === 'success' && (
        <>
          <p className="form-ok" role="status">
            {t('auth.confirm.success')}
          </p>
          <Link className="btn primary wide" to="/connexion">
            {t('auth.confirm.goLogin')}
          </Link>
        </>
      )}
      {state.kind === 'error' && (
        <>
          <p className="form-err" role="alert">
            {state.error ? errorText(t, state.error) : t('errors.invalid_token')}
          </p>
          <form className="stack" onSubmit={(e) => void resend(e)}>
            <h2>{t('auth.confirm.resendTitle')}</h2>
            <Field
              label={t('common.email')}
              type="email"
              name="email"
              autoComplete="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
            {resendError != null && (
              <p className="form-err" role="alert">
                {errorText(t, resendError)}
              </p>
            )}
            <p className="form-ok" role="status" aria-live="polite">
              {resent && t('auth.confirm.resent')}
            </p>
            <BusyButton className="btn" type="submit" busy={busy}>
              {t('auth.confirm.resend')}
            </BusyButton>
          </form>
        </>
      )}
    </section>
  );
}
