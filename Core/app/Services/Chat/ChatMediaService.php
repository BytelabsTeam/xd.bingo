<?php

namespace App\Services\Chat;

use App\Enums\MediaKind;
use App\Enums\MediaState;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\ImageCompressor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChatMediaService
{
    private const DISK = 'local';

    private const PREFIX = 'chat_media/';

    private const THUMB_DIR = 'chat_media/thumbs/';

    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly ImageCompressor $imageCompressor,
    ) {}

    public function store(UploadedFile $file, User $uploader, ?MediaKind $kind = null): array
    {
        $mime = $this->normalizeMime((string) $file->getMimeType());
        $resolvedKind = $kind ?? $this->kindFromMime($mime);
        $maxBytes = (int) config('nahsenas.chat_media.max_bytes.'.$this->configKeyForKind($resolvedKind), 52_428_800);

        if ($file->getSize() > $maxBytes) {
            throw new BusinessRuleException(
                'This file is too large to upload.',
                ApiErrorCode::ChatMediaTooLarge,
            );
        }

        if (! $this->isAllowedMime($mime, $resolvedKind)) {
            throw new BusinessRuleException(
                'This file type is not supported.',
                ApiErrorCode::ChatMediaTypeNotAllowed,
            );
        }

        $extension = $file->guessExtension() ?: $file->extension() ?: 'bin';
        $storedMime = $mime;
        $sizeBytes = (int) $file->getSize();

        if ($resolvedKind === MediaKind::Image) {
            $realPath = $file->getRealPath();
            $compressed = is_string($realPath) && $realPath !== ''
                ? $this->imageCompressor->compressFile($realPath, $mime)
                : null;
            if ($compressed !== null) {
                $extension = $compressed['extension'];
                $storedMime = $compressed['mime'];
                $path = self::PREFIX.Str::uuid()->toString().'.'.strtolower($extension);
                Storage::disk(self::DISK)->put($path, $compressed['contents']);
                $sizeBytes = strlen($compressed['contents']);
            } else {
                $path = self::PREFIX.Str::uuid()->toString().'.'.strtolower($extension);
                Storage::disk(self::DISK)->putFileAs(
                    dirname($path),
                    $file,
                    basename($path),
                );
            }
        } else {
            $path = self::PREFIX.Str::uuid()->toString().'.'.strtolower($extension);
            Storage::disk(self::DISK)->putFileAs(
                dirname($path),
                $file,
                basename($path),
            );
        }

        $thumbnailRef = null;
        if ($resolvedKind === MediaKind::Image) {
            $thumbnailRef = $this->generateThumbnail($path, $storedMime);
        }

        $result = [
            'media_ref' => $path,
            'media_kind' => $resolvedKind->value,
            'mime_type' => $storedMime,
            'size_bytes' => $sizeBytes,
            'uploader_id' => $uploader->id,
        ];

        if ($thumbnailRef !== null) {
            $result['thumbnail_ref'] = $thumbnailRef;
        }

        return $result;
    }

    /**
     * @param  list<string>  $mediaRefs
     * @return array{urls: array<string, array{media_url: string|null, thumbnail_url: string|null}>}
     */
    public function signedUrlsForRefs(User $user, int $sessionId, array $mediaRefs): array
    {
        $mediaRefs = array_values(array_unique(array_filter(
            $mediaRefs,
            fn (mixed $ref): bool => is_string($ref) && $this->isValidRef($ref),
        )));

        if ($mediaRefs === []) {
            return ['urls' => []];
        }

        /** @var Collection<int, ChatMessage> $messages */
        $messages = ChatMessage::query()
            ->where('session_id', $sessionId)
            ->whereIn('media_ref', $mediaRefs)
            ->get()
            ->keyBy('media_ref');

        $mediaViewService = app(ChatMediaViewService::class);
        $states = $mediaViewService->resolveMediaStatesForMessages($user, $messages->values());
        $thumbIndex = $this->indexThumbnailRefs();

        $urls = [];

        foreach ($mediaRefs as $ref) {
            $message = $messages->get($ref);
            if ($message === null) {
                continue;
            }

            $state = $states[$message->id] ?? MediaState::Available;

            if ($state === MediaState::Locked || $state === MediaState::Expired) {
                $urls[$ref] = [
                    'media_url' => null,
                    'thumbnail_url' => null,
                ];

                continue;
            }

            $ttl = $state === MediaState::Open
                ? (int) config('nahsenas.chat_media.timed_view_url_ttl_seconds', 30)
                : null;

            $mediaUrl = $this->signedUrlForKnownRef($ref, $ttl);
            $thumbnailUrl = null;

            if ($message->media_kind === MediaKind::Image) {
                $thumbRef = $thumbIndex[pathinfo($ref, PATHINFO_FILENAME)] ?? null;
                if ($thumbRef !== null) {
                    $thumbnailUrl = $this->signedUrlForKnownRef($thumbRef, $ttl);
                }
            }

            $urls[$ref] = [
                'media_url' => $mediaUrl,
                'thumbnail_url' => $thumbnailUrl,
            ];
        }

        return ['urls' => $urls];
    }

    public function thumbnailRefFor(string $mediaRef): string
    {
        $basename = pathinfo($mediaRef, PATHINFO_FILENAME);

        return self::THUMB_DIR.$basename.'.webp';
    }

    public function thumbnailExists(string $mediaRef): bool
    {
        return $this->resolveThumbnailRef($mediaRef) !== null;
    }

    public function resolveThumbnailRef(string $mediaRef): ?string
    {
        $thumbRef = $this->thumbnailRefFor($mediaRef);

        if ($this->isValidRef($thumbRef) && Storage::disk(self::DISK)->exists($thumbRef)) {
            return $thumbRef;
        }

        $jpegRef = $this->thumbnailJpegRefFor($mediaRef);

        if ($this->isValidRef($jpegRef) && Storage::disk(self::DISK)->exists($jpegRef)) {
            return $jpegRef;
        }

        return null;
    }

    public function exists(string $mediaRef): bool
    {
        return $this->isValidRef($mediaRef) && Storage::disk(self::DISK)->exists($mediaRef);
    }

    public function mimeType(string $mediaRef): ?string
    {
        if (! $this->exists($mediaRef)) {
            return null;
        }

        return Storage::disk(self::DISK)->mimeType($mediaRef) ?: null;
    }

    public function signedUrl(string $mediaRef, ?int $ttlSeconds = null): ?string
    {
        if (! $this->exists($mediaRef)) {
            return null;
        }

        return $this->signedUrlForKnownRef($mediaRef, $ttlSeconds);
    }

    public function signedUrlForKnownRef(string $mediaRef, ?int $ttlSeconds = null): ?string
    {
        if (! $this->isValidRef($mediaRef)) {
            return null;
        }

        if ($ttlSeconds !== null) {
            $expires = now()->addSeconds($ttlSeconds)->getTimestamp();
        } elseif (! $this->isDefaultSignedUrlExpiryEnabled()) {
            $expires = 0;
        } else {
            $expires = now()->addSeconds($this->defaultSignedUrlTtlSeconds())->getTimestamp();
        }

        $encoded = $this->encodeRef($mediaRef);
        $signature = $this->sign($encoded, $expires);

        return url("/api/chat/media/{$encoded}?expires={$expires}&signature={$signature}");
    }

    public function verifySignedRequest(string $encodedRef, int $expires, string $signature): ?string
    {
        if ($expires > 0 && $expires < now()->getTimestamp()) {
            return null;
        }

        if (! hash_equals($this->sign($encodedRef, $expires), $signature)) {
            return null;
        }

        $mediaRef = $this->decodeRef($encodedRef);

        return $mediaRef;
    }

    public function canMemberAccess(User $user, string $mediaRef): bool
    {
        if (! $this->exists($mediaRef)) {
            return false;
        }

        if (str_starts_with($mediaRef, self::THUMB_DIR)) {
            $basename = pathinfo($mediaRef, PATHINFO_FILENAME);

            return ChatMessage::query()
                ->where('media_ref', 'like', self::PREFIX.$basename.'.%')
                ->whereHas('session', function ($query) use ($user): void {
                    $query->where(function ($inner) use ($user): void {
                        $inner->where('member_one_id', $user->id)
                            ->orWhere('member_two_id', $user->id)
                            ->orWhere('initiator_id', $user->id)
                            ->orWhere('recipient_id', $user->id);
                    });
                })
                ->exists();
        }

        return ChatMessage::query()
            ->where('media_ref', $mediaRef)
            ->whereHas('session', function ($query) use ($user): void {
                $query->where(function ($inner) use ($user): void {
                    $inner->where('member_one_id', $user->id)
                        ->orWhere('member_two_id', $user->id)
                        ->orWhere('initiator_id', $user->id)
                        ->orWhere('recipient_id', $user->id);
                });
            })
            ->exists();
    }

    public function stream(string $mediaRef): BinaryFileResponse
    {
        if (! $this->isValidRef($mediaRef)) {
            abort(404);
        }

        $path = Storage::disk(self::DISK)->path($mediaRef);

        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => $this->mimeTypeForPath($path),
            'Cache-Control' => 'private, max-age=3600, immutable',
        ]);
    }

    /**
     * @return array<string, string> basename => storage ref
     */
    private function indexThumbnailRefs(): array
    {
        if (! Storage::disk(self::DISK)->exists(self::THUMB_DIR)) {
            return [];
        }

        $indexed = [];

        foreach (Storage::disk(self::DISK)->files(self::THUMB_DIR) as $path) {
            if (! $this->isValidRef($path)) {
                continue;
            }

            $basename = pathinfo($path, PATHINFO_FILENAME);
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

            if (! isset($indexed[$basename]) || $extension === 'webp') {
                $indexed[$basename] = $path;
            }
        }

        return $indexed;
    }

    private function mimeTypeForPath(string $absolutePath): string
    {
        return match (strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION))) {
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'ogg' => 'audio/ogg',
            'opus' => 'audio/opus',
            'pdf' => 'application/pdf',
            default => (is_file($absolutePath) ? mime_content_type($absolutePath) : false) ?: 'application/octet-stream',
        };
    }

    public function isValidRef(string $mediaRef): bool
    {
        return str_starts_with($mediaRef, self::PREFIX)
            && ! str_contains($mediaRef, '..');
    }

    public function encodeRef(string $mediaRef): string
    {
        return rtrim(strtr(base64_encode($mediaRef), '+/', '-_'), '=');
    }

    public function decodeRef(string $encodedRef): string
    {
        $padded = strtr($encodedRef, '-_', '+/');
        $decoded = base64_decode($padded, true);

        if ($decoded === false || ! $this->isValidRef($decoded)) {
            abort(404);
        }

        return $decoded;
    }

    public static function gdAvailable(): bool
    {
        return extension_loaded('gd');
    }

    private function generateThumbnail(string $mediaRef, string $mime): ?string
    {
        if (! $this->thumbnailsEnabled() || ! self::gdAvailable()) {
            return null;
        }

        if ($mime === 'image/gif') {
            return null;
        }

        $absolutePath = Storage::disk(self::DISK)->path($mediaRef);
        $contents = @file_get_contents($absolutePath);

        if ($contents === false) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            return null;
        }

        $source = $this->imageCompressor->orientGdImage($source, $contents);

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= 0 || $height <= 0) {
            imagedestroy($source);

            return null;
        }

        $maxWidth = $this->thumbnailMaxWidth();
        $newWidth = $width;
        $newHeight = $height;

        if ($width > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = (int) round($height * ($maxWidth / $width));
        }

        $dest = imagecreatetruecolor($newWidth, $newHeight);

        if ($dest === false) {
            imagedestroy($source);

            return null;
        }

        if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
        }

        imagecopyresampled($dest, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $thumbRef = $this->thumbnailRefFor($mediaRef);
        $thumbPath = Storage::disk(self::DISK)->path($thumbRef);
        $thumbDir = dirname($thumbPath);

        if (! is_dir($thumbDir) && ! @mkdir($thumbDir, 0755, true) && ! is_dir($thumbDir)) {
            imagedestroy($source);
            imagedestroy($dest);

            return null;
        }

        $saved = false;

        if (function_exists('imagewebp')) {
            $saved = imagewebp($dest, $thumbPath, $this->thumbnailQuality());
        } else {
            $thumbRef = $this->thumbnailJpegRefFor($mediaRef);
            $thumbPath = Storage::disk(self::DISK)->path($thumbRef);
            $saved = imagejpeg($dest, $thumbPath, $this->thumbnailQuality());
        }

        imagedestroy($source);
        imagedestroy($dest);

        return $saved ? $thumbRef : null;
    }

    private function thumbnailJpegRefFor(string $mediaRef): string
    {
        $basename = pathinfo($mediaRef, PATHINFO_FILENAME);

        return self::THUMB_DIR.$basename.'.jpg';
    }

    private function thumbnailsEnabled(): bool
    {
        return (bool) config('nahsenas.chat_media.thumbnail.enabled', true);
    }

    private function thumbnailMaxWidth(): int
    {
        return max(64, (int) config('nahsenas.chat_media.thumbnail.max_width', 480));
    }

    private function thumbnailQuality(): int
    {
        return min(100, max(1, (int) config('nahsenas.chat_media.thumbnail.quality', 82)));
    }

    private function sign(string $encodedRef, int $expires): string
    {
        return hash_hmac('sha256', "{$encodedRef}:{$expires}", (string) config('app.key'));
    }

    private function isDefaultSignedUrlExpiryEnabled(): bool
    {
        return (bool) $this->settings->get(ProductSettingKey::ChatMediaSignedUrlExpiryEnabled, true);
    }

    private function defaultSignedUrlTtlSeconds(): int
    {
        $hours = $this->settings->getInt(ProductSettingKey::ChatMediaSignedUrlTtlHours, 1);

        return $hours * 3600;
    }

    private function normalizeMime(string $mime): string
    {
        $mime = strtolower(trim($mime));

        if ($mime === '') {
            return 'application/octet-stream';
        }

        $semicolon = strpos($mime, ';');

        if ($semicolon !== false) {
            $mime = trim(substr($mime, 0, $semicolon));
        }

        return $mime;
    }

    private function kindFromMime(string $mime): MediaKind
    {
        $mime = $this->normalizeMime($mime);

        if (str_starts_with($mime, 'image/')) {
            return MediaKind::Image;
        }

        if (str_starts_with($mime, 'video/')) {
            return MediaKind::Video;
        }

        if (str_starts_with($mime, 'audio/')) {
            return MediaKind::Voice;
        }

        return MediaKind::Document;
    }

    private function configKeyForKind(MediaKind $kind): string
    {
        return match ($kind) {
            MediaKind::Image => 'image',
            MediaKind::Voice => 'voice',
            MediaKind::Video => 'video',
            MediaKind::Document => 'document',
        };
    }

    private function isAllowedMime(string $mime, MediaKind $kind): bool
    {
        $mime = $this->normalizeMime($mime);
        $allowed = config('nahsenas.chat_media.allowed_mimes.'.$this->configKeyForKind($kind), []);

        if (! is_array($allowed)) {
            return false;
        }

        foreach ($allowed as $pattern) {
            if ($pattern === $mime) {
                return true;
            }

            if (str_ends_with($pattern, '/*') && str_starts_with($mime, substr($pattern, 0, -1))) {
                return true;
            }
        }

        if ($kind === MediaKind::Voice && $mime === 'video/webm') {
            return true;
        }

        return false;
    }
}
