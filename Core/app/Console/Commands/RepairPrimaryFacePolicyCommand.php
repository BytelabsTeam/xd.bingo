<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Console\Command;

/**
 * Contract 7.3.0: idempotent repair of primary-face policy.
 * - Keep primary when it has face_detected=true
 * - Else promote first face photo by sort_order
 * - Else clear all is_primary / gallery-backed avatar / has_face_in_profile
 */
class RepairPrimaryFacePolicyCommand extends Command
{
    protected $signature = 'profile:repair-primary-face-policy
                            {--chunk=100 : Users per chunk}
                            {--dry-run : Report without writing}';

    protected $description = 'Repair primary photo / has_face_in_profile to match primary-face policy (contract 7.3.0)';

    public function handle(ProfilePhotoService $photos): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        $touched = 0;
        $withPrimaryFace = 0;
        $promoted = 0;
        $cleared = 0;

        User::query()
            ->where('is_admin', false)
            ->orderBy('id')
            ->chunkById($chunk, function ($users) use (
                $photos,
                $dryRun,
                &$touched,
                &$withPrimaryFace,
                &$promoted,
                &$cleared,
            ): void {
                foreach ($users as $user) {
                    /** @var User $user */
                    $touched++;

                    $gallery = $user->profilePhotos()->orderBy('sort_order')->orderBy('id')->get();
                    $currentPrimary = $gallery->first(fn ($p) => $p->is_primary);
                    $facePhoto = $gallery->first(fn ($p) => $p->face_detected === true);

                    if ($facePhoto !== null && $currentPrimary?->id === $facePhoto->id && (bool) $user->has_face_in_profile) {
                        $withPrimaryFace++;

                        continue;
                    }

                    if ($dryRun) {
                        if ($facePhoto !== null) {
                            $promoted++;
                            $this->line("user {$user->id}: would set primary photo {$facePhoto->id}");
                        } else {
                            $cleared++;
                            $this->line("user {$user->id}: would clear primary");
                        }

                        continue;
                    }

                    $beforePrimaryId = $currentPrimary?->id;
                    $photos->repairPrimaryFacePolicy($user->fresh());
                    $after = $user->fresh();
                    $afterPrimary = $photos->primaryPhoto($after);

                    if ($afterPrimary !== null && $afterPrimary->face_detected === true) {
                        $withPrimaryFace++;
                        if ($beforePrimaryId !== $afterPrimary->id) {
                            $promoted++;
                        }
                    } else {
                        $cleared++;
                    }
                }
            });

        $this->info("users={$touched} with_primary_face={$withPrimaryFace} promoted={$promoted} cleared={$cleared}".($dryRun ? ' (dry-run)' : ''));

        return self::SUCCESS;
    }
}
