<?php

namespace App\Services\Trips;

use App\Enums\DocumentType;
use App\Models\Traveller;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\User;
use App\Services\Activity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores identity papers. Files sit on the private disk and every time someone
 * opens one it is written to the activity log.
 */
class TravellerPapers
{
    /** The kinds of file a paper can be. */
    public const MIMES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /** @param UploadedFile|array{path: string, name: string, mime: string, size: int}|null $file  uploaded now, or already here because it came in a chat */
    public function save(Trip $trip, Traveller $traveller, DocumentType $type, array $data, UploadedFile|array|null $file = null): TravellerDocument
    {
        $document = TravellerDocument::query()->firstOrNew(['traveller_id' => $traveller->id, 'type' => $type]);
        $document->trip_id = $trip->id;
        $document->fill(Arr::only($data, ['name_on_document', 'expires_on', 'status', 'note', 'from_traveller']));
        // An empty number field means "keep the one we have": it is never sent back to the browser.
        if (filled($data['number'] ?? null)) {
            $document->number = $data['number'];
        }

        $old = null;
        if ($file !== null) {
            $old = $document->path;
            $document->fill(is_array($file)
                ? ['path' => $this->copy($file['path'], "travellers/{$traveller->id}"), 'file_name' => $file['name'], 'mime' => $file['mime'], 'size' => $file['size']]
                : ['path' => TripDesk::store($file, "travellers/{$traveller->id}"), 'file_name' => TripDesk::cleanName($file), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
            if (in_array($document->status, ['missing', 'rejected'], true)) {
                $document->status = 'received';
            }
        }
        if ($document->status !== 'verified') {
            $document->fill(['verified_by' => null, 'verified_at' => null]);
        }
        $document->save();

        if ($old !== null) {
            Storage::disk(config('travelsetu.private_disk'))->delete($old);
        }

        return $document;
    }

    /** The chat keeps its own file, so either one can be deleted alone. */
    private function copy(string $from, string $folder): string
    {
        $to = 'agencies/'.agency()->id."/{$folder}/".Str::uuid().'.'.pathinfo($from, PATHINFO_EXTENSION);
        Storage::disk(config('travelsetu.private_disk'))->copy($from, $to);

        return $to;
    }

    public function review(TravellerDocument $document, bool $accept, ?string $note, User $by): void
    {
        $document->update($accept
            ? ['status' => 'verified', 'note' => $note, 'verified_by' => $by->id, 'verified_at' => now()]
            : ['status' => 'rejected', 'note' => $note, 'verified_by' => null, 'verified_at' => null]);
        Activity::log($accept ? 'document.verified' : 'document.rejected', "{$document->type->label()} of {$document->traveller->name} was ".($accept ? 'checked.' : 'rejected.'), $document);
    }

    public function remove(TravellerDocument $document): void
    {
        $path = $document->path;
        $document->delete();
        $path && Storage::disk(config('travelsetu.private_disk'))->delete($path);
    }
}
