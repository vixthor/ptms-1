<?php

namespace Tests\Feature;

use App\Models\Promotion;
use App\Models\SchoolClass;
use App\Models\SchoolSession;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserListPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->admin->givePermissionTo(Permission::findOrCreate('view users'));

        $session = SchoolSession::factory()->create();
        $class = SchoolClass::factory()->create(['session_id' => $session->id]);
        $this->section = Section::factory()->create(['session_id' => $session->id, 'class_id' => $class->id]);
    }

    public function test_student_list_uses_the_chosen_class_when_no_section_is_sent(): void
    {
        $class = SchoolClass::factory()->create(['session_id' => $this->section->session_id]);
        $section = Section::factory()->create(['session_id' => $class->session_id, 'class_id' => $class->id]);
        Promotion::factory()->create(['section_id' => $section->id]);

        $this->actingAs($this->admin)->get(route('student.list', ['class_id' => $class->id, 'section_id' => '']))
            ->assertOk()
            ->assertViewHas('studentList', fn ($students) => $students->total() === 1);
    }

    public function test_teacher_list_shows_twenty_teachers_per_page(): void
    {
        User::factory()->count(21)->create(['role' => 'teacher']);

        $this->actingAs($this->admin)->get(route('teacher.list'))
            ->assertOk()
            ->assertViewHas('teachers', fn ($teachers) => $teachers->count() === 20 && $teachers->total() === 21);

        $this->actingAs($this->admin)->get(route('teacher.list', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('teachers', fn ($teachers) => $teachers->count() === 1);
    }

    public function test_student_list_pages_keep_the_class_filter(): void
    {
        Promotion::factory()->count(21)->create(['section_id' => $this->section->id]);
        $filter = ['class_id' => $this->section->class_id, 'section_id' => $this->section->id];

        $this->actingAs($this->admin)->get(route('student.list', $filter))
            ->assertOk()
            ->assertViewHas('studentList', fn ($students) => $students->count() === 20 && $students->total() === 21)
            ->assertSee('class_id='.$this->section->class_id.'&amp;section_id='.$this->section->id.'&amp;page=2', false);

        $this->actingAs($this->admin)->get(route('student.list', $filter + ['page' => 2]))
            ->assertOk()
            ->assertViewHas('studentList', fn ($students) => $students->count() === 1);
    }
}
