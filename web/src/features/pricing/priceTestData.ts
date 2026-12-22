import type { PriceView } from './usePrices';

/** Cote de test : tout à null sauf les champs donnés ; `reference` suit la règle de l'API (trend ?? avg30 ?? avg). */
export function priceView(date: string, fields: Partial<Omit<PriceView, 'date' | 'reference'>> = {}): PriceView {
  const base = { avg: null, low: null, trend: null, avg1: null, avg7: null, avg30: null, ...fields };
  return { date, ...base, reference: base.trend ?? base.avg30 ?? base.avg };
}
