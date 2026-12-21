<?php

namespace App\Domain\Analytics\Attribution;

use App\Domain\Analytics\StartKind;

/**
 * T3 step 4: a campaign or store link resolved against the database: the campaign's id and/or the store it leads to.
 * Only a live campaign and an active store resolve at all, so `storeUuid` (what the Mini App navigates to) is set
 * whenever `storeId` (what the attribution keeps) is.
 */
final class Touch
{
    public function __construct(
        public readonly StartKind $kind,
        public readonly ?int $campaignId,
        public readonly ?int $storeId,
        public readonly ?string $storeUuid,
    ) {}
}
