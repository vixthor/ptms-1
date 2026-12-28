<?php

namespace Database\Seeders\Concerns;

use App\Models\SchoolClass;
use App\Models\SchoolSession;
use App\Models\Section;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Shared helpers for seeders that import Google Form responses exported as
 * CSV into storage/app/imports/. Columns are matched by question title,
 * ignoring case and punctuation, so the export can be used unchanged.
 */
trait ImportsFormResponses
{
    /**
     * Read a CSV export into rows keyed by normalised question title.
     *
     * @return list<array<string, string>>|null null when the file does not exist
     */
    protected function readResponses(string $fileName): ?array
    {
        $path = (config('app.imports_path') ?? storage_path('app/imports')).'/'.$fileName;

        if (! is_file($path)) {
            $this->command?->warn("No {$fileName} found in storage/app/imports – skipped.");

            return null;
        }

        $handle = fopen($path, 'r');
        $headers = fgetcsv($handle, escape: '\\');

        if ($headers === false) {
            fclose($handle);

            return [];
        }

        $headers = array_map(fn ($header) => $this->normaliseHeader((string) $header), $headers);
        $rows = [];

        while (($values = fgetcsv($handle, escape: '\\')) !== false) {
            if ($values === [null] || trim(implode('', $values)) === '') {
                continue;
            }

            $row = [];
            foreach ($headers as $index => $header) {
                $row[$header] = trim((string) ($values[$index] ?? ''));
            }
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    protected function normaliseHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower($header)));
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function column(array $row, string $questionTitle): string
    {
        return $row[$this->normaliseHeader($questionTitle)] ?? '';
    }

    protected function currentSession(): ?SchoolSession
    {
        $session = SchoolSession::latest('id')->first();

        if (! $session) {
            $this->command?->error('Create a school session in Academic Settings before importing.');
        }

        return $session;
    }

    /**
     * Find a class by name in the session, creating it (with its default section) when missing.
     */
    protected function findOrCreateClass(string $className, SchoolSession $session): SchoolClass
    {
        $schoolClass = SchoolClass::where('session_id', $session->id)
            ->whereRaw('LOWER(TRIM(class_name)) = ?', [Str::lower(trim($className))])
            ->first();

        if (! $schoolClass) {
            $schoolClass = SchoolClass::create(['class_name' => trim($className), 'session_id' => $session->id]);
            $this->command?->info("Created class \"{$schoolClass->class_name}\".");
        }

        Section::defaultForClass($schoolClass);

        return $schoolClass;
    }

    /**
     * Split a "several values" answer (Google Forms checkboxes, or comma-separated text).
     *
     * @return list<string>
     */
    protected function splitList(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $value)), fn ($item) => $item !== ''));
    }

    /**
     * @param  list<string>  $names
     */
    protected function grantPermissions(User $user, array $names): void
    {
        foreach ($names as $name) {
            Permission::findOrCreate($name);
        }

        $user->givePermissionTo($names);
    }

    /**
     * Email login details to a user who has never been sent them. A fresh
     * password is set only at that moment, so users who already received
     * their details keep their (possibly changed) password.
     *
     * @param  callable(string): Notification  $makeNotification
     */
    protected function sendCredentialsIfNeeded(User $user, callable $makeNotification): bool
    {
        if ($user->credentials_sent_at !== null) {
            return false;
        }

        $plainPassword = Str::password(10, symbols: false);
        $user->forceFill(['password' => Hash::make($plainPassword)])->save();

        try {
            $user->notifyNow($makeNotification($plainPassword));
        } catch (\Throwable $e) {
            Log::error('Failed to email imported login credentials.', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            $this->command?->error("Could not email {$user->email}: {$e->getMessage()}. Re-run the seeder to retry.");

            return false;
        }

        $user->forceFill(['credentials_sent_at' => now()])->save();

        return true;
    }
}
