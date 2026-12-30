import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { SetSummary, YugipediaSet } from '../../api/types';

afterEach(() => {
  vi.unstubAllGlobals();
});

const GAMES = [
  { code: 'yugioh', name: 'Yu-Gi-Oh!' },
  { code: 'magic', name: 'Magic' },
];

function candidate(reference: string, overrides: Partial<YugipediaSet> = {}): YugipediaSet {
  return {
    reference,
    page: 'Token Pack Version 1.0',
    name: 'Token Pack Version 1.0',
    code: 'TKN3',
    region: 'EN',
    cardCount: 7,
    releaseDate: '2008-08-18',
    addable: true,
    refusal: null,
    existingSetId: null,
    existingSetCode: null,
    ...overrides,
  };
}

const TP1 = candidate('Set Card Lists:Token Pack Version 1.0 (TCG-EN)');
const TP2 = candidate('Set Card Lists:Token Pack Version 2.0 (TCG-EN)', {
  name: 'Token Pack Version 2.0',
  cardCount: 9,
  addable: false,
  refusal: 'exists',
  existingSetId: '0197c4e0-0000-7000-8000-00000000tkn2',
  existingSetCode: 'TKN3',
});
const VJUMP = candidate('Set Card Lists:V Jump Edition 2 Token Pack (OCG-JP)', { name: 'V Jump Edition 2 Token Pack', region: 'JP', cardCount: 3 });
const HUGE = candidate('Set Card Lists:Huge (TCG-EN)', { name: 'Huge', cardCount: 1500, addable: false, refusal: 'too_many_cards' });

const ADDED: SetSummary = {
  id: '0197c4e0-0000-7000-8000-00000000tkn1',
  game: 'yugioh',
  code: 'TKN3',
  name: 'Token Pack Version 1.0',
  releaseDate: '2008-08-18',
  declaredCardCount: 7,
  status: 'queued',
  regionalCodes: {},
  region: 'EN',
};

function api(extra: Parameters<typeof mockApi>[0] = {}) {
  return mockApi({
    'GET /api/me': reply.json(ME),
    'GET /api/catalog/games': reply.json(GAMES),
    'GET /api/catalog/games/yugioh/sets': reply.json([]),
    'GET /api/collection/followed-sets': reply.json([]),
    ...extra,
  });
}

async function openForm(user: ReturnType<typeof userEvent.setup>) {
  await user.click(await screen.findByRole('button', { name: 'Ajouter une extension Yugipedia' }));
  return screen.findByRole('search', { name: 'Ajouter une extension Yugipedia' });
}

