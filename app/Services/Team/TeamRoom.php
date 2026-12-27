<?php

namespace App\Services\Team;

use App\Exceptions\UserFacing;
use App\Models\Lead;
use App\Models\Task;
use App\Models\TeamChannel;
use App\Models\TeamChannelMember;
use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Team chat with labels, mentions, tasks and approvals. Every message can
 * become a task, and the same task shows in the calendar and on the lead.
 */
class TeamRoom
{
    public const TAGS = ['urgent' => 'Urgent', 'approval' => 'Approval needed', 'fyi' => 'FYI'];

    /** Channels this person can read, with unread counts. Team channels are open to everyone. */
    public function channels(User $user): Collection
    {
        $unread = $this->unread($user)->groupBy('m.team_channel_id')->selectRaw('m.team_channel_id, count(*) as n')->pluck('n', 'team_channel_id');

        return TeamChannel::query()->with('members.user:id,name')
            ->where(fn ($q) => $q->where('kind', 'team')->orWhereHas('members', fn ($q) => $q->where('user_id', $user->id)))
            ->orderBy('id')->get()
            ->map(fn (TeamChannel $channel) => [
                'id' => $channel->id, 'kind' => $channel->kind, 'icon' => $channel->icon, 'unread' => (int) ($unread[$channel->id] ?? 0),
                'name' => $channel->kind === 'direct' ? ($channel->members->first(fn ($m) => $m->user_id !== $user->id)?->user?->name ?? 'Former member') : $channel->name,
                'user_id' => $channel->kind === 'direct' ? $channel->members->first(fn ($m) => $m->user_id !== $user->id)?->user_id : null,
            ]);
    }

    /** The same count in one query, for the menu on every page. */
    public function unreadTotal(User $user): int
    {
        return $this->unread($user)->count();
    }

    /** The newest messages this person has not read. */
    public function unreadMessages(User $user, int $limit = 4): Collection
    {
        return TeamMessage::query()->with(['user:id,name', 'channel'])->whereIn('id', $this->unread($user)->select('m.id'))->latest('id')->limit($limit)->get()
            ->map(fn (TeamMessage $m) => ['id' => $m->id, 'channel_id' => $m->team_channel_id, 'channel' => $m->channel->kind === 'team' ? $m->channel->name : null, 'by' => $m->user?->name ?? 'Former member', 'body' => Str::limit($m->body, 90), 'at' => $m->created_at]);
    }

    /** Changes when anything on the page changed: a message, an answer or a task. */
    public function stamp(User $user): string
    {
        $messages = TeamMessage::query()->toBase()->selectRaw('max(id) as last, max(updated_at) as changed')->first();
        $tasks = Task::query()->visibleTo($user)->toBase()->selectRaw('count(*) as n, max(updated_at) as changed')->first();

        return md5(implode('|', [$messages->last, $messages->changed, $tasks->n, $tasks->changed]));
    }

    private function unread(User $user): Builder
    {
        return DB::table('team_messages as m')->join('team_channels as c', 'c.id', '=', 'm.team_channel_id')
            ->leftJoin('team_channel_members as r', fn ($join) => $join->on('r.team_channel_id', '=', 'm.team_channel_id')->where('r.user_id', $user->id))
            ->where('m.agency_id', agency()->id)->where(fn ($q) => $q->where('m.user_id', '<>', $user->id)->orWhereNull('m.user_id'))
            ->where(fn ($q) => $q->where('c.kind', 'team')->orWhereNotNull('r.id'))
            ->whereRaw('m.created_at > coalesce(r.last_read_at, ?)', [$user->created_at]);
    }

    /** Only the owner can make a team. */
    public function makeTeam(string $name, User $by): TeamChannel
    {
        if (! $by->isOwner()) {
            throw new UserFacing('Only the owner can make a team.');
        }

        return TeamChannel::query()->create(['key' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'name' => $name, 'icon' => 'hash', 'created_by' => $by->id]);
    }

