export interface Violation {
  field: string;
  code: string;
}

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly violations: Violation[];
  /** Corps problem+json complet, pour les membres propres à une erreur (ex. `rejected` d'une saisie rapide). */
  readonly problem: Readonly<Record<string, unknown>>;

  constructor(status: number, code: string, violations: Violation[] = [], problem: Record<string, unknown> = {}) {
    super(code);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.violations = violations;
    this.problem = problem;
  }
}

interface Problem {
  code?: string;
  violations?: Violation[];
  [member: string]: unknown;
}

async function readProblem(response: Response): Promise<Problem | null> {
  const contentType = response.headers.get('Content-Type') ?? '';
  if (!contentType.includes('application/problem+json')) {
    return null;
  }
  try {
    return (await response.json()) as Problem;
  } catch {
    return null;
  }
}

const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

interface RequestOptions {
  method?: string;
  body?: unknown;
}

export async function apiFetch<T>(path: string, init: RequestOptions = {}): Promise<T> {
  return (await apiFetchWithHeaders<T>(path, init)).data;
}

/** Comme `apiFetch`, pour les réponses dont les en-têtes comptent (pagination). */
export async function apiFetchWithHeaders<T>(path: string, init: RequestOptions = {}): Promise<{ data: T; headers: Headers }> {
  const method = init.method ?? 'GET';
  const hasBody = init.body !== undefined;
  const headers: Record<string, string> = { Accept: 'application/json' };
  // L'API exige du JSON sur toute requête qui modifie (ADR 0002), même sans corps (DELETE).
  if (hasBody || !SAFE_METHODS.includes(method)) {
    headers['Content-Type'] = 'application/json';
  }

  let response: Response;
  try {
    response = await fetch(path, {
      method,
      credentials: 'include',
      headers,
      body: hasBody ? JSON.stringify(init.body) : undefined,
    });
  } catch {
    throw new ApiError(0, 'network_error');
  }

  if (response.ok) {
    const text = await response.text();
    return { data: (text === '' ? undefined : JSON.parse(text)) as T, headers: response.headers };
  }

  const problem = await readProblem(response);
  throw new ApiError(response.status, problem?.code ?? 'unknown_error', problem?.violations ?? [], problem ?? {});
}
