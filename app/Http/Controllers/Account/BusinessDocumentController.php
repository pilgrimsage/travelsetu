<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Services\Activity;
use App\Services\Trips\TripDesk;
use App\Support\Download;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Papers of the agency itself, such as the GST certificate. */
class BusinessDocumentController extends Controller
{
    private const FILE = ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'];

    private const MESSAGES = ['file.mimes' => 'Use a PDF or a picture.', 'file.max' => 'The file can be up to 15 MB.', 'file.required' => 'Choose a file.'];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'type' => ['required', Rule::in(array_keys(BusinessDocument::TYPES))], 'is_shared' => ['required', 'boolean'], 'file' => ['required', ...self::FILE]], self::MESSAGES);
        $document = BusinessDocument::query()->create([...collect($data)->except('file'), ...$this->put($request), 'uploaded_by' => $request->user()->id]);
        Activity::log('document.added', "{$request->user()->name} added {$document->name}.", $document);

        return $this->done("{$document->name} is saved.");
    }

    /** Rename it, replace the file, or change who may see it. */
    public function update(Request $request, BusinessDocument $document): RedirectResponse
    {
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:120'], 'type' => ['sometimes', Rule::in(array_keys(BusinessDocument::TYPES))], 'is_shared' => ['sometimes', 'boolean'], 'file' => ['sometimes', ...self::FILE]], self::MESSAGES);
        $old = $request->hasFile('file') ? $document->path : null;
        $document->update([...collect($data)->except('file'), ...($old ? $this->put($request) : [])]);
        $old && Storage::disk(config('travelsetu.private_disk'))->delete($old);

        return $this->done('Saved.');
    }

    public function destroy(Request $request, BusinessDocument $document): RedirectResponse
    {
        Storage::disk(config('travelsetu.private_disk'))->delete($document->path);
        $document->delete();
        Activity::log('document.removed', "{$request->user()->name} removed {$document->name}.");

        return $this->done("{$document->name} is removed.");
    }

    public function show(Request $request, BusinessDocument $document): Response
    {
        abort_unless($document->is_shared || $request->user()->canOpen('settings') || $request->user()->canOpen('payments'), 403);

        return Download::stored($document->path, $document->fileName());
    }

    private function put(Request $request): array
    {
        $file = $request->file('file');

        return ['path' => TripDesk::store($file, 'business'), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
    }
}
