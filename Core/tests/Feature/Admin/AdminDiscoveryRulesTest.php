<?php

namespace Tests\Feature\Admin;

class AdminDiscoveryRulesTest extends AdminTestCase
{
    public function test_discovery_rules_admin_api_is_gone(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/discovery/rules')->assertNotFound();
        $this->getJson('/api/admin/discovery/rules/schema')->assertNotFound();
        $this->postJson('/api/admin/discovery/rules', [])->assertNotFound();
    }
}
