<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A kind of setting: which values are valid, and how it is described in JSON Schema.
 */
interface SettingType
{
    /**
     * Editor controls that can edit this kind of setting. The first one is the default.
     *
     * @return non-empty-list<string>
     */
    public function controls(): array;

    /**
     * @return string[] What is wrong with the value; empty when it is valid.
     */
    public function problems(mixed $value): array;

    /**
     * Completes a valid value, so that saved pages do not depend on later defaults.
     */
    public function normalise(mixed $value): mixed;

    /**
     * A "description" in it is added to the description of the setting.
     *
     * @return array<string, mixed>
     */
    public function jsonSchema(): array;
}
