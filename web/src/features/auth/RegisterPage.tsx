import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { fieldError, generalError } from '../../api/errors';
import { CARD_LANGUAGES } from '../../api/types';
import { Field } from '../../components/Field';
import { BusyButton } from '../../components/BusyButton';

const FIELDS = ['email', 'displayName', 'password', 'cardLanguage'];

export function RegisterPage() {
  const { t } = useTranslation();
  const [email, setEmail] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [password, setPassword] = useState('');
  const [cardLanguage, setCardLanguage] = useState('fr');
  const [error, setError] = useState<unknown>(null);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);

  async function submit(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await apiFetch('/api/auth/register', { method: 'POST', body: { email, displayName, password, cardLanguage } });
      setDone(true);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <section className="card auth-card" role="status">
        <h1>{t('auth.register.sent')}</h1>
        <p className="note">{t('auth.register.sentText')}</p>
        <Link to="/connexion">{t('common.back_to_login')}</Link>
      </section>
    );
  }

  const general = generalError(t, error, FIELDS);

  return (
    <form className="card auth-card" onSubmit={(e) => void submit(e)} noValidate>
      <h1>{t('auth.register.title')}</h1>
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
      <Field
        label={t('common.displayName')}
        name="displayName"
        autoComplete="nickname"
        required
        value={displayName}
        onChange={(e) => setDisplayName(e.target.value)}
        error={fieldError(t, error, 'displayName')}
      />
      <Field
        label={
          <>
            {t('common.password')} <small>({t('auth.register.passwordHint')})</small>
          </>
        }
        type="password"
        name="password"
        autoComplete="new-password"
        required
        value={password}
        onChange={(e) => setPassword(e.target.value)}
        error={fieldError(t, error, 'password')}
      />
      <label className="field">
        <span>{t('common.cardLanguage')}</span>
        <select className="input" name="cardLanguage" value={cardLanguage} onChange={(e) => setCardLanguage(e.target.value)}>
          {CARD_LANGUAGES.map((code) => (
            <option key={code} value={code}>
              {t(`languages.${code}`)}
            </option>
          ))}
        </select>
        {fieldError(t, error, 'cardLanguage') && <span className="form-err">{fieldError(t, error, 'cardLanguage')}</span>}
      </label>
      {general && (
        <p className="form-err" role="alert">
          {general}
        </p>
      )}
      <BusyButton className="btn primary wide" type="submit" busy={busy}>
        {t('auth.register.submit')}
      </BusyButton>
      <p className="auth-links">
        <Link to="/connexion">{t('auth.register.haveAccount')}</Link>
      </p>
    </form>
  );
}
