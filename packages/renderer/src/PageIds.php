<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * The ids that add-ons have used on one page.
 */
final class PageIds
{
    /** @var array<string, true> */
    private array $used = [];

    public function claim(string $wanted): string
    {
        $id = $wanted;

        for ($number = 2; isset($this->used["#$id"]); $number++) {
            $id = "$wanted-$number";
        }

        $this->used["#$id"] = true;

        return $id;
    }
}
