<?php

namespace App\DTO\FaceDetection;

readonly class FaceDetectionResult
{
    public function __construct(
        public bool $faceDetected,
        public int $faceCount = 0,
    ) {}
}
