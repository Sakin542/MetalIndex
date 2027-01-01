<?php

namespace App\Services\Laboratory;

use App\Models\AnalyticalMethod;
use App\Models\HeavyMetal;
use App\Models\MethodAnalyte;
use App\Models\User;
use App\Support\Laboratory\StandardMethods;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Adds the published methods for every organization. What is there already is not changed. */
class MethodInstaller
{
    /** @return list<string> What was added; empty: everything was there already */
    public function run(?User $checker = null): array
    {
        return TenantContext::current()->platform(fn () => DB::transaction(function () use ($checker) {
            $added = [];
            $metals = HeavyMetal::query()->whereNull('organization_id')->pluck('id', 'symbol');
            foreach (StandardMethods::all() as $data) {
                if (AnalyticalMethod::query()->whereNull('organization_id')->where('method_code', $data['method_code'])->exists()) {
                    continue;
                }
                $method = AnalyticalMethod::query()->create([...$data['values'], 'method_code' => $data['method_code'], 'checked_on' => StandardMethods::CHECKED_ON, 'checked_by' => $checker?->id, 'checked_by_name' => $checker?->name]);
                foreach ($data['metals'] as $symbol => $note) {
                    MethodAnalyte::query()->create(['analytical_method_id' => $method->id, 'heavy_metal_id' => $metals[$symbol] ?? throw new RuntimeException("The metal {$symbol} is missing. Run php artisan metalindex:install-metals first."), 'note' => $note]);
                }
                $added[] = "{$data['method_code']}: added";
            }

            return $added;
        }));
    }
}
