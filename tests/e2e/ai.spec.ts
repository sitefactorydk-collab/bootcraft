/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { createHash, randomBytes } from 'node:crypto';
import { Editor, expect, outlineOf, test } from './joomla';

const ADMIN = '/administrator/index.php';

/** An AI app, which knows only the address that the user has entered. The user's browser is the only way in. */
class App {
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

test('connect an AI app, open its page in the editor, and withdraw access', async ({ administration, page }) => {
  const { browserName } = test.info().project.use as { browserName?: string };
  const name = `App ${String(browserName)} ${String(Date.now())}`;
  let app: App;

  await test.step('switch AI access on', async () => {
    await page.goto(`${ADMIN}?option=com_config&view=component&component=com_sfpagebuilder`);
    await page.getByRole('tab', { name: 'AI access' }).click();
    await page.locator('#jform_ai_access1').check({ force: true });
    await administration.press(page.getByRole('button', { name: 'Save & Close' }));
    await expect(page.getByRole('heading', { name: 'SF Page Builder: Pages' })).toBeVisible();
    await administration.press(page.getByRole('link', { name: 'AI access' }));
    await expect(page.getByRole('heading', { name: 'SF Page Builder: AI access' })).toBeVisible();
  });

  await test.step('answer the question of the app', async () => {
    const address = await page.getByLabel('Address for the AI app').inputValue();
    const callback = new URL('/callback', page.url()).href;
    await page.route('**/callback?*', (route) => route.fulfill({ body: 'Back in the app' }));

    app = new App(address, callback);
    await page.goto(await app.start(name));
    await expect(page.getByRole('heading', { name: `Allow "${name}" to work with your pages?` })).toBeVisible();
    await expect(page.getByRole('radio', { name: 'Read, create and change unpublished pages' })).toBeChecked();
    await page.getByRole('button', { name: 'Allow', exact: true }).press('Enter');
    await expect(page.getByText('Back in the app')).toBeVisible();
    await app.finish(new URL(page.url()).searchParams.get('code') ?? '');
  });

  await test.step('open and save the page that the app has made', async () => {
    const { result } = await app.use('create_page', {
      title: name,
      elements: [
        {
          type: 'section',
          children: [
            { type: 'heading', props: { text: 'Written by AI', level: 1 } },
            { type: 'row', children: [{ type: 'column', children: [{ type: 'button', props: { label: 'Go' } }] }] },
          ],
        },
      ],
    });
    expect(result.status).toBe('unpublished');

    await page.goto(result.editorUrl as string);
    const editor = new Editor(page);
    await editor.isReady();
    await expect(editor.canvas.getByRole('heading', { level: 1, name: 'Written by AI' })).toBeVisible();

    const saved = await editor.save();
    expect(saved.root.map(outlineOf)).toEqual([{ section: ['heading', { row: [{ column: ['button'] }] }] }]);
    expect(saved.root).toEqual(result.elements);
    await editor.close();
  });

  await test.step('withdraw access', async () => {
    await page.goto(`${ADMIN}?option=com_sfpagebuilder&view=ai`);
    await page.getByRole('button', { name: `Withdraw access: ${name}` }).click();
    await expect(page.getByText('The app has no access any more.')).toBeVisible();
    await expect(page.getByRole('rowheader', { name })).toHaveCount(0);
    expect((await app.use('list_pages', {})).status).toBe(401);
  });
});
