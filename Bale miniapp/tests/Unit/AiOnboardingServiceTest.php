<?php

namespace Tests\Unit;

use App\Contracts\Core\AiOnboardingClientInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;
use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\DTO\Telegram\TelegramProfilePhoto;
use App\Services\MiniApp\AiOnboarding\AiOnboardingService;
use App\Services\MiniApp\Support\MemberResponseMapper;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class AiOnboardingServiceTest extends TestCase
{
    private function makeService(
        AiOnboardingClientInterface $client,
        TelegramProfilePhotoProviderInterface $provider,
        ?ProfilePhotoClientInterface $profilePhotos = null,
    ): AiOnboardingService {
        return new AiOnboardingService(
            $client,
            $provider,
            app(MemberResponseMapper::class),
            $profilePhotos ?? $this->createMock(ProfilePhotoClientInterface::class),
        );
    }

    #[Test]
    public function it_uploads_photo_using_uploaded_file_contents(): void
    {
        $file = UploadedFile::fake()->image('selfie.jpg', 100, 100);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhoto')
            ->with(
                '123',
                $this->callback(static fn (mixed $contents): bool => is_string($contents) || is_resource($contents)),
                'selfie.jpg',
                $file->getMimeType(),
                true,
                'fa',
            )
            ->willReturn(['photo' => ['id' => 1, 'is_primary' => true]]);

        $service = $this->makeService($client, $this->createMock(TelegramProfilePhotoProviderInterface::class));

        $result = $service->uploadPhoto('123', $file, true, 'fa');

        $this->assertSame(1, $result['photo']['id']);
    }

    #[Test]
    public function import_telegram_photo_uploads_when_telegram_has_a_photo(): void
    {
        $photo = new TelegramProfilePhoto(contents: 'bytes', mimeType: 'image/jpeg', fileName: 'tg.jpg');

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetch')->with('123')->willReturn($photo);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhoto')
            ->with('123', 'bytes', 'tg.jpg', 'image/jpeg', true, 'fa')
            ->willReturn(['photo' => ['id' => 7]]);

        $service = $this->makeService($client, $provider);

        $result = $service->importTelegramPhoto('123', true, 'fa');

        $this->assertTrue($result['imported']);
        $this->assertSame(7, $result['photo']['id']);
    }

    #[Test]
    public function import_telegram_photo_gracefully_degrades_when_telegram_has_no_photo(): void
    {
        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetch')->willReturn(null);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->never())->method('uploadPhoto');
        $client->expects($this->never())->method('uploadPhotos');

        $service = $this->makeService($client, $provider);

        $result = $service->importTelegramPhoto('123', true, 'fa');

        $this->assertFalse($result['imported']);
        $this->assertArrayNotHasKey('status', $result);
    }

    #[Test]
    public function check_telegram_photo_returns_indexed_previews_without_core_status(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'a-bytes', mimeType: 'image/jpeg', fileName: 'a.jpg'),
            new TelegramProfilePhoto(contents: 'b-bytes', mimeType: 'image/png', fileName: 'b.png'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn($photos);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->never())->method('uploadPhoto');
        $client->expects($this->never())->method('uploadPhotos');

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())->method('detectFaces')
            ->with('123', $this->callback(static function (array $files): bool {
                return count($files) === 2
                    && $files[0]['contents'] === 'a-bytes'
                    && $files[1]['contents'] === 'b-bytes';
            }))
            ->willReturn([
                'results' => [
                    ['index' => 0, 'face_detected' => true],
                    ['index' => 1, 'face_detected' => true],
                ],
            ]);

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertTrue($result['available']);
        $this->assertCount(2, $result['photos']);
        $this->assertSame(0, $result['photos'][0]['index']);
        $this->assertSame('data:image/jpeg;base64,'.base64_encode('a-bytes'), $result['photos'][0]['preview_data_url']);
        $this->assertSame(1, $result['photos'][1]['index']);
    }

    #[Test]
    public function check_telegram_photo_hides_clean_no_face_results(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'face', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'noface', mimeType: 'image/jpeg', fileName: '1.jpg'),
            new TelegramProfilePhoto(contents: 'face2', mimeType: 'image/jpeg', fileName: '2.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())->method('detectFaces')
            ->willReturn([
                'results' => [
                    ['index' => 0, 'face_detected' => true],
                    ['index' => 1, 'face_detected' => false],
                    ['index' => 2, 'face_detected' => true],
                ],
            ]);

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
            $profilePhotos,
        );

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertTrue($result['available']);
        $this->assertCount(2, $result['photos']);
        $this->assertSame(0, $result['photos'][0]['index']);
        $this->assertSame(2, $result['photos'][1]['index']);
        $this->assertSame('data:image/jpeg;base64,'.base64_encode('face2'), $result['photos'][1]['preview_data_url']);
    }

    #[Test]
    public function check_telegram_photo_keeps_soft_detector_error_photos(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'a', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'b', mimeType: 'image/jpeg', fileName: '1.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())->method('detectFaces')
            ->willReturn([
                'results' => [
                    ['index' => 0, 'face_detected' => false, 'error' => 'timeout'],
                    ['index' => 1, 'face_detected' => false, 'error' => 'detector_unavailable'],
                ],
            ]);

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
            $profilePhotos,
        );

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertTrue($result['available']);
        $this->assertCount(2, $result['photos']);
        $this->assertSame([0, 1], array_column($result['photos'], 'index'));
    }

    #[Test]
    public function check_telegram_photo_fail_opens_when_detect_faces_throws(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'a', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'b', mimeType: 'image/jpeg', fileName: '1.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())->method('detectFaces')
            ->willThrowException(new RuntimeException('core down'));

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
            $profilePhotos,
        );

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertTrue($result['available']);
        $this->assertCount(2, $result['photos']);
    }

    #[Test]
    public function check_telegram_photo_unavailable_when_all_faces_rejected(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'a', mimeType: 'image/jpeg', fileName: '0.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())->method('detectFaces')
            ->willReturn([
                'results' => [
                    ['index' => 0, 'face_detected' => false],
                ],
            ]);

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
            $profilePhotos,
        );

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertFalse($result['available']);
        $this->assertSame([], $result['photos']);
    }

    #[Test]
    public function check_telegram_photo_reports_unavailable_when_member_has_no_photos(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn([]);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
            $profilePhotos,
        );

        $result = $service->checkTelegramPhoto('123', 'fa');

        $this->assertFalse($result['available']);
        $this->assertSame([], $result['photos']);
    }

    #[Test]
    public function check_telegram_photo_fetches_using_platform_config_max_photos(): void
    {
        config(['nahsenas.max_profile_photos' => 4]);

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 4)->willReturn([]);

        $service = $this->makeService(
            $this->createMock(AiOnboardingClientInterface::class),
            $provider,
        );

        $service->checkTelegramPhoto('123', 'fa');
    }

    #[Test]
    public function import_telegram_photo_uploads_only_the_selected_indices_in_ascending_order(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'zero', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'one', mimeType: 'image/jpeg', fileName: '1.jpg'),
            new TelegramProfilePhoto(contents: 'two', mimeType: 'image/jpeg', fileName: '2.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn($photos);
        $provider->expects($this->never())->method('fetch');

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhotos')
            ->with(
                '123',
                [
                    ['contents' => 'zero', 'fileName' => '0.jpg', 'mimeType' => 'image/jpeg'],
                    ['contents' => 'two', 'fileName' => '2.jpg', 'mimeType' => 'image/jpeg'],
                ],
                true,
                'fa',
            )
            ->willReturn(['photos' => [['id' => 1], ['id' => 2]], 'rejected' => [], 'status' => ['session_id' => 9]]);
        $client->expects($this->never())->method('uploadPhoto');

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->importTelegramPhoto('123', true, 'fa', [2, 0]);

        $this->assertTrue($result['imported']);
        $this->assertCount(2, $result['photos']);
    }

    #[Test]
    public function import_telegram_photo_with_indices_degrades_when_selection_matches_no_photo(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn([]);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->never())->method('uploadPhotos');

        $service = $this->makeService($client, $provider);

        $result = $service->importTelegramPhoto('123', true, 'fa', [0, 1]);

        $this->assertFalse($result['imported']);
        $this->assertArrayNotHasKey('status', $result);
    }

    #[Test]
    public function import_mixed_photos_uploads_telegram_selection_then_gallery_files(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'zero', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'one', mimeType: 'image/jpeg', fileName: '1.jpg'),
        ];

        $galleryFile = UploadedFile::fake()->image('gallery.jpg', 100, 100);

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhotos')
            ->with(
                '123',
                $this->callback(static function (array $files): bool {
                    if (count($files) !== 2) {
                        return false;
                    }

                    $galleryContents = $files[1]['contents'] ?? null;
                    $galleryReadable = is_string($galleryContents)
                        || (is_resource($galleryContents) && get_resource_type($galleryContents) === 'stream');

                    return $files[0]['contents'] === 'zero'
                        && $files[0]['fileName'] === '0.jpg'
                        && $galleryReadable
                        && $files[1]['fileName'] === 'gallery.jpg';
                }),
                true,
                'fa',
            )
            ->willReturn(['photos' => [['id' => 1], ['id' => 2]], 'rejected' => [], 'status' => ['session_id' => 9]]);

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->importTelegramPhoto('123', true, 'fa', [0], [$galleryFile]);

        $this->assertTrue($result['imported']);
        $this->assertCount(2, $result['photos']);
    }

    #[Test]
    public function import_mixed_photos_soft_accepts_photos_without_face(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'face', mimeType: 'image/jpeg', fileName: '0.jpg'),
            new TelegramProfilePhoto(contents: 'noface', mimeType: 'image/jpeg', fileName: '1.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhotos')
            ->willReturn([
                'photos' => [
                    ['id' => 1, 'is_primary' => true, 'face_detected' => true],
                    ['id' => 2, 'is_primary' => false, 'face_detected' => false],
                ],
                'rejected' => [],
                'status' => ['session_id' => 9, 'primary_face_ready' => true],
            ]);

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->importTelegramPhoto('123', true, 'fa', [0, 1]);

        $this->assertTrue($result['imported']);
        $this->assertArrayNotHasKey('face_preflight_rejected', $result);
        $this->assertCount(2, $result['photos']);
    }

    #[Test]
    public function import_mixed_photos_does_not_preflight_detect_faces(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $photos = [
            new TelegramProfilePhoto(contents: 'soft', mimeType: 'image/jpeg', fileName: '0.jpg'),
        ];

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->willReturn($photos);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhotos')
            ->willReturn(['photos' => [['id' => 3]], 'rejected' => [], 'status' => ['session_id' => 9]]);

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->importTelegramPhoto('123', true, 'fa', [0]);

        $this->assertTrue($result['imported']);
    }

    #[Test]
    public function import_gallery_files_only_without_telegram_indices(): void
    {
        config(['nahsenas.max_profile_photos' => 6]);

        $galleryFile = UploadedFile::fake()->image('gallery.jpg', 100, 100);

        $provider = $this->createMock(TelegramProfilePhotoProviderInterface::class);
        $provider->expects($this->once())->method('fetchMany')->with('123', 6)->willReturn([]);

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->never())->method('detectFaces');

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhotos')
            ->with(
                '123',
                $this->callback(static function (array $files): bool {
                    $contents = $files[0]['contents'] ?? null;

                    return count($files) === 1
                        && (is_string($contents) || (is_resource($contents) && get_resource_type($contents) === 'stream'))
                        && $files[0]['fileName'] === 'gallery.jpg';
                }),
                true,
                'fa',
            )
            ->willReturn(['photos' => [['id' => 5]], 'rejected' => [], 'status' => ['session_id' => 9]]);

        $service = $this->makeService($client, $provider, $profilePhotos);

        $result = $service->importTelegramPhoto('123', true, 'fa', [], [$galleryFile]);

        $this->assertTrue($result['imported']);
        $this->assertCount(1, $result['photos']);
    }

    #[Test]
    public function upload_response_maps_match_preview_candidate_photo_from_avatar_url(): void
    {
        $file = UploadedFile::fake()->image('selfie.jpg', 100, 100);

        $client = $this->createMock(AiOnboardingClientInterface::class);
        $client->expects($this->once())->method('uploadPhoto')
            ->willReturn([
                'photo' => ['id' => 1],
                'status' => [
                    'session_id' => 9,
                    'onboarding_completed' => false,
                    'match_preview' => [
                        'estimate' => 500,
                        'candidates' => [
                            [
                                'id' => 42,
                                'display_name' => 'سارا',
                                'gender' => 'Female',
                                'avatar_url' => 'https://cdn.example.com/photos/sara.jpg',
                                'photos' => [],
                            ],
                        ],
                        'feedback' => ['current_index' => 0, 'total' => 1, 'completed' => false, 'no_candidates' => false],
                    ],
                ],
            ]);

        $service = $this->makeService(
            $client,
            $this->createMock(TelegramProfilePhotoProviderInterface::class),
        );

        $result = $service->uploadPhoto('123', $file, true, 'fa');

        $this->assertSame(
            'https://cdn.example.com/photos/sara.jpg',
            $result['status']['match_preview']['candidates'][0]['primary_photo_url'],
        );
    }
}
