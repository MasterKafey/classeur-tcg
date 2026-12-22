import { describe, expect, it } from 'vitest';
import fr from '../i18n/fr.json';

import openapi from './openapi.json';

/** Codes qui ne viennent jamais de l'API : produits par le client lui-même (réseau coupé, réponse illisible). */
const CLIENT_CODES = ['network_error', 'unknown_error'];

/**
 * Codes de problème et de violation que décrit l'OpenAPI : exemples des schémas `ProblemResponse` et `Violation`,
 * et codes cités entre parenthèses dans la description de chaque réponse, ex. « (quantity_limit_reached) ».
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
        for (const match of (response.description ?? '').matchAll(/\(([a-z]+(?:_[a-z]+)+)\)/g)) {
          codes.add(match[1]);
        }
      }
    }
  }
  return [...codes].sort();
}

const API_CODES = [...openApiCodes(), ...CLIENT_CODES];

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
