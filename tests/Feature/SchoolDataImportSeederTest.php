<?php

namespace Tests\Feature;

use App\Models\AssignedTeacher;
use App\Models\Course;
use App\Models\Promotion;
use App\Models\SchoolClass;
use App\Models\SchoolSession;
use App\Models\Semester;
use App\Models\StudentParentInfo;
use App\Models\User;
use App\Notifications\StudentAccountCreated;
use App\Notifications\TeacherAccountCreated;
use Database\Seeders\SchoolDataImportSeeder;
use Database\Seeders\SendImportLoginsSeeder;
use Database\Seeders\StudentImportSeeder;
use Database\Seeders\SubjectImportSeeder;
use Database\Seeders\TeacherImportSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SchoolDataImportSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $importsPath;

    private SchoolSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importsPath = storage_path('framework/testing/imports-'.uniqid());
        File::ensureDirectoryExists($this->importsPath);
        config(['app.imports_path' => $this->importsPath]);

        $this->session = SchoolSession::factory()->create();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->importsPath);

        parent::tearDown();
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function csv(string $file, array $headers, array $rows): void
    {
        $handle = fopen($this->importsPath.'/'.$file, 'w');
        fputcsv($handle, $headers, escape: '\\');
        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '\\');
        }
        fclose($handle);
    }

    private function teachersCsv(string $email = 'ada@example.com', string $class = 'Primary 1'): void
    {
        $this->csv(
            TeacherImportSeeder::FILE,
            ['Timestamp', 'First name', 'Last name', 'Email address', 'Phone number', 'Gender', 'Nationality', 'Home address', 'City', 'Class you teach'],
            [['12/1/2026 9:00:00', 'Ada', 'Obi', $email, '0800', 'Female', 'Nigerian', '1 Road', 'Lagos', $class]],
        );
    }

    private function studentsCsv(array $overrides = []): void
    {
        $row = array_merge([
            'Timestamp' => '12/1/2026 9:00:00',
            'Student first name' => 'Tolu',
            'Student last name' => 'Ade',
            'Gender' => 'Male',
            'Date of birth' => '3/14/2018',
            'Class' => 'Primary 1',
            'Admission number' => '',
            'Nationality' => 'Nigerian',
            'Religion' => '',
            'Blood group' => '',
            'Login email' => 'ade.family@example.com',
            'Parent phone number' => '0801',
            "Father's name" => 'Kunle Ade',
            "Father's phone" => '0802',
            "Mother's name" => 'Bisi Ade',
            "Mother's phone" => '0803',
            'Home address' => '2 Close',
            'City' => 'Lagos',
        ], $overrides);

        $this->csv(StudentImportSeeder::FILE, array_keys($row), [array_values($row)]);
    }

    public function test_teachers_are_created_and_assigned_without_being_emailed(): void
    {
        $this->teachersCsv();

        $this->seed(TeacherImportSeeder::class);

        $teacher = User::where('email', 'ada@example.com')->firstOrFail();
        $class = SchoolClass::where('class_name', 'Primary 1')->firstOrFail();

        $this->assertSame('teacher', $teacher->role);
        $this->assertNull($teacher->credentials_sent_at);
        $this->assertTrue($teacher->can('take attendances'));
        $this->assertSame($teacher->id, AssignedTeacher::where('class_id', $class->id)->value('teacher_id'));
        Notification::assertNothingSent();
    }

    public function test_logins_are_emailed_once_to_imported_users(): void
    {
        $this->teachersCsv();
        $this->studentsCsv();
        $this->seed(SchoolDataImportSeeder::class);

        $this->seed(SendImportLoginsSeeder::class);
        $this->seed(SendImportLoginsSeeder::class);

        $teacher = User::where('email', 'ada@example.com')->firstOrFail();
        $student = User::where('email', 'ade.family@example.com')->firstOrFail();
        $this->assertNotNull($teacher->credentials_sent_at);
        Notification::assertSentToTimes($teacher, TeacherAccountCreated::class, 1);
        Notification::assertSentToTimes($student, StudentAccountCreated::class, 1);
    }

    public function test_logins_are_not_emailed_to_people_without_an_account(): void
    {
        $this->teachersCsv();
        $this->studentsCsv();

        $this->seed(SendImportLoginsSeeder::class);

        $this->assertSame(0, User::count());
        Notification::assertNothingSent();
    }

    public function test_logins_are_not_emailed_to_an_account_with_another_role(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'role' => 'admin']);
        $this->teachersCsv();

        $this->seed(SendImportLoginsSeeder::class);

        Notification::assertNothingSent();
    }

    public function test_emailed_password_is_the_accounts_password(): void
    {
        $this->teachersCsv();
        $this->seed(TeacherImportSeeder::class);

        $this->seed(SendImportLoginsSeeder::class);

        $teacher = User::where('email', 'ada@example.com')->firstOrFail();
        Notification::assertSentTo($teacher, TeacherAccountCreated::class,
            fn (TeacherAccountCreated $notification) => Hash::check($notification->plainPassword, $teacher->password));
    }

    public function test_reimporting_keeps_the_password_of_users_already_emailed(): void
    {
        $this->teachersCsv();
        $this->seed(TeacherImportSeeder::class);
        $this->seed(SendImportLoginsSeeder::class);
        $passwordHash = User::where('email', 'ada@example.com')->value('password');

        $this->seed(TeacherImportSeeder::class);
        $this->seed(SendImportLoginsSeeder::class);

        $this->assertSame($passwordHash, User::where('email', 'ada@example.com')->value('password'));
    }

    public function test_existing_users_who_already_have_credentials_are_not_emailed(): void
    {
        $existing = User::factory()->create(['email' => 'ada@example.com', 'role' => 'teacher', 'credentials_sent_at' => now()]);
        $this->teachersCsv();

        $this->seed(TeacherImportSeeder::class);
        $this->seed(SendImportLoginsSeeder::class);

        Notification::assertNothingSentTo($existing);
        $this->assertSame('Ada', $existing->fresh()->first_name);
    }

    public function test_existing_class_teacher_is_not_replaced(): void
    {
        $class = SchoolClass::factory()->create(['class_name' => 'Primary 1', 'session_id' => $this->session->id]);
        $existing = AssignedTeacher::factory()->create(['class_id' => $class->id, 'session_id' => $this->session->id]);
        $this->teachersCsv();

        $this->seed(TeacherImportSeeder::class);

        $this->assertSame($existing->teacher_id, AssignedTeacher::where('class_id', $class->id)->value('teacher_id'));
    }

    public function test_email_belonging_to_a_non_teacher_is_skipped(): void
    {
        $admin = User::factory()->create(['email' => 'ada@example.com', 'role' => 'admin']);
        $this->teachersCsv();

        $this->seed(TeacherImportSeeder::class);

        $this->assertSame('admin', $admin->fresh()->role);
        Notification::assertNothingSent();
    }

    public function test_rows_with_invalid_email_are_skipped(): void
    {
        $this->teachersCsv(email: 'not-an-email');

        $this->seed(TeacherImportSeeder::class);

        $this->assertSame(0, User::where('role', 'teacher')->count());
    }

    public function test_failed_email_leaves_user_unmarked_for_retry(): void
    {
        Notification::shouldReceive('sendNow')->andThrow(new \RuntimeException('SMTP down'));
        $this->teachersCsv();
        $this->seed(TeacherImportSeeder::class);

        $this->seed(SendImportLoginsSeeder::class);

        $this->assertNull(User::where('email', 'ada@example.com')->value('credentials_sent_at'));
    }

    public function test_students_are_created_with_parents_and_class(): void
    {
        $this->studentsCsv();

        $this->seed(StudentImportSeeder::class);

        $student = User::where('email', 'ade.family@example.com')->firstOrFail();
        $promotion = Promotion::where('student_id', $student->id)->firstOrFail();

        $this->assertSame('student', $student->role);
        $this->assertSame('2018-03-14', $student->birthday);
        $this->assertSame('Primary 1', $promotion->schoolClass->class_name);
        $this->assertNotEmpty($promotion->id_card_number);
        $this->assertSame('Bisi Ade', StudentParentInfo::where('student_id', $student->id)->value('mother_name'));
        Notification::assertNothingSent();
    }

    public function test_sibling_reusing_a_login_email_is_skipped(): void
    {
        $this->studentsCsv();
        $this->seed(StudentImportSeeder::class);

        $this->studentsCsv(['Student first name' => 'Kemi']);
        $this->seed(StudentImportSeeder::class);

        $this->assertSame(1, User::where('role', 'student')->count());
        $this->assertSame('Tolu', User::where('email', 'ade.family@example.com')->value('first_name'));
    }

    public function test_subjects_are_created_per_class_and_term(): void
    {
        Semester::factory()->create(['semester_name' => 'First Term', 'session_id' => $this->session->id]);
        Semester::factory()->create(['semester_name' => 'Second Term', 'session_id' => $this->session->id]);

        $this->csv(SubjectImportSeeder::FILE, ['Timestamp', 'Subject name', 'Class(es)', 'Term(s)', 'Subject type'], [
            ['12/1/2026 9:00:00', 'Mathematics', 'Primary 1, Primary 2', 'First Term, Second Term', 'Core'],
            ['12/1/2026 9:05:00', 'French', 'Primary 1', 'Third Term', 'Elective'],
        ]);

        $this->seed(SubjectImportSeeder::class);
        $this->seed(SubjectImportSeeder::class);

        $this->assertSame(4, Course::where('course_name', 'Mathematics')->count());
        $this->assertSame(0, Course::where('course_name', 'French')->count());
    }

    public function test_missing_files_are_skipped(): void
    {
        $this->seed(SchoolDataImportSeeder::class);

        $this->assertSame(0, User::count());
        $this->assertSame(0, Course::count());
    }
}
