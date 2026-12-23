<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Imports the three Google Form exports from storage/app/imports/:
 * subjects.csv, teachers.csv and students.csv. Missing files are skipped.
 * Safe to re-run: records are updated. No login emails are sent; run
 * SendImportLoginsSeeder when ready to send them.
 *
 * php artisan db:seed --class=SchoolDataImportSeeder --force
 */
class SchoolDataImportSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SubjectImportSeeder::class,
            TeacherImportSeeder::class,
            StudentImportSeeder::class,
        ]);
    }
}
