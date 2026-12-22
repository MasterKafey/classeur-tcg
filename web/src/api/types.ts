import type { components } from './schema';

export type Me = components['schemas']['MeResponse'];
export type UserView = components['schemas']['UserView'];

export interface UserPage {
  items: UserView[];
  total: number;
  page: number;
  perPage: number;
}

export const CARD_LANGUAGES = ['fr', 'en', 'de', 'it', 'es', 'pt'] as const;
