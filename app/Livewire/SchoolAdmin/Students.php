<?php

namespace App\Livewire\SchoolAdmin;

use App\Models\ClassStudent;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\User;
use App\Services\StudentExcelService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Kelola Siswa & Penempatan — SIPENDEKARKU')]
class Students extends Component
{
    use WithFileUploads, WithPagination;

    public bool $showCreateModal = false;

    public bool $showAssignModal = false;

    public bool $showImportModal = false;

    public string $search = '';

    public string $filterClass = 'all';

    public string $filterStatus = 'active';

    // Create Student
    public string $name = '';

    public string $email = '';

    public string $studentNumber = '';

    public ?int $initialClassId = null;

    public string $password = 'password';

    // Assign / Move Student
    public ?int $selectedStudentId = null;

    public ?int $selectedClassId = null;

    public ?int $selectedSemesterId = null;

    // Excel Import
    public $excelFile = null;

    public ?int $importClassId = null;

    public ?array $importSummary = null;

    public ?string $message = null;

    public ?string $errorMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterClass(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $school = Auth::user()->school;
        $this->reset(['name', 'studentNumber']);
        $this->initialClassId = SchoolClass::where('school_id', $school?->id)->first()?->id;
        $this->password = 'password';
        $this->showCreateModal = true;
    }

    public function saveStudent(): void
    {
        $school = Auth::user()->school;
        $activeSemester = $school?->activeAcademicYear?->activeSemester;

        $this->validate([
            'name' => 'required|string|max:100',
            'studentNumber' => 'required|string|max:30|unique:users,student_number,NULL,id,school_id,'.($school?->id ?? 'NULL'),
            'password' => 'required|string|min:6',
        ], [
            'name.required' => 'Nama lengkap siswa wajib diisi.',
            'studentNumber.required' => 'NISN wajib diisi karena digunakan untuk login siswa.',
            'studentNumber.unique' => 'NISN ini sudah terdaftar di sekolah Anda.',
            'password.required' => 'Password akun wajib diisi.',
            'password.min' => 'Password minimal 6 karakter.',
        ]);

        $studentRole = Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $cleanNisn = preg_replace('/[^a-zA-Z0-9]/', '', $this->studentNumber);
        $generatedEmail = $cleanNisn.'@siswa.id';
        if (User::where('email', $generatedEmail)->exists()) {
            $generatedEmail = $cleanNisn.'_'.$school->id.'@siswa.id';
        }

        $user = User::create([
            'school_id' => $school->id,
            'name' => $this->name,
            'email' => $generatedEmail,
            'student_number' => $this->studentNumber,
            'password' => Hash::make($this->password),
            'is_active' => true,
        ]);
        $user->syncRoles([$studentRole]);

        if ($this->initialClassId && $activeSemester) {
            ClassStudent::create([
                'class_id' => $this->initialClassId,
                'student_id' => $user->id,
                'semester_id' => $activeSemester->id,
                'assigned_at' => now(),
            ]);
        }

        $this->showCreateModal = false;
        $this->message = "Siswa {$user->name} (NISN: {$user->student_number}) berhasil ditambahkan.";
    }

    public function openAssign(int $studentId): void
    {
        $school = Auth::user()->school;
        $activeSemester = $school?->activeAcademicYear?->activeSemester;

        $this->selectedStudentId = $studentId;
        $this->selectedSemesterId = $activeSemester?->id;
        $this->selectedClassId = SchoolClass::where('school_id', $school->id)->first()?->id;
        $this->showAssignModal = true;
    }

    public function saveAssignment(): void
    {
        $this->validate([
            'selectedStudentId' => 'required|exists:users,id',
            'selectedClassId' => 'required|exists:classes,id',
            'selectedSemesterId' => 'required|exists:semesters,id',
        ]);

        ClassStudent::updateOrCreate(
            [
                'student_id' => $this->selectedStudentId,
                'semester_id' => $this->selectedSemesterId,
            ],
            [
                'class_id' => $this->selectedClassId,
                'assigned_at' => now(),
                'left_at' => null,
            ]
        );

        $this->showAssignModal = false;
        $this->message = 'Penempatan kelas siswa berhasil diperbarui.';
    }

    public function graduateStudent(int $studentId): void
    {
        $school = Auth::user()->school;
        $student = User::where('school_id', $school->id)->findOrFail($studentId);
        $student->update(['graduated_at' => now()]);

        // Close all active class assignments
        $student->classAssignments()->whereNull('left_at')->update(['left_at' => now()]);

        $this->message = "Siswa {$student->name} berhasil ditandai sebagai lulus.";
    }

