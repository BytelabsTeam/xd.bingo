<?php

namespace Tests\Unit;

use App\Services\Support\SupportAdminRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupportAdminRegistryTest extends TestCase
{
    #[Test]
    public function it_reads_admin_ids_from_config_by_default(): void
    {
        config()->set('telegram.support.admin_chat_ids', ['111', '222']);

        $registry = new SupportAdminRegistry;

        $this->assertTrue($registry->isAdmin('111'));
        $this->assertTrue($registry->isAdmin('222'));
        $this->assertFalse($registry->isAdmin('333'));
        $this->assertTrue($registry->hasAdmins());
    }

    #[Test]
    public function it_normalises_ids_to_strings_and_deduplicates(): void
    {
        $registry = new SupportAdminRegistry([111, '111', 222]);

        $this->assertSame(['111', '222'], $registry->all());
    }

    #[Test]
    public function it_reports_no_admins_when_empty(): void
    {
        $registry = new SupportAdminRegistry([]);

        $this->assertFalse($registry->hasAdmins());
        $this->assertFalse($registry->isAdmin('111'));
    }
}
