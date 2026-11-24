<?php

namespace Stm\Api;

use Kirby\Cms\Language;
use Kirby\Content\PlainTextStorage;
use Kirby\Content\VersionId;

class MixedStorage extends PlainTextStorage
{
    private array $virtual = [];

    public function readVirtual(VersionId $versionId, Language $language): array
    {
        return $this->virtual[$versionId->value()][$language->code()]
            ?? $this->virtual['latest'][$language->code()]
            ?? [];
    }

    public function writeVirtual(VersionId $versionId, Language $language, array $data): void
    {
        $this->virtual[$versionId->value()][$language->code()] = $data;
    }

    public function read(VersionId $versionId, Language $language): array
    {
        return array_replace(
            $this->readVirtual($versionId, $language),
            parent::read($versionId, $language)
        );
    }

    public function exists(VersionId $versionId, Language $language): bool
    {
        return parent::exists($versionId, $language)
            || ($versionId->is('latest') && $this->readVirtual($versionId, $language) !== []);
    }

    protected function write(VersionId $versionId, Language $language, array $fields): void
    {
        $virtual = $this->readVirtual($versionId, $language);
        // Persist page identity, including UUIDs from existing local pages.
        unset($virtual['uuid']);

        parent::write(
            $versionId,
            $language,
            array_diff_key($fields, $virtual)
        );
    }
}
