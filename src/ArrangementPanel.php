<?php

namespace Stm\Api;

use Kirby\Panel\Page;
use StmcalendarArrangementPage;

class ArrangementPanel extends Page
{
    public function __construct(private readonly StmcalendarArrangementPage $arrangement)
    {
        parent::__construct($arrangement);
    }

    public function versions(): array
    {
        $references = $this->arrangement->theasoftPanelValues();
        return array_map(
            static fn (array $content): array => array_replace($content, $references),
            parent::versions()
        );
    }
}
