import { describe, expect, it } from 'vitest';
import fr from '../i18n/fr.json';

import openapi from './openapi.json';

/** Codes qui ne viennent jamais de l'API : produits par le client lui-même (réseau coupé, réponse illisible). */
const CLIENT_CODES = ['network_error', 'unknown_error'];

/** Mots entre parenthèses des descriptions de réponse qui ne sont pas des codes d'erreur. */
const DESCRIPTION_WORDS = ['violations'];

/**
 * Codes de problème et de violation que décrit l'OpenAPI : exemples des schémas `ProblemResponse` et `Violation`,
 * et codes cités entre parenthèses dans la description de chaque réponse, ex. « (quantity_limit_reached) » ou
 * « (violation on text: invalid_text) ».
 */
function openApiCodes(): string[] {
  const codes = new Set<string>();
  const schemas = openapi.components.schemas as unknown as Record<string, { properties?: Record<string, { example?: string }> }>;
  for (const name of ['ProblemResponse', 'Violation']) {
    const example = schemas[name]?.properties?.code?.example;
    if (example) {
      codes.add(example);
    }
  }
  for (const path of Object.values(openapi.paths as unknown as Record<string, Record<string, { responses?: Record<string, { description?: string }> }>>)) {
    for (const operation of Object.values(path)) {
      for (const response of Object.values(operation.responses ?? {})) {
        for (const match of (response.description ?? '').matchAll(/\((?:violation on [A-Za-z]+: )?([a-z]+(?:_[a-z]+)*)\)/g)) {
          if (!DESCRIPTION_WORDS.includes(match[1])) {
            codes.add(match[1]);
          }
        }
      }
    }
  }
  return [...codes].sort();
}

/**
 * Codes que l'API peut émettre sans que l'OpenAPI les cite : réponses transverses (ProblemJsonExceptionListener,
 * point d'entrée de sécurité, lecteur du corps JSON) et codes d'erreur de contrôleurs non documentés.
 * À compléter quand l'API gagne un code absent de sa documentation.
 */
const CODES_NOT_IN_OPENAPI = [
  'forbidden',
  'unauthenticated',
  'not_found',
  'method_not_allowed',
  'bad_request',
  'json_required',
  'invalid_json',
  'too_many_requests',
  'internal_error',
  'validation_failed',
  'invalid_token',
  'invalid_credentials',
  'email_not_confirmed',
  'account_blocked',
  'account_not_active',
  'invalid_email',
  'invalid_display_name',
  'invalid_password',
  'invalid_card_language',
  'invalid_handle',
  'invalid_boolean',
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
  'printing_not_found',
  'market_product_not_found',
  'invalid_product_id',
  'invalid_variant',
  'invalid_expansion_id',
  'invalid_days',
  'invalid_name',
  'invalid_page',
  'invalid_query',
  'invalid_status',
  'correction_decided',
  'correction_pending',
  'same_name',
  'request_id_conflict',
];

const API_CODES = [...new Set([...openApiCodes(), ...CODES_NOT_IN_OPENAPI, ...CLIENT_CODES])].sort();

describe('libellés des codes d’erreur', () => {
  it('lit des codes dans l’OpenAPI', () => {
    expect(openApiCodes().length).toBeGreaterThan(20);
  });

  it('couvre les codes de problème de l’API', () => {
    expect(openApiCodes()).toEqual(expect.arrayContaining(['invalid_token', 'validation_failed', 'last_admin']));
  });

  it.each(API_CODES)('traduit %s', (code) => {
    const label = (fr.errors as Record<string, string>)[code];
    expect(label).toBeTruthy();
  });
});

describe('couverture de la liste', () => {
  it('garde tous les codes de l’ancienne liste', () => {
    for (const code of ['forbidden', 'unauthenticated', 'invalid_json', 'internal_error', 'network_error', 'unknown_error', 'last_admin']) {
      expect(API_CODES).toContain(code);
    }
  });
});
