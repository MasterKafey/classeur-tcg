const MAILPIT = process.env.MAILPIT_URL ?? 'http://localhost:8035';

interface Summary {
  ID: string;
}

async function getJson<T>(path: string): Promise<T> {
  const response = await fetch(`${MAILPIT}${path}`);
  if (!response.ok) {
    throw new Error(`Mailpit ${path} : HTTP ${response.status}`);
  }
  return (await response.json()) as T;
}

/**
 * Attend (les e-mails partent en asynchrone via le worker) un message adressé à `recipient` dont le texte
 * contient un lien qui correspond à `linkPattern`, et renvoie ce lien. Les messages déjà vus (`ignore`) sont écartés.
 */
export async function waitForLink(
  recipient: string,
  linkPattern: RegExp,
  { timeoutMs = 30_000, ignore = new Set<string>() }: { timeoutMs?: number; ignore?: Set<string> } = {},
): Promise<string> {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    const found = await getJson<{ messages: Summary[] }>(`/api/v1/search?query=${encodeURIComponent(`to:${recipient}`)}`);
    for (const { ID } of found.messages) {
      if (ignore.has(ID)) {
        continue;
      }
      const message = await getJson<{ Text: string; To: { Address: string }[] }>(`/api/v1/message/${ID}`);
      if (!message.To.some((to) => to.Address.toLowerCase() === recipient.toLowerCase())) {
        continue;
      }
      const match = message.Text.match(linkPattern);
      if (match) {
        ignore.add(ID);
        return match[0];
      }
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
  throw new Error(`Aucun e-mail pour ${recipient} avec un lien ${linkPattern} après ${timeoutMs} ms`);
}

export const CONFIRM_LINK = /https?:\/\/\S+\/confirmer-email\?token=[\w-]+/;
export const RESET_LINK = /https?:\/\/\S+\/reinitialiser-mot-de-passe\?token=[\w-]+/;
