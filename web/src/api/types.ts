import type { components, paths } from './schema';

export type Me = components['schemas']['MeResponse'];
export type UserView = components['schemas']['UserView'];

export interface UserPage {
  items: UserView[];
  total: number;
  page: number;
  perPage: number;
}

export const CARD_LANGUAGES = ['fr', 'en', 'de', 'it', 'es', 'pt'] as const;

export type Game = paths['/api/catalog/games']['get']['responses'][200]['content']['application/json'][number];
export type SetSummary = components['schemas']['SetSummaryResponse'];
export type SetStatus = SetSummary['status'];
export type SetDetail = components['schemas']['SetDetailResponse'];
export type CatalogCard = SetDetail['cards'][number];
export type FollowedSet = components['schemas']['FollowedSetResponse'];
export type Holding = components['schemas']['HoldingView'];
export type QuickEntryResult = components['schemas']['QuickEntryResult'];
export type QuickEntryRejection = QuickEntryResult['rejected'][number];
export type BatchView = components['schemas']['BatchView'];
export type CardLanguage = (typeof CARD_LANGUAGES)[number];
export type SetProgress = components['schemas']['SetProgressView'];
export type CollectionValue = components['schemas']['CollectionValueView'];
export type SetValue = CollectionValue['sets'][number];
export type Showcase = components['schemas']['ShowcaseResponse'];
export type ShowcaseCard = Showcase['cards'][number];
export type ValuePoint = components['schemas']['ValuePoint'];
export type PublicProfile = components['schemas']['PublicProfileResponse'];
export type PublicProfileSet = PublicProfile['followedSets'][number];
export type PublicSet = components['schemas']['PublicSetResponse'];
export type YugipediaSet = components['schemas']['YugipediaSetResponse'];