describe('Ajouter une extension Yugipedia', () => {
  it('looks a code up, shows each set with its region and card count, and adds the chosen one', async () => {
    let sets: SetSummary[] = [];
    const calls = api({
      'GET /api/catalog/games/yugioh/yugipedia-sets': reply.json([VJUMP, TP1, TP2, HUGE]),
      'POST /api/catalog/games/yugioh/yugipedia-sets': () => {
        sets = [ADDED];
        return reply.json(ADDED, 201);
      },
      'GET /api/catalog/games/yugioh/sets': () => reply.json(sets),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    const form = await openForm(user);
    await user.type(within(form).getByLabelText('Code ou page Yugipedia'), 'TKN3');
    await user.click(within(form).getByRole('button', { name: 'Chercher' }));

    expect(calls.fetchMock.mock.calls.map((c) => String(c[0]))).toContain('/api/catalog/games/yugioh/yugipedia-sets?q=TKN3');
    const found = await screen.findByRole('list', { name: 'Extensions trouvées sur Yugipedia' });
    const rows = within(found).getAllByRole('listitem');
    expect(rows).toHaveLength(4);
    expect(within(rows[0]).getByText('V Jump Edition 2 Token Pack')).toBeInTheDocument();
    expect(within(rows[0]).getByText('JP')).toHaveClass('set-code__region');
    expect(within(rows[0]).getByText('3 cartes')).toBeInTheDocument();
    expect(within(rows[1]).queryByText('EN')).not.toBeInTheDocument();
    expect(within(rows[2]).getByRole('link', { name: 'Déjà au catalogue : voir TKN3' })).toHaveAttribute('href', `/extensions/${TP2.existingSetId}`);
    expect(within(rows[2]).queryByRole('button', { name: 'Ajouter' })).not.toBeInTheDocument();
    expect(within(rows[3]).getByText('Plus de 1 000 cartes : ce n’est pas une extension.')).toBeInTheDocument();

    await user.click(within(rows[1]).getByRole('button', { name: 'Ajouter' }));

    expect(calls.called('POST /api/catalog/games/yugioh/yugipedia-sets')[0].body).toEqual({ reference: TP1.reference });
    const done = (await screen.findByText(/TKN3 ajoutée/)).closest('p') as HTMLElement;
    expect(done).toHaveAttribute('role', 'status');
    expect(done).toHaveTextContent('TKN3 ajoutée. Suis-la pour charger ses cartes.');
    expect(within(done).getByRole('link', { name: 'Voir l’extension' })).toHaveAttribute('href', `/extensions/${ADDED.id}`);
    // The new set shows in the results with « Suivre ».
    expect(screen.getByLabelText('Rechercher une extension (code ou nom)')).toHaveValue('TKN3');
    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    const row = within(results).getByText('Token Pack Version 1.0').closest('li') as HTMLElement;
    expect(within(row).getByRole('button', { name: 'Suivre' })).toBeInTheDocument();
  });

  it('says when nothing matches and when Yugipedia cannot be read', async () => {
    let unavailable = false;
    api({
      'GET /api/catalog/games/yugioh/yugipedia-sets': () => (unavailable ? reply.problem(503, 'source_unavailable') : reply.json([])),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    const form = await openForm(user);
    const input = within(form).getByLabelText('Code ou page Yugipedia');
    await user.type(input, 'XYZ9');
    await user.click(within(form).getByRole('button', { name: 'Chercher' }));
    expect(await screen.findByText('Aucune extension trouvée sur Yugipedia pour « XYZ9 ».')).toBeInTheDocument();

    unavailable = true;
    await user.click(within(form).getByRole('button', { name: 'Chercher' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Yugipedia ne répond pas pour le moment. Réessaie plus tard.');
  });

  it('links the set already in the catalogue when the addition is refused as a duplicate', async () => {
    api({
      'GET /api/catalog/games/yugioh/yugipedia-sets': reply.json([TP1]),
      'POST /api/catalog/games/yugioh/yugipedia-sets': reply.problem(409, 'set_exists', [], { setId: ADDED.id }),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    const form = await openForm(user);
    await user.type(within(form).getByLabelText('Code ou page Yugipedia'), 'TKN3');
    await user.click(within(form).getByRole('button', { name: 'Chercher' }));
    await user.click(await screen.findByRole('button', { name: 'Ajouter' }));

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('Cette extension est déjà au catalogue.');
    expect(within(alert).getByRole('link', { name: 'Voir l’extension' })).toHaveAttribute('href', `/extensions/${ADDED.id}`);
  });

  it('is offered on the Yu-Gi-Oh! tab only', async () => {
    api({ 'GET /api/catalog/games/magic/sets': reply.json([]) });
    renderRoute('/extensions');
    const user = userEvent.setup();

    expect(await screen.findByRole('button', { name: 'Ajouter une extension Yugipedia' })).toBeInTheDocument();
    await user.click(screen.getByRole('tab', { name: 'Magic' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Ajouter une extension Yugipedia' })).not.toBeInTheDocument());
  });

  it('shows the region of a Japanese set next to its code', async () => {
    const sk2: SetSummary = { ...ADDED, id: '0197c4e0-0000-7000-8000-000000000sk2', code: 'SK2', name: 'Structure Deck: Kaiba Volume 2', region: 'JP' };
    api({ 'GET /api/catalog/games/yugioh/sets': reply.json([sk2, ADDED]) });
    renderRoute('/extensions');

    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    const row = within(results).getByText('Structure Deck: Kaiba Volume 2').closest('li') as HTMLElement;
    const chip = within(row).getByText('JP');
    expect(chip).toHaveClass('set-code__region');
    expect(chip).toHaveAttribute('title', 'Cartes japonaises (JP)');
    const english = within(results).getByText('Token Pack Version 1.0').closest('li') as HTMLElement;
    expect(english.querySelector('.set-code__region')).toBeNull();
  });
});
