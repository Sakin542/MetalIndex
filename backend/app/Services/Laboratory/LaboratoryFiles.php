<?php

namespace App\Services\Laboratory;

use App\Enums\AttachmentCategory;
use App\Enums\MethodVersionState;
use App\Exceptions\ApiException;
use App\Models;
use App\Models\Attachment;
use App\Models\User;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SOPs, certificates, training files and pictures of a laboratory. They are attachments with a
 * purpose, and the purpose decides who sees them; the normal attachment routes do not know them.
 */
class LaboratoryFiles
{
    /** purpose => the record it belongs to */
    public const PURPOSES = [
        'training' => Models\LaboratoryMember::class, 'evidence' => Models\LaboratoryAuthorization::class,
        'manual' => Models\Instrument::class, 'photo' => Models\Instrument::class, 'calibration' => Models\InstrumentCalibration::class,
        'sop' => Models\LaboratoryMethodVersion::class, 'validation' => Models\LaboratoryMethodVersion::class,
        'certificate' => Models\Accreditation::class, 'scope' => Models\Accreditation::class, 'check' => Models\AccreditationCheck::class,
    ];

    /** Evidence of something that was done or decided: it stays. */
    private const KEPT = ['evidence', 'calibration', 'certificate', 'scope', 'check'];

    private const MAX = 30;

    public function __construct(private readonly LaboratoryWork $work, private readonly VirusScan $scan) {}

    /** @return list<mixed> */
    public static function rules(bool $pdfOnly = false): array
    {
        $types = $pdfOnly ? 'pdf' : 'pdf,jpg,jpeg,png';

        // "mimes" looks into the file, "extensions" at its name.
        return ['required', 'file', "mimes:{$types}", "extensions:{$types}", 'max:'.config('metalindex.uploads.laboratory_max_kb')];
    }

    /** @return array<string, string> */
    public static function messages(bool $pdfOnly = false): array
    {
        $type = $pdfOnly ? 'Choose a PDF file.' : 'Choose a PDF, JPG or PNG file.';
        $size = 'The file can be '.intdiv(config('metalindex.uploads.laboratory_max_kb'), 1024).' MB at most.';

        return ['file.required' => $type, 'file.mimes' => $type, 'file.extensions' => $type, 'file.max' => $size, 'file.uploaded' => "The file could not be uploaded. {$size}"];
    }

    /** Checked once more by its first bytes, hashed and scanned before it is stored. @return array{path: string, name: string, size: int, mime: string, sha256: string, scan: string} */
    public function take(UploadedFile $file, string $folder): array
    {
        $path = $file->getRealPath();
        $start = (string) file_get_contents($path, length: 1024);
        $mime = match (true) {
            str_contains($start, '%PDF-') => 'application/pdf', str_starts_with($start, "\xFF\xD8\xFF") => 'image/jpeg', str_starts_with($start, "\x89PNG\r\n") => 'image/png',
            default => throw ValidationException::withMessages(['file' => ['This file is not what its name says.']]),
        };
        $sha = hash_file('sha256', $path);

        return ['scan' => $this->scan->of($path), 'path' => TenantFiles::store($file, $folder), 'name' => mb_substr($file->getClientOriginalName(), 0, 255), 'size' => $file->getSize(), 'mime' => $mime, 'sha256' => $sha];
    }

    public function add(User $actor, string $purpose, Model $record, UploadedFile $file, ?string $text = null): Attachment
    {
        $this->mayAdd($actor, $purpose, $record) || LaboratoryAccess::refuse();
        // A picture is drawn again, so nothing hidden in it, like the place, is kept.
        $photo = $purpose === 'photo' ? PhotoFile::from($file) : null;
        $taken = $photo === null ? $this->take($file, 'laboratory') : ['scan' => $this->scan->of($file->getRealPath()), 'path' => TenantFiles::put($photo->image, 'laboratory', $photo->extension), 'name' => mb_substr($file->getClientOriginalName(), 0, 255), 'size' => strlen($photo->image), 'mime' => $photo->mime, 'sha256' => hash('sha256', $photo->image)];

        try {
            return $this->work->in($this->laboratory($record), function () use ($actor, $purpose, $record, $taken, $text) {
                $files = $this->of($record);
                // The same file sent twice is the same file.
                if (($same = (clone $files)->where('purpose', $purpose)->where('original_sha256', $taken['sha256'])->first()) !== null) {
                    TenantFiles::delete($taken['path']);

                    return $same;
                }
                $files->count() < self::MAX || throw ApiException::conflict('There can be '.self::MAX.' files here.');
                $this->mayAdd($actor, $purpose, $record->refresh()) || LaboratoryAccess::refuse();
                $row = Attachment::query()->create(['user_id' => $actor->id, 'purpose' => $purpose, 'attachable_type' => $record->getMorphClass(), 'attachable_id' => $record->getKey(), 'file_name' => basename($taken['path']), 'original_name' => $taken['name'],
                    'file_path' => $taken['path'], 'mime_type' => $taken['mime'], 'file_size' => $taken['size'], 'file_category' => AttachmentCategory::Document, 'description' => $text, 'original_sha256' => $taken['sha256'], 'scan_state' => $taken['scan']]);
                $this->work->log('laboratory_file_added', "Added a file ({$purpose})", $record, null, ['purpose' => $purpose, 'sha256' => $taken['sha256']]);
                $this->note($record, 'file');

                return $row;
            });
        } catch (\Throwable $e) {
            TenantFiles::delete($taken['path']);
            throw $e;
        }
    }

