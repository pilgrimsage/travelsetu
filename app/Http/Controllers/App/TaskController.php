<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** To-dos and reminders. They are used on the calendar, the lead page and in Team Space. */
class TaskController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, isNew: true);
        $kind = $data['kind'] ?? 'task';
        Task::query()->create(['created_by' => $request->user()->id, 'kind' => $kind, 'assigned_to' => $data['assigned_to'] ?? $request->user()->id] + $data);

        return $this->done($kind === 'reminder' ? 'Reminder set.' : 'Added to the list.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->mustSee($request, $task);
        $data = $this->validated($request, isNew: false);
        if (array_key_exists('done', $data)) {
            $data += $data['done'] ? ['done_at' => $task->done_at ?? now(), 'done_by' => $request->user()->id] : ['done_at' => null, 'done_by' => null];
            unset($data['done']);
        }
        $task->update($data);

        return $this->done();
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->mustSee($request, $task);
        $task->delete();

        return $this->done('Removed.');
    }

    private function validated(Request $request, bool $isNew): array
    {
        $data = $request->validate([
            'title' => [$isNew ? 'required' : 'sometimes', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
            'kind' => ['sometimes', Rule::in(['task', 'reminder', 'personal'])],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'done' => ['sometimes', 'boolean'],
        ], ['title.required' => 'Write what has to be done.']);
        if (isset($data['due_at'])) {
            $data['due_at'] = agency()->localTime(str_replace('T', ' ', $data['due_at']));
        }

        return $data;
    }

    /** Personal to-dos belong to the person who wrote them. */
    private function mustSee(Request $request, Task $task): void
    {
        abort_if($task->kind === 'personal' && $task->created_by !== $request->user()->id, 404);
    }
}
