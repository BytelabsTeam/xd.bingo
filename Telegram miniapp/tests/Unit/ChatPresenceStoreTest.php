<?php

namespace Tests\Unit;

use App\Services\MiniApp\Chat\ChatPresenceStore;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChatPresenceStoreTest extends TestCase
{
    private ChatPresenceStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new ChatPresenceStore;
        Cache::flush();
    }

    #[Test]
    public function it_records_and_detects_viewing_session(): void
    {
        $this->store->touch('user-1', 42);

        $this->assertTrue($this->store->isViewing('user-1', 42));
        $this->assertFalse($this->store->isViewing('user-1', 99));
        $this->assertFalse($this->store->isViewing('user-2', 42));
    }

    #[Test]
    public function it_clears_viewing_session(): void
    {
        $this->store->touch('user-1', 42);
        $this->store->clear('user-1');

        $this->assertFalse($this->store->isViewing('user-1', 42));
    }

    #[Test]
    public function it_updates_session_on_touch(): void
    {
        $this->store->touch('user-1', 10);
        $this->store->touch('user-1', 20);

        $this->assertFalse($this->store->isViewing('user-1', 10));
        $this->assertTrue($this->store->isViewing('user-1', 20));
    }

    #[Test]
    public function it_returns_false_for_invalid_session_id(): void
    {
        $this->store->touch('user-1', 42);

        $this->assertFalse($this->store->isViewing('user-1', 0));
    }
}
