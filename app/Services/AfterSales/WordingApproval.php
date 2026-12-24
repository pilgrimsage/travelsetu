<?php

namespace App\Services\AfterSales;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Models\AftersalesRule;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\SendFailed;
use Illuminate\Support\Str;

/**
 * WhatsApp checks the wording of every message that a business starts. A rule
 * points at the template that was sent for approval. When the wording changes
 * the old approval no longer counts.
 *
 * Docs: https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/message_template_status_update/
 */
class WordingApproval
{
    private const STATES = [
        'APPROVED' => 'approved', 'REINSTATED' => 'approved', 'UNARCHIVED' => 'approved', 'PENDING' => 'waiting', 'IN_APPEAL' => 'waiting', 'REJECTED' => 'rejected',
        'DISABLED' => 'rejected', 'PAUSED' => 'rejected', 'LOCKED' => 'rejected', 'ARCHIVED' => 'rejected', 'DELETED' => 'rejected',
    ];

    private const REASONS = [
        'ABUSIVE_CONTENT' => 'WhatsApp found the wording abusive.', 'INCORRECT_CATEGORY' => 'It reads like marketing but was sent in another category.', 'INVALID_FORMAT' => 'The format is not allowed. Do not start or end with a placeholder.',
        'PROMOTIONAL' => 'It is too promotional. Make it calmer.', 'SCAM' => 'WhatsApp took it for a scam.', 'TAG_CONTENT_MISMATCH' => 'The language or the category does not fit the text.',
    ];

    public function __construct(private readonly ChannelManager $channels) {}

    /** @return array{state: string, note: ?string} none, waiting, approved or rejected */
    public function of(AftersalesRule $rule): array
    {
        $template = $rule->template;
        if ($rule->channel !== Channel::WhatsApp->value) {
            return ['state' => 'approved', 'note' => null];
        }

        return $template === null || $template->body !== $rule->message ? ['state' => 'none', 'note' => null] : ['state' => $template->approval, 'note' => $template->approval_note];
    }

    public function submit(AftersalesRule $rule, User $by): MessageTemplate
    {
        [$gateway, $integration] = $this->channels->for(Channel::WhatsApp);
        if (in_array($this->of($rule)['state'], ['waiting', 'approved'], true)) {
            throw new UserFacing('WhatsApp already has this wording.');
        }
        $name = Str::limit(Str::slug($rule->name, '_') ?: 'message', 60, '')."_{$rule->id}_".now()->format('ymdHi');
        $template = MessageTemplate::query()->create(['name' => $name, 'channel' => 'whatsapp', 'category' => 'marketing', 'language' => 'en', 'body' => $rule->message, 'approval' => 'waiting', 'created_by' => $by->id]);

        if ($integration->isSandbox()) {
            $template->update(['approval' => 'approved', 'approval_note' => 'Approved by the sandbox.']);
        } else {
            try {
                $template->update(['external_id' => $gateway->submitTemplate($integration, $template)]);
            } catch (SendFailed $e) {
                $template->delete();
                throw new UserFacing("WhatsApp did not take it: {$e->getMessage()}");
            }
        }
        $rule->update(['template_id' => $template->id]);

        return $template;
    }

    /** What WhatsApp tells us later, through the webhook. */
    public function answered(array $event): void
    {
        $state = self::STATES[$event['event'] ?? ''] ?? null;
        if ($state === null) {
            return;
        }
        $reason = $event['rejection_info']['recommendation'] ?? self::REASONS[$event['reason'] ?? ''] ?? null;
        MessageTemplate::query()->where('external_id', (string) $event['message_template_id'])->update([
            'approval' => $state, 'approval_note' => $state === 'rejected' ? Str::limit($reason ?? 'WhatsApp stopped this template.', 250) : null,
        ]);
    }
}
