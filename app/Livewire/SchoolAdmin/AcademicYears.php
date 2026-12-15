<?php

namespace App\Livewire\SchoolAdmin;

use App\Models\AcademicYear;
use App\Models\Semester;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tahun Ajaran & Semester — SIPENDEKARKU')]
class AcademicYears extends Component
{
    public bool $showYearModal = false;

    public bool $showSemesterModal = false;

    public ?int $editingYearId = null;

    public string $yearName = '';

    public string $yearStartsOn = '';

    public string $yearEndsOn = '';

    public bool $yearIsActive = true;

    public ?int $selectedYearId = null;

    public ?int $editingSemesterId = null;

    public string $semesterName = 'Ganjil';

    public string $semesterStartsOn = '';

    public string $semesterEndsOn = '';

    public bool $semesterIsActive = true;

    public ?string $message = null;

    public function openCreateYear(): void
    {
        $this->resetValidation();
        $this->reset(['editingYearId', 'yearName', 'yearStartsOn', 'yearEndsOn', 'yearIsActive']);
        $this->yearStartsOn = now()->format('Y-07-15');
        $this->yearEndsOn = now()->addYear()->format('Y-06-20');
        $this->showYearModal = true;
    }

    public function openEditYear(int $id): void
    {
        $this->resetValidation();
        $school = Auth::user()->school;
        $year = AcademicYear::where('school_id', $school->id)->findOrFail($id);
        $this->editingYearId = $year->id;
        $this->yearName = $year->name;
        $this->yearStartsOn = $year->starts_on->format('Y-m-d');
        $this->yearEndsOn = $year->ends_on->format('Y-m-d');
        $this->yearIsActive = $year->is_active;
        $this->showYearModal = true;
    }

    public function saveYear(): void
    {
        $school = Auth::user()->school;

        $this->validate([
            'yearName' => [
                'required',
                'string',
                'max:50',
                Rule::unique('academic_years', 'name')
                    ->where('school_id', $school->id)
                    ->ignore($this->editingYearId),
            ],
            'yearStartsOn' => 'required|date',
            'yearEndsOn' => 'required|date|after:yearStartsOn',
        ], [
            'yearName.unique' => 'Nama tahun ajaran sudah digunakan di sekolah ini.',
            'yearEndsOn.after' => 'Tanggal selesai harus lebih besar dari tanggal mulai.',
        ]);

        $conflictingYear = AcademicYear::where('school_id', $school->id)
            ->when($this->editingYearId, fn ($query) => $query->where('id', '!=', $this->editingYearId))
            ->whereDate('starts_on', '<=', $this->yearEndsOn)
            ->whereDate('ends_on', '>=', $this->yearStartsOn)
            ->first();

        if ($conflictingYear) {
            $range = $conflictingYear->starts_on->format('d/m/Y').' - '.$conflictingYear->ends_on->format('d/m/Y');
            $this->addError('yearStartsOn', "Tanggal bertabrakan dengan Tahun Ajaran {$conflictingYear->name} ({$range}).");

            return;
        }

        if ($this->yearIsActive) {
            AcademicYear::where('school_id', $school->id)->update(['is_active' => false]);
        }

        AcademicYear::updateOrCreate(
            ['id' => $this->editingYearId],
            [
                'school_id' => $school->id,
                'name' => $this->yearName,
                'starts_on' => $this->yearStartsOn,
                'ends_on' => $this->yearEndsOn,
                'is_active' => $this->yearIsActive,
            ]
        );

        $this->showYearModal = false;
        $this->message = 'Tahun ajaran berhasil disimpan.';
    }

    public function openCreateSemester(int $yearId): void
    {
        $this->resetValidation();
        $school = Auth::user()->school;
        $year = AcademicYear::where('school_id', $school->id)->findOrFail($yearId);

        $this->selectedYearId = $year->id;
        $this->reset(['editingSemesterId', 'semesterName', 'semesterStartsOn', 'semesterEndsOn', 'semesterIsActive']);
        $this->semesterStartsOn = $year->starts_on->format('Y-m-d');
        $this->semesterEndsOn = $year->starts_on->copy()->addMonths(5)->format('Y-m-d');
        $this->showSemesterModal = true;
    }

