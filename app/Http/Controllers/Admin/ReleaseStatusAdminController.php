<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReleaseStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeReleaseStatusRequest;
use App\Models\Contracts\ReleaseStatusContent;
use App\Services\ReleaseStatus\ReleaseChange;
use App\Services\ReleaseStatus\ReleaseDependencies;
use App\Services\ReleaseStatus\ReleaseStatusTransitioner;
use App\Support\ReleaseStatus\ReleaseContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Moves game content along Beta, Spoiler, Released. Everything here is behind `permission:manage_release_status`; withdrawing a Released
 * item back to Beta is checked again in the transitioner (super admin only, with a note).
 */
class ReleaseStatusAdminController extends Controller
{
    public function __construct(
        private readonly ReleaseStatusTransitioner $transitioner,
        private readonly ReleaseDependencies $dependencies,
    ) {}

    /** Everything that is not Released yet, across all types, with filters. */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'type' => ['nullable', Rule::in(ReleaseContent::keys())],
            'status' => ['nullable', Rule::in([ReleaseStatusEnum::Spoiler->value, ReleaseStatusEnum::Beta->value])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $types = isset($validated['type']) ? [$validated['type']] : ReleaseContent::keys();
        $items = collect();

        foreach ($types as $type) {
            $query = ReleaseContent::query($type)
                ->where('release_status', '!=', ReleaseStatusEnum::Released->value)
                ->when(isset($validated['status']), fn ($q) => $q->where('release_status', $validated['status']));

            foreach ($query->get() as $model) {
                $items->push(ReleaseContent::describe($model, $request->user()));
            }
        }

        if (filled($validated['q'] ?? null)) {
            $needle = mb_strtolower($validated['q']);
            $items = $items->filter(fn (array $row) => str_contains(mb_strtolower($row['name']), $needle));
        }

        return inertia('Admin/ReleaseStatus/Index', [
            'items' => $items->sortBy([['release_status', 'desc'], ['type_label', 'asc'], ['name', 'asc']])->values(),
            'types' => ReleaseContent::labels(),
            'filters' => [
                'type' => $validated['type'] ?? null,
                'status' => $validated['status'] ?? null,
                'q' => $validated['q'] ?? null,
            ],
            'can_withdraw' => (bool) $request->user()?->hasRole('super_admin'),
        ]);
    }

    /** What promoting this item to `status` would bring along (JSON, for the confirmation on the item's own form). */
    public function dependencies(Request $request, string $type, int $id): JsonResponse
    {
        $to = ReleaseStatusEnum::tryFrom((string) $request->query('status')) ?? ReleaseStatusEnum::Released;
        $model = ReleaseContent::query($type)->findOrFail($id);

        return response()->json([
            'items' => $this->dependencies->lessReleased($model, $to)->map(fn (Model $m) => ReleaseContent::describe($m, $request->user()))->values(),
        ]);
    }

    public function update(ChangeReleaseStatusRequest $request, string $type, int $id): RedirectResponse
    {
        $changes = $this->apply($request, [['type' => $type, 'id' => $id]]);

        return redirect()->back()->withMessage($this->summary($changes, $request->status()));
    }

    public function bulk(ChangeReleaseStatusRequest $request): RedirectResponse
    {
        $items = (array) $request->validated('items', []);
        abort_if($items === [], 422, 'Pick at least one item.');

        $changes = $this->apply($request, $items);

        return redirect()->back()->withMessage($this->summary($changes, $request->status()));
    }

    /**
     * @param  list<array{type: string, id: int|string}>  $items
     * @return Collection<int, ReleaseChange>
     */
    private function apply(ChangeReleaseStatusRequest $request, array $items): Collection
    {
        $to = $request->status();
        $note = $request->validated('note');
        $actor = $request->user();
        $changes = collect();
        $seen = [];

        foreach ($items as $item) {
            $model = ReleaseContent::query($item['type'])->find($item['id']);

            // What it needs goes first, so a character is never public with a hidden ability. But only when the item itself can make the move:
            // otherwise its parts would go public while the item stays where it is.
            $parentCanMove = $model instanceof ReleaseStatusContent
                && ($model->releaseStatus() === $to || $model->releaseStatus()->canTransitionTo($to));
            $batch = $model && $parentCanMove && $request->boolean('with_dependencies')
                ? $this->dependencies->lessReleased($model, $to)->map(fn (Model $m) => ['type' => ReleaseContent::typeOf($m), 'id' => $m->getKey()])->all()
                : [];
            $batch[] = $item;

            foreach ($batch as $entry) {
                $key = $entry['type'].':'.$entry['id'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $changes->push($this->transitioner->change($entry['type'], $entry['id'], $to, $actor, $note));
            }
        }

        return $changes;
    }

    /** @param Collection<int, ReleaseChange> $changes */
    private function summary(Collection $changes, ReleaseStatusEnum $to): string
    {
        $done = $changes->filter->changed()->count();
        $rejected = $changes->where('outcome', ReleaseChange::REJECTED);

        $text = $done === 0 ? 'Nothing changed.' : "Moved {$done} ".($done === 1 ? 'item' : 'items')." to {$to->label()}.";
        if ($rejected->isNotEmpty()) {
            $text .= ' Skipped '.$rejected->count().': '.$rejected->map(
                fn (ReleaseChange $c) => ($c->model ? ReleaseContent::name($c->model).' ('.$c->reason.')' : $c->reason),
            )->take(3)->implode('; ').($rejected->count() > 3 ? '; and more.' : '.');
        }

        return $text;
    }
}
