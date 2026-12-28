<?php

namespace Database\Seeders;

use App\Models\Promotion;
use App\Models\Section;
use App\Models\StudentAcademicInfo;
use App\Models\StudentParentInfo;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\Concerns\ImportsFormResponses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Imports the "PTMS – Students & Parents" Google Form
 * (storage/app/imports/students.csv). Creates or updates each student's
 * account, parent details and class. Login emails are sent separately by
 * SendImportLoginsSeeder.
 */
class StudentImportSeeder extends Seeder
{
    use ImportsFormResponses;

    public const FILE = 'students.csv';

    public function run(): void
    {
        $rows = $this->readResponses(self::FILE);
        $session = $rows === null ? null : $this->currentSession();

        if ($rows === null || $session === null) {
            return;
        }

        $imported = 0;

        foreach ($rows as $line => $row) {
            $rowLabel = 'students.csv row '.($line + 2);
            $email = Str::lower($this->column($row, 'Login email'));
            $firstName = $this->column($row, 'Student first name');
            $lastName = $this->column($row, 'Student last name');
            $className = $this->column($row, 'Class');

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '' || $className === '') {
                $this->command?->warn("{$rowLabel}: a valid login email, the student's names and class are required – skipped.");

                continue;
            }

            $student = User::where('email', $email)->first();

            if ($student && ($student->role !== 'student' || Str::lower($student->first_name) !== Str::lower($firstName))) {
                $this->command?->warn("{$rowLabel}: {$email} is already used by another account – each child needs their own login email. Skipped.");

                continue;
            }

            $student ??= new User(['email' => $email, 'role' => 'student', 'password' => Hash::make(Str::random(40))]);
            $student->fill([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'gender' => Str::lower($this->column($row, 'Gender')) ?: 'male',
                'nationality' => $this->column($row, 'Nationality') ?: 'Nigerian',
                'phone' => $this->column($row, 'Parent phone number'),
                'address' => $this->column($row, 'Home address'),
                'city' => $this->column($row, 'City'),
                'zip' => $student->zip ?? '',
                'birthday' => $this->date($this->column($row, 'Date of birth')),
                'religion' => $this->column($row, 'Religion') ?: null,
                'blood_type' => $this->column($row, 'Blood group') ?: null,
            ])->save();

            StudentParentInfo::updateOrCreate(['student_id' => $student->id], [
                'father_name' => $this->column($row, "Father's name"),
                'father_phone' => $this->column($row, "Father's phone"),
                'mother_name' => $this->column($row, "Mother's name"),
                'mother_phone' => $this->column($row, "Mother's phone"),
                'parent_address' => $this->column($row, 'Home address'),
            ]);

            StudentAcademicInfo::firstOrCreate(['student_id' => $student->id], ['board_reg_no' => null]);

            $schoolClass = $this->findOrCreateClass($className, $session);
            $admissionNumber = $this->column($row, 'Admission number');

            $promotion = Promotion::firstOrNew(['student_id' => $student->id, 'session_id' => $session->id]);
            $promotion->fill([
                'class_id' => $schoolClass->id,
                'section_id' => Section::defaultForClass($schoolClass)->id,
                'id_card_number' => $admissionNumber ?: ($promotion->id_card_number ?: 'PTMS-'.str_pad((string) $student->id, 4, '0', STR_PAD_LEFT)),
            ])->save();

            $this->grantPermissions($student, TestAccountsSeeder::STUDENT_PERMISSIONS);

            $imported++;
        }

        $this->command?->info("Students: {$imported} imported.");
    }

    /**
     * Google Forms date answers export as e.g. 3/14/2018 or 2018-03-14.
     */
    private function date(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return $value;
        }
    }
}
