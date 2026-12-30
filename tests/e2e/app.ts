/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { createHash, randomBytes } from 'node:crypto';
import type { Administration } from './joomla';
import { expect } from './joomla';

const ADMIN = '/administrator/index.php';

/** An AI app, which knows only the address that the user has entered. The user's browser is the only way in. */
export class App {
  private readonly verifier = randomBytes(32).toString('hex');
  private clientId = '';
  private key = '';

  constructor(
    private readonly address: string,
    private readonly callback: string,
  ) {}

  async start(name: string): Promise<string> {
    const answer = await fetch(this.address, { method: 'POST', body: '{}' });
    expect(answer.status).toBe(401);

    const client = await this.post(
      'oauth/register',
      JSON.stringify({ client_name: name, redirect_uris: [this.callback] }),
    );
    this.clientId = client.client_id as string;

    return `${this.url('oauth/authorize')}?${new URLSearchParams({
      response_type: 'code',
      client_id: this.clientId,
      redirect_uri: this.callback,
      code_challenge: createHash('sha256').update(this.verifier).digest('base64url'),
      code_challenge_method: 'S256',
    }).toString()}`;
  }

  async finish(code: string): Promise<void> {
    const keys = await this.post(
      'oauth/token',
      new URLSearchParams({
        grant_type: 'authorization_code',
        client_id: this.clientId,
        redirect_uri: this.callback,
        code_verifier: this.verifier,
        code,
      }),
    );
    this.key = keys.access_token as string;
  }

  /** The status of the answer, and what the tool returned. */
  async use(name: string, args: Record<string, unknown>): Promise<{ status: number; result: Record<string, unknown> }> {
    const body = { jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } };
    const answer = await fetch(this.address, {
      method: 'POST',
      headers: { Authorization: `Bearer ${this.key}`, Accept: 'application/json, text/event-stream' },
      body: JSON.stringify(body),
    });
    const { result } = (await answer.json()) as { result?: { content: { text: string }[] } };

    return { status: answer.status, result: JSON.parse(result?.content[0]?.text ?? '{}') as Record<string, unknown> };
  }

  private url(path: string): string {
    return this.address.replace(/mcp$/, path);
  }

  private async post(path: string, body: string | URLSearchParams): Promise<Record<string, unknown>> {
    return (await (await fetch(this.url(path), { method: 'POST', body })).json()) as Record<string, unknown>;
  }
}

export async function switchAiAccessOn(administration: Administration): Promise<void> {
  const { page } = administration;

  await page.goto(`${ADMIN}?option=com_config&view=component&component=com_sfpagebuilder`);
  await page.getByRole('tab', { name: 'AI access' }).click();
  await page.locator('#jform_ai_access1').check({ force: true });
  await administration.press(page.getByRole('button', { name: 'Save & Close' }));
  await expect(page.getByRole('heading', { name: 'SF Page Builder: Pages' })).toBeVisible();
}
