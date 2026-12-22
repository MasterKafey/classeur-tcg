import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router-dom';
import { BusyButton } from '../../components/BusyButton';
import { Loading } from '../../components/loading/Loading';
import { Breadcrumbs } from '../../components/nav/Breadcrumbs';
import { TableSkeleton } from '../../components/loading/Skeleton';
import { errorText } from '../../api/errors';
import {
  useExpansionProducts,
  usePricingActions,
  useSetGame,
  useSetPricing,
  type ExpansionProduct,
  type PricingPrinting,
} from './useAdminSetPricing';

function PrintingRow({
  printing,
  products,
  busy,
  fixing,
  removing,
  onFix,
  onRemove,
}: {
  printing: PricingPrinting;
  products: ExpansionProduct[] | undefined;
  busy: boolean;
  fixing: boolean;
  removing: boolean;
  onFix: (productId: number) => void;
  onRemove: () => void;
}) {
  const { t } = useTranslation();
  const [choice, setChoice] = useState('');
  const mapping = printing.mapping;
  const wanted = choice || (mapping ? String(mapping.productId) : '');
  // Only a product of the linked expansion can be shown and sent: a choice or a mapping left from another link is dropped.
  const selected = products?.some((p) => String(p.productId) === wanted) ? wanted : '';

  return (
    <tr>
      <td>{printing.cardNumber}</td>
      <td>{printing.englishName ?? '—'}</td>
      <td>{printing.rarityCode}</td>
      <td>{t(`admin.pricing.finish.${printing.finish}`, { defaultValue: printing.finish })}</td>
      <td>{mapping ? (mapping.productName ?? `#${mapping.productId}`) : t('admin.pricing.noMapping')}</td>
      <td>{mapping && t(`admin.pricing.origin.${mapping.origin}`)}</td>
      <td>
        {products ? (
          <div className="row-actions">
            <select
              className="input"
              aria-label={t('admin.pricing.productLabel')}
              value={selected}
              onChange={(e) => setChoice(e.target.value)}
            >
              <option value="">{t('admin.pricing.chooseProduct')}</option>
              {products.map((p) => (
                <option key={p.productId} value={p.productId}>
                  {p.name}
                </option>
              ))}
            </select>
            <BusyButton
              className="btn"
              type="button"
              busy={fixing}
              disabled={busy || selected === ''}
              onClick={() => onFix(Number(selected))}
            >
              {t('admin.pricing.fix')}
            </BusyButton>
            {mapping && (
              <BusyButton className="btn ghost" type="button" busy={removing} disabled={busy} onClick={onRemove}>
                {t('admin.pricing.remove')}
              </BusyButton>
            )}
          </div>
        ) : null}
      </td>
    </tr>
  );
}

