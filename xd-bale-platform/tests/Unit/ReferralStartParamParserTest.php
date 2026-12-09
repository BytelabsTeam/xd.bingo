<?php

namespace Tests\Unit;

use App\Support\ReferralStartParamParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReferralStartParamParserTest extends TestCase
{
    #[Test]
    public function it_parses_ref_prefixed_start_param(): void
    {
        $this->assertSame('ABC123', ReferralStartParamParser::parse('ref_abc123'));
    }

    #[Test]
    public function it_returns_null_for_non_referral_start_param(): void
    {
        $this->assertNull(ReferralStartParamParser::parse('wallet'));
        $this->assertNull(ReferralStartParamParser::parse('profile-42'));
        $this->assertNull(ReferralStartParamParser::parse(''));
    }

    #[Test]
    public function it_rejects_overlong_codes(): void
    {
        $this->assertNull(ReferralStartParamParser::parse('ref_'.str_repeat('A', 17)));
    }

    #[Test]
    public function it_parses_from_init_data_query_string(): void
    {
        $initData = 'user=%7B%22id%22%3A1%7D&start_param=ref_XYZ9';

        $this->assertSame('XYZ9', ReferralStartParamParser::parseFromInitData($initData));
    }
}
