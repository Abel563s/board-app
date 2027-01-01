<?php

namespace App\Http\Controllers;

use App\Models\BoardMember;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BoardMemberController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->with('boardMember')
            ->when($request->search, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('role', 'like', "%{$search}%")
                ->orWhereHas('boardMember', fn ($members) => $members->where('member_id', 'like', "%{$search}%"))))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_label' => match ($user->role) {
                    'system_administrator' => 'Admin',
                    'board_member' => 'Board Member',
                    default => str($user->role)->headline()->toString(),
                },
                'department' => $user->department,
                'board_member' => $user->boardMember?->only([
                    'id', 'member_id', 'position', 'department', 'status',
                ]),
            ]);

        return Inertia::render('board/members/index', [
            'users' => $users,
            'filters' => $request->only('search'),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        try {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'role' => ['required', Rule::in(['admin', 'board_member'])],
                'password' => ['required', 'string', 'min:12', 'confirmed'],
                'position' => ['nullable', 'string', 'max:255'],
                'department' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50'],
            ]);

            // Convert empty strings to null for nullable fields
            foreach (['position', 'department', 'phone'] as $field) {
                if ($data[$field] === '') {
                    $data[$field] = null;
                }
            }

            // Auto-generate Member ID
            $memberId = 'BM-' . strtoupper(uniqid());

            $user = DB::transaction(function () use ($data, $memberId): User {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => $data['role'] === 'admin' ? 'system_administrator' : 'board_member',
                    'department' => $data['department'] ?? null,
                ]);
                $user->markEmailAsVerified();

                if ($data['role'] === 'board_member') {
                    BoardMember::create([
                        'user_id' => $user->id,
                        'member_id' => $memberId,
                        'full_name' => $data['name'],
                        'position' => $data['position'] ?? null,
                        'organization' => 'Ethiopian Engineering Corporation',
                        'department' => $data['department'] ?? null,
                        'email' => $data['email'],
                        'phone' => $data['phone'] ?? null,
                        'membership_type' => 'Board Member',
                        'appointment_date' => now(),
                        'status' => 'Active',
                    ]);
                }

                return $user;
            });

            $logger->log($request, 'user.created', $user, null, $user->only(['name', 'email', 'role', 'department']));

            return back()->with('success', $user->role === 'system_administrator'
                ? 'Admin account created successfully.'
                : 'Board Member account created successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['create' => $e->getMessage()])->withInput();
        }
    }

    public function update(Request $request, BoardMember $member, ActivityLogger $logger): RedirectResponse
    {
        try {
            $data = $request->validate([
                'member_id' => ['nullable', 'string', 'max:50', Rule::unique('board_members', 'member_id')->ignore($member->id)],
                'full_name' => ['required', 'string', 'max:255'],
                'position' => ['nullable', 'string', 'max:255'],
                'organization' => ['nullable', 'string', 'max:255'],
                'department' => ['nullable', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50'],
                'membership_type' => ['nullable', 'string'],
                'appointment_date' => ['nullable', 'date'],
                'membership_end_date' => ['nullable', 'date', 'after_or_equal:appointment_date'],
                'status' => ['required', Rule::in(['Active', 'Inactive'])],
                'biography' => ['nullable', 'string'],
                'remarks' => ['nullable', 'string'],
            ]);

            foreach (['member_id', 'position', 'department', 'phone', 'appointment_date', 'membership_end_date'] as $field) {
                if ($data[$field] === '') {
                    $data[$field] = null;
                }
            }

            $user = User::where('email', $data['email'])->first();

            if ($user && BoardMember::where('user_id', $user->id)->where('id', '!=', $member->id)->exists()) {
                return back()->withErrors(['email' => 'This user is already linked to a board member record.']);
            }

            $data['user_id'] = $user?->id;
            $before = $member->only(['member_id', 'full_name', 'position', 'department', 'email', 'membership_type', 'status']);
            $member->update($data);
            $logger->log($request, 'board_member.updated', $member, $before, $member->only(array_keys($before)));

            return back()->with('success', 'Board member updated successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['update' => $e->getMessage()])->withInput();
        }
    }

    public function destroy(string $id): \Illuminate\Http\RedirectResponse
    {
        // Try to find a board member record first
        $member = BoardMember::find($id);
        if ($member) {
            $userId = $member->user_id;
            $member->delete();
            if ($userId) {
                \App\Models\User::where('id', $userId)->delete();
            }
            return back()->with('success', 'Board member deleted successfully.');
        }

        // Fall back to deleting the user directly
        $user = \App\Models\User::find($id);
        if ($user) {
            $user->boardMember?->delete();
            $user->delete();
            return back()->with('success', 'Member deleted successfully.');
        }

        return back()->withErrors(['delete' => 'Member not found.']);
    }
}
