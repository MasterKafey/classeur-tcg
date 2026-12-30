import type { PublicProfile, PublicProfileSet } from '../../api/types';
import { DETAIL } from '../binder/testData';

export const HANDLE = 'jean-dupont';

export const DEMO1: PublicProfileSet = {
  id: DETAIL.id,
  game: 'yugioh',
  code: 'DEMO1',
  name: 'Brumes du Marais',
  releaseDate: '2026-01-16',
  declaredCardCount: 12,
  status: 'ready',
  regionalCodes: {},
  region: null,
  cardCount: 12,
  ownedCardCount: 9,
  cover: [{ imageUrl: '/api/catalog/images/yugioh/DEMO1/001.jpg', rarity: 'SCR', number: '001' }],
};

export const DEMO2: PublicProfileSet = {
  ...DEMO1,
  id: '0197c4e0-0000-7000-8000-0000000demo2',
  code: 'DEMO2',
  name: 'Cendres du Nord',
  cardCount: 40,
  ownedCardCount: 5,
  cover: [],
};

export const PROFILE: PublicProfile = {
  handle: HANDLE,
  displayName: 'Jean Dupont',
  cardLanguage: 'en',
  followedSets: [DEMO1, DEMO2],
};

export const PROFILE_URL = `GET /api/profiles/${HANDLE}`;
export const PUBLIC_SET_URL = `GET /api/profiles/${HANDLE}/sets/${DETAIL.id}`;
export const PUBLIC_PRICES_URL = `GET /api/profiles/${HANDLE}/sets/${DETAIL.id}/prices`;
