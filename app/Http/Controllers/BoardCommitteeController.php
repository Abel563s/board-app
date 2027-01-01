<?php

namespace App\Http\Controllers;

use App\Models\BoardCommittee;
use App\Models\BoardMember;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BoardCommitteeController extends Controller
{
    public function index(): Response
    {
        $user = request()->user();
        $committees = BoardCommittee::query();

        if (! in_array($user?->role, ['system_administrator', 'board_secretary', 'board_chairperson'], true)) {
            $memberId = BoardMember::where('user_id', $user?->id)->value('id');
            $committees->when(
                $memberId,
                fn ($query) => $query->whereHas('members', fn ($members) => $members->whereKey($memberId)),
                fn ($query) => $query->whereRaw('1 = 0'),
            );
        }

        return Inertia::render('board/committees/index', [
            'committees' => $committees->with(['chairperson', 'members'])
                ->withCount('members')
                ->orderBy('name')
                ->paginate(15),
            'members' => BoardMember::where('status', 'Active')->orderBy('full_name')->get(['id', 'full_name']),
            'canManage' => $user?->can('committees.manage') ?? false,
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:board_committees,name'],
            'responsibilities' => ['nullable', 'string'],
            'chairperson_id' => ['nullable', 'exists:board_members,id'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['integer', 'distinct', 'exists:board_members,id'],
        ]);

        $memberIds = $data['member_ids'] ?? [];
        unset($data['member_ids']);

        $committee = DB::transaction(function () use ($data, $memberIds) {
            $committee = BoardCommittee::create($data);
            $this->setActiveMembers($committee, $memberIds);

            return $committee;
        });
        $logger->log($request, 'committee.created', $committee, null, $committee->only(['name', 'status', 'chairperson_id']));

        return back()->with('success', 'Committee created successfully.');
    }

    public function update(Request $request, BoardCommittee $committee, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('board_committees', 'name')->ignore($committee->id)],
            'responsibilities' => ['nullable', 'string'],
            'chairperson_id' => ['nullable', 'exists:board_members,id'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['integer', 'distinct', 'exists:board_members,id'],
        ]);

        $before = $committee->only(['name', 'responsibilities', 'chairperson_id', 'status']);
        $memberIds = $data['member_ids'] ?? $committee->members()->pluck('board_members.id')->all();
        unset($data['member_ids']);

        DB::transaction(function () use ($committee, $data, $memberIds): void {
            $committee->update($data);
            $this->setActiveMembers($committee, $memberIds);
        });
        $logger->log($request, 'committee.updated', $committee, $before, $committee->only(array_keys($before)));

        return back()->with('success', 'Committee updated successfully.');
    }

    public function destroy(Request $request, BoardCommittee $committee, ActivityLogger $logger): RedirectResponse
    {
        $before = $committee->only(['name', 'status']);
        $committee->delete();
        $logger->log($request, 'committee.deleted', $committee, $before);

        return back()->with('success', 'Committee archived successfully.');
    }

    /**
     * @param  array<int, int|string>  $memberIds
     */
    private function setActiveMembers(BoardCommittee $committee, array $memberIds): void
    {
        $memberIds = array_map('intval', $memberIds);
        $activeIds = $committee->members()->pluck('board_members.id')->all();
        $leavingIds = array_values(array_diff($activeIds, $memberIds));

        if ($leavingIds) {
            DB::table('board_committee_members')
                ->where('committee_id', $committee->id)
                ->whereNull('left_at')
                ->whereIn('member_id', $leavingIds)
                ->update(['left_at' => now(), 'updated_at' => now()]);
        }

        foreach (array_diff($memberIds, $activeIds) as $memberId) {
            DB::table('board_committee_members')->insert([
                'committee_id' => $committee->id,
                'member_id' => $memberId,
                'role' => 'Committee Member',
                'joined_at' => now(),
                'left_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
