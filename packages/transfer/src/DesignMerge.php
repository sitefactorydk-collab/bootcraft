<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Elements\InvalidPage;

/**
 * Brings the global colours and fonts of a file together with those of the website. Those of the website never change
 * and never disappear. New ones are only added.
 */
final class DesignMerge
{
    private const MAX_ID = 40;

    private const MAX_TITLE = 60;

    /**
     * @param Design                               $design What the website has afterwards.
     * @param array<string, array<string, string>> $ids    "colors" and "fonts": id in the file => id on the website.
     *                                                     Empty if the element should have none.
     * @param string[]                             $added  The names of new colours and fonts, or of those that are
     *                                                     missing if nothing may be added.
     */
    private function __construct(
        public readonly Design $design,
        private readonly array $ids,
        public readonly array $added
    ) {
    }

    /**
     * @param bool $keepsLook True: everything looks as on the original website. What is missing or different here is
     *                        added. False: whatever has the same id or the same name here is used.
     * @param bool $mayAdd    False: nothing is added. Elements then lose the colours and fonts that are missing.
     *
     * @throws InvalidPage If the website would have more colours or fonts than it may.
     */
    public static function of(Design $site, Design $file, bool $keepsLook, bool $mayAdd = true): self
    {
        $result = $site->toArray();
        $ids    = ['colors' => [], 'fonts' => []];
        $added  = [];

        foreach ($file->toArray() as $kind => $entries) {
            foreach ($entries as $entry) {
                $same = self::counterpart($result[$kind], $entry, $keepsLook);

                if ($same === null && !$mayAdd) {
                    $same    = '';
                    $added[] = $entry['title'];
                } elseif ($same === null) {
                    $new             = ['id' => self::freeId($result[$kind], $entry['id'])] + $entry;
                    $new['title']    = self::freeTitle($result[$kind], $entry['title']);
                    $same            = $new['id'];
                    $result[$kind][] = $new;
                    $added[]         = $new['title'];
                }

                $ids[$kind][$entry['id']] = $same;
            }
        }

        $design = $added === [] || !$mayAdd ? $site : Design::fromJson(json_encode($result, JSON_THROW_ON_ERROR));

        return new self($design, $ids, $added);
    }

    /**
     * For References::replace().
     *
     * @param string $kind References::COLOR or References::FONT.
     */
    public function idOf(string $kind, string $id): string
    {
        // What is not in the file did not exist on the original website either, so nobody has seen it there.
        return $this->ids[$kind === References::COLOR ? 'colors' : 'fonts'][$id] ?? '';
    }

    /**
     * @param list<array<string, string>> $entries
     * @param array<string, string>       $wanted
     */
    private static function counterpart(array $entries, array $wanted, bool $keepsLook): ?string
    {
        $byTitle = null;

        foreach ($entries as $entry) {
            $isSameLook = self::look($entry) === self::look($wanted);

            if ($entry['id'] === $wanted['id'] && ($isSameLook || !$keepsLook)) {
                return $entry['id'];
            }

            if ($isSameLook && $keepsLook) {
                $byTitle ??= $entry['id'];
            } elseif (!$keepsLook && mb_strtolower($entry['title']) === mb_strtolower($wanted['title'])) {
                $byTitle ??= $entry['id'];
            }
        }

        return $byTitle;
    }

    /**
     * @param array<string, string> $entry
     *
     * @return array<string, string>
     */
    private static function look(array $entry): array
    {
        unset($entry['id'], $entry['title']);
        ksort($entry);

        return array_map(static fn (string $value): string => mb_strtolower(trim($value)), $entry);
    }

    /**
     * @param list<array<string, string>> $entries
     */
    private static function freeId(array $entries, string $id): string
    {
        $used = array_column($entries, 'id');
        $free = $id;

        for ($number = 2; in_array($free, $used, true); $number++) {
            $free = substr($id, 0, self::MAX_ID - strlen("-$number")) . "-$number";
        }

        return $free;
    }

    /**
     * @param list<array<string, string>> $entries
     */
    private static function freeTitle(array $entries, string $title): string
    {
        $used = array_map(mb_strtolower(...), array_column($entries, 'title'));
        $free = $title;

        for ($number = 2; in_array(mb_strtolower($free), $used, true); $number++) {
            $free = mb_substr($title, 0, self::MAX_TITLE - strlen(" $number")) . " $number";
        }

        return $free;
    }
}
