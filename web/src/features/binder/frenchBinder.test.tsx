import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, stubViewport } from '../../test-utils';
import type { Holding } from '../../api/types';
import { BATCHES_URL } from './quickEntryTestData';
import { FRENCH_DETAIL, holding } from './testData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const SET_URL = `GET /api/catalog/sets/${FRENCH_DETAIL.id}`;
const HOLDINGS_URL = `GET /api/collection/sets/${FRENCH_DETAIL.id}/holdings`;

function mockFrenchBinder(cardLanguage: string, holdings: Holding[] = []) {
  return mockApi({
    'GET /api/me': reply.json({ ...ME, cardLanguage }),
    [SET_URL]: reply.json(FRENCH_DETAIL),
    [HOLDINGS_URL]: reply.json(holdings),
    [BATCHES_URL]: reply.json([]),
  });
}

const grid = () => screen.getByRole('list', { name: 'Cartes' });
const tileNumbers = () => within(grid()).getAllByTestId('card-number').map((n) => n.textContent);

describe('Classeur d’une extension à édition française propre (LOB / LDD)', () => {
  it('en français : numéro français en tête, numéro anglais en petit, ordre français, absentes à la fin', async () => {
    mockFrenchBinder('fr', [holding('001', 'C', 1), holding('002', 'C', 2)]);
    renderRoute(`/extensions/${FRENCH_DETAIL.id}`);

    await screen.findByRole('list', { name: 'Cartes' });
    expect(tileNumbers()).toEqual(['F001', 'F002', 'F003', '002']);
    const items = within(grid()).getAllByRole('listitem');
    expect(within(items[1]).getByTestId('card-english-number')).toHaveTextContent('LOB-004');
    expect(within(items[1]).getByText('Serviteur Squelette')).toBeInTheDocument();
    expect(within(items[3]).getByText("Absente de l'édition française")).toBeInTheDocument();
    expect(within(items[3]).queryByTestId('card-english-number')).toBeNull();
    expect(within(items[0]).queryByText("Absente de l'édition française")).toBeNull();
    // Completion of the French edition (3 cards); the absent card held twice still counts in the copies.
    expect(screen.getByText('1 / 3')).toBeInTheDocument();
    expect(screen.getByText('3 cartes')).toBeInTheDocument();
  });

  it('en anglais : rien ne change (numéros anglais, ordre de l’extension, toutes les cartes)', async () => {
    mockFrenchBinder('en', [holding('001', 'C', 1), holding('002', 'C', 2)]);
    renderRoute(`/extensions/${FRENCH_DETAIL.id}`);

    await screen.findByRole('list', { name: 'Cartes' });
    expect(tileNumbers()).toEqual(['001', '002', '003', '004']);
    expect(within(grid()).queryByTestId('card-english-number')).toBeNull();
    expect(screen.queryByText("Absente de l'édition française")).toBeNull();
    expect(screen.getByText('2 / 4')).toBeInTheDocument();
  });

  it('le zoom donne le code imprimé français et le numéro anglais, ou la mention d’absence', async () => {
    stubViewport(1280);
    mockFrenchBinder('fr');
    const user = userEvent.setup();
    renderRoute(`/extensions/${FRENCH_DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Serviteur Squelette/ }));
    const panel = screen.getByRole('dialog', { name: 'Serviteur Squelette' });
    expect(within(panel).getByTestId('zoom-number')).toHaveTextContent('LDD-F002');
    expect(within(panel).getByTestId('card-english-number')).toHaveTextContent('LOB-004');

    await user.click(screen.getByRole('button', { name: /Géant Hitotsu-Me/ }));
    const absent = screen.getByRole('dialog', { name: 'Géant Hitotsu-Me' });
    expect(within(absent).getByTestId('zoom-number')).toHaveTextContent('LOB-002');
    expect(within(absent).getByText("Absente de l'édition française")).toBeInTheDocument();
  });
});
