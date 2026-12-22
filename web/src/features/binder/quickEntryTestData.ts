import type { BatchView, QuickEntryResult } from '../../api/types';
import { CARDS, DETAIL, printingId, RARITIES } from './testData';

type Line = QuickEntryResult['lines'][number];
type Rarity = (typeof RARITIES)[keyof typeof RARITIES];

export const PREVIEW_URL = `POST /api/catalog/sets/${DETAIL.id}/quick-entry`;
export const ENTRY_URL = 'POST /api/collection/quick-entries';
export const BATCHES_URL = 'GET /api/collection/batches';
export const HOLDINGS_URL = `GET /api/collection/sets/${DETAIL.id}/holdings`;
export const undoUrl = (batchId: string) => `POST /api/collection/batches/${batchId}/undo`;

export function line(number: string, rarity: Rarity, quantity = 1): Line {
  const card = CARDS.find((c) => c.number === number);
  return {
    printingId: printingId(number, rarity.code),
    cardId: card?.id ?? '0197c4e0-0000-7000-9000-000000000000',
    number,
    rarityCode: rarity.code,
    rarityShortLabel: rarity.shortLabel,
    quantity,
    finish: 'normal',
    cardNames: card?.names ?? { en: number },
  };
}

export const preview = (lines: Line[], rejected: QuickEntryResult['rejected'] = []): QuickEntryResult => ({ lines, rejected });

export function batchId(n: number): string {
  return `0197c4e0-0000-7000-b000-${String(n).padStart(12, '0')}`;
}

export function batch(n: number, overrides: Partial<BatchView> = {}): BatchView {
  return {
    id: batchId(n),
    kind: 'quick_entry',
    createdAt: '2026-12-20T10:00:00+00:00',
    undoneAt: null,
    set: { id: DETAIL.id, code: DETAIL.code, name: DETAIL.name },
    totalApplied: 2,
    movements: [
      {
        printingId: printingId('001', 'C'),
        number: '001',
        rarityShortLabel: 'Commune',
        rarityCode: 'C',
        finish: 'normal',
        language: 'fr',
        requestedDelta: 2,
        appliedDelta: 2,
      },
    ],
    ...overrides,
  };
}
