<?php

namespace App\Support;

final class MemberRequestAttributes
{
    public const PERSONAL_ACCESS_TOKEN = 'nahsenas.personal_access_token';

    /** Set on synthetic requests invoked from Reverb client-member-rpc. */
    public const REALTIME_RPC = 'nahsenas.realtime_rpc';
}
