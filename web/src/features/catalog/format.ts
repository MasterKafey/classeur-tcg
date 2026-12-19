/** Date de sortie (AAAA-MM-JJ) au format français, sans décalage de fuseau. */
export function formatReleaseDate(date: string | null): string | null {
  return date ? new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR') : null;
}
