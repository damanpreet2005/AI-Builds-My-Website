<?php

namespace App\Support;

use App\Models\Project;
use App\Services\Ingest\LinkClassifier;
use App\Services\Ingest\UrlGuard;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns form input (links, files, notes) into pending Source rows. */
class SourceIntake
{
    public const MAX_FILES = 12;

    public static function rules(): array
    {
        return [
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['nullable', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:15360', 'mimes:pdf,csv,txt,xlsx,xls,jpg,jpeg,png,webp'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public static function messages(): array
    {
        return [
            'files.*.max' => 'Each file must be 15 MB or smaller.',
            'files.*.mimes' => 'Upload PDF, CSV, Excel, text or JPG/PNG/WebP files.',
            'files.max' => 'Upload up to '.self::MAX_FILES.' files at a time.',
            'links.max' => 'Add up to 10 links.',
        ];
    }

    /** @return string[] normalized, de-duplicated URLs */
    public function validLinks(Request $request): array
    {
        $errors = [];
        $urls = [];
        foreach ((array) $request->input('links', []) as $i => $raw) {
            if (trim((string) $raw) === '') {
                continue;
            }
            $url = UrlGuard::normalize((string) $raw);
            if ($url === null) {
                $errors["links.$i"] = str_starts_with(trim((string) $raw), '@')
                    ? 'Paste the full profile link, like instagram.com/yourname.'
                    : 'This doesn’t look like a web link.';

                continue;
            }
            $urls[strtolower(rtrim($url, '/'))] = $url;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return array_values($urls);
    }

    /**
     * @param  string[]  $links
     * @param  UploadedFile[]  $files
     */
    public function addAll(Project $project, array $links, array $files, ?string $notes): int
    {
        $count = 0;
        $existing = $project->sources()->whereNotNull('url')->pluck('url')
            ->map(fn ($u) => strtolower(rtrim($u, '/')))->all();

        foreach ($links as $url) {
            if (in_array(strtolower(rtrim($url, '/')), $existing, true)) {
                continue;
            }
            $project->sources()->create([
                'origin' => 'link',
                'kind' => LinkClassifier::kind($url),
                'url' => $url,
                'status' => 'pending',
            ]);
            $count++;
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs('projects/'.$project->id, Str::ulid().'.'.$ext, 'local');
            $project->sources()->create([
                'origin' => 'file',
                'kind' => match (true) {
                    $ext === 'pdf' => 'pdf',
                    in_array($ext, ['csv', 'xlsx', 'xls'], true) => 'spreadsheet',
                    in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) => 'image',
                    default => 'text',
                },
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 240, ''),
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'status' => 'pending',
            ]);
            $count++;
        }

        if ($notes !== null && trim($notes) !== '') {
            $project->sources()->create([
                'origin' => 'owner',
                'kind' => 'owner_note',
                'content' => trim($notes),
                'status' => 'pending',
            ]);
            $count++;
        }

        return $count;
    }
}
