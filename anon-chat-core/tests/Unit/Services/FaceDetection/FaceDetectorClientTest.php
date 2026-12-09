<?php

namespace Tests\Unit\Services\FaceDetection;

use App\DTO\FaceDetection\FaceDetectionInspection;
use App\Exceptions\BusinessRuleException;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Support\ApiErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FaceDetectorClientTest extends TestCase
{
    protected function useRealClient(): void
    {
        $this->app->forgetInstance(FaceDetectorClient::class);
        $this->app->bind(FaceDetectorClient::class, FaceDetectorClient::class);
    }

    public function test_detect_bytes_parses_successful_response(): void
    {
        $this->useRealClient();

        Http::fake([
            'face-detector.test/*' => Http::response([
                'face_detected' => true,
                'face_count' => 2,
            ], 200),
        ]);

        $result = app(FaceDetectorClient::class)->detectBytes('imagedata', 'face.jpg');

        $this->assertTrue($result->faceDetected);
        $this->assertSame(2, $result->faceCount);
    }

    public function test_inspect_bytes_returns_no_face_without_error(): void
    {
        $this->useRealClient();

        Http::fake([
            'face-detector.test/*' => Http::response([
                'face_detected' => false,
                'face_count' => 0,
            ], 200),
        ]);

        $inspection = app(FaceDetectorClient::class)->inspectBytes('imagedata', 'person.jpg');

        $this->assertFalse($inspection->faceDetected);
        $this->assertNull($inspection->error);
    }

    public function test_inspect_bytes_maps_timeout_connection_to_soft_error(): void
    {
        $this->useRealClient();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out after 1000 milliseconds');
        });

        $inspection = app(FaceDetectorClient::class)->inspectBytes('imagedata', 'face.jpg');

        $this->assertFalse($inspection->faceDetected);
        $this->assertSame(FaceDetectionInspection::ERROR_TIMEOUT, $inspection->error);
    }

    public function test_inspect_bytes_maps_connection_refused_to_unavailable(): void
    {
        $this->useRealClient();

        Http::fake(function () {
            throw new ConnectionException('cURL error 7: Failed to connect to face-detector');
        });

        $inspection = app(FaceDetectorClient::class)->inspectBytes('imagedata', 'face.jpg');

        $this->assertFalse($inspection->faceDetected);
        $this->assertSame(FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE, $inspection->error);
    }

    public function test_inspect_bytes_maps_http_error_to_unavailable(): void
    {
        $this->useRealClient();

        Http::fake([
            'face-detector.test/*' => Http::response('boom', 503),
        ]);

        $inspection = app(FaceDetectorClient::class)->inspectBytes('imagedata', 'face.jpg');

        $this->assertFalse($inspection->faceDetected);
        $this->assertSame(FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE, $inspection->error);
    }

    public function test_assert_face_present_throws_when_detector_returns_false(): void
    {
        $this->useRealClient();

        Http::fake([
            'face-detector.test/*' => Http::response([
                'face_detected' => false,
                'face_count' => 0,
            ], 200),
        ]);

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $file = UploadedFile::fake()->image('person.jpg');

        try {
            app(FaceDetectorClient::class)->assertFacePresent($file);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ProfileNoFaceDetected->value, $e->errorCode);
        }
    }

    public function test_assert_face_present_throws_on_timeout_for_upload_semantics(): void
    {
        $this->useRealClient();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out after 1000 milliseconds');
        });

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        try {
            app(FaceDetectorClient::class)->assertFacePresent(UploadedFile::fake()->image('face.jpg'));
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ProfileNoFaceDetected->value, $e->errorCode);
        }
    }
}
