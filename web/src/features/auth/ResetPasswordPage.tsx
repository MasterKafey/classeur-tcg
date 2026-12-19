import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { fieldError, generalError } from '../../api/errors';
import { Field } from '../../components/Field';

export function ResetPasswordPage() {
  const { t } = useTranslation();
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [password, setPassword] = useState('');
  const [error, setError] = useState<unknown>(null);
  const [done, setDone] = useState(false);

  async function submit(event: FormEvent) {
    event.preventDefault();
    setError(null);
    try {
      await apiFetch('/api/auth/password-reset/confirm', { method: 'POST', body: { token, password } });
      setDone(true);
    } catch (e) {
      setError(e);
    }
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
      <button className="btn primary wide" type="submit">
        {t('auth.reset.submit')}
      </button>
      <p className="auth-links">
        <Link to="/mot-de-passe-oublie">{t('auth.login.forgot')}</Link>
        <Link to="/connexion">{t('common.back_to_login')}</Link>
      </p>
    </form>
  );
}
