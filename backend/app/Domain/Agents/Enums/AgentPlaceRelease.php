<?php

namespace App\Domain\Agents\Enums;

/** Why a place is no agent's any more (agent_places.release_reason). */
enum AgentPlaceRelease: string
{
    /** The agent gave it up */
    case GIVEN_UP = 'given_up';
    /** The reservation ran out */
    case EXPIRED = 'expired';
    /** "Bu men emasman": the owner says it was not them */
    case DENIED = 'denied';
    /** The office refused the application for good */
    case REJECTED = 'rejected';
    /** The office took it back */
    case OFFICE = 'office';
}
