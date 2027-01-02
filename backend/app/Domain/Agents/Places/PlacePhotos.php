<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPhoto;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Ai\PhotoFile;
use App\Domain\Ai\PhotoRefused;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The two pictures of a place, on the private disk: drawn again as our own JPEG (PhotoFile), so nothing of the phone's notes, where
 * it was taken among them, is kept. Read by the holder and the office alone.
 */
class PlacePhotos
{
    /**
     * @throws AgentRefusal picture_unreadable, not_editable (outside), not_approved (stand)
     */
    public function put(Agent $agent, AgentPlace $place, AgentPhoto $photo, string $bytes): AgentPlace
    {
        try {
            $jpeg = PhotoFile::clean($bytes)->jpeg;
        } catch (PhotoRefused) {
            throw new AgentRefusal(AgentReason::PICTURE_UNREADABLE);
        }
        $path = "agent-places/{$place->id}/{$photo->value}-" . Str::random(32) . '.jpg';
        try {
            [$place, $old] = Agents::rows(fn () => DB::transaction(function () use ($agent, $place, $photo, $path, $jpeg) {
                $place = PlaceSteps::lock($place, $agent);
                $step = $place->step();
                if ($photo === AgentPhoto::OUTSIDE && !$step->editable()) {
                    throw new AgentRefusal(AgentReason::NOT_EDITABLE);
                }
                if ($photo === AgentPhoto::STAND && $step !== AgentPlaceStep::APPROVED) {
                    throw new AgentRefusal(AgentReason::NOT_APPROVED);
                }
                if (!self::disk()->put($path, $jpeg)) {
                    throw new \RuntimeException('The picture of a place could not be written.');
                }
                $old = $place->getAttribute($photo->pathColumn());
                $place->update([$photo->pathColumn() => $path, $photo->timeColumn() => now()]);

                return [$place, $old];
            }));
        } catch (\Throwable $e) {
            self::disk()->delete($path);
            throw $e;
        }
        if ($old !== null) {
            self::disk()->delete($old);
        }

        return $place;
    }

    /** The JPEG; null: there is none. */
    public static function read(AgentPlace $place, AgentPhoto $photo): ?string
    {
        $path = $place->getAttribute($photo->pathColumn());

        return $path !== null ? self::disk()->get($path) : null;
    }

    private static function disk(): Filesystem
    {
        return Storage::disk(AgentPlace::PHOTO_DISK);
    }
}
