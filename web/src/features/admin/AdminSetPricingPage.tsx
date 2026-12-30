import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router-dom';
import { BusyButton } from '../../components/BusyButton';
import { Loading } from '../../components/loading/Loading';
import { Breadcrumbs } from '../../components/nav/Breadcrumbs';
import { TableSkeleton } from '../../components/loading/Skeleton';
import { errorText } from '../../api/errors';
import {
  useExpansionProductLists,
  useExpansionProducts,
  usePricingActions,
  useSetGame,
  useSetPricing,
  type ExpansionCandidate,
  type ExpansionProduct,
  type PricingPrinting,
  type SetPricing,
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

/**
 * The Cardmarket link of one group of versions: its current link, its candidate expansions and the choice of a free
 * identifier. Without title it is the main group (two cards, as before the separate editions); with one, a separate
 * edition in a single titled card.
 */
function ExpansionLinkPanel({
  title,
  link,
  candidates,
  busy,
  linkingId,
  unlinking,
  onLink,
  onUnlink,
}: {
  title?: string;
  link: SetPricing['link'];
  candidates: ExpansionCandidate[];
  busy: boolean;
  /** The expansion this panel is linking, when its link is pending. */
  linkingId: number | undefined;
  unlinking: boolean;
  onLink: (expansionId: number) => void;
  onUnlink: () => void;
}) {
  const { t } = useTranslation();
  const [freeId, setFreeId] = useState('');
  // Which control started the pending link: the free-id form or a candidate row.
  const [freeLinking, setFreeLinking] = useState(false);
  const Heading = title === undefined ? 'h2' : 'h3';

  function submitFree(event: FormEvent) {
    event.preventDefault();
    const id = Number(freeId);
    if (Number.isInteger(id) && id > 0) {
      setFreeLinking(true);
      onLink(id);
      setFreeId('');
    }
  }

  const current = (
    <>
      <Heading>{t('admin.pricing.currentLink')}</Heading>
      {link ? (
        <>
          <p>
            {t('admin.pricing.expansion', { id: link.expansionId })} ·{' '}
            <span>{t('admin.pricing.originLabel', { origin: t(`admin.pricing.origin.${link.origin}`) })}</span>
          </p>
          {link.origin === 'manual' && (
            <BusyButton className="btn ghost" type="button" busy={unlinking} disabled={busy} onClick={onUnlink}>
              {t('admin.pricing.backToAuto')}
            </BusyButton>
          )}
        </>
      ) : (
        <p>{candidates.length === 0 ? t('admin.pricing.none') : t('admin.pricing.noLink')}</p>
      )}
    </>
  );

  const choices = (
    <>
      <Heading>{t('admin.pricing.candidates')}</Heading>
      {candidates.length > 0 && (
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
              {candidates.map((c) => (
                <tr key={c.expansionId}>
                  <td>{c.expansionId}</td>
                  <td>{c.matchedNames}</td>
                  <td>{c.productCount}</td>
                  <td>{c.sampleNames.join(', ')}</td>
                  <td>
                    <BusyButton
                      className="btn"
                      type="button"
                      busy={!freeLinking && linkingId === c.expansionId}
                      disabled={busy}
                      onClick={() => {
                        setFreeLinking(false);
                        onLink(c.expansionId);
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
          <input className="input" type="number" min={1} value={freeId} onChange={(e) => setFreeId(e.target.value)} />
        </label>
        <BusyButton
          className="btn ghost"
          type="submit"
          busy={linkingId !== undefined && freeLinking}
          disabled={busy || freeId === ''}
        >
          {t('admin.pricing.linkFree')}
        </BusyButton>
      </form>
    </>
  );

  if (title !== undefined) {
    return (
      <section className="card">
        <h2>{title}</h2>
        {current}
        {choices}
      </section>
    );
  }
  return (
    <>
      <section className="card">{current}</section>
      <section className="card">{choices}</section>
    </>
  );
}

export function AdminSetPricingPage() {
  const { t } = useTranslation();
  const { setId = '' } = useParams();
  const [linkChanged, setLinkChanged] = useState(false);
  const detail = useSetGame(setId);
  const pricing = useSetPricing(setId);
  const actions = usePricingActions(setId);

  const data = pricing.data;
  const link = data?.link;
  const editions = data?.editions ?? [];
  const game = detail.data?.game;
  const products = useExpansionProducts(game, link?.expansionId);
  const editionExpansions = editions.flatMap((e) => (e.expansionId === null ? [] : [e.expansionId]));
  const editionProducts = useExpansionProductLists(game, editionExpansions);
  const busy = Object.values(actions).some((m) => m.isPending);
  const error = [actions.link, actions.unlink, actions.fix, actions.remove, pricing, detail, products, ...editionProducts]
    .map((q) => q.error)
    .find(Boolean);
  const changed = { onSuccess: () => setLinkChanged(true) };
  // Le message de changement de lien ne vaut que pour l'action qui vient de réussir.
  const start = () => setLinkChanged(false);

  /** The expansion whose products a version lists: the one of its edition when its finish has an entry, else the main link. */
  function expansionOf(printing: PricingPrinting): number | undefined {
    const edition = editions.find((e) => e.edition === printing.finish);
    return (edition ? edition.expansionId : link?.expansionId) ?? undefined;
  }
  function productsOf(expansionId: number | undefined): ExpansionProduct[] | undefined {
    if (expansionId === undefined) {
      return undefined;
    }
    if (expansionId === link?.expansionId) {
      return products.data;
    }
    return editionProducts[editionExpansions.indexOf(expansionId)]?.data;
  }

  /** Props of the link panel of a group; edition undefined is the main group. */
  function panelProps(edition: string | undefined) {
    const pending = actions.link.isPending && actions.link.variables?.edition === edition;
    return {
      busy,
      linkingId: pending ? actions.link.variables?.expansionId : undefined,
      unlinking: actions.unlink.isPending && actions.unlink.variables === edition,
      onLink: (expansionId: number) => {
        start();
        actions.link.mutate({ expansionId, edition }, changed);
      },
      onUnlink: () => {
        start();
        actions.unlink.mutate(edition, changed);
      },
    };
  }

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
          <ExpansionLinkPanel link={data.link} candidates={data.candidates} {...panelProps(undefined)} />
          {editions.map((e) => (
            <ExpansionLinkPanel
              key={e.edition}
              title={t('admin.pricing.editionTitle', {
                finish: t(`admin.pricing.finish.${e.edition}`, { defaultValue: e.edition }),
              })}
              link={e.expansionId === null || e.origin === null ? null : { expansionId: e.expansionId, origin: e.origin }}
              candidates={e.candidates}
              {...panelProps(e.edition)}
            />
          ))}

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
                        key={`${p.printingId}-${expansionOf(p) ?? ''}`}
                        printing={p}
                        products={productsOf(expansionOf(p))}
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
