<?php

namespace Tests\Feature;

use App\Jobs\GenerateCertificateJob;
use App\Models\Certificate;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\User;
use App\Services\PDFGeneratorService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class CertificateDownloadTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $student;

    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('s3');

        $this->student = User::factory()->create(['name' => 'Mei Lin']);
        $this->student->assignRole('student');

        $this->module = Module::factory()->create([
            'title' => 'Greetings',
            'level' => 'Beginner',
            'teacher_id' => User::factory()->create(['name' => 'Teacher Chen'])->id,
            'category_id' => CourseCategory::factory()->create(['name' => 'Mandarin Course'])->id,
        ]);
    }

    public function test_student_cannot_download_before_finishing_the_module(): void
    {
        Enrollment::factory()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldNotReceive('generate');

        $this->download()->assertForbidden();

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_student_who_is_not_enrolled_cannot_download(): void
    {
        $this->mockGenerator()->shouldNotReceive('generate');

        $this->download()->assertForbidden();
    }

    public function test_first_download_generates_and_records_the_certificate(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldReceive('generate')->once()->andReturnUsing($this->fakePdf());

        $this->download()->assertOk()->assertDownload();

        $certificate = Certificate::query()->sole();

        $this->assertSame($this->student->id, $certificate->user_id);
        $this->assertSame($this->module->id, $certificate->module_id);
        $this->assertStringStartsWith('CERT-', $certificate->certificate_code);
        $this->assertTrue(Str::isUuid($certificate->uuid));
        Storage::disk('s3')->assertExists($certificate->pdf_path);
        $this->assertSame($certificate->pdf_path, Enrollment::query()->sole()->certificate_path);
    }

    public function test_repeat_download_reuses_the_existing_certificate(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldReceive('generate')->once()->andReturnUsing($this->fakePdf());

        $this->download()->assertOk();
        $this->download()->assertOk();

        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_download_reuses_the_certificate_made_by_the_background_job(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldReceive('generate')->once()->andReturnUsing($this->fakePdf());

        GenerateCertificateJob::dispatchSync($this->student, $this->module);

        $certificate = Certificate::query()->sole();
        $this->assertSame($certificate->pdf_path, Enrollment::query()->sole()->certificate_path);

        $this->download()->assertOk()->assertDownload();

        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_generation_failure_is_reported_under_the_error_key(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldReceive('generate')->once()->andThrow(new RuntimeException('Renderer failed'));

        $this->download()
            ->assertStatus(500)
            ->assertJsonStructure(['error']);

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_certificate_whose_file_is_missing_is_rebuilt_with_the_same_identity(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $original = $this->certificate(['pdf_path' => 'certificates/gone.pdf']);
        $this->mockGenerator()->shouldReceive('generate')->once()->andReturnUsing($this->fakePdf());

        $this->download()->assertOk()->assertDownload();

        $certificate = Certificate::query()->sole();

        $this->assertSame((string) $original->uuid, $certificate->uuid);
        $this->assertSame($original->certificate_code, $certificate->certificate_code);
        $this->assertNotSame('certificates/gone.pdf', $certificate->pdf_path);
        Storage::disk('s3')->assertExists($certificate->pdf_path);
    }

    public function test_module_title_with_slashes_still_downloads(): void
    {
        $this->module->update(['title' => 'HSK 1 / Greetings 100%']);
        Enrollment::factory()->completed()->create($this->enrollmentKeys());
        $this->mockGenerator()->shouldReceive('generate')->once()->andReturnUsing($this->fakePdf());

        $this->download()->assertOk()->assertDownload('Certificate-HSK 1 - Greetings 100-.pdf');
    }

    public function test_download_renders_a_real_pdf_for_the_students_module(): void
    {
        Enrollment::factory()->completed()->create($this->enrollmentKeys());

        $this->download()->assertOk()->assertDownload();

        $pdf = Storage::disk('s3')->get(Certificate::query()->sole()->pdf_path);

        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_certificate_prints_the_students_own_module_details(): void
    {
        Enrollment::factory()->create([
            ...$this->enrollmentKeys(),
            'is_completed' => true,
            'completed_at' => '2026-11-03 10:00:00',
        ]);
        $certificate = $this->certificate(['issued_at' => '2026-11-04 09:00:00']);

        $data = app(PDFGeneratorService::class)->viewData($certificate);

        $this->assertSame('Mei Lin', $data['name']);
        $this->assertSame(32, $data['nameSize']);
        $this->assertSame('Greetings', $data['module']);
        $this->assertSame(20, $data['moduleSize']);
        $this->assertSame('Mandarin Course', $data['course']);
        $this->assertSame('Beginner', $data['level']);
        $this->assertSame('Teacher Chen', $data['teacher']);
        $this->assertSame($certificate->certificate_code, $data['code']);
        $this->assertSame('03 November 2026', $data['completedDate']);
        $this->assertSame('04 November 2026', $data['issuedDate']);
        $this->assertSame(route('certificates.verify', $certificate->uuid), $data['verifyUrl']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['qrCode']);
        $this->assertNull($data['background']);
    }

    public function test_long_names_and_titles_are_shrunk_to_stay_on_one_line(): void
    {
        $this->student->update(['name' => str_repeat('A', 45)]);
        $this->module->update(['title' => str_repeat('B', 500)]);

        $data = app(PDFGeneratorService::class)->viewData($this->certificate()->refresh());

        $this->assertSame(21, $data['nameSize']);
        $this->assertSame(12, $data['moduleSize']);
    }

    public function test_certificate_uses_the_modules_own_background(): void
    {
        Storage::disk('s3')->put('certificate-backgrounds/greetings.jpg', 'jpeg-bytes');
        $this->module->update(['certificate_background_path' => 'certificate-backgrounds/greetings.jpg']);

        $data = app(PDFGeneratorService::class)->viewData($this->certificate());

        $this->assertSame('data:image/jpeg;base64,'.base64_encode('jpeg-bytes'), $data['background']);
    }

    public function test_certificate_falls_back_when_module_details_are_missing(): void
    {
        $this->module->update([
            'level' => null,
            'certificate_background_path' => 'certificate-backgrounds/deleted.jpg',
        ]);
        $certificate = $this->certificate(['issued_at' => '2026-11-04 09:00:00']);

        $data = app(PDFGeneratorService::class)->viewData($certificate);

        $this->assertSame('', $data['level']);
        $this->assertSame('04 November 2026', $data['completedDate']);
        $this->assertNull($data['background']);
    }

    public function test_anyone_can_verify_a_genuine_certificate(): void
    {
        $certificate = $this->certificate(['issued_at' => '2026-11-04 09:00:00']);

        $this->get(route('certificates.verify', $certificate->uuid))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Certificate/Verify')
                ->where('certificate', [
                    'code' => $certificate->certificate_code,
                    'name' => 'Mei Lin',
                    'module' => 'Greetings',
                    'course' => 'Mandarin Course',
                    'level' => 'Beginner',
                    'issued_at' => '2026-11-04',
                ]));
    }

    public function test_unknown_certificate_link_is_reported_as_not_found(): void
    {
        $this->certificate();

        $this->get(route('certificates.verify', (string) Str::uuid()))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Certificate/Verify')
                ->where('certificate', null));
    }

    public function test_malformed_certificate_link_is_reported_as_not_found(): void
    {
        $this->get(route('certificates.verify', 'not-a-uuid'))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->where('certificate', null));
    }

    public function test_teacher_can_give_a_module_its_own_certificate_background(): void
    {
        $teacher = $this->approvedTeacher();

        $this->actingAs($teacher)
            ->post(route('teacher.modules.store'), [
                ...$this->moduleForm(),
                'certificate_background' => UploadedFile::fake()->create('design.jpg', 100, 'image/jpeg'),
            ])
            ->assertRedirect(route('teacher.modules.index'));

        $module = Module::query()->where('title', 'Tones')->sole();

        $this->assertStringStartsWith('certificate-backgrounds/', $module->certificate_background_path);
        Storage::disk('s3')->assertExists($module->certificate_background_path);
    }

    public function test_module_can_be_created_without_a_certificate_background(): void
    {
        $this->actingAs($this->approvedTeacher())
            ->post(route('teacher.modules.store'), $this->moduleForm())
            ->assertRedirect(route('teacher.modules.index'));

        $this->assertNull(Module::query()->where('title', 'Tones')->sole()->certificate_background_path);
    }

    public function test_certificate_background_must_be_a_jpeg(): void
    {
        $this->actingAs($this->approvedTeacher())
            ->post(route('teacher.modules.store'), [
                ...$this->moduleForm(),
                'certificate_background' => UploadedFile::fake()->create('design.png', 100, 'image/png'),
            ])
            ->assertSessionHasErrors('certificate_background');

        $this->assertDatabaseMissing('modules', ['title' => 'Tones']);
    }

    public function test_replacing_a_certificate_background_removes_the_old_file(): void
    {
        Storage::disk('s3')->put('certificate-backgrounds/old.jpg', 'old');
        $this->module->update(['certificate_background_path' => 'certificate-backgrounds/old.jpg']);

        $this->actingAs($this->approvedTeacher())
            ->put(route('teacher.modules.update', $this->module), [
                ...$this->moduleForm(),
                'certificate_background' => UploadedFile::fake()->create('new.jpg', 100, 'image/jpeg'),
            ])
            ->assertRedirect(route('teacher.modules.index'));

        $path = $this->module->refresh()->certificate_background_path;

        $this->assertNotSame('certificate-backgrounds/old.jpg', $path);
        Storage::disk('s3')->assertExists($path);
        Storage::disk('s3')->assertMissing('certificate-backgrounds/old.jpg');
    }

    public function test_updating_a_module_without_a_new_background_keeps_the_current_one(): void
    {
        Storage::disk('s3')->put('certificate-backgrounds/old.jpg', 'old');
        $this->module->update(['certificate_background_path' => 'certificate-backgrounds/old.jpg']);

        $this->actingAs($this->approvedTeacher())
            ->put(route('teacher.modules.update', $this->module), $this->moduleForm())
            ->assertRedirect(route('teacher.modules.index'));

        $this->assertSame('certificate-backgrounds/old.jpg', $this->module->refresh()->certificate_background_path);
        Storage::disk('s3')->assertExists('certificate-backgrounds/old.jpg');
    }

    private function mockGenerator(): MockInterface
    {
        return $this->mock(PDFGeneratorService::class);
    }

    /**
     * Stand-in for the renderer: stores a PDF on the fake disk and returns its path.
     */
    private function fakePdf(): callable
    {
        return function (Certificate $certificate): string {
            $path = "certificates/Certificate-{$certificate->certificate_code}.pdf";
            Storage::disk('s3')->put($path, '%PDF-1.4 test');

            return $path;
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function certificate(array $attributes = []): Certificate
    {
        return Certificate::create([
            ...$this->enrollmentKeys(),
            'pdf_path' => 'certificates/test.pdf',
            ...$attributes,
        ]);
    }

    private function approvedTeacher(): User
    {
        $teacher = User::factory()->create();
        $teacher->assignRole('teacher');
        $teacher->teacherProfile()->create(['full_name' => $teacher->name, 'status' => 'approved']);

        return $teacher;
    }

    /**
     * @return array<string, mixed>
     */
    private function moduleForm(): array
    {
        return [
            'title' => 'Tones',
            'category_id' => $this->module->category_id,
            'description' => 'The four tones.',
            'level' => 'HSK 1',
            'is_published' => true,
        ];
    }

    /**
     * @return array{user_id: int, module_id: int}
     */
    private function enrollmentKeys(): array
    {
        return ['user_id' => $this->student->id, 'module_id' => $this->module->id];
    }

    private function download(): TestResponse
    {
        return $this->actingAs($this->student)
            ->get(route('student.courses.certificate.download', $this->module->id));
    }
}
