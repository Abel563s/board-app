<?php

namespace App\Http\Controllers;

use App\Models\GuidelineDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

class BoardGuidelineController extends Controller
{
    private const STATUSES = ['Draft', 'Published', 'Archived'];

    public function index(Request $request): Response
    {
        $canManage = $request->user()->can('guidelines.manage');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'sort' => ['nullable', Rule::in(['publication_date', 'updated_at', 'title'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $baseQuery = GuidelineDocument::query()->where('is_current', true);
        if (! $canManage) {
            $baseQuery->where('status', 'Published');
        } elseif (! empty($filters['status'])) {
            $baseQuery->where('status', $filters['status']);
        }

        $documents = (clone $baseQuery)
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->orderBy($filters['sort'] ?? 'publication_date', $filters['direction'] ?? 'desc')
            ->orderByDesc('updated_at')
            ->paginate(12)
            ->withQueryString();

        $versionsByFamily = $canManage
            ? GuidelineDocument::query()
                ->whereIn('family_id', $documents->getCollection()->pluck('family_id')->unique())
                ->orderByDesc('version')
                ->get([
                    'id', 'family_id', 'version', 'is_current', 'title', 'publication_date', 'status', 'file_size',
                ])
                ->groupBy('family_id')
            : collect();
        $documents->through(fn (GuidelineDocument $document) => [
            ...$this->documentData($document),
            'versions' => $canManage
                ? ($versionsByFamily->get($document->family_id, collect())->map(fn (GuidelineDocument $version) => [
                    ...$version->only(['id', 'version', 'is_current', 'title', 'status', 'file_size']),
                    'publication_date' => $version->publication_date?->toDateString(),
                    'viewUrl' => route('board.guidelines.viewer', $version, false),
                    'downloadUrl' => route('board.guidelines.download', $version, false),
                ])->values())
                : [],
        ]);

        $published = GuidelineDocument::query()
            ->where('is_current', true)
            ->where('status', 'Published');

        $categories = (clone $baseQuery)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values();

        return Inertia::render('board/guidelines/index', [
            'documents' => $documents,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'category' => $filters['category'] ?? '',
                'status' => $canManage ? ($filters['status'] ?? '') : '',
                'sort' => $filters['sort'] ?? 'publication_date',
                'direction' => $filters['direction'] ?? 'desc',
            ],
            'categories' => $categories,
            'canManage' => $canManage,
            'stats' => [
                'published' => (clone $published)->count(),
                'latestUpdated' => (clone $published)->max('updated_at'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedDocument($request);
        $this->assertPublicationDate($data);
        $this->assertPdfIntegrity($request);
        $familyId = (string) Str::uuid();
        $path = $this->storePdf($request, $familyId);

        try {
            GuidelineDocument::query()->create([
                'family_id' => $familyId,
                'version' => (int) $data['version'],
                'is_current' => true,
                ...$this->documentAttributes($request, $data, $path),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return to_route('board.guidelines.index')->with('success', 'Guideline uploaded.');
    }

    public function storeVersion(Request $request, GuidelineDocument $guideline): RedirectResponse
    {
        $data = $this->validatedDocument($request);
        $this->assertPublicationDate($data);
        $this->assertPdfIntegrity($request);
        $path = $this->storePdf($request, $guideline->family_id);

        try {
            $newVersion = DB::transaction(function () use ($request, $guideline, $data, $path): GuidelineDocument {
                $current = GuidelineDocument::query()
                    ->where('family_id', $guideline->family_id)
                    ->lockForUpdate()
                    ->orderByDesc('version')
                    ->get();
                $version = (int) $data['version'];
                if ($version <= (int) $current->max('version')) {
                    throw ValidationException::withMessages([
                        'version' => 'The new version number must be greater than the latest version.',
                    ]);
                }

                GuidelineDocument::query()
                    ->where('family_id', $guideline->family_id)
                    ->toBase()
                    ->update(['is_current' => false]);

                return GuidelineDocument::query()->create([
                    'family_id' => $guideline->family_id,
                    'version' => $version,
                    'is_current' => true,
                    ...$this->documentAttributes($request, $data, $path),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return to_route('board.guidelines.index')
            ->with('success', 'A new guideline version was uploaded.');
    }

    public function update(Request $request, GuidelineDocument $guideline): RedirectResponse
    {
        abort_unless($guideline->is_current, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', 'string', 'max:120'],
            'publication_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);
        if ($data['status'] === 'Published' && empty($data['publication_date'])) {
            throw ValidationException::withMessages([
                'publication_date' => 'A publication date is required before publishing.',
            ]);
        }

        $guideline->update($data);

        return back()->with('success', 'Guideline details updated.');
    }

    public function destroy(GuidelineDocument $guideline): RedirectResponse
    {
        $path = $guideline->file_path;
        $familyId = $guideline->family_id;

        DB::transaction(function () use ($guideline, $familyId): void {
            if ($guideline->is_current) {
                $previous = GuidelineDocument::query()
                    ->where('family_id', $familyId)
                    ->whereKeyNot($guideline->getKey())
                    ->orderByDesc('version')
                    ->first();
                $previous?->update(['is_current' => true]);
            }

            $guideline->delete();
        });

        if (! Storage::disk('local')->delete($path)) {
            report(new \RuntimeException("Unable to remove guideline file {$guideline->getKey()}."));
        }

        return to_route('board.guidelines.index')->with('success', 'Guideline version removed.');
    }

    public function file(Request $request, GuidelineDocument $guideline): \Illuminate\Http\Response
    {
        return $this->pdfResponse($request, $guideline, false);
    }

    public function viewer(Request $request, GuidelineDocument $guideline): Response
    {
        $canManage = $request->user()->can('guidelines.manage');
        abort_unless($this->isReadable($guideline, $canManage), 404);

        return Inertia::render('board/guidelines/open', [
            'document' => $this->documentData($guideline),
            'fileUrl' => route('board.guidelines.file', $guideline, false),
            'downloadUrl' => route('board.guidelines.download', $guideline, false),
        ]);
    }

    public function download(Request $request, GuidelineDocument $guideline): \Illuminate\Http\Response
    {
        return $this->pdfResponse($request, $guideline, true);
    }

    private function pdfResponse(Request $request, GuidelineDocument $guideline, bool $download): \Illuminate\Http\Response
    {
        abort_unless($this->isReadable($guideline, $request->user()->can('guidelines.manage')), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($guideline->file_path), 404, 'Guideline file is missing.');
        $contents = $disk->get($guideline->file_path);

        $disposition = HeaderUtils::makeDisposition(
            $download ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
            $guideline->original_filename,
            'guideline.pdf',
        );

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) strlen($contents),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Accept-Ranges' => 'none',
        ]);
    }

    private function validatedDocument(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', 'string', 'max:120'],
            'version' => ['required', 'integer', 'min:1'],
            'publication_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'file' => ['required', 'file', 'mimes:pdf', 'max:25600'],
        ]);
    }

    private function assertPublicationDate(array $data): void
    {
        if ($data['status'] === 'Published' && empty($data['publication_date'])) {
            throw ValidationException::withMessages([
                'publication_date' => 'A publication date is required before publishing.',
            ]);
        }
    }

    private function assertPdfIntegrity(Request $request): void
    {
        $file = $request->file('file');
        $handle = $file->openFile('rb');
        $signature = $handle->fread(5);
        $handle->fseek(max(0, $file->getSize() - 1024));
        $trailer = $handle->fread(1024);
        unset($handle);

        if ($signature !== '%PDF-' || ! str_contains($trailer, '%%EOF')) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file does not appear to be a valid PDF.',
            ]);
        }
    }

    private function storePdf(Request $request, string $familyId): string
    {
        $path = $request->file('file')->store('guidelines/'.$familyId, 'local');
        if ($path === false) {
            throw new \RuntimeException('Unable to store uploaded guideline PDF.');
        }

        return $path;
    }

    private function documentAttributes(Request $request, array $data, string $path): array
    {
        $originalName = basename(str_replace('\\', '/', $request->file('file')->getClientOriginalName()));

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'],
            'file_path' => $path,
            'original_filename' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'guideline.pdf', 255, ''),
            'mime_type' => 'application/pdf',
            'file_size' => $request->file('file')->getSize(),
            'publication_date' => $data['publication_date'] ?? null,
            'status' => $data['status'],
            'uploaded_by' => $request->user()->id,
        ];
    }

    private function isReadable(GuidelineDocument $guideline, bool $canManage): bool
    {
        return $canManage || ($guideline->is_current && $guideline->status === 'Published');
    }

    private function documentData(GuidelineDocument $document): array
    {
        return [
            ...$document->only([
                'id', 'title', 'description', 'category', 'version', 'status', 'is_current', 'file_size',
            ]),
            'publication_date' => $document->publication_date?->toDateString(),
            'updated_at' => $document->updated_at?->toIso8601String(),
            'viewUrl' => route('board.guidelines.viewer', $document, false),
            'downloadUrl' => route('board.guidelines.download', $document, false),
        ];
    }
}
