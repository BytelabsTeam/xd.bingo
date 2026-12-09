<?php

namespace Tests\Unit\Support;

use App\Support\RealtimeClientEventName;
use PHPUnit\Framework\TestCase;

class RealtimeClientEventNameTest extends TestCase
{
    public function test_normalizes_legacy_double_client_prefix(): void
    {
        $this->assertSame(
            'client-send-message',
            RealtimeClientEventName::normalize('client-client-send-message'),
        );
    }

    public function test_leaves_correct_echo_wire_event_unchanged(): void
    {
        $this->assertSame(
            'client-send-message',
            RealtimeClientEventName::normalize('client-send-message'),
        );
    }
}
