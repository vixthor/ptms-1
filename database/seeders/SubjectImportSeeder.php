<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Semester;
use Database\Seeders\Concerns\ImportsFormResponses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Imports the "PTMS – Subjects" Google Form (storage/app/imports/subjects.csv).
 * Each response may list several classes and terms; one subject is created
 * per class and term. Terms must already exist in Academic Settings.
 */
class SubjectImportSeeder extends Seeder
{
    use ImportsFormResponses;

    public const FILE = 'subjects.csv';

    public const SUBJECT_TYPES = ['Core', 'General', 'Elective', 'Optional'];

    public function run(): void
    {
        $rows = $this->readResponses(self::FILE);
        $session = $rows === null ? null : $this->currentSession();

        if ($rows === null || $session === null) {
            return;
        }

        $terms = Semester::where('session_id', $session->id)->get()
            ->keyBy(fn (Semester $term) => Str::lower(trim($term->semester_name)));

        $created = 0;

        foreach ($rows as $line => $row) {
            $subjectName = $this->column($row, 'Subject name');
            $classNames = $this->splitList($this->column($row, 'Class(es)'));
            $termNames = $this->splitList($this->column($row, 'Term(s)'));
            $type = Str::title($this->column($row, 'Subject type')) ?: 'Core';
            $type = in_array($type, self::SUBJECT_TYPES, true) ? $type : 'Core';

            if ($subjectName === '' || $classNames === [] || $termNames === []) {
                $this->command?->warn('subjects.csv row '.($line + 2).': subject name, class and term are required – skipped.');

                continue;
            }

            foreach ($termNames as $termName) {
                $term = $terms->get(Str::lower($termName));

                if (! $term) {
                    $this->command?->warn('subjects.csv row '.($line + 2).": term \"{$termName}\" does not exist – create it in Academic Settings first.");

                    continue;
                }

                foreach ($classNames as $className) {
                    $schoolClass = $this->findOrCreateClass($className, $session);

                    $course = Course::firstOrCreate(
                        [
                            'course_name' => $subjectName,
                            'class_id' => $schoolClass->id,
                            'semester_id' => $term->id,
                            'session_id' => $session->id,
                        ],
                        ['course_type' => $type],
                    );

                    $created += $course->wasRecentlyCreated ? 1 : 0;
                }
            }
        }

        $this->command?->info("Subjects: {$created} created.");
    }
}
