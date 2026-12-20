const EUR = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

/** Montant en centimes d'euro au format français (« 1 234,56 € ») ; « — » quand il n'y a pas de montant. */
export function formatCents(cents: number | null): string {
  return cents === null ? '—' : EUR.format(cents / 100);
}

/** Jour ISO (AAAA-MM-JJ) au format français jj/mm/aaaa, sans passer par un fuseau horaire. */
export function formatDay(date: string): string {
  const [year, month, day] = date.slice(0, 10).split('-');
  return `${day}/${month}/${year}`;
}
