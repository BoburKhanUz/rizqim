<?php

namespace App\Domain\Agents\Enums;

/** Why a place is on the "Bugun" page; the page lists them in this order, then by due date. */
enum AgentTodayWhy: string
{
    case APPROVED = 'approved';
    case RETURNED = 'returned';
    case LEAD = 'lead';
    case DRAFT = 'draft';
}
