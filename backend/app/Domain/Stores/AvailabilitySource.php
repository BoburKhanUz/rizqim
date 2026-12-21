<?php

namespace App\Domain\Stores;

/**
 * Who caused a row of the availability journal: the restaurant (`owner`), a RIZQIM team member (`admin`), the debt
 * lock (`credit_lock`: the store entered or left `payment_required`), any other change nobody signed and a correction
 * of the daily reconcile (`system`), the state found when the journal started or the store / branch was created
 * (`baseline`), or a store that has never been available yet (`onboarding`: created in moderation, or found pending /
 * under review / rejected when the journal started). An `onboarding` row is nobody's downtime: AvailabilityReport
 * counts such a store from its first `resumed` row.
 */
enum AvailabilitySource: string
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case CREDIT_LOCK = 'credit_lock';
    case SYSTEM = 'system';
    case BASELINE = 'baseline';
    case ONBOARDING = 'onboarding';
}
