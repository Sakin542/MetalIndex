<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Http\Responses\ApiResponse;
use App\Models\Accreditation;
use App\Models\AccreditationCheck;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\LaboratoryFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Certificates, SOPs, manuals, training documents. Who may open one depends on what it is. */
class LaboratoryFileController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly LaboratoryFiles $files)
    {
        parent::__construct($activity);
    }

    /** POST laboratory-files {purpose, id, file, text?} */
    public function store(Request $request): JsonResponse
    {
        $this->laboratories();
        $v = $request->validate(['purpose' => ['required', Rule::in(array_keys(LaboratoryFiles::PURPOSES))], 'id' => ['required', 'integer'], 'text' => ['nullable', 'string', 'max:255'], 'file' => LaboratoryFiles::rules()], LaboratoryFiles::messages());
        $model = LaboratoryFiles::PURPOSES[$v['purpose']];
        $record = $model === AccreditationCheck::class
            ? AccreditationCheck::query()->whereIn('accreditation_id', Accreditation::query()->visibleTo($this->user())->select('id'))->findOrFail($v['id']) : $model::query()->visibleTo($this->user())->findOrFail($v['id']);
        $v['purpose'] !== 'photo' || $request->validate(['file' => ['mimes:jpg,jpeg,png']], ['file.mimes' => 'Choose a JPG or PNG picture.']);
        $file = $this->files->add($this->user(), $v['purpose'], $record, $request->file('file'), $v['text'] ?? null);

        return ApiResponse::created(LaboratoryFiles::row($file->load('user:id,name')), 'File saved.');
    }

    public function show(int $file): Response
    {
        $this->laboratories();

        return $this->files->open($this->user(), $file);
    }

    public function destroy(int $file): JsonResponse
    {
        $this->laboratories();
        $this->files->remove($this->user(), $file);

        return $this->answer(null, 'File removed.');
    }
}
