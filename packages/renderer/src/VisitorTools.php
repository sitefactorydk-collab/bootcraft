<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * What the website offers its visitors besides pages and menus: searching, logging in, and other languages. The CMS
 * knows how each of them works. TemplateChecker has the names.
 */
interface VisitorTools
{
    /**
     * @param string $name "search", "login" or "logout".
     *
     * @return SiteForm|null Null if this visitor cannot use it, for example "login" for somebody who is logged in.
     */
    public function form(string $name): ?SiteForm;

    /**
     * The languages of the website, each with the address of this page in it. Empty if there is only one.
     *
     * @return list<LanguageLink>
     */
    public function languages(): array;

    /**
     * The address of a page that belongs to logging in, not escaped. Empty if there is none for this visitor.
     */
    public function page(string $name): string;

    /**
     * The name of the visitor, not escaped. Empty if nobody is logged in.
     */
    public function user(): string;

    /**
     * A word that every CMS has in its own language files, such as "Password", in the language of the visitor. Not
     * escaped.
     */
    public function text(string $name): string;
}
