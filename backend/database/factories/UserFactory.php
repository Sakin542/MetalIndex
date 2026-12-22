<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Plain-text password of every factory user, for tests. */
    public const PASSWORD = 'Str0ng!Passw0rd';

    protected static ?string $password;

    /** Roles attached after creation (role_user). */
    protected array $roles = [UserRole::Researcher];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'remember_token' => Str::random(10),
            'affiliation' => fake()->company(),
            'department' => 'Environmental Science',
            'country' => 'BD',
            'status' => UserStatus::Active,
        ];
    }

    /**
     * Creates the users, then attaches the chosen roles (role_user).
     *
     * Done here rather than in afterCreating(), whose callback would keep the
     * roles of the factory instance that registered it instead of withRoles().
     */
    public function create($attributes = [], ?\Illuminate\Database\Eloquent\Model $parent = null)
    {
        $result = parent::create($attributes, $parent);

        foreach ($result instanceof User ? [$result] : $result as $user) {
            foreach ($this->roles as $role) {
                $user->assignRole($role);
            }
        }

        return $result;
    }

    /** Replaces the default Researcher role with the given roles. */
    public function withRoles(UserRole ...$roles): static
    {
        $clone = $this->newInstance();
        $clone->roles = $roles;

        return $clone;
    }

    /** Keeps the chosen roles when Laravel clones the factory (state(), count(), ...). */
    protected function newInstance(array $arguments = []): static
    {
        $factory = parent::newInstance($arguments);
        $factory->roles = $this->roles;

        return $factory;
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function admin(): static
    {
        return $this->withRoles(UserRole::Admin);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Suspended]);
    }
}
