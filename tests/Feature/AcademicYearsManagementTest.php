<?php

namespace Tests\Feature;

use App\Livewire\Teacher\AcademicYears;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademicYearsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);

        $this->school = School::create([
            'code' => 'SCH-AY-01',
            'name' => 'SDIT Kalender Test',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $this->teacher = User::factory()->create(['school_id' => $this->school->id]);
        $this->teacher->syncRoles(['teacher']);
    }

    public function test_can_edit_academic_year_dates_when_not_overlapping(): void
    {
        $year = AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-15',
            'ends_on' => '2027-06-20',
            'is_active' => true,
        ]);

        $this->actingAs($this->teacher);

        Livewire::test(AcademicYears::class)
            ->call('openEditYear', $year->id)
            ->set('yearStartsOn', '2026-07-01')
            ->set('yearEndsOn', '2027-06-30')
            ->call('saveYear')
            ->assertHasNoErrors();

        $year->refresh();
        $this->assertSame('2026-07-01', $year->starts_on->format('Y-m-d'));
        $this->assertSame('2027-06-30', $year->ends_on->format('Y-m-d'));
    }

    public function test_cannot_create_or_edit_academic_year_with_overlapping_dates_in_same_school(): void
    {
        AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-15',
            'ends_on' => '2027-06-20',
            'is_active' => true,
        ]);

        $secondYear = AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2027/2028',
            'starts_on' => '2027-07-15',
            'ends_on' => '2028-06-20',
            'is_active' => false,
        ]);

        $this->actingAs($this->teacher);

        // Creating a year that overlaps with 2026/2027
        Livewire::test(AcademicYears::class)
            ->call('openCreateYear')
            ->set('yearName', '2025/2026')
            ->set('yearStartsOn', '2025-07-15')
            ->set('yearEndsOn', '2026-07-15')
            ->call('saveYear')
            ->assertHasErrors(['yearStartsOn']);

        // Editing 2027/2028 so it overlaps with 2026/2027
        Livewire::test(AcademicYears::class)
            ->call('openEditYear', $secondYear->id)
            ->set('yearStartsOn', '2027-06-10')
            ->set('yearEndsOn', '2028-06-20')
            ->call('saveYear')
            ->assertHasErrors(['yearStartsOn']);
    }

    public function test_other_school_academic_year_dates_do_not_conflict(): void
    {
        $otherSchool = School::create([
            'code' => 'SCH-AY-02',
            'name' => 'SDIT Lain',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        AcademicYear::create([
            'school_id' => $otherSchool->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-15',
            'ends_on' => '2027-06-20',
            'is_active' => true,
        ]);

        $this->actingAs($this->teacher);

        Livewire::test(AcademicYears::class)
            ->call('openCreateYear')
            ->set('yearName', '2026/2027')
            ->set('yearStartsOn', '2026-07-15')
            ->set('yearEndsOn', '2027-06-20')
            ->call('saveYear')
            ->assertHasNoErrors();
    }

    public function test_can_edit_academic_year_dates_even_when_semesters_exist(): void
    {
        $year = AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
            'is_active' => true,
        ]);

        Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'Ganjil',
            'starts_on' => '2026-07-15',
            'ends_on' => '2026-12-20',
            'is_active' => true,
        ]);

        $this->actingAs($this->teacher);

        Livewire::test(AcademicYears::class)
            ->call('openEditYear', $year->id)
            ->set('yearStartsOn', '2026-08-01')
            ->set('yearEndsOn', '2027-06-30')
            ->call('saveYear')
            ->assertHasNoErrors();

        $year->refresh();
        $this->assertSame('2026-08-01', $year->starts_on->format('Y-m-d'));
    }

    public function test_can_edit_semester_dates_and_validates_overlap(): void
    {
        $year = AcademicYear::create([
            'school_id' => $this->school->id,
            'name' => '2026/2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
            'is_active' => true,
        ]);

        Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'Ganjil',
            'starts_on' => '2026-07-15',
            'ends_on' => '2026-12-20',
            'is_active' => true,
        ]);

        $genap = Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'Genap',
            'starts_on' => '2027-01-05',
            'ends_on' => '2027-06-20',
            'is_active' => false,
        ]);

        $this->actingAs($this->teacher);

        // Valid edit of Genap
        Livewire::test(AcademicYears::class)
            ->call('openEditSemester', $genap->id)
            ->set('semesterStartsOn', '2027-01-04')
            ->set('semesterEndsOn', '2027-07-17')
            ->call('saveSemester')
            ->assertHasNoErrors();

        $genap->refresh();
        $this->assertSame('2027-01-04', $genap->starts_on->format('Y-m-d'));
        $this->assertSame('2027-07-17', $genap->ends_on->format('Y-m-d'));

        // Overlapping with Ganjil
        Livewire::test(AcademicYears::class)
            ->call('openEditSemester', $genap->id)
            ->set('semesterStartsOn', '2026-12-15')
            ->set('semesterEndsOn', '2027-06-25')
            ->call('saveSemester')
            ->assertHasErrors(['semesterStartsOn']);
    }
}
