<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Mcp;

use Sitefactory\SFPageBuilder\Elements\CustomElement;
use Sitefactory\SFPageBuilder\Mcp\ElementRecord;
use Sitefactory\SFPageBuilder\Mcp\ElementStore;
use Sitefactory\SFPageBuilder\Mcp\Refused;

/**
 * Custom elements that exist only during a test. approve() stands for the user.
 */
final class MemoryElements implements ElementStore
{
    /** @var array<string, ElementRecord> */
    public array $records = [];

    public bool $mayUseScripts = false;

    public function all(): array
    {
        return array_values($this->records);
    }

    public function get(string $type): ?ElementRecord
    {
        return $this->records[$type] ?? null;
    }

    public function saveDraft(CustomElement $element, ?string $revision): ElementRecord
    {
        $approved = $this->get($element->definition->type)?->approved;

        if (ElementRecord::hasNewScript($element, $approved) && !$this->mayUseScripts) {
            throw new Refused('This user may not use JavaScript.');
        }

        return $this->put($element->definition->type, $approved, $element);
    }

    public function removeDraft(string $type, string $revision): void
    {
        if ($this->records[$type]->approved === null) {
            unset($this->records[$type]);
        } else {
            $this->put($type, $this->records[$type]->approved, null);
        }
    }

    public function approve(string $type): CustomElement
    {
        $approved = $this->records[$type]->newest();
        $this->put($type, $approved, null);

        return $approved;
    }

    private function put(string $type, ?CustomElement $approved, ?CustomElement $draft): ElementRecord
    {
        return $this->records[$type] = new ElementRecord(
            $type,
            $approved,
            $draft,
            '2026-12-30T12:00:00+00:00',
            0,
            'https://example.com/review'
        );
    }
}
