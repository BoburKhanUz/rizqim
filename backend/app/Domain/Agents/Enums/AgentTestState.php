<?php

namespace App\Domain\Agents\Enums;

enum AgentTestState: string
{
    case NONE = 'none';
    case WAITING = 'waiting';
    case PASSED = 'passed';
    /** Nobody accepted it in time, or the staff refused it: another one may be sent */
    case NOT_ACCEPTED = 'not_accepted';
}