export function AdminSetPricingPage() {
  const { t } = useTranslation();
  const { setId = '' } = useParams();
  const [freeId, setFreeId] = useState('');
  const [linkChanged, setLinkChanged] = useState(false);
  // Which control started the pending link: the free-id form or a candidate row.
  const [freeLinking, setFreeLinking] = useState(false);
  const detail = useSetGame(setId);
  const pricing = useSetPricing(setId);
  const actions = usePricingActions(setId);

  const expansionId = pricing.data?.link?.expansionId;
  const products = useExpansionProducts(detail.data?.game, expansionId);
  const busy = Object.values(actions).some((m) => m.isPending);
  const error = [actions.link, actions.unlink, actions.fix, actions.remove, pricing, detail, products]
    .map((q) => q.error)
    .find(Boolean);
  const changed = { onSuccess: () => setLinkChanged(true) };
  // Le message de changement de lien ne vaut que pour l'action qui vient de réussir.
  const start = () => setLinkChanged(false);

  function submitFree(event: FormEvent) {
    event.preventDefault();
    const id = Number(freeId);
    if (Number.isInteger(id) && id > 0) {
      start();
      setFreeLinking(true);
      actions.link.mutate(id, changed);
      setFreeId('');
    }
  }

  const data = pricing.data;
  const link = data?.link;

  return (
    <>
      <Breadcrumbs
        items={[
          { label: t('nav.admin'), to: '/admin' },
          { label: t('admin.tabs.catalog'), to: '/admin/catalogue' },
          { label: detail.data ? `${detail.data.code} ${detail.data.name}` : t('admin.pricing.title') },
        ]}
      />
      <h1>
        {t('admin.pricing.title')}
        {detail.data && ` · ${detail.data.code} ${detail.data.name}`}
      </h1>
      {linkChanged && (
        <p className="note" role="status">
          {t('admin.pricing.linkChanged')}
        </p>
      )}
      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}

      {pricing.isPending && !pricing.error && (
        <section className="card">
          <Loading label={t('app.loading')}>
            <TableSkeleton columns={7} />
          </Loading>
        </section>
      )}
      {data && (
        <>
          <section className="card">
            <h2>{t('admin.pricing.currentLink')}</h2>
            {link ? (
              <>
                <p>
                  {t('admin.pricing.expansion', { id: link.expansionId })} ·{' '}
                  <span>{t('admin.pricing.originLabel', { origin: t(`admin.pricing.origin.${link.origin}`) })}</span>
                </p>
                {link.origin === 'manual' && (
                  <BusyButton
                    className="btn ghost"
                    type="button"
                    busy={actions.unlink.isPending}
                    disabled={busy}
                    onClick={() => {
                      start();
                      actions.unlink.mutate(undefined, changed);
                    }}
                  >
                    {t('admin.pricing.backToAuto')}
                  </BusyButton>
                )}
              </>
            ) : (
              <p>{data.candidates.length === 0 ? t('admin.pricing.none') : t('admin.pricing.noLink')}</p>
            )}
          </section>

          <section className="card">
            <h2>{t('admin.pricing.candidates')}</h2>
            {data.candidates.length > 0 && (
              <div className="table-wrap">
                <table className="users">
                  <thead>
                    <tr>
                      <th>{t('admin.pricing.col.expansion')}</th>
                      <th>{t('admin.pricing.col.matched')}</th>
                      <th>{t('admin.pricing.col.products')}</th>
                      <th>{t('admin.pricing.col.samples')}</th>
                      <th>{t('admin.col.actions')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.candidates.map((c) => (
                      <tr key={c.expansionId}>
                        <td>{c.expansionId}</td>
                        <td>{c.matchedNames}</td>
                        <td>{c.productCount}</td>
                        <td>{c.sampleNames.join(', ')}</td>
                        <td>
                          <BusyButton
                            className="btn"
                            type="button"
                            busy={actions.link.isPending && !freeLinking && actions.link.variables === c.expansionId}
                            disabled={busy}
                            onClick={() => {
                              start();
                              setFreeLinking(false);
                              actions.link.mutate(c.expansionId, changed);
                            }}
                          >
                            {t('admin.pricing.link')}
                          </BusyButton>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <form className="row-actions" onSubmit={submitFree}>
              <label className="field">
                <span>{t('admin.pricing.freeId')}</span>
                <input
                  className="input"
                  type="number"
                  min={1}
                  value={freeId}
                  onChange={(e) => setFreeId(e.target.value)}
                />
              </label>
              <BusyButton className="btn ghost" type="submit" busy={actions.link.isPending && freeLinking} disabled={busy || freeId === ''}>
                {t('admin.pricing.linkFree')}
              </BusyButton>
            </form>
          </section>

          <section className="card">
            <h2>{t('admin.pricing.printings')}</h2>
            {link === null && <p className="note">{t('admin.pricing.linkFirst')}</p>}
            {data.printings.length > 0 && (
              <div className="table-wrap">
                <table className="users">
                  <thead>
                    <tr>
                      <th>{t('admin.pricing.col.number')}</th>
                      <th>{t('admin.pricing.col.name')}</th>
                      <th>{t('admin.pricing.col.rarity')}</th>
                      <th>{t('admin.pricing.col.finish')}</th>
                      <th>{t('admin.pricing.col.product')}</th>
                      <th>{t('admin.pricing.col.origin')}</th>
                      <th>{t('admin.col.actions')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.printings.map((p) => (
                      <PrintingRow
                        key={`${p.printingId}-${link?.expansionId ?? ''}`}
                        printing={p}
                        products={link ? products.data : undefined}
                        busy={busy}
                        fixing={actions.fix.isPending && actions.fix.variables.printingId === p.printingId}
                        removing={actions.remove.isPending && actions.remove.variables === p.printingId}
                        onFix={(productId) => {
                          start();
                          actions.fix.mutate({ printingId: p.printingId, productId });
                        }}
                        onRemove={() => {
                          start();
                          actions.remove.mutate(p.printingId);
                        }}
                      />
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}
    </>
  );
}
