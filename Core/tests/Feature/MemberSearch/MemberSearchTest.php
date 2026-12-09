<?php

namespace Tests\Feature\MemberSearch;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_search_routes_are_removed(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/member-search/meta')->assertNotFound();
        $this->postJson('/api/member-search/run', ['online' => true])->assertNotFound();
        $this->getJson('/api/member-search/results')->assertNotFound();
    }
}
