<?php

namespace Database\Seeders;

use App\Models\AssignedTeacher;
use App\Models\User;
use Database\Seeders\Concerns\ImportsFormResponses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Imports the "PTMS – Teachers" Google Form (storage/app/imports/teachers.csv).
 * Creates or updates teacher accounts, makes each teacher the class teacher
 * of the class they named (unless that class already has one). Login emails
 * are sent separately by SendImportLoginsSeeder.
 */
class TeacherImportSeeder extends Seeder
{
    use ImportsFormResponses;

    public const FILE = 'teachers.csv';

    public function run(): void
    {
        $rows = $this->readResponses(self::FILE);
        $session = $rows === null ? null : $this->currentSession();

        if ($rows === null || $session === null) {
            return;
        }

        $imported = 0;

        foreach ($rows as $line => $row) {
            $email = Str::lower($this->column($row, 'Email address'));
            $firstName = $this->column($row, 'First name');
            $lastName = $this->column($row, 'Last name');

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '') {
                $this->command?->warn('teachers.csv row '.($line + 2).': a valid email, first name and last name are required – skipped.');

                continue;
            }

            $teacher = User::where('email', $email)->first();

            if ($teacher && $teacher->role !== 'teacher') {
                $this->command?->warn('teachers.csv row '.($line + 2).": {$email} already belongs to a {$teacher->role} account – skipped.");

                continue;
            }

            $teacher ??= new User(['email' => $email, 'role' => 'teacher', 'password' => Hash::make(Str::random(40))]);
            $teacher->fill([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'gender' => Str::lower($this->column($row, 'Gender')) ?: 'female',
                'nationality' => $this->column($row, 'Nationality') ?: 'Nigerian',
                'phone' => $this->column($row, 'Phone number'),
                'address' => $this->column($row, 'Home address'),
                'city' => $this->column($row, 'City'),
                'zip' => $teacher->zip ?? '',
            ])->save();

            $this->grantPermissions($teacher, TestAccountsSeeder::TEACHER_PERMISSIONS);
            $this->assignClass($teacher, $this->column($row, 'Class you teach'), $session, $line);

            $imported++;
        }

        $this->command?->info("Teachers: {$imported} imported.");
    }

    private function assignClass(User $teacher, string $className, $session, int $line): void
    {
        if ($className === '') {
            return;
        }

        $schoolClass = $this->findOrCreateClass($className, $session);

        $assignment = AssignedTeacher::firstOrCreate(
            ['session_id' => $session->id, 'class_id' => $schoolClass->id],
            ['teacher_id' => $teacher->id],
        );

        if ($assignment->teacher_id !== $teacher->id) {
            $this->command?->warn('teachers.csv row '.($line + 2).": {$schoolClass->class_name} already has a class teacher – {$teacher->email} was not assigned.");
        }
    }
}
