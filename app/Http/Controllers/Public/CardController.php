<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Account\DigitalCard;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agency's digital card: one page that shows who they are. */
class CardController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly DigitalCard $card) {}

    public function show(Request $request, string $slug): Response
    {
        $agency = $this->links->agency('slug', $slug);
        $this->links->isVisitor($request) && $this->card->note('view');
        $card = $this->card->present();

        return Inertia::render('public/Card', [
            'meta' => ['title' => $agency->name, 'description' => $agency->tagline ?? $card['place'], 'image' => $card['logo']],
            'slug' => $slug, 'card' => $card, 'enquiry' => route('public.enquiry', $agency->form_key),
        ]);
    }

    public function contact(Request $request, string $slug): HttpResponse
    {
        $agency = $this->links->agency('slug', $slug);
        $this->links->isVisitor($request) && $this->card->note('save');

        return response($this->card->contactFile(), 200, ['Content-Type' => 'text/vcard; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.Str::slug($agency->name).'.vcf"']);
    }

    /** Somebody tapped a link on the card. */
    public function event(Request $request, string $slug): HttpResponse
    {
        $this->links->agency('slug', $slug);
        $data = $request->validate(['key' => ['required', Rule::in(array_keys(DigitalCard::KINDS))]]);
        $this->links->isVisitor($request) && $this->card->note('link', $data['key']);

        return response()->noContent();
    }
}