    /** The private channel between two people. Made the first time one of them opens it. */
    public function directWith(User $me, User $other): TeamChannel
    {
        if ($me->is($other)) {
            throw new UserFacing('Pick someone else to write to.');
        }
        $ids = [$me->id, $other->id];
        sort($ids);

        $channel = TeamChannel::query()->firstOrCreate(['key' => 'direct-'.implode('-', $ids)], ['name' => 'Direct', 'kind' => 'direct', 'created_by' => $me->id]);
        foreach ($ids as $id) {
            $channel->members()->firstOrCreate(['user_id' => $id]);
        }

        return $channel;
    }

    public function mustSee(TeamChannel $channel, User $user): void
    {
        if ($channel->kind === 'direct' && ! $channel->members()->where('user_id', $user->id)->exists()) {
            abort(404);
        }
    }

    /** @param array{body: string, tag?: ?string, lead_id?: ?int, task_for?: ?int, due_at?: mixed} $data */
    public function post(TeamChannel $channel, array $data, User $by): TeamMessage
    {
        $this->mustSee($channel, $by);
        $body = trim($data['body']);

        return DB::transaction(function () use ($channel, $data, $by, $body) {
            $task = null;
            if (! empty($data['task_for'])) {
                $task = Task::query()->create([
                    'title' => $this->taskTitle($body), 'kind' => 'task', 'assigned_to' => $data['task_for'],
                    'created_by' => $by->id, 'lead_id' => $data['lead_id'] ?? null, 'due_at' => $data['due_at'] ?? agency()->now()->setTime(18, 0)->utc(),
                ]);
            }
            $message = TeamMessage::query()->create([
                'team_channel_id' => $channel->id, 'user_id' => $by->id, 'body' => $body, 'tag' => $data['tag'] ?? null, 'mentions' => $this->mentions($body),
                'lead_id' => $data['lead_id'] ?? null, 'task_id' => $task?->id, 'approval' => ($data['tag'] ?? null) === 'approval' ? 'pending' : null,
            ]);
            $this->markRead($channel, $by);

            return $message;
        });
    }

    public function answer(TeamMessage $message, bool $approve, User $by): void
    {
        $message->loadMissing('channel');
        $this->mustSee($message->channel, $by);
        if ($message->approval !== 'pending') {
            throw new UserFacing('This was already answered.');
        }
        if ($message->user_id === $by->id && ! $by->isOwner()) {
            throw new UserFacing('Someone else has to approve this.');
        }
        $message->update(['approval' => $approve ? 'approved' : 'declined', 'approved_by' => $by->id, 'approved_at' => now()]);
    }

    public function markRead(TeamChannel $channel, User $user): void
    {
        TeamChannelMember::query()->updateOrCreate(['team_channel_id' => $channel->id, 'user_id' => $user->id], ['last_read_at' => now()]);
    }

    /** @return Collection<int, array<string, mixed>> oldest first */
    public function messages(TeamChannel $channel, ?int $before = null, int $limit = 50): Collection
    {
        return $channel->messages()->with(['user.role', 'lead:id,name,ref', 'task.assignee:id,name', 'approver:id,name'])
            ->when($before, fn ($q) => $q->where('id', '<', $before))->latest('id')->limit($limit)->get()->reverse()->values()
            ->map(fn (TeamMessage $m) => [
                'id' => $m->id, 'body' => $m->body, 'tag' => $m->tag, 'at' => $m->created_at, 'by' => $m->user ? $m->user->brief() + ['role' => $m->user->role?->name] : null,
                'mentions' => $m->mentions, 'lead' => $m->lead?->only('id', 'name', 'ref'), 'approval' => $m->approval, 'approver' => $m->approver?->name,
                'task' => $m->task ? ['id' => $m->task->id, 'assignee' => $m->task->assignee?->brief(), 'due_at' => $m->task->due_at, 'done_at' => $m->task->done_at] : null,
            ]);
    }

