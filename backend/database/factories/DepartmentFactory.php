<?php

namespace Database\Factories;

use App\Models\Department;

/** @extends TenantFactory<Department> */
class DepartmentFactory extends TenantFactory
{
    protected $model = Department::class;

    public function definition(): array
    {
        return [
            'name' => 'Department of '.fake()->unique()->word(),
            'code' => 'D'.fake()->unique()->numerify('#####'),
        ];
    }
}
