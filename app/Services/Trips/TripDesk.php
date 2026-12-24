<?php

namespace App\Services\Trips;

use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Leads\LeadTimeline;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Day to day work on a booked trip: suppliers, files and its status.
 */
class TripDesk
{
    /** Categories that hold supplier rates or internal notes. */
    private const INTERNAL = ['supplier', 'internal'];

    public function __construct(private readonly TripReadiness $readiness, private readonly LeadTimeline $timeline) {}

    /** Add or change something a supplier delivers. */
    public function saveItem(Trip $trip, array $data, ?TripItem $item = null): TripItem
    {
        return DB::transaction(function () use ($trip, $data, $item) {
            $item ??= new TripItem(['trip_id' => $trip->id, 'sort' => (int) $trip->items()->max('sort') + 1]);
            $was = $item->status;
            $item->fill($data);

            if ($item->status === 'requested') {
                $item->requested_at ??= now();
            }
            if ($item->status === 'confirmed') {
                $item->requested_at ??= now();
                $item->confirmed_at ??= now();
            } else {
                $item->confirmed_at = null;
            }
            $item->save();

            if ($item->isConfirmed() && $was !== 'confirmed' && $trip->lead_id) {
                $this->timeline->add($trip->lead_id, 'trip', "{$item->kind->label()} booked", trim($item->name.($item->reference ? ", reference {$item->reference}" : '')), $item);
            }
            $this->refreshStatus($trip);

            return $item;
        });
    }

    public function removeItem(TripItem $item): void
    {
        DB::transaction(function () use ($item) {
            $trip = $item->trip;
            $item->delete();
            $this->refreshStatus($trip);
        });
    }

    /** Preparing and Ready follow the suppliers. Later states follow the dates. */
    public function refreshStatus(Trip $trip): void
    {
        $trip->unsetRelation('items');
        if (! in_array($trip->status, [TripStatus::Preparing, TripStatus::Ready], true)) {
            return;
        }
        $trip->update(['status' => $this->readiness->suppliersConfirmed($trip) ? TripStatus::Ready : TripStatus::Preparing]);
    }

    public function addFile(Trip $trip, UploadedFile $file, string $category, ?int $itemId = null, ?User $by = null): TripFile
    {
        if ($itemId !== null && ! $trip->items()->whereKey($itemId)->exists()) {
            throw new UserFacing('That booking is not part of this trip.');
        }

        return $trip->files()->create([
            'trip_item_id' => $itemId, 'category' => $category, 'name' => self::cleanName($file), 'path' => self::store($file, "trips/{$trip->id}"),
            'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'for_traveller' => ! in_array($category, self::INTERNAL, true), 'uploaded_by' => $by?->id,
        ]);
    }

    public function removeFile(TripFile $file): void
    {
        $path = $file->path;
        $file->delete();
        Storage::disk(config('travelsetu.private_disk'))->delete($path);
    }

    /** Private files get a random name, so the original name never reaches the disk. */
    public static function store(UploadedFile $file, string $folder): string
    {
        $extension = preg_replace('/[^a-z0-9]/', '', strtolower($file->extension() ?: 'bin'));
        $path = 'agencies/'.agency()->id."/{$folder}/".Str::uuid().'.'.$extension;
        Storage::disk(config('travelsetu.private_disk'))->put($path, (string) $file->get());

        return $path;
    }

    public static function cleanName(UploadedFile $file): string
    {
        return mb_substr(preg_replace('/[^\p{L}\p{N}\s._()-]/u', '', $file->getClientOriginalName()) ?: 'file', 0, 180);
    }

    /** Move trips along by date. Runs once a day for each agency. */
    public function moveByDate(): array
    {
        $today = agency()->today();
        $started = Trip::query()->with('lead')->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->get();
        foreach ($started as $trip) {
            $trip->update(['status' => TripStatus::Travelling]);
            $trip->lead_id && $this->timeline->add($trip->lead_id, 'trip', 'Trip started', $trip->title, $trip);
        }

        $finished = Trip::query()->with('lead')->whereIn('status', TripStatus::activeValues())->where('ends_on', '<', $today)->get();
        foreach ($finished as $trip) {
            $trip->update(['status' => TripStatus::Completed, 'completed_at' => now()]);
            $trip->lead_id && $this->timeline->add($trip->lead_id, 'trip', 'Traveller is back home', $trip->title, $trip);
        }

        return ['started' => $started->count(), 'finished' => $finished->count()];
    }
}
