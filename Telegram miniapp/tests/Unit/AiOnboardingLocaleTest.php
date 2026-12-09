<?php

namespace Tests\Unit;

use App\Support\AiOnboardingLocale;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AiOnboardingLocaleTest extends TestCase
{
    #[Test]
    public function it_normalizes_english_variants(): void
    {
        $this->assertSame('en', AiOnboardingLocale::normalize('en'));
        $this->assertSame('en', AiOnboardingLocale::normalize('en-US'));
        $this->assertSame('en', AiOnboardingLocale::normalize('EN'));
    }

    #[Test]
    public function it_normalizes_persian_variants(): void
    {
        $this->assertSame('fa', AiOnboardingLocale::normalize('fa'));
        $this->assertSame('fa', AiOnboardingLocale::normalize('fa-IR'));
    }

    #[Test]
    public function it_defaults_to_persian_for_unknown_or_empty_locale(): void
    {
        $this->assertSame('fa', AiOnboardingLocale::normalize(''));
        $this->assertSame('fa', AiOnboardingLocale::normalize(null));
        $this->assertSame('fa', AiOnboardingLocale::normalize('de'));
        $this->assertSame('fa', AiOnboardingLocale::normalize('*/*'));
    }

    #[Test]
    public function it_resolves_locale_from_accept_language_header(): void
    {
        $request = Request::create('/', 'GET');
        $request->headers->set('Accept-Language', 'en-US,en;q=0.9');

        $this->assertSame('en', AiOnboardingLocale::resolveFromRequest($request));
    }

    #[Test]
    public function it_defaults_to_persian_when_header_missing(): void
    {
        $request = Request::create('/', 'GET');
        $request->headers->remove('Accept-Language');

        $this->assertSame('fa', AiOnboardingLocale::resolveFromRequest($request));
    }
}
