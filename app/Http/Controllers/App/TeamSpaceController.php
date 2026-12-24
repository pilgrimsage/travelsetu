<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\TeamChannel;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\Team\TeamRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Team chat, and one list of what each person has to do today. */
class TeamSpaceController extends Controller
{
    private const PAGE = 50;

    public function __construct(private readonly TeamRoom $room) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $channels = $this->room->channels($user);
        $open = $channels->firstWhere('id', (int) $request->query('c')) ?? $channels->first();
        $channel = $open ? TeamChannel::query()->findOrFail($open['id']) : null;
        $shown = min(self::PAGE * max(1, (int) $request->query('pages', 1)), 1000);
        $unreadBefore = $open['unread'] ?? 0;
        // Whoever opens a channel has read it.
        $channel && $unreadBefore && $this->room->markRead($channel, $user);

        return Inertia::render('teamspace/Index', [
            'channels' => $channels->map(fn (array $row) => $row['id'] === ($open['id'] ?? null) ? ['unread' => 0] + $row : $row)->all(),
            'open' => $open ? ['id' => $open['id'], 'kind' => $open['kind'], 'name' => $open['name'], 'icon' => $open['icon'], 'new' => $unreadBefore] : null,
            'messages' => fn () => $channel ? $this->room->messages($channel, null, $shown)->all() : [],
            'hasMore' => fn () => $channel !== null && $channel->messages()->count() > $shown,
            'people' => fn () => $this->people(),
            'day' => fn () => $this->room->myDay($user),
            'work' => fn () => $this->room->openWork()->all(),
            'stamp' => $this->room->stamp($user),
        ]);
    }

    /** Asked every few seconds while someone looks at the page or has the bubble on. */
    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['stamp' => $this->room->stamp($user), 'unread' => $this->room->unreadTotal($user)] + ($request->boolean('full') ? [
            'messages' => $this->room->unreadMessages($user), 'work' => $this->room->openWork()->where('assignee.id', $user->id)->take(6)->values(),
        ] : []));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']], ['name.required' => 'Give the team a name.']);
        $channel = $this->room->makeTeam(trim($data['name']), $request->user());

        return redirect()->route('team-space', ['c' => $channel->id])->with('success', "{$channel->name} is ready.");
    }

    public function direct(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->agency_id === agency()->id && $user->is_active, 404);

        return redirect()->route('team-space', ['c' => $this->room->directWith($request->user(), $user)->id]);
    }

    public function post(Request $request, TeamChannel $channel): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'tag' => ['nullable', Rule::in(array_keys(TeamRoom::TAGS))],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'task_for' => ['nullable', 'integer', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], ['body.required' => 'Write a message first.']);
        if (isset($data['due_at'])) {
            $data['due_at'] = agency()->localTime(str_replace('T', ' ', $data['due_at']));
        }
        $this->room->post($channel, $data, $request->user());

        return $this->done();
    }

    public function answer(Request $request, TeamMessage $message): RedirectResponse
    {
        $approve = $request->validate(['approve' => ['required', 'boolean']])['approve'];
        $this->room->answer($message, $approve, $request->user());

        return $this->done($approve ? 'Approved.' : 'Declined.');
    }

    /** Colleagues who can open Team Space. No phone numbers are shared here. */
    private function people(): array
    {
        return User::query()->with('role')->where('is_active', true)->orderBy('name')->get()->filter(fn (User $user) => $user->canOpen('teamspace'))
            ->map(fn (User $user) => $user->brief() + ['role' => $user->role?->name, 'photo' => $user->photoUrl(), 'online' => (bool) $user->last_seen_at?->isAfter(now()->subMinutes(10))])->values()->all();
    }
}
