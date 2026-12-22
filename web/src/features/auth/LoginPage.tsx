import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch, ApiError } from '../../api/client';
import { errorText } from '../../api/errors';
import { Field } from '../../components/Field';
import { useSession } from './useSession';
import { BusyButton } from '../../components/BusyButton';

/** Seuls les chemins internes sont acceptés (pas d'URL absolue ni « //hôte »). */
function safeReturnPath(raw: string | null): string {
  return raw && raw.startsWith('/') && !raw.startsWith('//') && !raw.startsWith('/\\') ? raw : '/';
}

export function LoginPage() {
  const { t } = useTranslation();
  const { login } = useSession();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<unknown>(null);
  const [busy, setBusy] = useState(false);
  const [resent, setResent] = useState(false);

  async function submit(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setResent(false);
    try {
      await login(email, password);
      void navigate(safeReturnPath(params.get('retour')), { replace: true });
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }

  async function resend() {
    setError(null);
    try {
      await apiFetch('/api/auth/resend-confirmation', { method: 'POST', body: { email } });
      setResent(true);
    } catch (e) {
      setError(e);
    }
  }

  const notConfirmed = error instanceof ApiError && error.code === 'email_not_confirmed';

  return (
    <form className="card auth-card" onSubmit={(e) => void submit(e)}>
      <h1>{t('auth.login.title')}</h1>
      <Field
        label={t('common.email')}
        type="email"
        name="email"
        autoComplete="username"
        required
        autoFocus
        value={email}
        onChange={(e) => setEmail(e.target.value)}
      />
      <Field
        label={t('common.password')}
        type="password"
        name="password"
        autoComplete="current-password"
        required
        value={password}
        onChange={(e) => setPassword(e.target.value)}
      />
      {error != null && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {notConfirmed && (
        <button className="btn" type="button" onClick={() => void resend()}>
          {t('auth.login.resend')}
        </button>
      )}
      <p className="form-ok" role="status" aria-live="polite">
        {resent && t('auth.login.resent')}
      </p>
      <BusyButton className="btn primary wide" type="submit" busy={busy}>
        {t('auth.login.submit')}
      </BusyButton>
      <p className="auth-links">
        <Link to="/mot-de-passe-oublie">{t('auth.login.forgot')}</Link>
        <Link to="/inscription">{t('auth.login.register')}</Link>
      </p>
    </form>
  );
}
