<?php

namespace Tests\Feature;

use App\Livewire\Teacher\Students;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\User;
use App\Services\StudentExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentExcelImportTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $teacher;

    protected SchoolClass $class;

    protected Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'school_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'parent', 'guard_name' => 'web']);

        $this->school = School::create([
            'code' => 'SCH-IMPORT',
            'name' => 'SDIT Teladan',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $year = AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
            'is_active' => true,
        ]);

        $this->semester = Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'Ganjil',
            'starts_on' => '2026-07-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->class = SchoolClass::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $year->id,
            'name' => '5A',
            'grade_level' => 5,
            'is_active' => true,
        ]);

        $this->teacher = User::factory()->create([
            'school_id' => $this->school->id,
            'name' => 'Ustadzah Fitri',
            'email' => 'fitri@sekolah.id',
        ]);
        $this->teacher->syncRoles(['teacher']);
    }

    public function test_teacher_can_download_excel_template(): void
    {
        $this->actingAs($this->teacher);

        Livewire::test(Students::class)
            ->call('downloadTemplate')
            ->assertFileDownloaded();

        $service = new StudentExcelService;
        $templateBinary = $service->generateTemplate($this->school);

        $this->assertNotEmpty($templateBinary);
        // Verify it starts with ZIP local file header signature 'PK'
        $this->assertStringStartsWith('PK', $templateBinary);
    }

    public function test_teacher_can_import_students_from_xlsx(): void
    {
        $this->actingAs($this->teacher);

        $service = new StudentExcelService;
        $xlsxContent = $service->generateTemplate($this->school);

        $uploadedFile = UploadedFile::fake()->createWithContent(
            'template_siswa.xlsx',
            $xlsxContent
        );

        Livewire::test(Students::class)
            ->call('openImport')
            ->set('excelFile', $uploadedFile)
            ->call('importExcel')
            ->assertHasNoErrors()
            ->assertSee('Import selesai');

        // Verify imported students
        $this->assertDatabaseHas('users', [
            'school_id' => $this->school->id,
            'name' => 'Ahmad Fauzi',
            'student_number' => '202605001',
            'email' => '202605001@siswa.id',
        ]);

        $student = User::where('student_number', '202605001')->first();
        $this->assertNotNull($student);
        $this->assertTrue($student->hasRole('student'));
        $this->assertTrue(Hash::check('password', $student->password));

        // Verify class assignment
        $this->assertDatabaseHas('class_students', [
            'student_id' => $student->id,
            'class_id' => $this->class->id,
            'semester_id' => $this->semester->id,
        ]);
    }

    public function test_teacher_can_import_students_from_csv_with_fallback_class(): void
    {
        $this->actingAs($this->teacher);

        $csvContent = "Nama Siswa,NISN,Nama Kelas,Password\n".
                      "Budi Utomo,202605101,,rahasia123\n".
                      "Siti Rahma,202605102,,password\n";

        $uploadedFile = UploadedFile::fake()->createWithContent(
            'data_siswa.csv',
            $csvContent
        );

        Livewire::test(Students::class)
            ->call('openImport')
            ->set('importClassId', $this->class->id)
            ->set('excelFile', $uploadedFile)
            ->call('importExcel')
            ->assertHasNoErrors();

        // Verify Budi Utomo
        $budi = User::where('student_number', '202605101')->first();
        $this->assertNotNull($budi);
        $this->assertEquals('Budi Utomo', $budi->name);
        $this->assertEquals('202605101@siswa.id', $budi->email);
        $this->assertTrue(Hash::check('rahasia123', $budi->password));
        $this->assertTrue($budi->hasRole('student'));

        // Assigned to default class
        $this->assertDatabaseHas('class_students', [
            'student_id' => $budi->id,
            'class_id' => $this->class->id,
            'semester_id' => $this->semester->id,
        ]);

        // Verify Siti Rahma auto generated email
        $siti = User::where('student_number', '202605102')->first();
        $this->assertNotNull($siti);
        $this->assertEquals('Siti Rahma', $siti->name);
        $this->assertEquals('202605102@siswa.id', $siti->email);
    }

    public function test_import_students_displays_failure_when_rows_are_invalid(): void
    {
        $this->actingAs($this->teacher);

        // CSV without NISN
        $invalidCsv = "Nama Siswa,NISN,Nama Kelas,Password\n".
                      "Siswa Tanpa NISN,,5A,pass123\n";

        $uploadedFile = UploadedFile::fake()->createWithContent(
            'data_invalid.csv',
            $invalidCsv
        );

        Livewire::test(Students::class)
            ->call('openImport')
            ->set('excelFile', $uploadedFile)
            ->call('importExcel')
            ->assertSee('Import Gagal')
            ->assertSee('NISN wajib diisi');
    }

    public function test_import_students_validates_unsupported_file_extension(): void
    {
        $this->actingAs($this->teacher);

        $fakeFile = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');

        Livewire::test(Students::class)
            ->call('openImport')
            ->set('excelFile', $fakeFile)
            ->call('importExcel')
            ->assertHasErrors('excelFile')
            ->assertSee('Format file tidak didukung');
    }
}
