import type { TFunction } from 'i18next';
import { ApiError } from './client';

/** Libellé français d'un code d'erreur API (repli : erreur inattendue). */
export function codeText(t: TFunction, code: string): string {
  return t(`errors.${code}`, { defaultValue: t('errors.unknown_error') });
}

/** Message général d'une erreur (hors violations de champs). */
export function errorText(t: TFunction, error: unknown): string {
  return error instanceof ApiError ? codeText(t, error.code) : t('errors.unknown_error');
}

/** Libellé de la violation d'un champ, s'il y en a une. */
export function fieldError(t: TFunction, error: unknown, field: string): string | undefined {
  if (!(error instanceof ApiError)) {
    return undefined;
  }
  const violation = error.violations.find((v) => v.field === field);
  return violation ? codeText(t, violation.code) : undefined;
}

/** Message général à afficher : rien quand l'erreur n'est que des violations de champs affichées sous les champs. */
export function generalError(t: TFunction, error: unknown, fields: string[]): string | undefined {
  if (!error) {
    return undefined;
  }
  if (
    error instanceof ApiError &&
    error.code === 'validation_failed' &&
    error.violations.length > 0 &&
    error.violations.every((v) => fields.includes(v.field))
  ) {
    return undefined;
  }
  return errorText(t, error);
}
