<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Enums;

/** The result of checking a short-lived web service token (App\Services\ServiceToken). */
enum ServiceTokenStatus
{
    case Valid;
    case Expired;
    case Invalid;
}
