<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Ai;

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Http\HttpFactory;
use Sitefactory\Bootcraft\Mcp\OAuth\AppDocuments;
use Sitefactory\Bootcraft\Mcp\OAuth\PublicAddress;
use Sitefactory\Bootcraft\Mcp\Refused;
use Throwable;

defined('_JEXEC') or die;

/**
 * Loads the description that an AI app publishes about itself.
 */
final class AppDocumentLoader implements AppDocuments
{
    /**
     * The limits below need cURL.
     */
    public static function isPossible(): bool
    {
        return function_exists('curl_init');
    }

    public function load(string $url): string
    {
        $domain = (string) parse_url($url, PHP_URL_HOST);

        try {
            $response = (new HttpFactory())->getHttp([
                'follow_location' => false,
                'transport.curl'  => $this->connection($domain) + [
                    CURLOPT_PROTOCOLS        => CURLPROTO_HTTPS,
                    CURLOPT_MAXFILESIZE      => self::MAX_SIZE,
                    CURLOPT_NOPROGRESS       => false,
                    // A server does not have to say the size first. Anything but 0 stops the download.
                    CURLOPT_XFERINFOFUNCTION => static fn (mixed $curl, int $size, int $loaded): int
                        => (int) ($loaded > self::MAX_SIZE),
                ],
            ], 'Curl')->get($url, ['Accept' => 'application/json'], self::MAX_TIME);
        } catch (Refused $e) {
            throw $e;
        } catch (Throwable $e) {
            // The details can tell something about the network, so they are for the administrator.
            Log::addLogger(['text_file' => 'com_bootcraft.php'], Log::ERROR, ['com_bootcraft']);
            Log::add("AI access: $url could not be loaded. {$e->getMessage()}", Log::ERROR, 'com_bootcraft');

            throw $this->refusal($domain);
        }

        if (
            $response->getStatusCode() !== 200
            || !preg_match('~^application/(?:[a-z0-9.+-]+\+)?json\b~i', $response->getHeaderLine('Content-Type'))
        ) {
            throw $this->refusal($domain);
        }

        return (string) $response->getBody();
    }

    /**
     * @return array<int, mixed> Options of cURL.
     */
    private function connection(string $domain): array
    {
        $app = Factory::getApplication();

        // The proxy looks for the domain itself and decides what it allows.
        if ($app->get('proxy_enable')) {
            $user = (string) $app->get('proxy_user', '');

            return [CURLOPT_PROXY => $app->get('proxy_host') . ':' . $app->get('proxy_port')]
                + ($user === '' ? [] : [CURLOPT_PROXYUSERPWD => $user . ':' . $app->get('proxy_pass')]);
        }

        $ips = array_merge(
            gethostbynamel($domain) ?: [],
            array_column(@dns_get_record($domain, DNS_AAAA) ?: [], 'ipv6')
        );

        foreach ($ips as $ip) {
            if (!PublicAddress::is($ip)) {
                throw new Refused("$domain leads to an address inside a network, so it was not opened.");
            }
        }

        if ($ips === []) {
            throw $this->refusal($domain);
        }

        // Exactly these are used. Otherwise, the answer could be another one a moment later.
        return [CURLOPT_PROXY => '', CURLOPT_RESOLVE => ["$domain:443:" . implode(',', array_map(
            static fn (string $ip): string => str_contains($ip, ':') ? "[$ip]" : $ip,
            $ips
        ))]];
    }

    private function refusal(string $domain): Refused
    {
        return new Refused(
            "This website could not load the description of the app from $domain. If it may not open connections to "
            . 'other websites, an administrator can switch off "Load Descriptions of Apps" in the options, under AI '
            . 'access. Then connect the app again.'
        );
    }
}
