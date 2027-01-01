<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use App\Models\BoardDocument;
use App\Models\BoardMember;
use App\Models\BoardResolution;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardSearchController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $term = trim($validated['q'] ?? '');
        $meetings = $request->user()->visibleBoardMeetings();
        $meetingIds = fn () => $request->user()->visibleBoardMeetings()->select('id');

        return Inertia::render('board/search', [
            'query' => $term,
            'results' => $term === '' ? [] : [
                'meetings' => $meetings->where(fn ($query) => $query
                    ->where('title', 'like', "%{$term}%")
                    ->orWhere('reference_number', 'like', "%{$term}%"))
                    ->limit(10)->get(['id', 'title', 'reference_number', 'meeting_date', 'status']),
                'members' => $request->user()->can('members.view')
                    ? BoardMember::where(fn ($query) => $query
                        ->where('full_name', 'like', "%{$term}%")
                        ->orWhere('member_id', 'like', "%{$term}%"))
                        ->limit(10)->get(['id', 'full_name', 'member_id', 'membership_type'])
                    : [],
                'resolutions' => $request->user()->can('resolutions.view')
                    ? BoardResolution::whereIn('meeting_id', $meetingIds())
                        ->where(fn ($query) => $query
                            ->where('title', 'like', "%{$term}%")
                            ->orWhere('reference_number', 'like', "%{$term}%"))
                        ->limit(10)->get(['id', 'meeting_id', 'title', 'reference_number', 'status'])
                    : [],
                'actions' => $request->user()->can('actions.view')
                    ? ActionItem::whereIn('meeting_id', $meetingIds())
                        ->when($request->user()->role === 'action_responsible', fn ($query) => $query->where('responsible_user_id', $request->user()->id))
                        ->where(fn ($query) => $query
                            ->where('description', 'like', "%{$term}%")
                            ->orWhere('reference_number', 'like', "%{$term}%"))
                        ->limit(10)->get(['id', 'meeting_id', 'description', 'reference_number', 'status'])
                    : [],
                'documents' => $request->user()->can('documents.view')
                    ? BoardDocument::whereIn('meeting_id', $meetingIds())
                        ->when(! $request->user()->can('documents.confidential'), fn ($query) => $query->where('confidentiality', 'Internal'))
                        ->where(fn ($query) => $query
                            ->where('title', 'like', "%{$term}%")
                            ->orWhere('reference_number', 'like', "%{$term}%"))
                        ->limit(10)->get(['id', 'meeting_id', 'title', 'reference_number', 'confidentiality'])
                    : [],
            ],
        ]);
    }
}