    public function ungraduateStudent(int $studentId): void
    {
        $school = Auth::user()->school;
        $student = User::where('school_id', $school->id)->findOrFail($studentId);
        $student->update(['graduated_at' => null]);
        $this->message = "Status kelulusan siswa {$student->name} berhasil dibatalkan.";
    }

    public function openImport(): void
    {
        $school = Auth::user()->school;
        $this->reset(['excelFile', 'importSummary', 'errorMessage']);
        $this->importClassId = SchoolClass::where('school_id', $school?->id)->first()?->id;
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
        $this->reset(['excelFile', 'importSummary', 'errorMessage']);
    }

    public function downloadTemplate(StudentExcelService $service): StreamedResponse
    {
        $school = Auth::user()->school;
        $content = $service->generateTemplate($school);
        $filename = 'template_import_siswa_'.now()->format('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(StudentExcelService $service): void
    {
        $this->reset(['errorMessage']);

        $this->validate([
            'excelFile' => 'required|file|max:5120',
        ], [
            'excelFile.required' => 'File Excel atau CSV wajib dipilih.',
            'excelFile.file' => 'File yang diunggah harus berupa file yang valid.',
            'excelFile.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        $ext = strtolower($this->excelFile->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            $this->errorMessage = 'Format file tidak didukung. Harap unggah file berkas .xlsx, .xls, atau .csv.';
            $this->addError('excelFile', $this->errorMessage);

            return;
        }

        $school = Auth::user()->school;
        if (! $school) {
            $this->errorMessage = 'Data sekolah Anda tidak ditemukan.';
            $this->addError('excelFile', $this->errorMessage);

            return;
        }

        try {
            $realPath = $this->excelFile->getRealPath();
            $rows = $service->parseFile($realPath, $ext);

            if (empty($rows)) {
                $this->errorMessage = 'File Excel kosong atau tidak memiliki baris data siswa yang dapat diproses.';
                $this->addError('excelFile', $this->errorMessage);

                return;
            }

            $this->importSummary = $service->importStudents($rows, $school, $this->importClassId);

            $imported = $this->importSummary['imported'];
            $updated = $this->importSummary['updated'];
            $errorCount = count($this->importSummary['errors']);

            if ($imported === 0 && $updated === 0 && $errorCount > 0) {
                $this->errorMessage = "Import gagal: seluruh baris ({$errorCount} data) memiliki kesalahan format dan tidak dapat disimpan.";
            } elseif ($errorCount > 0) {
                $this->message = "Import selesai: {$imported} siswa baru ditambahkan, {$updated} siswa diperbarui ({$errorCount} baris memiliki catatan peringatan).";
            } else {
                $this->message = "Import selesai: {$imported} siswa baru ditambahkan, {$updated} siswa diperbarui.";
            }

            $this->excelFile = null;
        } catch (\Throwable $e) {
            $this->errorMessage = 'Terjadi kesalahan saat memproses berkas: '.$e->getMessage();
            $this->addError('excelFile', $this->errorMessage);
        }
    }

    public function render()
    {
        $school = Auth::user()->school;
        $activeYear = $school?->activeAcademicYear;
        $activeSemester = $activeYear?->activeSemester;

        $query = User::role('student')
            ->where('school_id', $school?->id)
            ->with(['classAssignments.schoolClass', 'classAssignments.semester'])
            ->orderBy('name');

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('student_number', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%');
            });
        }

        if ($this->filterClass !== 'all') {
            $query->whereHas('classAssignments', function ($q) {
                $q->where('class_id', $this->filterClass)->whereNull('left_at');
            });
        }

        if ($this->filterStatus === 'active') {
            $query->whereNull('graduated_at');
        } elseif ($this->filterStatus === 'graduated') {
            $query->whereNotNull('graduated_at');
        }

        $students = $query->paginate(15)->onEachSide(1);

        $classes = SchoolClass::where('school_id', $school?->id)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->get();

        $semesters = Semester::whereHas('academicYear', fn ($q) => $q->where('school_id', $school?->id))->get();

        return view('livewire.school-admin.students', [
            'students' => $students,
            'classes' => $classes,
            'semesters' => $semesters,
            'activeSemester' => $activeSemester,
        ]);
    }
}
