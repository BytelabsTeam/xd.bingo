<?php

namespace App\DTO\FaceDetection;

readonly class FaceDetectionInspection
{
    public const ERROR_TIMEOUT = 'timeout';

    public const ERROR_DETECTOR_UNAVAILABLE = 'detector_unavailable';

    public function __construct(
        public bool $faceDetected,
        public int $faceCount = 0,
        public ?string $error = null,
    ) {}

    public function toResult(): FaceDetectionResult
    {
        return new FaceDetectionResult(
            faceDetected: $this->faceDetected,
            faceCount: $this->faceCount,
        );
    }
}
