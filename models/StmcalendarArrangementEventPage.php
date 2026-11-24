<?php

use Kirby\Cms\Page;
use Kirby\Cms\Languages;
use Kirby\Content\VersionId;
use Stm\Api\MixedStorage;

class StmcalendarArrangementEventPage extends Page
{
    public function __construct(array $props = [])
    {
        parent::__construct($props);
        $this->initializeVirtualContent();
    }

    public function clone(array $props = []): static
    {
        $clone = parent::clone($props);
        // Kirby replaces the storage instance after constructing a clone.
        $clone->initializeVirtualContent();
        return $clone;
    }

    private function initializeVirtualContent(): void
    {
        $this->changeStorage(MixedStorage::class);
        $virtual = $this->propertyData['virtualContent'] ?? [];
        if ($virtual === []) {
            return;
        }

        // Unsaved events need a stable UUID without creating a content folder.
        $virtual['uuid'] = 'eventim-' . hash('sha256', $this->id());

        foreach (Languages::ensure() as $language) {
            $this->storage()->writeVirtual(VersionId::latest(), $language, $virtual);
        }
    }
}
