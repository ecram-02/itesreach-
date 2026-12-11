<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Organisation;
use App\Models\Suppression;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class ContactImportService
{
    public function import(UploadedFile $file, User $actor, ?string $category = null): array
    {
        $category = $category !== null ? trim($category) : null;
        $category = $category !== null && $category !== '' ? mb_substr($category, 0, 80) : null;

        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['The uploaded file could not be read.']];
        }

        $headers = fgetcsv($handle, 0, ',', '"', '');
        $headers = array_map(fn ($header) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header))), $headers ?: []);
        $required = ['email', 'first_name'];

        if (! $headers || count(array_intersect($required, $headers)) < count($required)) {
            fclose($handle);

            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['The CSV must include a header row with at least first_name and email columns.']];
        }

        $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $rowNumber = 1;
        $canAssignOthers = $actor->can('contacts.view.all');
        $canUpdate = $actor->can('contacts.update');

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rowNumber++;

            if ($rowNumber > 5001) {
                $summary['errors'][] = 'The import stopped at 5,000 data rows. Split the file into smaller batches.';
                break;
            }

            if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $data = array_fill_keys([
                'first_name', 'last_name', 'email', 'position', 'phone',
                'country', 'category', 'organisation', 'notes',
            ], '');

            foreach ($headers as $index => $header) {
                $data[$header] = trim((string) ($row[$index] ?? ''));
            }

            $validator = Validator::make($data, [
                'first_name' => ['required', 'string', 'max:120'],
                'last_name' => ['nullable', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:255'],
                'position' => ['nullable', 'string', 'max:120'],
                'phone' => ['nullable', 'string', 'max:40'],
                'country' => ['nullable', 'string', 'max:80'],
                'category' => ['nullable', 'string', 'max:80'],
                'organisation' => ['nullable', 'string', 'max:180'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ]);

            if ($validator->fails()) {
                $summary['errors'][] = 'Row '.$rowNumber.': '.$validator->errors()->first();
                $summary['skipped']++;

                continue;
            }

            $email = strtolower($data['email']);

            if (Suppression::query()->where('email', $email)->exists()) {
                $summary['skipped']++;

                continue;
            }

            $existing = Contact::withTrashed()->where('email', $email)->first();

            if ($existing && (! $canUpdate || ($existing->trashed() && ! $actor->can('contacts.delete')))) {
                $summary['skipped']++;

                continue;
            }

            try {
                $organisationId = null;

                if (! empty($data['organisation'])) {
                    $organisation = Organisation::query()
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['organisation'])])
                        ->first()
                        ?? Organisation::query()->create(['name' => $data['organisation']]);

                    $organisationId = $organisation->id;
                }

                $attributes = [
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?: null,
                    'email' => $email,
                    'position' => $data['position'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'country' => $data['country'] ?: null,
                    'category' => $category ?? ($data['category'] ?: null),
                    'organisation_id' => $organisationId,
                    'notes' => $data['notes'] ?: null,
                    'source' => 'import',
                ];

                if ($existing) {
                    if (in_array($existing->status, [Contact::STATUS_UNSUBSCRIBED, Contact::STATUS_BOUNCED], true)) {
                        unset($attributes['status']);
                    }

                    if ($canAssignOthers && $existing->assigned_officer_id === null) {
                        $attributes['assigned_officer_id'] = $actor->id;
                    }

                    $existing->restore();
                    $existing->update($attributes);
                    $summary['updated']++;
                } else {
                    Contact::query()->create([
                        ...$attributes,
                        'status' => Contact::STATUS_NEW,
                        'assigned_officer_id' => $canAssignOthers ? null : $actor->id,
                    ]);
                    $summary['created']++;
                }
            } catch (\Throwable $exception) {
                $summary['errors'][] = 'Row '.$rowNumber.': '.str($exception->getMessage())->limit(160);
                $summary['skipped']++;
            }
        }

        fclose($handle);

        app(AuditLogger::class)->log('contacts.imported', Contact::class, newValues: [
            'created' => $summary['created'],
            'updated' => $summary['updated'],
            'skipped' => $summary['skipped'],
            'category' => $category,
            'file' => $file->getClientOriginalName(),
        ]);

        return $summary;
    }
}
