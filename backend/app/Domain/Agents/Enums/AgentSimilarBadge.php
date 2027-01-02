<?php

namespace App\Domain\Agents\Enums;

/** What an agent is told about a restaurant like the one they type: no agent, phone or id. */
enum AgentSimilarBadge: string
{
    /** Reserved by another agent, or being checked */
    case RESERVED = 'band';
    /** A restaurant of RIZQIM already */
    case CONNECTED = 'ulangan';
}
