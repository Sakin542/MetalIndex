<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Enums\SiteNoteCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Site\SiteNoteResource;
use App\Http\Responses\ApiResponse;
use App\Models\SamplingSite;
use App\Models\SiteNote;
use App\Services\Sites\SiteNotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Notes of a sampling site. A {note} is looked up among those the person sees. */
class SiteNoteController extends Controller
{
    public function __construct(private readonly SiteNotes $notes) {}

    public function index(Request $request, SamplingSite $site): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);

        return ApiResponse::paginated($site->notes()->visibleTo($request->user())->with(['author:id,name', 'samplingSite:id,project_id'])
            ->orderByDesc('is_pinned')->latest('id')->paginate(20), SiteNoteResource::class);
    }

    public function store(Request $request, SamplingSite $site): JsonResponse
    {
        $values = $request->validate($this->rules('required'));

        return ApiResponse::created($this->present($this->notes->add($request->user(), $site, $values)), 'Note added.');
    }

    public function update(Request $request, SamplingSite $site, SiteNote $note): JsonResponse
    {
        return ApiResponse::success($this->present($this->notes->change($request->user(), $site, $note, $request->validate($this->rules('sometimes')))), 'Note saved.');
    }

    public function destroy(Request $request, SamplingSite $site, SiteNote $note): JsonResponse
    {
        $this->notes->remove($request->user(), $site, $note);

        return ApiResponse::success(message: 'Note removed.');
    }

    private function present(SiteNote $note): SiteNoteResource
    {
        return new SiteNoteResource($note->load(['author:id,name', 'samplingSite:id,project_id']));
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $presence): array
    {
        return ['category' => [$presence, 'required', Rule::enum(SiteNoteCategory::class)], 'body' => [$presence, 'required', 'string', 'max:5000'], 'is_pinned' => ['sometimes', 'boolean']];
    }
}
