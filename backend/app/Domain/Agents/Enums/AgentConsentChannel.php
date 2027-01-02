<?php

namespace App\Domain\Agents\Enums;

/** How the agent asks for the code to be sent: what was chosen in the end is never told to them. */
enum AgentConsentChannel: string
{
    case AUTO = 'auto';
    case SMS = 'sms';
}
