import { describe, expect, it } from 'vitest';
import fr from '../i18n/fr.json';

/** Tous les `code` (problème ou violation) que l'API peut émettre : voir api/src (ProblemJsonExceptionListener, IdentityProblemMapper, RequestBody, contrôleurs). */
const API_CODES = [
  'validation_failed',
  'invalid_email',
  'invalid_display_name',
  'invalid_password',
  'invalid_card_language',
  'invalid_boolean',
  'invalid_token',
  'invalid_credentials',
  'invalid_json',
  'json_required',
  'unauthenticated',
  'email_not_confirmed',
  'account_blocked',
  'forbidden',
  'not_found',
  'method_not_allowed',
  'bad_request',
  'follow_limit_reached',
  'invalid_set_id',
  'quick_entry_too_long',
  'quick_entry_invalid',
  'quantity_limit_reached',
  'nothing_to_remove',
  'batch_already_undone',
  'batch_not_undoable',
  'invalid_language',
  'invalid_delta',
  'invalid_printing_id',
  'invalid_client_request_id',
  'invalid_limit',
  'last_admin',
  'cannot_block_self',
  'account_not_active',
  'too_many_requests',
  'printing_not_found',
  'market_product_not_found',
  'invalid_product_id',
  'invalid_variant',
  'invalid_expansion_id',
  'invalid_days',
  'internal_error',
  'network_error',
  'unknown_error',
];

describe('libellés des codes d’erreur', () => {
  it.each(API_CODES)('traduit %s', (code) => {
    const label = (fr.errors as Record<string, string>)[code];
    expect(label).toBeTruthy();
  });
});