    /** One that this person may open; everything else does not exist. */
    public function find(User $actor, int $id): Attachment
    {
        $file = Attachment::query()->whereNotNull('purpose')->findOrFail($id);
        $record = $file->attachable;
        $record !== null && $this->maySee($actor, $file->purpose, $record) || abort(404);

        return $file;
    }

    public function open(User $actor, int $id): StreamedResponse
    {
        $file = $this->find($actor, $id);
        self::unchanged($file->file_path, $file->original_sha256);
        $this->work->log('laboratory_file_opened', "Opened a file ({$file->purpose})", $file->attachable, null, ['file_id' => $file->id]);

        return TenantFiles::download($file->file_path, $file->original_name);
    }

    /** Somebody or something changed the stored file: then it is not what was uploaded. */
    public static function unchanged(string $path, ?string $sha256): void
    {
        $sha256 === null || hash_equals($sha256, (string) hash_file('sha256', TenantFiles::path($path))) || throw new ApiException('This file is not the one that was uploaded: its SHA-256 fingerprint is different. It is not opened. Tell an administrator.', 409, errorCode: 'file_changed');
    }

    public function remove(User $actor, int $id): void
    {
        $file = $this->find($actor, $id);
        $record = $file->attachable;
        ! in_array($file->purpose, self::KEPT, true) || throw new ApiException('This file is evidence and stays.', 409, errorCode: 'file_kept');
        $this->work->in($this->laboratory($record), function () use ($actor, $file, $record) {
            $this->mayAdd($actor, $file->purpose, $record->refresh()) || LaboratoryAccess::refuse();
            $file->delete();
            $this->work->log('laboratory_file_removed', "Removed a file ({$file->purpose})", $record, ['purpose' => $file->purpose, 'sha256' => $file->original_sha256]);
            $this->note($record, 'file');
        });
        TenantFiles::delete($file->file_path);
    }

    private function note(Model $record, string $type): void
    {
        [$kind, $id] = match (true) {
            $record instanceof Models\LaboratoryMember => ['member', $record->id], $record instanceof Models\LaboratoryAuthorization => ['authorization', $record->id],
            $record instanceof Models\Instrument => ['instrument', $record->id], $record instanceof Models\InstrumentCalibration => ['instrument', $record->instrument_id],
            $record instanceof Models\LaboratoryMethodVersion => ['method', $record->laboratory_method_id], $record instanceof Models\AccreditationCheck => ['accreditation', $record->accreditation_id], default => ['accreditation', $record->getKey()],
        };
        $this->work->live->note($this->laboratory($record), $kind, $id, $type);
    }

    public function laboratory(Model $record): int
    {
        return $record instanceof Models\AccreditationCheck ? $record->accreditation->laboratory_id : $record->laboratory_id;
    }

    public function maySee(User $actor, string $purpose, Model $record): bool
    {
        $access = LaboratoryAccess::for($actor);
        $laboratory = $this->laboratory($record);

        return match ($purpose) {
            'training' => $access->manages($laboratory) || $record->open_user_id === $actor->id,
            'evidence' => $access->manages($laboratory) || $record->member->open_user_id === $actor->id,
            'sop', 'validation', 'manual', 'calibration' => $access->inside($laboratory),
            default => $access->sees($laboratory),
        };
    }

    public function mayAdd(User $actor, string $purpose, Model $record): bool
    {
        $access = LaboratoryAccess::for($actor);
        $laboratory = $this->laboratory($record);

        return match ($purpose) {
            // An approved version is locked, and its documents with it.
            'sop', 'validation' => $record->state === MethodVersionState::Draft && $access->works($laboratory),
            'calibration' => $access->works($laboratory),
            'certificate', 'scope', 'check' => $access->reviews($laboratory),
            default => $access->manages($laboratory),
        };
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Attachment> */
    private function of(Model $record)
    {
        return Attachment::query()->whereNotNull('purpose')->where('attachable_type', $record->getMorphClass())->where('attachable_id', $record->getKey());
    }

    /** Files of several records in one query, by record ID. @param  iterable<Model>  $records  @return array<int, list<array<string, mixed>>> */
    public function listed(User $actor, iterable $records): array
    {
        $records = collect($records)->keyBy(fn (Model $r) => $r->getKey());
        if ($records->isEmpty()) {
            return [];
        }
        $seen = [];

        return Attachment::query()->whereNotNull('purpose')->where('attachable_type', $records->first()->getMorphClass())->whereIn('attachable_id', $records->keys())->with('user:id,name')->orderBy('id')->get()
            ->filter(fn (Attachment $f) => $seen["{$f->purpose}|{$f->attachable_id}"] ??= $this->maySee($actor, $f->purpose, $records[$f->attachable_id]))
            ->groupBy('attachable_id')->map(fn ($files) => $files->map(self::row(...))->values()->all())->all();
    }

    /** @return array<string, mixed> */
    public static function row(Attachment $f): array
    {
        return ['id' => $f->id, 'purpose' => $f->purpose, 'name' => $f->original_name, 'size' => $f->file_size, 'mime' => $f->mime_type, 'text' => $f->description, 'sha256' => $f->original_sha256, 'scan_state' => $f->scan_state,
            'added_by' => $f->user?->name, 'added_at' => $f->created_at->toIso8601String(), 'kept' => in_array($f->purpose, self::KEPT, true)];
    }
}
