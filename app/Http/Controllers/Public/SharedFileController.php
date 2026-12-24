<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Models\Message;
use App\Models\Paper;
use App\Models\ShareEvent;
use App\Models\TripFile;
use App\Services\Payments\Papers;
use App\Support\Download;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files behind a link in a message. All but the business papers carry a
 * signature with an end date, checked by the "signed" middleware.
 */
class SharedFileController extends Controller
{
    public function __construct(private readonly PublicLink $links) {}

    /** A business paper, for as long as it is marked safe to share. */
    public function document(Request $request, string $token): Response
    {
        $document = $this->links->record(BusinessDocument::class, $token, 'share_token');
        abort_unless($document->is_shared, 404);
        if ($this->links->isVisitor($request)) {
            ShareEvent::query()->create(['subject' => 'document', 'subject_id' => $document->id, 'kind' => 'view', 'created_at' => now()]);
        }

        return Download::stored($document->path, $document->fileName());
    }

    /** A voucher or invoice. When it was replaced, the newest one opens. */
    public function paper(int $agency, int $paper, Papers $papers): Response
    {
        $this->links->agency('id', $agency);
        $found = Paper::query()->findOrFail($paper);
        if ($found->voided_at !== null) {
            $found = Paper::query()->where('trip_id', $found->trip_id)->where('kind', $found->kind)->whereNull('voided_at')->latest('id')->first() ?? $found;
        }

        return Download::pdf($papers->pdf($found), $papers->fileName($found));
    }

    public function file(int $agency, int $file): Response
    {
        $this->links->agency('id', $agency);
        $found = TripFile::query()->where('for_traveller', true)->findOrFail($file);

        return Download::stored($found->path, $found->fileName());
    }

    public function attachment(int $agency, int $message, int $index): Response
    {
        $this->links->agency('id', $agency);
        $file = Message::query()->findOrFail($message)->attachments[$index] ?? abort(404);
        abort_unless(isset($file['path']), 404);

        return Download::stored($file['path'], $file['name'] ?? 'file');
    }
}
