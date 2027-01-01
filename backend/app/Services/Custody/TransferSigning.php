<?php

namespace App\Services\Custody;

use App\Models\FieldSignature;
use App\Models\SampleTransfer;
use App\Models\SampleTransferItem;
use App\Models\User;
use App\Support\Field\FieldText;
use App\Support\Field\SignaturePicture;
use App\Support\Tenancy\TenantFiles;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The signatures of a transfer: the same table and picture as in the field, with the text that was signed. */
class TransferSigning
{
    /**
     * The picture is made before the work starts and removed when nothing is saved.
     *
     * @template T
     *
     * @param  array<string, mixed>  $signature  printed_name, method and image
     * @param  Closure(Closure(SampleTransfer, string): FieldSignature): T  $work  Gets what signs the transfer: (transfer, role)
     * @return T
     */
    public function with(User $actor, array $signature, Closure $work): mixed
    {
        $name = FieldText::clean($signature['printed_name']) ?? throw ValidationException::withMessages(['signature.printed_name' => ['Write the name of the person who signs.']]);
        $picture = $signature['method'] === 'drawn' ? SignaturePicture::from((string) $signature['image']) : null;
        $path = $picture === null ? null : TenantFiles::put($picture, 'field-signatures', 'png');
        $used = false;
        try {
            return $work(function (SampleTransfer $t, string $role) use ($actor, $signature, $name, $path, &$used) {
                $used = true;
                $record = self::record($t->load('items'));

                return FieldSignature::query()->create([
                    'project_id' => $t->project_id, 'sample_transfer_id' => $t->id, 'uuid' => (string) Str::uuid(), 'revision' => $t->version, 'role' => $role, 'user_id' => $actor->id, 'recorded_by' => $actor->id,
                    'printed_name' => $name, 'method' => $signature['method'], 'image_path' => $path, 'signed_at' => now(), 'fingerprint' => FieldText::fingerprint($record), 'record' => $record,
                ]);
            });
        } catch (\Throwable $e) {
            $used = false;
            throw $e;
        } finally {
            $used || TenantFiles::delete($path);
        }
    }

    /** What is signed: the transfer with each container, and at the end what the receiver found. */
    public static function record(SampleTransfer $t): string
    {
        $about = array_intersect_key($t->getAttributes(), array_flip(['number', 'transferred_by', 'outside_proof', ...SampleTransfer::CONTENT]));
        ksort($about);
        $lines = [...array_map(fn (string $column) => [$column, $about[$column]], array_keys($about)), ...$t->items->sortBy('sample_container_id')->map(fn (SampleTransferItem $i) => [
            'container', $i->sample_container_id, $i->cooler, ...array_map(fn (string $column) => $i->getAttributes()[$column] ?? null, SampleTransferItem::CHECKS), $i->decided_by,
        ])->all()];

        return implode("\n", ['metalindex-transfer/1', ...array_map(fn (array $line) => json_encode(array_map(fn ($v) => $v === null ? null : (string) $v, $line), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $lines)]);
    }
}
