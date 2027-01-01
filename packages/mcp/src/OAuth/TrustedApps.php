<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Mcp\OAuth;

use Sitefactory\Bootcraft\Mcp\Refused;

/**
 * Apps whose id is the address of a description that they publish themselves ("Client ID Metadata Document").
 *
 * The website has to load that address. So only domains on a list are allowed, and only while a user with the
 * permission is asked whether the app may connect.
 */
final class TrustedApps
{
    /** The providers that we know: OpenAI, Anthropic, Microsoft and Zed. */
    public const DOMAINS = ['chatgpt.com', 'claude.ai', 'claude.com', 'vscode.dev', 'zed.dev'];

    private const MAX_LENGTH = 500;

    /**
     * @param string[] $domains What readDomains() gives. Without any, this way to connect is switched off.
     */
    public function __construct(private readonly AppDocuments $documents, private readonly array $domains)
    {
    }

    /**
     * Reads the list that an administrator has written. What is not a domain is left out.
     *
     * @return string[]
     */
    public static function readDomains(string $text): array
    {
        $domains = [];

        foreach (preg_split('/[\s,;]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $domain) {
            // People copy whole addresses.
            $domain = (string) preg_replace('~^https?://([^/]*).*$~D', '$1', $domain);

            // The last part needs a letter, so that no number of a computer gets through.
            if (
                strlen($domain) <= 253
                && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*$/D', $domain)
            ) {
                $domains[$domain] = $domain;
            }
        }

        return array_values($domains);
    }

    /**
     * Whether an id is an address at all. Ids that we have given to apps never look like this.
     */
    public static function isAddress(string $id): bool
    {
        return str_starts_with(strtolower($id), 'https:') || str_starts_with(strtolower($id), 'http:');
    }

    public function areAccepted(): bool
    {
        return $this->domains !== [];
    }

    /**
     * Checks the address without loading it.
     *
     * @throws Refused
     */
    public function check(string $id): void
    {
        // No user, port, query or fragment, and only plain characters, so that there is one way to read it.
        if (
            strlen($id) > self::MAX_LENGTH
            || !preg_match('~^https://([a-z0-9.-]+)((?:/[a-zA-Z0-9._\~@+-]+)+)$~D', $id, $match)
            || preg_match('~/\.{1,2}(?:/|$)~D', $match[2])
        ) {
            throw new Refused('The address that the app uses as its id (client_id) is not allowed.');
        }

        if (!in_array($match[1], $this->domains, true)) {
            throw new Refused(
                "This website does not accept apps from $match[1]. If you trust it, an administrator can add it "
                . 'to the list in the options, under AI access.'
            );
        }
    }

    /**
     * @throws Refused
     */
    public function load(string $id): Client
    {
        $this->check($id);

        return Client::fromDocument($id, $this->documents->load($id));
    }
}
