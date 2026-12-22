import { useEffect, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { fieldError, generalError } from '../../api/errors';
import { Field } from '../../components/Field';
import { useGuarded } from '../../hooks/useGuarded';
import { BusyButton } from '../../components/BusyButton';

export function ResetPasswordPage() {
  const { t } = useTranslation();
  const [params] = useSearchParams();
  // Le jeton est gardé en mémoire puis retiré de l'adresse (historique, Referer).
  const [token] = useState(() => params.get('token') ?? '');
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const { busy, run } = useGuarded();

  useEffect(() => {
    void navigate(pathname, { replace: true });
  }, [navigate, pathname]);
  const [password, setPassword] = useState('');
  const [error, setError] = useState<unknown>(null);
  const [done, setDone] = useState(false);

  async function submit(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      try {
        await apiFetch('/api/auth/password-reset/confirm', { method: 'POST', body: { token, password } });
        setDone(true);
      } catch (e) {
        setError(e);
      }
    });
  }

  if (done) {
    return (
      <section className="card auth-card">
        <h1>{t('auth.reset.title')}</h1>
        <p className="form-ok" role="status">
          {t('auth.reset.success')}
        </p>
        <Link className="btn primary wide" to="/connexion">
          {t('auth.confirm.goLogin')}
        </Link>
      </section>
    );
  }

  if (token === '') {
    return (
      <section className="card auth-card">
        <h1>{t('auth.reset.title')}</h1>
        <p className="form-err" role="alert">
          {t('errors.invalid_token')}
        </p>
        <Link className="btn primary wide" to="/mot-de-passe-oublie">
          {t('auth.reset.newLink')}
        </Link>
        <p className="auth-links">
          <Link to="/connexion">{t('common.back_to_login')}</Link>
        </p>
      </section>
    );
  }

  const general = generalError(t, error, ['password']);

  return (
    <form className="card auth-card" onSubmit={(e) => void submit(e)} noValidate>
      <h1>{t('auth.reset.title')}</h1>
      <Field
        label={t('auth.reset.newPassword')}
        type="password"
        name="password"
        autoComplete="new-password"
        required
        autoFocus
        value={password}
        onChange={(e) => setPassword(e.target.value)}
        error={fieldError(t, error, 'password')}
      />
      {general && (
        <p className="form-err" role="alert">
          {general}
        </p>
      )}
      <BusyButton className="btn primary wide" type="submit" busy={busy}>
        {t('auth.reset.submit')}
      </BusyButton>
      <p className="auth-links">
        <Link to="/mot-de-passe-oublie">{t('auth.login.forgot')}</Link>
        <Link to="/connexion">{t('common.back_to_login')}</Link>
      </p>
    </form>
  );
}
