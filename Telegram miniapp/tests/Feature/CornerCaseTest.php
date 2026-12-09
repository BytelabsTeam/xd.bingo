<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CornerCaseTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function empty_core_webhook_payload_returns_unprocessable(): void
    {
        $this->postJson('/webhook', [])->assertStatus(422);
    }
}
