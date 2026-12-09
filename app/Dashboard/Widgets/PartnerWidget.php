<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Services\PartnerDirectoryService;

/**
 * Feature 8 – partner services and the blocks missing a core service.
 */
class PartnerWidget extends AbstractWidget
{
    public function __construct(private readonly PartnerDirectoryService $directory) {}

    public function order(): int
    {
        return 62;
    }

    public function cards(): array
    {
        return [
            ['Partner services', PartnerService::active()->count(), route('partners.services.index'), Partner::active()->count().' active partner(s)'],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.partners';
    }

    public function data(): array
    {
        return ['gaps' => $this->directory->gaps()->take(6)];
    }
}
