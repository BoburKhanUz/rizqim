<?php

namespace App\Domain\Agents\Enums;

/** How far the pay for opening a place is, as its agent is told. Never stored. */
enum AgentOpeningState: string
{
    /** The office has not typed what an opening is worth, or what it takes */
    case UNSET = 'unset';
    /** The day of the opening is covered by no contract */
    case NO_CONTRACT = 'no_contract';
    /** Customers are still counted */
    case COUNTING = 'counting';
    case EARNED = 'earned';
    /** The days are over and there were too few customers */
    case MISSED = 'missed';
    /** The office opened it by hand, the owner's consent was not taken by the agent */
    case OFFICE = 'office';
    /** Another agent opened it: the opening is theirs, the orders are this agent's */
    case OTHER_AGENT = 'other_agent';
}
