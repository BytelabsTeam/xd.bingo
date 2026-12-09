<?php

namespace Tests\Unit;

use App\Services\BotProduct\BotPreviewRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BotPreviewRegistryTest extends TestCase
{
    #[Test]
    public function it_reads_preview_ids_from_config_by_default(): void
    {
        config()->set('telegram.preview_chat_ids', ['103063134', '999']);

        $registry = new BotPreviewRegistry;

        $this->assertTrue($registry->isPreview('103063134'));
        $this->assertTrue($registry->isPreview('999'));
        $this->assertFalse($registry->isPreview('10'));
        $this->assertTrue($registry->hasPreviewUsers());
    }

    #[Test]
    public function it_normalises_ids_to_strings_and_deduplicates(): void
    {
        $registry = new BotPreviewRegistry([103063134, '103063134', 42]);

        $this->assertSame(['103063134', '42'], $registry->all());
    }

    #[Test]
    public function it_reports_empty_when_no_preview_users(): void
    {
        $registry = new BotPreviewRegistry([]);

        $this->assertFalse($registry->hasPreviewUsers());
        $this->assertFalse($registry->isPreview('103063134'));
    }

    #[Test]
    public function it_supports_two_preview_testers_from_comma_separated_config(): void
    {
        config()->set('telegram.preview_chat_ids', array_values(array_filter(array_map(
            trim(...),
            explode(',', '103063134,998877665'),
        ), static fn (string $id): bool => $id !== '')));

        $registry = new BotPreviewRegistry;

        $this->assertTrue($registry->isPreview('103063134'));
        $this->assertTrue($registry->isPreview('998877665'));
        $this->assertFalse($registry->isPreview('1'));
        $this->assertSame(['103063134', '998877665'], $registry->all());
    }
}
