import { useId, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ApiError, apiFetch } from '../../api/client';
import { errorText, fieldError, generalError } from '../../api/errors';
import { CARD_LANGUAGES, type Me } from '../../api/types';
import { Field } from '../../components/Field';
import { Loading } from '../../components/loading/Loading';
import { SkeletonText } from '../../components/loading/Skeleton';
import { useGuarded } from '../../hooks/useGuarded';
import { useMyNameCorrections } from '../binder/useNameCorrections';
import { ME_KEY, useSession } from '../auth/useSession';
import { BusyButton } from '../../components/BusyButton';

function ProfileForm({ me }: { me: Me }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [displayName, setDisplayName] = useState(me.displayName);
  const [cardLanguage, setCardLanguage] = useState<string>(me.cardLanguage);
  const [error, setError] = useState<unknown>(null);
  const [saved, setSaved] = useState(false);
  const { busy, run } = useGuarded();

  async function submit(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      setSaved(false);
      try {
        const updated = await apiFetch<Me>('/api/me', { method: 'PATCH', body: { displayName, cardLanguage } });
        queryClient.setQueryData(ME_KEY, updated);
        setSaved(true);
      } catch (e) {
        setError(e);
      }
    });
  }

  const general = generalError(t, error, ['displayName', 'cardLanguage']);

  return (
    <form className="card stack" onSubmit={(e) => void submit(e)} noValidate>
      <h2>{t('account.profile')}</h2>
      <p className="note">{me.email}</p>
      <Field
        label={t('common.displayName')}
        name="displayName"
        autoComplete="nickname"
        value={displayName}
        onChange={(e) => setDisplayName(e.target.value)}
        error={fieldError(t, error, 'displayName')}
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
      {saved && (
        <p className="form-ok" role="status">
          {t('account.profileSaved')}
        </p>
      )}
      <BusyButton className="btn primary" type="submit" busy={busy}>
        {t('common.save')}
      </BusyButton>
    </form>
  );
}

/** Absolute address of a public profile, as shared with others. */
function profileAddress(handle: string): string {
  return `${window.location.origin}/u/${handle}`;
}

function PublicProfileSection({ me }: { me: Me }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const switchId = useId();
  const [handle, setHandle] = useState(me.handle);
  const [profilePublic, setProfilePublic] = useState(me.profilePublic);
  const [error, setError] = useState<unknown>(null);
  const [saved, setSaved] = useState(false);
  const [copy, setCopy] = useState<'done' | 'failed' | null>(null);
  const { busy, run } = useGuarded();

  async function submit(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      setSaved(false);
      try {
        const updated = await apiFetch<Me>('/api/me', { method: 'PATCH', body: { handle, profilePublic } });
        queryClient.setQueryData(ME_KEY, updated);
        setSaved(true);
      } catch (e) {
        setError(e);
      }
    });
  }

  async function copyAddress() {
    try {
      await navigator.clipboard.writeText(profileAddress(me.handle));
      setCopy('done');
    } catch {
      setCopy('failed');
    }
  }

  const unsaved = handle !== me.handle;
  const taken = error instanceof ApiError && error.code === 'handle_taken';
  const handleError = taken ? t('profile.handleTaken') : fieldError(t, error, 'handle');
  const general = taken ? undefined : generalError(t, error, ['handle', 'profilePublic']);

  return (
    <section className="card stack" aria-labelledby={`${switchId}-title`}>
      <h2 id={`${switchId}-title`}>{t('profile.title')}</h2>
      <p className="note">{t('profile.intro')}</p>
      <form className="stack" onSubmit={(e) => void submit(e)} noValidate>
        <Field
          label={t('profile.handle')}
          name="handle"
          autoComplete="off"
          spellCheck={false}
          autoCapitalize="none"
          maxLength={30}
          value={handle}
          onChange={(e) => setHandle(e.target.value.toLowerCase())}
          error={handleError}
        />
        <p className="profile-address note">
          <span>{t('profile.address')}</span> <code>{profileAddress(handle)}</code>
        </p>
        <label className="switch" htmlFor={switchId}>
          <input
            id={switchId}
            type="checkbox"
            role="switch"
            aria-describedby={`${switchId}-hint`}
            checked={profilePublic}
            onChange={(e) => setProfilePublic(e.target.checked)}
          />
          <span>{t('profile.makePublic')}</span>
        </label>
        <p id={`${switchId}-hint`} className="note profile-switch-hint">
          {t('profile.makePublicHint')}
        </p>
        {general && (
          <p className="form-err" role="alert">
            {general}
          </p>
        )}
        {saved && (
          <p className="form-ok" role="status">
            {t('profile.saved')}
          </p>
        )}
        <div className="row-actions">
          <BusyButton className="btn primary" type="submit" busy={busy}>
            {t('common.save')}
          </BusyButton>
          {/* Copy and visit always use the saved handle: unavailable while a different one is typed. */}
          <button className="btn" type="button" disabled={unsaved} onClick={() => void copyAddress()}>
            {t('profile.copy')}
          </button>
          {unsaved ? (
            <span className="btn ghost" aria-disabled="true">
              {t('profile.view')}
            </span>
          ) : (
            <Link className="btn ghost" to={`/u/${me.handle}`}>
              {t('profile.view')}
            </Link>
          )}
        </div>
        {copy === 'done' && <p className="form-ok" role="status">{t('profile.copied')}</p>}
        {copy === 'failed' && <p className="form-err" role="alert">{t('profile.copyFailed')}</p>}
      </form>
    </section>
  );
}