    /**
     * One list for today: tasks others gave me, my own to-dos, and leads and
     * calls the CRM knows are due. Nothing here is a second copy.
     */
    public function myDay(User $user): array
    {
        $end = agency()->now()->endOfDay()->utc();
        $start = agency()->now()->startOfDay()->utc();

        $tasks = Task::query()->where('assigned_to', $user->id)->visibleTo($user)->with(['author:id,name', 'lead:id,name'])
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('done_at')->where(fn ($q) => $q->where('due_at', '<=', $end)->orWhereNull('due_at')))->orWhereBetween('done_at', [$start, $end]))
            ->orderByRaw('done_at is not null, due_at is null, due_at asc')->limit(60)->get()->map($this->taskRow(...));

        $leads = Lead::query()->open()->where('assigned_to', $user->id)->where('next_follow_up_at', '<=', $end)->orderBy('next_follow_up_at')->limit(20)->get()
            ->map(fn (Lead $lead) => ['id' => "lead-{$lead->id}", 'source' => 'crm', 'title' => "Follow up {$lead->name}", 'due_at' => $lead->next_follow_up_at, 'done' => false, 'late' => $lead->next_follow_up_at->isPast(), 'note' => $lead->next_action, 'url' => route('leads.show', $lead->id, false)]);

        $coming = Task::query()->pending()->where('assigned_to', $user->id)->visibleTo($user)->with(['author:id,name', 'lead:id,name'])->where('due_at', '>', $end)->orderBy('due_at')->limit(20)->get()->map($this->taskRow(...));

        return ['today' => $tasks->concat($leads)->values(), 'coming' => $coming, 'left' => $tasks->where('done', false)->count() + $leads->count()];
    }

    public function openWork(): Collection
    {
        return Task::query()->pending()->where('kind', '<>', 'personal')->whereNotNull('assigned_to')->with(['assignee:id,name', 'author:id,name', 'lead:id,name'])->orderByRaw('due_at is null, due_at asc')->limit(60)->get()->map($this->taskRow(...));
    }

    private function taskRow(Task $task): array
    {
        return [
            'id' => $task->id, 'source' => $task->kind === 'personal' || $task->created_by === $task->assigned_to ? 'own' : 'team', 'title' => $task->title, 'note' => $task->note, 'due_at' => $task->due_at,
            'done' => $task->done_at !== null, 'late' => $task->done_at === null && (bool) $task->due_at?->isPast(), 'from' => $task->author?->name, 'assignee' => $task->relationLoaded('assignee') ? $task->assignee?->brief() : null,
            'lead' => $task->lead?->only('id', 'name'), 'url' => match (true) {
                $task->lead_id !== null => route('leads.show', $task->lead_id, false),
                $task->campaign_id !== null => route('marketing.show', $task->campaign_id, false),
                default => null,
            },
        ];
    }

    /** The message without the names in it: "@Sara Iqbal check the papers" becomes "Check the papers". */
    private function taskTitle(string $body): string
    {
        $text = Str::squish(preg_replace('/@\p{L}+(?:\s\p{Lu}\p{L}+)?/u', '', $body) ?? $body);

        return Str::limit(preg_replace_callback('/(^|[.!?]\s)(\p{Ll})/u', fn (array $m) => $m[1].mb_strtoupper($m[2]), $text) ?? $text, 200);
    }

    /** Ids of the people named with @ in a message. */
    private function mentions(string $body): array
    {
        if (! str_contains($body, '@')) {
            return [];
        }
        $text = mb_strtolower($body);

        return User::query()->where('is_active', true)->get(['id', 'name'])
            ->filter(fn (User $user) => str_contains($text, '@'.mb_strtolower($user->name)) || preg_match('/@'.preg_quote(mb_strtolower(Str::before($user->name, ' ')), '/').'\b/u', $text))
            ->pluck('id')->values()->all();
    }
}
