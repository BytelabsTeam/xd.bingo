<?php

namespace Tests;

use App\Contracts\Location\GeocodingClientInterface;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithChatMessages;
use Tests\Support\StubGeocodingClient;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithChatMessages;
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        if (Schema::hasTable('plans') && ! \App\Models\Plan::query()->exists()) {
            $this->seed(\Database\Seeders\DefaultPlansSeeder::class);
        }

        if (Schema::hasTable('account_deletion_questions') && ! \App\Models\AccountDeletionQuestion::query()->exists()) {
            $migration = require dirname(__DIR__).'/database/migrations/2026_09_15_000002_seed_default_account_deletion_questions.php';
            $migration->up();
        }

        if (Schema::hasTable('own_tag_groups') && ! \App\Models\OwnTagGroup::query()->exists()) {
            app(\App\Services\OwnTags\OwnTagAppearanceMigrator::class)->seedGroups();
        }
    }

    public function createApplication(): Application
    {
        foreach (glob(dirname(__DIR__).'/bootstrap/cache/*.php') ?: [] as $cached) {
            if (is_file($cached)) {
                unlink($cached);
            }
        }

        $app = parent::createApplication();

        $testAppKey = env('APP_KEY') ?: 'base64:2fl+Ktvk6QAzxHReC5In7356snxQB83lokms4iE5pTs=';
        $app['config']->set('app.key', $testAppKey);

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('app.throttle_api', false);
        $app['config']->set('nahsenas.read_model_store', 'array');
        $app['config']->set('nahsenas.integrations.bale.secret', 'test-bale-secret');
        $app['config']->set('nahsenas.integrations.bale.webhook_url', 'https://bale-integration.test/webhook');
        $app['config']->set('nahsenas.integrations.telegram.secret', 'test-telegram-secret');
        $app['config']->set('nahsenas.integrations.telegram.webhook_url', 'https://telegram-integration.test/webhook');
        $app['config']->set('nahsenas.integrations.rubika.secret', 'test-rubika-secret');
        $app['config']->set('nahsenas.integrations.rubika.webhook_url', 'https://rubika-integration.test/webhook');
        $app['config']->set('monitoring.enabled', false);
        $app['config']->set('prometheus.enabled', false);
        $app['config']->set('nahsenas.ai_provider', 'log');
        $app['config']->set('nahsenas.geocoding.enabled', true);
        // Seeder reads this as bootstrap default for location_geocoding_debug.
        $app['config']->set('nahsenas.geocoding.debug', true);
        $app->instance(GeocodingClientInterface::class, new StubGeocodingClient);
        $app['config']->set('nahsenas.face_detector.url', 'http://face-detector.test');
        $app['config']->set('nahsenas.face_detector.timeout_ms', 1000);

        $app->singleton(\App\Services\FaceDetection\FaceDetectorClient::class, function () {
            return new class extends \App\Services\FaceDetection\FaceDetectorClient
            {
                public function inspectBytes(
                    string $contents,
                    string $filename = 'photo.jpg',
                    string $mime = 'image/jpeg',
                ): \App\DTO\FaceDetection\FaceDetectionInspection {
                    $lower = mb_strtolower($filename);

                    if (str_contains($lower, 'timeout')) {
                        return new \App\DTO\FaceDetection\FaceDetectionInspection(
                            faceDetected: false,
                            faceCount: 0,
                            error: \App\DTO\FaceDetection\FaceDetectionInspection::ERROR_TIMEOUT,
                        );
                    }

                    if (str_contains($lower, 'unavailable')) {
                        return new \App\DTO\FaceDetection\FaceDetectionInspection(
                            faceDetected: false,
                            faceCount: 0,
                            error: \App\DTO\FaceDetection\FaceDetectionInspection::ERROR_DETECTOR_UNAVAILABLE,
                        );
                    }

                    $noFace = str_contains($lower, 'no_face');

                    return new \App\DTO\FaceDetection\FaceDetectionInspection(
                        faceDetected: ! $noFace,
                        faceCount: $noFace ? 0 : 1,
                    );
                }

                public function detectAbsolutePath(string $absolutePath): \App\DTO\FaceDetection\FaceDetectionResult
                {
                    return $this->detectBytes('x', basename($absolutePath));
                }

                public function inspectAbsolutePath(string $absolutePath): \App\DTO\FaceDetection\FaceDetectionInspection
                {
                    return $this->inspectBytes('x', basename($absolutePath));
                }
            };
        });

        return $app;
    }
}
