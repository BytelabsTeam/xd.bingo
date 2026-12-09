<?php

namespace App\Services\FaceDetection;

use App\DTO\FaceDetection\FaceDetectionInspection;
use App\DTO\FaceDetection\FaceDetectionResult;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FaceDetectorClient
{
    private const MESSAGE_FA = 'چهره در این عکس پیدا نشد. عکس واضح‌تری بفرست.';

    private const MESSAGE_EN = 'No face found. Send a clearer photo.';

    public function detectUploadedFile(UploadedFile $file): FaceDetectionResult
    {
        $inspection = $this->inspectUploadedFile($file);
        if ($inspection->error !== null) {
            $this->throwNoFace();
        }

        return $inspection->toResult();
    }

    public function detectBytes(string $contents, string $filename = 'photo.jpg', string $mime = 'image/jpeg'): FaceDetectionResult
    {
        $inspection = $this->inspectBytes($contents, $filename, $mime);
        if ($inspection->error !== null) {
            $this->throwNoFace();
        }

        return $inspection->toResult();
    }

    public function detectAbsolutePath(string $absolutePath): FaceDetectionResult
    {
        $inspection = $this->inspectAbsolutePath($absolutePath);
        if ($inspection->error !== null) {
            $this->throwNoFace();
        }

        return $inspection->toResult();
    }

    /**
     * Soft face check — never throws for sidecar/timeout; returns error codes instead.
     */
    public function inspectUploadedFile(UploadedFile $file): FaceDetectionInspection
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            return new FaceDetectionInspection(faceDetected: false, faceCount: 0);
        }

        $contents = (string) file_get_contents($realPath);
        $filename = $file->getClientOriginalName() ?: 'photo.jpg';
        $mime = (string) ($file->getMimeType() ?: 'image/jpeg');

        return $this->inspectBytes($contents, $filename, $mime);
    }

    public function inspectBytes(string $contents, string $filename = 'photo.jpg', string $mime = 'image/jpeg'): FaceDetectionInspection
    {
        if ($contents === '') {
            return new FaceDetectionInspection(faceDetected: false, faceCount: 0);
        }

        $baseUrl = rtrim((string) config('nahsenas.face_detector.url', 'http://face-detector:8081'), '/');
        $timeoutMs = max(100, (int) config('nahsenas.face_detector.timeout_ms', 1000));
        $timeoutSec = max(0.1, $timeoutMs / 1000);

        try {
            $response = Http::timeout($timeoutSec)
                ->connectTimeout(min(1.0, $timeoutSec))
                ->attach('file', $contents, $filename, ['Content-Type' => $mime])
                ->post($baseUrl.'/v1/detect');
        } catch (ConnectionException $e) {
            Log::warning('face_detector.unreachable', [
                'url' => $baseUrl,
                'message' => $e->getMessage(),
            ]);

            return new FaceDetectionInspection(
                faceDetected: false,
                faceCount: 0,
                error: $this->isTimeoutMessage($e->getMessage())
                    ? FaceDetectionInspection::ERROR_TIMEOUT
                    : FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE,
            );
        }

        if (! $response->successful()) {
            Log::warning('face_detector.http_error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return new FaceDetectionInspection(
                faceDetected: false,
                faceCount: 0,
                error: FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE,
            );
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            return new FaceDetectionInspection(
                faceDetected: false,
                faceCount: 0,
                error: FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE,
            );
        }

        return new FaceDetectionInspection(
            faceDetected: (bool) ($payload['face_detected'] ?? false),
            faceCount: (int) ($payload['face_count'] ?? 0),
        );
    }

    public function inspectAbsolutePath(string $absolutePath): FaceDetectionInspection
    {
        if (! is_readable($absolutePath)) {
            return new FaceDetectionInspection(faceDetected: false, faceCount: 0);
        }

        $contents = (string) file_get_contents($absolutePath);
        $filename = basename($absolutePath) ?: 'photo.jpg';
        $mime = mime_content_type($absolutePath) ?: 'image/jpeg';

        return $this->inspectBytes($contents, $filename, (string) $mime);
    }

    /**
     * Require a detectable face or throw ProfileNoFaceDetected.
     */
    public function assertFacePresent(UploadedFile $file): void
    {
        $result = $this->detectUploadedFile($file);
        if (! $result->faceDetected) {
            $this->throwNoFace();
        }
    }

    private function isTimeoutMessage(string $message): bool
    {
        $lower = mb_strtolower($message);

        return str_contains($lower, 'timed out')
            || str_contains($lower, 'timeout')
            || str_contains($lower, 'curl error 28');
    }

    private function throwNoFace(): never
    {
        throw new BusinessRuleException(
            $this->noFaceMessage(),
            ApiErrorCode::ProfileNoFaceDetected,
        );
    }

    private function noFaceMessage(): string
    {
        // Always Persian for member uploads (profile edit, gallery, onboarding),
        // even when Accept-Language / UI locale is en.
        return self::MESSAGE_FA;
    }
}
