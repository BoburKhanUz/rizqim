<?php

namespace App\Domain\Agents\Enums;

/** The office's two lists of places. */
enum AgentQueue: string
{
    /** Sent by an agent, to be checked */
    case CHECK = 'check';
    /** Not open yet, and whoever holds it is blocked */
    case UNASSIGNED = 'unassigned';
}
