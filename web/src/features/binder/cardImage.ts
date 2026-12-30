/** Dimensions des images de cartes selon le jeu (rapport largeur / hauteur propre à chaque jeu). */
export const CARD_IMAGE_SIZE: Record<string, { width: number; height: number }> = {
  yugioh: { width: 421, height: 614 },
  magic: { width: 488, height: 680 },
  pokemon: { width: 600, height: 825 },
  cyberpunk: { width: 600, height: 838 },
};

export function cardImageSize(game: string): { width: number; height: number } {
  return CARD_IMAGE_SIZE[game] ?? CARD_IMAGE_SIZE.yugioh;
}
