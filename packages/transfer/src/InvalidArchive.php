<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

use RuntimeException;

/**
 * A file that cannot be imported. The code says why, so that a CMS can show its own translated text.
 */
final class InvalidArchive extends RuntimeException
{
    /** Not a ZIP file, or not one of the page builder. */
    public const NOT_AN_EXPORT = 'not_an_export';

    /** Made with a newer version of the page builder. */
    public const TOO_NEW = 'too_new';

    /** Something is in it that does not belong there, or something is missing. */
    public const DAMAGED = 'damaged';

    public const TOO_LARGE = 'too_large';

    /**
     * @param string $reason One of the constants.
     * @param string $detail For developers, in English. It can quote the file, so it has to be escaped.
     */
    public function __construct(public readonly string $reason, public readonly string $detail)
    {
        parent::__construct($detail);
    }
}
