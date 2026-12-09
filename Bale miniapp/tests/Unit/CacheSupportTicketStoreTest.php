<?php

namespace Tests\Unit;

use App\DTO\Support\SupportTicket;
use App\Services\Support\CacheSupportTicketStore;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CacheSupportTicketStoreTest extends TestCase
{
    private CacheSupportTicketStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->store = new CacheSupportTicketStore(Cache::store());
    }

    #[Test]
    public function it_tracks_user_awaiting_state(): void
    {
        $this->assertFalse($this->store->isUserAwaiting('55'));

        $this->store->markUserAwaiting('55');
        $this->assertTrue($this->store->isUserAwaiting('55'));

        $this->store->clearUserAwaiting('55');
        $this->assertFalse($this->store->isUserAwaiting('55'));
    }

    #[Test]
    public function it_round_trips_tickets_including_admin_messages(): void
    {
        $ticket = new SupportTicket(
            id: 'abc123',
            userExternalId: '55',
            userName: 'Ali',
            message: 'سلام',
            adminText: 'ticket body',
            adminMessages: [
                ['chat_id' => '111', 'message_id' => 5],
                ['chat_id' => '222', 'message_id' => 6],
            ],
        );

        $this->store->putTicket($ticket);
        $loaded = $this->store->findTicket('abc123');

        $this->assertNotNull($loaded);
        $this->assertSame('55', $loaded->userExternalId);
        $this->assertSame('Ali', $loaded->userName);
        $this->assertFalse($loaded->resolved);
        $this->assertCount(2, $loaded->adminMessages);
        $this->assertSame(6, $loaded->adminMessages[1]['message_id']);
    }

    #[Test]
    public function it_returns_null_for_unknown_ticket(): void
    {
        $this->assertNull($this->store->findTicket('missing'));
    }

    #[Test]
    public function it_tracks_admin_replying_target(): void
    {
        $this->assertNull($this->store->getAdminReplyingTicketId('111'));

        $this->store->setAdminReplying('111', 'abc123');
        $this->assertSame('abc123', $this->store->getAdminReplyingTicketId('111'));

        $this->store->clearAdminReplying('111');
        $this->assertNull($this->store->getAdminReplyingTicketId('111'));
    }

    #[Test]
    public function it_persists_resolved_flag_after_update(): void
    {
        $ticket = new SupportTicket('abc', '55', 'Ali', 'msg', 'body');
        $this->store->putTicket($ticket);
        $this->store->putTicket($ticket->resolvedByAdmin('Admin'));

        $loaded = $this->store->findTicket('abc');
        $this->assertTrue($loaded->resolved);
        $this->assertSame('Admin', $loaded->resolvedBy);
    }

    #[Test]
    public function it_round_trips_user_support_session_id(): void
    {
        $this->assertNull($this->store->getUserSessionId('55'));

        $this->store->putUserSessionId('55', 42);
        $this->assertSame(42, $this->store->getUserSessionId('55'));
    }
}
