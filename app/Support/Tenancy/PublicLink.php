<?php

namespace App\Support\Tenancy;

use App\Models\Agency;
use App\Models\TenantModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Opens what a public link points at. The token is looked up once across all
 * agencies. After that the request works for that one agency only, as if
 * somebody from it had signed in.
 */
final class PublicLink
{
    /** Programs that open a link to draw a preview in a chat. They are not a reader. */
    private const PREVIEWS = '/whatsapp|facebookexternalhit|facebot|telegrambot|slackbot|twitterbot|linkedinbot|skypeuripreview|googlebot|bingbot|bot\b|crawl|spider|preview/i';

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @template T of TenantModel
     *
     * @param  class-string<T>  $model
     * @return T
     */
    public function record(string $model, string $token, string $column = 'token'): TenantModel
    {
        $found = $this->context->system(fn () => $model::query()->where($column, $token)->first(['id', 'agency_id']));
        abort_if($found === null, 404);
        $this->enter(Agency::query()->with('plan')->find($found->agency_id));

        return $model::query()->findOrFail($found->id);
    }

    public function agency(string $column, string|int $value): Agency
    {
        return $this->enter(Agency::query()->with('plan')->where($column, $value)->first());
    }

    /** Is this somebody from the agency looking at its own page? */
    public function isTeam(): bool
    {
        return Auth::user()?->agency_id !== null && Auth::user()->agency_id === $this->context->id();
    }

    /** A real visitor, worth counting. */
    public function isVisitor(Request $request): bool
    {
        return ! $this->isTeam() && ! preg_match(self::PREVIEWS, (string) $request->userAgent());
    }

    private function enter(?Agency $agency): Agency
    {
        abort_if($agency === null, 404);
        $this->context->set($agency);

        return $agency;
    }
}
