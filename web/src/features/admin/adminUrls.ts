/** Adresses d'administration d'un jeu ; le code du jeu vient de l'adresse du navigateur : toujours encodé. */
export function adminGameUrl(area: 'catalog' | 'pricing', game: string | undefined): string {
  return `/api/admin/${area}/games/${encodeURIComponent(game ?? '')}`;
}

export function gameSetsUrl(game: string | undefined): string {
  return `${adminGameUrl('catalog', game)}/sets`;
}
