import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText, fieldError } from '../../api/errors';
import { Field } from '../../components/Field';
import { useGuarded } from '../../hooks/useGuarded';
import { BusyButton } from '../../components/BusyButton';

export function ForgotPasswordPage() {
  const { t } = useTranslation();
  const [email, setEmail] = useState('');
  const [error, setError] = useState<unknown>(null);
  const [sent, setSent] = useState(false);
  const { busy, run } = useGuarded();

  async function submit(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      setSent(false);
      try {
        await apiFetch('/api/auth/password-reset/request', { method: 'POST', body: { email } });
        setSent(true);
      } catch (e) {
        setError(e);
      }
    });
  }

  return (
    <form className="card auth-card" onSubmit={(e) => void submit(e)} noValidate>
      <h1>{t('auth.forgot.title')}</h1>
      <p className="note">{t('auth.forgot.text')}</p>
      <Field
        label={t('common.email')}
        type="email"
        name="email"
        autoComplete="email"
        required
        autoFocus
        value={email}
        onChange={(e) => setEmail(e.target.value)}
        error={fieldError(t, error, 'email')}
      />
      {error != null && !fieldError(t, error, 'email') && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      <p className="form-ok" role="status" aria-live="polite">
        {sent && t('auth.forgot.sent')}
      </p>
      <BusyButton className="btn primary wide" type="submit" busy={busy}>
        {t('auth.forgot.submit')}
      </BusyButton>
      <p className="auth-links">
        <Link to="/connexion">{t('common.back_to_login')}</Link>
      </p>
    </form>
  );
}
