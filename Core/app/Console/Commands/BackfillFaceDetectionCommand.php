<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackfillFaceDetectionCommand extends Command
{
    protected $signature = 'profile:backfill-face-detection
                            {--chunk=100 : Users per chunk}
                            {--dry-run : Compute outcomes without writing}';

    protected $description = 'Re-run MediaPipe face detection on all gallery photos, repair primary-face policy, and sync users.has_face_in_profile';

    public function handle(FaceDetectorClient $faceDetector, ProfilePhotoService $photoService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        $usersTouched = 0;
        $photosChecked = 0;
        $photosWithFace = 0;
        $photosWithoutFace = 0;
        $errors = 0;
        $flagTrue = 0;
        $flagFalse = 0;

        User::query()
            ->where('is_admin', false)
            ->orderBy('id')
            ->chunkById($chunk, function ($users) use (
                $faceDetector,
                $photoService,
                $dryRun,
                &$usersTouched,
                &$photosChecked,
                &$photosWithFace,
                &$photosWithoutFace,
                &$errors,
                &$flagTrue,
                &$flagFalse,
            ): void {
                foreach ($users as $user) {
                    /** @var User $user */
                    $usersTouched++;

                    /** @var \Illuminate\Database\Eloquent\Collection<int, UserProfilePhoto> $photos */
                    $photos = $user->profilePhotos()->orderBy('id')->get();

                    foreach ($photos as $photo) {
                        $photosChecked++;
                        $absolute = Storage::disk('public')->path($photo->storage_path);

                        try {
                            $detected = $faceDetector->detectAbsolutePath($absolute)->faceDetected;
                        } catch (\Throwable $e) {
                            $errors++;
                            $detected = false;
                            $this->warn("user {$user->id} photo {$photo->id}: {$e->getMessage()}");
                        }

                        if ($detected) {
                            $photosWithFace++;
                        } else {
                            $photosWithoutFace++;
                        }

                        if ($dryRun) {
                            $this->line("dry-run user {$user->id} photo {$photo->id} face_detected=".($detected ? 'true' : 'false'));
                        } elseif ((bool) $photo->face_detected !== $detected) {
                            $photo->update(['face_detected' => $detected]);
                        }
                    }

                    if (! $dryRun) {
                        $photoService->repairPrimaryFacePolicy($user->fresh());
                    }

                    $hasFace = $photoService->hasPrimaryWithFace($user->fresh());
                    if ($hasFace) {
                        $flagTrue++;
                    } else {
                        $flagFalse++;
                    }

                    $this->line("user {$user->id}: has_face_in_profile=".($hasFace ? 'true' : 'false').' photos='.$photos->count());
                }
            });

        $this->info(
            ($dryRun ? '[dry-run] ' : '')
            ."users={$usersTouched} photos={$photosChecked} with_face={$photosWithFace} "
            ."without_face={$photosWithoutFace} errors={$errors} flag_true={$flagTrue} flag_false={$flagFalse}"
        );

        return self::SUCCESS;
    }
}
