<?php

namespace App\Http\Controllers;

use App\Models\BoardDocument;
use App\Models\BoardMeeting;
use App\Services\ActivityLogger;
use App\Services\ReferenceNumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BoardDocumentController extends Controller
{
    public function index(BoardMeeting $meeting): Response
    {
        abort_unless(request()->user()->canAccessBoardMeeting($meeting), 403);

        $documents = $meeting->documents()
            ->when(
                ! request()->user()->can('documents.confidential'),
                fn ($query) => $query->where('confidentiality', 'Internal'),
            )
            ->latest()
            ->get([
                'id', 'meeting_id', 'reference_number', 'title', 'category',
                'original_name', 'file_size', 'version', 'status', 'confidentiality', 'created_at',
            ])
            ->values();

        return Inertia::render('board/meetings/documents', [
            'meeting' => $meeting->only(['id', 'reference_number', 'title']),
            'documents' => $documents->values(),
            'canManage' => request()->user()->can('documents.manage'),
            'canManageConfidential' => request()->user()->can('documents.confidential'),
        ]);
    }

    public function store(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'agenda_id' => ['nullable', 'integer', Rule::exists('meeting_agendas', 'id')->where('meeting_id', $meeting->id)],
            'department' => ['nullable', 'string', 'max:255'],
            'confidentiality' => ['required', Rule::in(['Internal', 'Restricted', 'Confidential'])],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx', 'max:25600'],
        ]);

        abort_if(
            $data['confidentiality'] !== 'Internal' && ! $request->user()->can('documents.confidential'),
            403,
        );

        $path = $request->file('file')->store('board-documents/'.$meeting->id, 'local');
        if ($path === false) {
            throw new \RuntimeException('Unable to store uploaded board document.');
        }

        try {
            $document = DB::transaction(function () use ($request, $meeting, $data, $path) {
                return $meeting->documents()->create([
                    'agenda_id' => $data['agenda_id'] ?? null,
                    'reference_number' => ReferenceNumberGenerator::next(new BoardDocument, 'DOC'),
                    'title' => $data['title'],
                    'category' => $data['category'],
                    'submitted_by' => $request->user()->id,
                    'department' => $data['department'] ?? null,
                    'file_path' => $path,
                    'original_name' => $request->file('file')->getClientOriginalName(),
                    'mime_type' => $request->file('file')->getMimeType() ?? 'application/octet-stream',
                    'file_size' => $request->file('file')->getSize(),
                    'confidentiality' => $data['confidentiality'],
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        $logger->log($request, 'document.uploaded', $document, null, $document->only([
            'reference_number', 'title', 'category', 'confidentiality', 'meeting_id',
        ]));

        return back()->with('success', 'Board paper uploaded.');
    }

    public function download(Request $request, BoardDocument $document, ActivityLogger $logger): StreamedResponse
    {
        abort_unless($request->user()->can('meetings.view'), 403);
        abort_unless($document->meeting instanceof BoardMeeting, 404);
        abort_unless($request->user()->canAccessBoardMeeting($document->meeting), 403);
        abort_if($document->confidentiality !== 'Internal' && ! $request->user()->can('documents.confidential'), 403);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404, 'Document file is missing.');

        $logger->log($request, 'document.downloaded', $document);

        return Storage::disk('local')->download(
            $document->file_path,
            basename($document->original_name),
            ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function destroy(Request $request, BoardMeeting $meeting, BoardDocument $document, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        abort_unless((int) $document->meeting_id === (int) $meeting->id, 404);
        $before = $document->only(['reference_number', 'title', 'confidentiality']);
        $path = $document->file_path;
        $document->delete();

        if (! Storage::disk('local')->delete($path)) {
            report(new \RuntimeException("Unable to remove archived board document {$document->getKey()}."));
        }

        $logger->log($request, 'document.deleted', $document, $before);

        return back()->with('success', 'Board paper archived.');
    }
}
