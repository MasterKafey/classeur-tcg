import { describe, expect, it } from 'vitest';
import { formatCents, formatDay } from './money';

/** Intl met des espaces insécables (fines ou non) : normalisés pour comparer. */
const plain = (text: string) => text.replace(/[\u00a0\u202f]/g, ' ');

describe('formatCents', () => {
  it('formats euro cents the french way', () => {
    expect(plain(formatCents(123456))).toBe('1 234,56 €');
    expect(plain(formatCents(1234))).toBe('12,34 €');
    expect(plain(formatCents(0))).toBe('0,00 €');
  });

  it('shows a dash for a missing amount', () => {
    expect(formatCents(null)).toBe('—');
  });
});

describe('formatDay', () => {
  it('formats an ISO day as dd/mm/yyyy without time zone shift', () => {
    expect(formatDay('2026-12-20')).toBe('20/12/2026');
    expect(formatDay('2026-01-01')).toBe('01/01/2026');
  });
});
