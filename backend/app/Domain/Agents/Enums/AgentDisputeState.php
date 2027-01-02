<?php

namespace App\Domain\Agents\Enums;

/** Never stored: whether the office has answered (agent_disputes.answered_at). */
enum AgentDisputeState: string
{
    case OPEN = 'open';
    case ANSWERED = 'answered';
}
