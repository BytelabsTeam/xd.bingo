<?php

namespace Tests\Unit;

use App\Support\PrimaryFacePolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrimaryFacePolicyTest extends TestCase
{
    #[Test]
    public function is_ready_trusts_explicit_boolean(): void
    {
        $this->assertTrue(PrimaryFacePolicy::isReady(true, []));
        $this->assertFalse(PrimaryFacePolicy::isReady(false, [
            ['is_primary' => true, 'face_detected' => true],
        ]));
    }

    #[Test]
    public function is_ready_infers_from_primary_row_when_flag_omitted(): void
    {
        $this->assertTrue(PrimaryFacePolicy::isReady(null, [
            ['is_primary' => true, 'face_detected' => true],
        ]));
        $this->assertTrue(PrimaryFacePolicy::isReady(null, [
            ['is_primary' => true, 'face_detected' => null],
        ]));
        $this->assertFalse(PrimaryFacePolicy::isReady(null, [
            ['is_primary' => true, 'face_detected' => false],
        ]));
        $this->assertFalse(PrimaryFacePolicy::isReady(null, [
            ['is_primary' => false, 'face_detected' => true],
        ]));
    }

    #[Test]
    public function is_social_gate_code_covers_current_and_deprecated(): void
    {
        $this->assertTrue(PrimaryFacePolicy::isSocialGateCode('profile.primary_face_required'));
        $this->assertTrue(PrimaryFacePolicy::isSocialGateCode('matching.photo_face_required'));
        $this->assertFalse(PrimaryFacePolicy::isSocialGateCode('plan.access_denied'));
    }
}
