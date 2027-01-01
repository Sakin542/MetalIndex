<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Http\Responses\ApiResponse;
use App\Models\CustodyExport;
use App\Models\CustodyProblem;
use App\Models\Laboratory;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\CustodyBoard;
use App\Services\Custody\CustodyFiles;
use App\Services\Custody\Problems;
use App\Services\Projects\ProjectHistory;
use App\Support\Csv;
use App\Support\Custody\CustodyRecord;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reading the custody: the boards, one sample, its check, and the files. */
class CustodyRecordController extends CustodyPages
{
    /** GET projects/{project}/custody-board */
    public function projectBoard(Request $request, Project $project, CustodyBoard $board): JsonResponse
    {
        return $this->board($request, $project, $board);
    }

    /** GET laboratories/{laboratory}/custody-board: for its people, and for those who see everything. */
    public function laboratoryBoard(Request $request, Laboratory $laboratory, CustodyBoard $board): JsonResponse
    {
        $this->access()->seesAll() || in_array($laboratory->id, $this->access()->laboratoryIds(), true) || abort(404);

        return $this->board($request, $laboratory, $board);
    }

    private function board(Request $request, Project|Laboratory $scope, CustodyBoard $board): JsonResponse
    {
        $this->requireView('samples.view');
        $found = $board->of($this->user(), $scope, $request->validate(CustodyBoard::rules()));

        return $this->answer(array_diff_key($found, ['page' => 0]), meta: self::page($found['page']));
    }

    /** GET me/custody */
    public function mine(CustodyBoard $board): JsonResponse
    {
        $this->requireView('samples.view');

        return $this->answer($board->mine($this->user()));
    }

    /** GET samples/{sample}/custody */
    public function show(Sample $sample, CustodyRecord $record): JsonResponse
    {
        return $this->answer($record->of($this->user(), $sample));
    }

    /** GET samples/{sample}/custody/verify */
    public function verify(Sample $sample): JsonResponse
    {
        $rows = CustodyRecord::verify($sample);

        return $this->answer(['containers' => $rows, 'ok' => ! in_array(false, array_column($rows, 'ok'), true)]);
    }

    /** POST custody-problems/{problem}/explain {explanation, version} */
    public function explain(Request $request, CustodyProblem $problem, Problems $problems): JsonResponse
    {
        $v = $request->validate(['explanation' => ['required', 'string', 'max:1000'], 'version' => ['required', 'integer']], ['explanation.required' => 'Say what happened.']);

        return $this->answer(CustodyRecord::problem($problems->explain($this->user(), $problem, $v['explanation'], $v['version'])->load(['explainer:id,name', 'container:id,organization_id,number', 'sample:id,organization_id,sample_code'])), 'Explanation saved. The problem stays in the history.');
    }

    public function samplePdf(Request $request, Sample $sample, CustodyFiles $files): JsonResponse
    {
        return $this->pdf($request, $sample, $files);
    }

    public function transferPdf(Request $request, SampleTransfer $transfer, CustodyFiles $files): JsonResponse
    {
        return $this->pdf($request, $transfer, $files);
    }

    /** Made in the background; the page hears when it is ready. */
    private function pdf(Request $request, Sample|SampleTransfer $of, CustodyFiles $files): JsonResponse
    {
        $this->requireExport($of->project_id);

        return ApiResponse::success($this->row($files->start($this->user(), $of, $request->validate(self::KEY)['request_key'])), 'The file is being made.', 202);
    }

    public function sampleCsv(Sample $sample, CustodyFiles $files, ProjectHistory $history): StreamedResponse
    {
        return $this->csv($sample, $sample->sample_code, $files, $history);
    }

    public function transferCsv(SampleTransfer $transfer, CustodyFiles $files, ProjectHistory $history): StreamedResponse
    {
        return $this->csv($transfer, $transfer->number, $files, $history);
    }

    private function csv(Sample|SampleTransfer $of, string $name, CustodyFiles $files, ProjectHistory $history): StreamedResponse
    {
        $this->requireExport($of->project_id);
        [$header, $rows] = $files->csv($of);
        $history->add($of, 'custody_exported', "Exported the chain-of-custody record of {$name} as CSV", null, ['entries' => count($rows)]);

        return Csv::download(self::fileName($name).'.csv', $header, $rows);
    }

    public function export(CustodyExport $export): JsonResponse
    {
        $this->requireExport($export->project_id);

        return $this->answer($this->row($export));
    }

    public function file(CustodyExport $export): StreamedResponse
    {
        $this->requireExport($export->project_id);
        abort_if($export->file_path === null, 404);
        $name = $export->sample_id === null ? SampleTransfer::query()->findOrFail($export->sample_transfer_id)->number : Sample::query()->withTrashed()->findOrFail($export->sample_id)->sample_code;

        return TenantFiles::download($export->file_path, self::fileName($name).'.pdf');
    }

    private function requireExport(int $project): void
    {
        CustodyAccess::of($this->access())->exports($project) || CustodyAccess::refuse('Only a Project Manager can export chain-of-custody records.');
    }

    private static function fileName(string $name): string
    {
        return 'custody-'.preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $name);
    }

    /** @return array<string, mixed> */
    private function row(CustodyExport $e): array
    {
        return ['id' => $e->id, 'status' => $e->status, 'created_at' => $e->created_at->toIso8601String()];
    }
}
