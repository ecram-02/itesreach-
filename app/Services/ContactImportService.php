<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Suppression;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class ContactImportService
{
    /**
     * Accept the friendly headings used in the downloadable template as well
     * as the older snake_case headings, so ordinary spreadsheet users do not
     * need to rename their columns before uploading.
     */
    private static function normalizeHeader(string $header): string
    {
        $header = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header));
        $header = preg_replace('/[^a-z0-9]+/', ' ', $header) ?? $header;
        $header = trim(preg_replace('/\s+/', ' ', $header) ?? $header);

        $aliases = [
            'company' => 'company',
            'company name' => 'company',
            'organisation' => 'company',
            'organization' => 'company',
            'organisation name' => 'company',
            'organization name' => 'company',
            'business' => 'company',
            'business name' => 'company',
            'employer' => 'company',
            'institution' => 'company',
            'email' => 'email',
            'e mail' => 'email',
            'email address' => 'email',
            'e mail address' => 'email',
            'emailaddress' => 'email',
            'mail' => 'email',
            'phone' => 'phone',
            'phone number' => 'phone',
            'telephone' => 'phone',
            'tel' => 'phone',
            'mobile' => 'phone',
            'mobile number' => 'phone',
            'position' => 'position',
            'job title' => 'position',
            'role' => 'position',
            'country' => 'country',
            'notes' => 'notes',
            'note' => 'notes',
            'comments' => 'notes',
            'category' => 'category',
            'group' => 'category',
        ];

        return $aliases[$header] ?? str_replace(' ', '_', $header);
    }

    public function import(UploadedFile $file, User $actor, ?string $category = null): array
    {
        $category = $category !== null ? trim($category) : null;
        $category = $category !== null && $category !== '' ? mb_substr($category, 0, 80) : null;

        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['The uploaded file could not be read.']];
        }

        $headers = fgetcsv($handle, 0, ',', '"', '');
        $headers = array_map(fn ($header) => self::normalizeHeader((string) $header), $headers ?: []);

        if (! $headers || ! in_array('company', $headers, true) || ! in_array('email', $headers, true)) {
            fclose($handle);

            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['The file must include Company name and Email columns.']];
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
                'company', 'email', 'position', 'phone',
                'country', 'category', 'notes',
            ], '');

            foreach ($headers as $index => $header) {
                $data[$header] = trim((string) ($row[$index] ?? ''));
            }

            $validator = Validator::make($data, [
                'company' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:255'],
                'position' => ['nullable', 'string', 'max:120'],
                'phone' => ['nullable', 'string', 'max:40'],
                'country' => ['nullable', 'string', 'max:80'],
                'category' => ['nullable', 'string', 'max:80'],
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
                $attributes = [
                    'company' => $data['company'],
                    'email' => $email,
                    'position' => $data['position'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'country' => $data['country'] ?: null,
                    'category' => $category ?? ($data['category'] ?: null),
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