function PasswordForm() {
  const { t } = useTranslation();
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [error, setError] = useState<unknown>(null);
  const [done, setDone] = useState(false);
  const { busy, run } = useGuarded();

  async function submit(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      setDone(false);
      try {
        await apiFetch('/api/me/password', { method: 'POST', body: { currentPassword, newPassword } });
        setDone(true);
        setCurrentPassword('');
        setNewPassword('');
      } catch (e) {
        setError(e);
      }
    });
  }

  const general = generalError(t, error, ['newPassword']);

  return (
    <form className="card stack" onSubmit={(e) => void submit(e)} noValidate>
      <h2>{t('account.passwordTitle')}</h2>
      <Field
        label={t('account.currentPassword')}
        type="password"
        name="currentPassword"
        autoComplete="current-password"
        value={currentPassword}
        onChange={(e) => setCurrentPassword(e.target.value)}
      />
      <Field
        label={t('account.newPassword')}
        type="password"
        name="newPassword"
        autoComplete="new-password"
        value={newPassword}
        onChange={(e) => setNewPassword(e.target.value)}
        error={fieldError(t, error, 'newPassword')}
      />
      {general && (
        <p className="form-err" role="alert">
          {general}
        </p>
      )}
      {done && (
        <p className="form-ok" role="status">
          {t('account.passwordChanged')}
        </p>
      )}
      <BusyButton className="btn primary" type="submit" busy={busy}>
        {t('account.changePassword')}
      </BusyButton>
    </form>
  );
}

function CorrectionsSection() {
  const { t } = useTranslation();
  const { data, error } = useMyNameCorrections();
  return (
    <section className="card stack">
      <h2>{t('correction.mineTitle')}</h2>
      {error != null && !data && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {!data && error == null && (
        <Loading label={t('app.loading')}>
          <SkeletonText lines={3} />
        </Loading>
      )}
      {data && data.length === 0 && <p className="note">{t('correction.none')}</p>}
      {data && data.length > 0 && (
        <ul className="stack">
          {data.map((item) => (
            <li key={item.id}>
              <strong>
                {item.setCode} {item.cardNumber} — {item.englishName}
              </strong>
              <br />
              {t(`languages.${item.language}`)} · {item.proposedName} ·{' '}
              <span className="note">{t(`correction.status.${item.status}`)}</span>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

function ExportSection() {
  const { t } = useTranslation();
  const [error, setError] = useState<unknown>(null);
  const { busy, run } = useGuarded();

  async function download() {
    await run(async () => {
      setError(null);
      try {
        const data = await apiFetch<unknown>('/api/me/export');
        const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'classeur-export.json';
        link.click();
        URL.revokeObjectURL(url);
      } catch (e) {
        setError(e);
      }
    });
  }

  return (
    <section className="card stack">
      <h2>{t('account.exportTitle')}</h2>
      <p className="note">{t('account.exportText')}</p>
      {error != null && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      <div>
        <BusyButton className="btn" type="button" busy={busy} onClick={() => void download()}>
          {t('account.export')}
        </BusyButton>
      </div>
    </section>
  );
}

function DeleteSection() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const [armed, setArmed] = useState(false);
  const [password, setPassword] = useState('');
  const [error, setError] = useState<unknown>(null);
  const { busy, run } = useGuarded();

  async function confirmDelete(event: FormEvent) {
    event.preventDefault();
    await run(async () => {
      setError(null);
      try {
        await apiFetch('/api/me/delete', { method: 'POST', body: { currentPassword: password } });
        void navigate('/connexion', { replace: true });
        queryClient.clear();
        queryClient.setQueryData(ME_KEY, null);
      } catch (e) {
        setError(e);
      }
    });
  }

  return (
    <section className="card stack">
      <h2>{t('account.deleteTitle')}</h2>
      <p className="note">{t('account.deleteText')}</p>
      {!armed ? (
        <div>
          <button className="btn danger" type="button" onClick={() => setArmed(true)}>
            {t('account.delete')}
          </button>
        </div>
      ) : (
        <form className="stack" onSubmit={(e) => void confirmDelete(e)}>
          <Field
            label={t('account.deletePassword')}
            type="password"
            name="deletePassword"
            autoComplete="current-password"
            autoFocus
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
          {error != null && (
            <p className="form-err" role="alert">
              {errorText(t, error)}
            </p>
          )}
          <div className="row-actions">
            <BusyButton className="btn danger armed" type="submit" busy={busy}>
              {t('account.deleteConfirm')}
            </BusyButton>
            <button
              className="btn ghost"
              type="button"
              onClick={() => {
                setArmed(false);
                setPassword('');
                setError(null);
              }}
            >
              {t('common.cancel')}
            </button>
          </div>
        </form>
      )}
    </section>
  );
}

export function AccountPage() {
  const { t } = useTranslation();
  const { me } = useSession();
  if (!me) {
    return null;
  }
  return (
    <>
      <h1>{t('account.title')}</h1>
      <ProfileForm key={me.id} me={me} />
      <PublicProfileSection key={`public-${me.id}`} me={me} />
      <PasswordForm />
      <CorrectionsSection />
      <ExportSection />
      <DeleteSection />
    </>
  );
}
