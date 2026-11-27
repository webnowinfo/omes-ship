<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use Illuminate\Validation\ValidationException;

/**
 * The punch list (docs/shipbuilding §7.1): raised on a walk-down by yard QC,
 * the owner or class; cleared by the yard; verified by the party that raised
 * it — or sent back to open — then closed.
 */
class PunchService
{
    public function raise(Project $project, array $data, User $by): PunchItem
    {
        return PunchItem::create([
            ...$data,
            'project_id' => $project->id,
            'punch_no' => filled($data['punch_no'] ?? null) ? $data['punch_no'] : $this->nextNumber($project),
            'raised_by_id' => $by->id,
        ]);
    }

    /** The next free number of the project: PL-0001, PL-0002, … */
    public function nextNumber(Project $project): string
    {
        $last = PunchItem::withTrashed()->where('project_id', $project->id)->where('punch_no', 'like', 'PL-%')->pluck('punch_no')
            ->map(fn ($n) => (int) substr($n, 3))->max() ?? 0;

        return sprintf('PL-%04d', $last + 1);
    }

    public function clear(PunchItem $item, ?string $note, User $by): void
    {
        $this->assertStatus($item, 'open', __('Only an open punch item is cleared.'));
        $item->forceFill(['status' => 'cleared', 'cleared_at' => now(), 'cleared_by_id' => $by->id, 'clearance_note' => filled($note) ? $note : null])->save();
    }

    /**
     * The raising party accepts the clearance. `$party` is the party of the
     * person verifying: portal users verify only what their party raised.
     */
    public function verify(PunchItem $item, User $by, ?string $party = null): void
    {
        $this->assertStatus($item, 'cleared', __('Only a cleared punch item is verified.'));
        $this->assertParty($item, $party);
        $item->forceFill(['status' => 'verified', 'verified_at' => now(), 'verified_by_id' => $by->id])->save();
    }

    /** The raising party does not accept the clearance: back to open. */
    public function reject(PunchItem $item, ?string $note, ?string $party = null): void
    {
        $this->assertStatus($item, 'cleared', __('Only a cleared punch item can be sent back.'));
        $this->assertParty($item, $party);
        $item->forceFill([
            'status' => 'open', 'cleared_at' => null, 'cleared_by_id' => null,
            'clearance_note' => filled($note) ? __('Not accepted: :note', ['note' => $note]) : null,
        ])->save();
    }

    public function close(PunchItem $item, User $by): void
    {
        $this->assertStatus($item, 'verified', __('Only a verified punch item is closed.'));
        $item->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by_id' => $by->id])->save();
    }

    /** Phase 5b: the owner accepts a category-C item staying open at delivery. */
    public function ownerAgree(PunchItem $item, User $by): void
    {
        if ($item->category !== 'C' || ! $item->isOpen()) {
            throw ValidationException::withMessages(['status' => __('Only an open category-C punch item can stay open at delivery.')]);
        }
        if ($item->owner_agreed_at) {
            throw ValidationException::withMessages(['status' => __('The owner has already agreed to :punch staying open.', ['punch' => $item->punch_no])]);
        }
        $item->forceFill(['owner_agreed_at' => now(), 'owner_agreed_by_id' => $by->id])->save();
    }

    private function assertStatus(PunchItem $item, string $status, string $message): void
    {
        if ($item->status !== $status) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function assertParty(PunchItem $item, ?string $party): void
    {
        if ($party !== null && $party !== $item->raised_by_party) {
            throw ValidationException::withMessages(['status' => __('Only the party that raised :punch verifies it.', ['punch' => $item->punch_no])]);
        }
    }
}