    public function openEditSemester(int $id): void
    {
        $this->resetValidation();
        $school = Auth::user()->school;
        $semester = Semester::whereHas('academicYear', fn ($query) => $query->where('school_id', $school->id))
            ->findOrFail($id);

        $this->selectedYearId = $semester->academic_year_id;
        $this->editingSemesterId = $semester->id;
        $this->semesterName = $semester->name;
        $this->semesterStartsOn = $semester->starts_on->format('Y-m-d');
        $this->semesterEndsOn = $semester->ends_on->format('Y-m-d');
        $this->semesterIsActive = $semester->is_active;
        $this->showSemesterModal = true;
    }

    public function saveSemester(): void
    {
        $school = Auth::user()->school;
        $year = AcademicYear::where('school_id', $school->id)->findOrFail($this->selectedYearId);

        $this->validate([
            'selectedYearId' => 'required|exists:academic_years,id',
            'semesterName' => [
                'required',
                'string',
                'max:50',
                Rule::unique('semesters', 'name')
                    ->where('academic_year_id', $year->id)
                    ->ignore($this->editingSemesterId),
            ],
            'semesterStartsOn' => 'required|date',
            'semesterEndsOn' => 'required|date|after:semesterStartsOn',
        ], [
            'semesterName.unique' => 'Nama semester tersebut sudah ada pada tahun ajaran ini.',
            'semesterEndsOn.after' => 'Tanggal selesai semester harus lebih besar dari tanggal mulai.',
        ]);

        $conflictingSemester = Semester::where('academic_year_id', $year->id)
            ->when($this->editingSemesterId, fn ($query) => $query->where('id', '!=', $this->editingSemesterId))
            ->whereDate('starts_on', '<=', $this->semesterEndsOn)
            ->whereDate('ends_on', '>=', $this->semesterStartsOn)
            ->first();

        if ($conflictingSemester) {
            $range = $conflictingSemester->starts_on->format('d/m/Y').' - '.$conflictingSemester->ends_on->format('d/m/Y');
            $this->addError('semesterStartsOn', "Tanggal bertabrakan dengan Semester {$conflictingSemester->name} ({$range}).");

            return;
        }

        if ($this->semesterIsActive) {
            Semester::where('academic_year_id', $year->id)->update(['is_active' => false]);
        }

        Semester::updateOrCreate(
            ['id' => $this->editingSemesterId],
            [
                'academic_year_id' => $year->id,
                'name' => $this->semesterName,
                'starts_on' => $this->semesterStartsOn,
                'ends_on' => $this->semesterEndsOn,
                'is_active' => $this->semesterIsActive,
            ]
        );

        $this->showSemesterModal = false;
        $this->message = 'Semester berhasil disimpan.';
    }

    public function toggleYearActive(int $id): void
    {
        $school = Auth::user()->school;
        $year = AcademicYear::where('school_id', $school->id)->findOrFail($id);

        AcademicYear::where('school_id', $school->id)->update(['is_active' => false]);
        $year->update(['is_active' => true]);

        $this->message = "Tahun ajaran {$year->name} telah diaktifkan.";
    }

    public function toggleSemesterActive(int $id): void
    {
        $school = Auth::user()->school;
        $semester = Semester::whereHas('academicYear', fn ($query) => $query->where('school_id', $school->id))
            ->findOrFail($id);
        Semester::where('academic_year_id', $semester->academic_year_id)->update(['is_active' => false]);
        $semester->update(['is_active' => true]);

        $this->message = "Semester {$semester->name} telah diaktifkan.";
    }

    public function render()
    {
        $school = Auth::user()->school;
        $years = AcademicYear::where('school_id', $school?->id)
            ->with('semesters')
            ->orderByDesc('starts_on')
            ->get();

        return view('livewire.school-admin.academic-years', [
            'years' => $years,
        ]);
    }
}
