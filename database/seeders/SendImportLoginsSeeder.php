<?php

namespace Database\Seeders;

use App\Models\User;
use App\Notifications\StudentAccountCreated;
use App\Notifications\TeacherAccountCreated;
use Database\Seeders\Concerns\ImportsFormResponses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Emails login details to the people listed in teachers.csv and students.csv
 * (storage/app/imports/) who already have an account. Run it after the import,
 * when you are ready for the emails to go out. Anyone without a matching
 * account is listed and skipped, as is anyone already sent their login.
 *
 * php artisan db:seed --class=SendImportLoginsSeeder --force
 */
class SendImportLoginsSeeder extends Seeder
{
    use ImportsFormResponses;

    public function run(): void
    {
        $this->sendFor(TeacherImportSeeder::FILE, 'teacher', 'Email address', 'First name', fn (string $password) => new TeacherAccountCreated($password));
        $this->sendFor(StudentImportSeeder::FILE, 'student', 'Login email', 'Student first name', fn (string $password) => new StudentAccountCreated($password));
    }

    private function sendFor(string $file, string $role, string $emailColumn, string $firstNameColumn, callable $makeNotification): void
    {
        $rows = $this->readResponses($file);

        if ($rows === null) {
            return;
        }

        $sent = 0;
        $alreadySent = 0;
        $skipped = 0;

        foreach ($rows as $line => $row) {
            $email = Str::lower($this->column($row, $emailColumn));
            $firstName = $this->column($row, $firstNameColumn);
            $user = $email === '' ? null : User::where('email', $email)->where('role', $role)->first();

            // Siblings can share a login email, so a student's first name must match too.
            if (! $user || ($role === 'student' && Str::lower($user->first_name) !== Str::lower($firstName))) {
                $this->command?->warn("{$file} row ".($line + 2).": no {$role} account for {$firstName} <{$email}> – not emailed.");
                $skipped++;

                continue;
            }

            if ($user->credentials_sent_at !== null) {
                $alreadySent++;

                continue;
            }

            if ($this->sendCredentialsIfNeeded($user, $makeNotification)) {
                $sent++;
            } else {
                $skipped++;
            }
        }

        $this->command?->info(Str::title($role)." logins: {$sent} sent, {$alreadySent} already sent before, {$skipped} not sent.");
    }
}
