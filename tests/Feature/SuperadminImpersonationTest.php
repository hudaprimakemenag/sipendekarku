<?php

namespace Tests\Feature;

use App\Livewire\Superadmin\Users;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperadminImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $superadmin;

    protected User $teacher;

    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'school_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'parent', 'guard_name' => 'web']);

        $this->school = School::create([
            'code' => 'SCH-IMP-01',
            'name' => 'SDIT Impersonate',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $this->superadmin = User::factory()->create(['school_id' => null, 'name' => 'Super Admin']);
        $this->superadmin->syncRoles(['superadmin']);

        $this->teacher = User::factory()->create(['school_id' => $this->school->id, 'name' => 'Guru Target']);
        $this->teacher->syncRoles(['teacher']);

        $this->student = User::factory()->create(['school_id' => $this->school->id, 'name' => 'Siswa Target', 'student_number' => '00991122']);
        $this->student->syncRoles(['student']);
    }

    public function test_superadmin_can_login_as_another_user_and_return_to_superadmin(): void
    {
        $this->actingAs($this->superadmin);

        Livewire::test(Users::class)
            ->call('loginAs', $this->teacher->id)
            ->assertRedirect(route('teacher.dashboard'));

        $this->assertAuthenticatedAs($this->teacher);
        $this->assertSame($this->superadmin->id, session('impersonator_id'));

        $this->post(route('impersonate.leave'))
            ->assertRedirect(route('superadmin.users'));

        $this->assertAuthenticatedAs($this->superadmin);
        $this->assertNull(session('impersonator_id'));
    }

    public function test_non_superadmin_cannot_access_users_or_login_as(): void
    {
        $this->actingAs($this->teacher);

        $this->get(route('superadmin.users'))->assertStatus(403);

        Livewire::test(Users::class)
            ->call('loginAs', $this->student->id)
            ->assertStatus(403);

        $this->assertAuthenticatedAs($this->teacher);
    }

    public function test_cannot_leave_impersonation_without_valid_session(): void
    {
        $this->actingAs($this->teacher);

        $this->post(route('impersonate.leave'))->assertStatus(403);
        $this->assertAuthenticatedAs($this->teacher);
    }
}
