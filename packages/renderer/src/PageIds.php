<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * The ids that add-ons have used on one page.
 */
final class PageIds
{
    /** @var array<string, true> */
    private array $used = [];

    /**
     * @param string $prefix Goes in front of every id, see Page::withIdPrefix().
     */
    public function __construct(private readonly string $prefix = '')
    {
    }

    public function claim(string $wanted): string
    {
        $wanted = $this->prefix . $wanted;
        $id     = $wanted;

        for ($number = 2; isset($this->used["#$id"]); $number++) {
            $id = "$wanted-$number";
        }

        $this->used["#$id"] = true;

        return $id;
    }
}
