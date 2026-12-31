<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Our own page templates to start with. Each one is a file in the folder "templates" with a title, a description and a
 * page in the normal page format. So older templates are migrated like any other page.
 */
final class Templates
{
    private const FOLDER = __DIR__ . '/../templates';

    /**
     * @return array<string, array{title: string, description: string, page: string}> Name => template, in the order of
     *                                                                                 their names. The page is JSON.
     */
    public static function all(): array
    {
        $templates = [];

        foreach (glob(self::FOLDER . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), false, 64, JSON_THROW_ON_ERROR);

            $templates[basename($file, '.json')] = [
                'title'       => $data->title,
                'description' => $data->description,
                'page'        => json_encode(
                    $data->page,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                ),
            ];
        }

        return $templates;
    }
}
