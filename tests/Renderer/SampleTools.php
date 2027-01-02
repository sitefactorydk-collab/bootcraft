<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use Sitefactory\Bootcraft\Elements\TemplateChecker;
use Sitefactory\Bootcraft\Renderer\LanguageLink;
use Sitefactory\Bootcraft\Renderer\SiteForm;
use Sitefactory\Bootcraft\Renderer\VisitorTools;

/**
 * A website with a search, a login and three languages. Every text holds something that must be escaped.
 */
final class SampleTools implements VisitorTools
{
    /**
     * @param list<string> $without What this website does not have: a form, a page, "languages" or "remember".
     */
    public function __construct(private readonly string $user = '', private readonly array $without = [])
    {
    }

    public function form(string $name): ?SiteForm
    {
        $isThere = match ($name) {
            'login'  => $this->user === '',
            'logout' => $this->user !== '',
            default  => true,
        };

        if (!$isThere || in_array($name, $this->without, true)) {
            return null;
        }

        return match ($name) {
            'search' => new SiteForm('/find?a=1&b=2', false, ['query' => 'q'], ['option' => 'find', 'x"y' => '<b>']),
            'login'  => new SiteForm('/in', true, array_diff_key(
                ['username' => 'user', 'password' => 'pass', 'remember' => 'stay'],
                array_flip($this->without)
            ), [str_repeat('0a', 16) => '1']),
            'logout' => new SiteForm('/out', true, [], [str_repeat('0a', 16) => '1']),
        };
    }

    public function languages(): array
    {
        return in_array('languages', $this->without, true) ? [] : [
            new LanguageLink('English & <b>', 'EN', 'en-GB', '/en/a?b=1&c=2', isCurrent: true),
            new LanguageLink('Dansk', 'DA', 'da-DK', '/da/'),
            new LanguageLink('العربية', 'AR', 'ar-AA', 'javascript:x()', isRtl: true),
        ];
    }

    public function page(string $name): string
    {
        return $this->user !== '' || in_array($name, $this->without, true) ? '' : "/users/$name?a=1&b=2";
    }

    public function user(): string
    {
        return $this->user;
    }

    public function text(string $name): string
    {
        return "The & <i>$name</i>";
    }

    /**
     * As the editor gets it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $forms = array_filter(array_map($this->form(...), array_combine(
            array_keys(TemplateChecker::FORMS),
            array_keys(TemplateChecker::FORMS)
        )));
        $pages = array_combine(TemplateChecker::PAGES, TemplateChecker::PAGES);
        $texts = array_combine(TemplateChecker::TEXTS, TemplateChecker::TEXTS);

        return [
            'forms'     => array_map(static fn (SiteForm $form): array => $form->toArray(), $forms),
            'languages' => array_map(static fn (LanguageLink $one): array => $one->toArray(), $this->languages()),
            'pages'     => array_map($this->page(...), $pages),
            'texts'     => array_map($this->text(...), $texts),
        ];
    }
}
