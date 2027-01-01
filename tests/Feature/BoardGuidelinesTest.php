<?php

namespace Tests\Feature;

use App\Models\GuidelineDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BoardGuidelinesTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_guideline_can_be_viewed_and_downloaded_by_authenticated_users(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $reader = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($admin)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('board-guideline.pdf', "%PDF-1.4\nEEC Guideline\n%%EOF"),
            'Published',
        ))->assertRedirect(route('board.guidelines.index'));

        $guideline = GuidelineDocument::query()->firstOrFail();
        Storage::disk('local')->assertExists($guideline->file_path);

        $this->actingAs($reader)->get(route('board.guidelines.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('board/guidelines/index')
                ->where('documents.data.0.viewUrl', route('board.guidelines.viewer', $guideline, false))
                ->where('documents.data.0.downloadUrl', route('board.guidelines.download', $guideline, false)));
        $this->get(route('board.guidelines.viewer', $guideline))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('board/guidelines/open')
                ->where('fileUrl', route('board.guidelines.file', $guideline, false))
                ->where('downloadUrl', route('board.guidelines.download', $guideline, false)));
        $this->get('/board/guidelines/'.$guideline->id)->assertMethodNotAllowed();

        $fileUrl = route('board.guidelines.file', $guideline);
        $pdfContents = "%PDF-1.4\nEEC Guideline\n%%EOF";
        $this->get($fileUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=guideline.pdf; filename*=utf-8\'\'board-guideline.pdf')
            ->assertHeader('Accept-Ranges', 'none')
            ->assertHeader('Content-Length', (string) strlen($pdfContents))
            ->assertContent($pdfContents);

        $this->get($fileUrl.'?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=guideline.pdf; filename*=utf-8\'\'board-guideline.pdf');

        $this->call('HEAD', $fileUrl)
            ->assertOk()
            ->assertHeader('Content-Length', (string) strlen($pdfContents));

        $this->get(route('board.guidelines.download', $guideline))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=guideline.pdf; filename*=utf-8\'\'board-guideline.pdf');
    }

    public function test_draft_guidelines_are_hidden_from_readers_and_their_file_route(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'system_administrator']);
        $reader = User::factory()->create(['role' => 'board_member']);

        $this->actingAs($admin)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('draft.pdf', "%PDF-1.4\nDraft\n%%EOF"),
            'Draft',
        ));
        $guideline = GuidelineDocument::query()->firstOrFail();

        $this->actingAs($reader)->get(route('board.guidelines.index'))
            ->assertInertia(fn (Assert $page) => $page->has('documents.data', 0));
        $this->get('/board/guidelines/'.$guideline->id)->assertMethodNotAllowed();
        $this->get(route('board.guidelines.file', $guideline))->assertNotFound();
    }

    public function test_guideline_management_is_admin_only_and_rejects_non_pdf_uploads(): void
    {
        Storage::fake('local');
        $reader = User::factory()->create(['role' => 'board_member']);
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($reader)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('unauthorized.pdf', "%PDF-1.4\nNo\n%%EOF"),
            'Draft',
        ))->assertForbidden();

        $this->actingAs($admin)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('not-a-pdf.txt', 'plain text'),
            'Draft',
        ))->assertSessionHasErrors('file');

        $this->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('truncated.pdf', "%PDF-1.4\nIncomplete"),
            'Draft',
        ))->assertSessionHasErrors('file');

        $this->assertDatabaseCount('guideline_documents', 0);
    }

    public function test_replacing_a_guideline_keeps_prior_version_and_makes_the_new_one_current(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($admin)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('version-one.pdf', "%PDF-1.4\nVersion 1\n%%EOF"),
            'Published',
        ));
        $firstVersion = GuidelineDocument::query()->firstOrFail();

        $this->post(route('board.guidelines.versions.store', $firstVersion), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('duplicate-version.pdf', "%PDF-1.4\nDuplicate\n%%EOF"),
            'Published',
        ))->assertSessionHasErrors('version');
        $this->assertDatabaseCount('guideline_documents', 1);

        $this->post(route('board.guidelines.versions.store', $firstVersion), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('version-two.pdf', "%PDF-1.4\nVersion 2\n%%EOF"),
            'Published',
            2,
        ))->assertRedirect(route('board.guidelines.index'));

        $versions = GuidelineDocument::query()->where('family_id', $firstVersion->family_id)->orderBy('version')->get();
        $this->assertCount(2, $versions);
        $this->assertFalse($versions[0]->is_current);
        $this->assertTrue($versions[1]->is_current);
        $this->assertSame(2, $versions[1]->version);
        Storage::disk('local')->assertExists($versions[0]->file_path);
        Storage::disk('local')->assertExists($versions[1]->file_path);
        $this->get(route('board.guidelines.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('documents.data.0.versions.0.version', 2)
                ->where('documents.data.0.versions.1.version', 1)
                ->where('documents.data.0.versions.0.viewUrl', route('board.guidelines.viewer', $versions[1], false)));

        $reader = User::factory()->create(['role' => 'board_member']);
        $this->actingAs($reader)->get(route('board.guidelines.file', $versions[0]))->assertNotFound();
    }

    public function test_deleting_the_current_version_restores_the_previous_version(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'system_administrator']);

        $this->actingAs($admin)->post(route('board.guidelines.store'), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('version-one.pdf', "%PDF-1.4\nVersion 1\n%%EOF"),
            'Published',
        ));
        $firstVersion = GuidelineDocument::query()->firstOrFail();
        $this->post(route('board.guidelines.versions.store', $firstVersion), $this->guidelineInput(
            UploadedFile::fake()->createWithContent('version-two.pdf', "%PDF-1.4\nVersion 2\n%%EOF"),
            'Published',
            2,
        ));
        $currentVersion = GuidelineDocument::query()->where('is_current', true)->firstOrFail();

        $this->delete(route('board.guidelines.destroy', $currentVersion))->assertRedirect(route('board.guidelines.index'));

        $this->assertDatabaseMissing('guideline_documents', ['id' => $currentVersion->id]);
        $this->assertTrue($firstVersion->fresh()->is_current);
        Storage::disk('local')->assertMissing($currentVersion->file_path);
        Storage::disk('local')->assertExists($firstVersion->file_path);
    }

    private function guidelineInput(UploadedFile $file, string $status, int $version = 1): array
    {
        return [
            'title' => 'Board Meeting Procedure',
            'description' => 'Official reference for board meetings.',
            'category' => 'Procedures',
            'version' => $version,
            'publication_date' => $status === 'Published' ? now()->toDateString() : '',
            'status' => $status,
            'file' => $file,
        ];
    }
}
