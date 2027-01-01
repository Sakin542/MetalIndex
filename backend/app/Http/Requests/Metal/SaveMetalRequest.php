<?php

namespace App\Http\Requests\Metal;

use App\Enums\EnvironmentalMedium;
use App\Enums\MetalField;
use App\Enums\MetalType;
use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Models\HeavyMetal;
use App\Rules\MetalChoice;
use App\Services\Units\UnitConverter;
use App\Support\Metals\CasNumber;
use App\Support\Metals\PeriodicTable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST and PUT of a metal: always the whole metal, with every value it should have from now
 * on. With parent_id it is a form of a metal, otherwise an element, and that has to be real.
 */
class SaveMetalRequest extends ApiRequest
{
    private const TEXTS = [MetalField::NaturalSources, MetalField::IndustrialSources, MetalField::HealthEffects];

    protected function prepareForValidation(): void
    {
        // pb and PB are Pb. The symbol of a form has no rule, so it stays as it was typed.
        if (is_string($this->input('symbol'))) {
            $symbol = trim($this->input('symbol'));
            $this->merge(['symbol' => $this->filled('parent_id') ? $symbol : ucfirst(strtolower($symbol))]);
        }
    }

    public function rules(): array
    {
        $metal = $this->route('metal');
        $types = array_column(SampleType::OFFERED, 'value');

        return [
            'symbol' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z][A-Za-z0-9()+-]*$/D'],
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::enum(MetalType::class)],
            'parent_id' => ['nullable', 'integer', MetalChoice::active([$metal?->parent_id])],
            'atomic_number' => ['nullable', 'required_without:parent_id', 'prohibits:parent_id', 'integer', 'between:1,118'],
            'chemical_group' => ['nullable', 'string', 'max:50'],
            'default_units' => ['required', 'array:'.implode(',', $types), 'min:1'],
            'default_units.*' => ['array:unit,basis'],
            'default_units.*.unit' => ['required', 'string'],
            'default_units.*.basis' => ['nullable', Rule::in(array_keys(UnitConverter::BASES))],
            'values' => ['present', 'array', 'list', 'max:40'],
            'values.*' => ['array:field,subject,value,note,source_name,source_url,source_version,checked_again'],
            'values.*.field' => ['required', Rule::enum(MetalField::class)->except([MetalField::AtomicNumber])],
            'values.*.subject' => ['nullable', 'string', 'max:120'],
            'values.*.value' => ['required', 'string', 'max:1000'],
            'values.*.note' => ['nullable', 'string', 'max:500'],
            'values.*.source_name' => ['nullable', 'string', 'max:200', ...($this->forStandard() ? ['required'] : [])],
            'values.*.source_url' => ['nullable', 'url:https,http', 'max:500', ...($this->forStandard() ? ['required'] : [])],
            'values.*.source_version' => ['nullable', 'string', 'max:100'],
            'values.*.checked_again' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'confirm_similar' => ['sometimes', 'boolean'],
            ...($metal === null ? ['state' => ['sometimes', Rule::in(['draft', 'active'])]] : ['version' => ['required', 'integer']]),
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Say why. It is kept in the history of the metal.',
            'values.*.source_name.required' => 'Every value of a standard metal needs a source.', 'values.*.source_url.required' => 'Every value of a standard metal needs the link of its source.',
            'symbol.regex' => 'Use letters, digits, brackets, + and -.', 'atomic_number.required_without' => 'Enter the atomic number, or choose the metal this is a form of.',
            'atomic_number.prohibits' => 'A form of a metal has no atomic number of its own.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $fail = $validator->errors()->add(...);
            $this->filled('parent_id') ? $this->checkForm($fail) : $this->checkElement($fail);
            $this->checkUnits($fail);
            $this->checkValues($fail);
        }];
    }

    /** What the service saves. @return array<string, mixed> */
    public function metal(): array
    {
        $data = $this->validated();
        // Always in the same order, so the same choice is never taken for a change.
        $data['default_units'] = array_filter(array_replace(array_fill_keys(array_column(SampleType::OFFERED, 'value'), null), array_map(fn (array $u) => ['unit' => $u['unit'], 'basis' => $u['basis'] ?? null], $data['default_units'])));

        return $data;
    }

    private function checkElement(callable $fail): void
    {
        $number = PeriodicTable::number($this->input('symbol'));
        if ($number === null) {
            $fail('symbol', "{$this->input('symbol')} is not the symbol of an element. For a form of a metal, choose the metal it belongs to.");
        } elseif ($number !== (int) $this->input('atomic_number')) {
            $fail('atomic_number', "{$this->input('symbol')} is ".PeriodicTable::name($number)." with the atomic number {$number}.");
        }
        $named = PeriodicTable::numberOfName($this->input('name'));
        if ($number !== null && $named !== null && $named !== $number) {
            $fail('name', "{$this->input('name')} is the name of another element; {$this->input('symbol')} is ".PeriodicTable::name($number).'.');
        }
    }

    private function checkForm(callable $fail): void
    {
        $parent = HeavyMetal::query()->findOrFail($this->integer('parent_id'), HeavyMetal::BRIEF);
        $metal = $this->route('metal');
        if ($parent->isForm()) {
            $fail('parent_id', "{$parent->name} is itself a form. Choose the metal it belongs to.");
        } elseif ($metal !== null && ($parent->is($metal) || $metal->forms()->exists())) {
            $fail('parent_id', 'This metal has forms of its own, or is the same one.');
        }
        if (PeriodicTable::number($this->input('symbol')) !== null || PeriodicTable::numberOfName($this->input('name')) !== null) {
            $fail('symbol', 'This is the symbol or name of an element. Give the form one of its own, like CrVI.');
        }
    }

    private function checkUnits(callable $fail): void
    {
        foreach ($this->input('default_units') as $type => $choice) {
            $medium = SampleType::from($type)->medium();
            $units = array_column($medium->units(), 'value');
            if (! in_array($choice['unit'], $units, true)) {
                $fail("default_units.{$type}.unit", 'Use '.implode(', ', $units).' for '.strtolower(SampleType::from($type)->label()).'.');
            }
            if (($medium === EnvironmentalMedium::Water) !== (($choice['basis'] ?? null) === null)) {
                $fail("default_units.{$type}.basis", $medium === EnvironmentalMedium::Water ? 'Water has no dry or wet weight.' : 'Say whether it is for dry or wet weight.');
            }
        }
    }

    private function checkValues(callable $fail): void
    {
        $seen = [];
        foreach ($this->input('values') as $i => $value) {
            $field = MetalField::from($value['field']);
            $subject = trim($value['subject'] ?? '');
            $key = "{$field->value}|".mb_strtolower($subject);
            isset($seen[$key]) && $fail("values.{$i}.value", "{$field->label()} is there twice.");
            $seen[$key] = true;
            if ($field !== MetalField::IarcGroup && $subject !== '') {
                $fail("values.{$i}.subject", 'Only an IARC group says which form it is about.');
            }
            if (($value['source_name'] ?? null) === null && (($value['source_url'] ?? null) !== null || ($value['source_version'] ?? null) !== null)) {
                $fail("values.{$i}.source_name", 'Name the source.');
            }
            $problem = match (true) {
                $field === MetalField::CasNumber => CasNumber::isValid($value['value']) ? null : 'This is not a CAS number: the format is 7440-36-0, and the last digit has to fit the others.',
                $field === MetalField::AtomicWeight => preg_match('/^\d{1,4}(\.\d{1,10})?$/D', $value['value']) === 1 && (float) $value['value'] >= 1 ? null : 'Enter the weight in g/mol as a number, e.g. 121.76.',
                $field === MetalField::Role => isset(MetalField::ROLES[$value['value']]) ? null : 'Choose one of: '.implode(', ', MetalField::ROLES).'.',
                $field === MetalField::IarcGroup => match (true) {
                    ! isset(MetalField::IARC_GROUPS[$value['value']]) => 'Choose one of the groups '.implode(', ', array_keys(MetalField::IARC_GROUPS)).'.',
                    $subject === '' => 'Write the exact form this group is about, as IARC names it.', default => null,
                },
                in_array($field, self::TEXTS, true) => mb_strlen($value['value']) <= 500 ? null : 'Keep it short: at most 500 characters.',
                default => null,
            };
            $problem === null || $fail("values.{$i}.value", $problem);
        }
    }

    private function forStandard(): bool
    {
        return TenantContext::current()->id() === null;
    }
}
