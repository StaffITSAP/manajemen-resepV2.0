<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Filament\Panel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FilamentPanelAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['role_permission', 'user_role', 'permissions', 'roles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->string('username')->nullable();
            $table->string('role')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('user_role', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('role_permission', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
    }

    public function test_all_operational_roles_can_access_the_admin_panel_without_permission_escalation(): void
    {
        foreach (['superadmin', 'owner', 'staff', 'kitchen', 'spv'] as $roleName) {
            $user = $this->createUser();
            $role = Role::create(['name' => $roleName]);
            $user->roles()->attach($role);

            $this->assertTrue($user->fresh()->canAccessPanel($this->panel('admin')), "Role [{$roleName}] should access the admin panel.");

            if ($roleName === 'staff') {
                $this->assertFalse($user->fresh()->hasPermission('manage_users'));
            }
        }
    }

    public function test_existing_superadmin_legacy_role_is_supported(): void
    {
        $user = $this->createUser('superadmin');

        $this->assertTrue($user->canAccessPanel($this->panel('admin')));
    }

    public function test_users_without_an_allowed_role_are_denied(): void
    {
        $user = $this->createUser();
        $user->roles()->attach(Role::create(['name' => 'auditor']));

        $this->assertFalse($user->fresh()->canAccessPanel($this->panel('admin')));
        $this->assertFalse($this->createUser()->canAccessPanel($this->panel('admin')));
    }

    public function test_access_is_limited_to_the_admin_panel(): void
    {
        $user = $this->createUser('superadmin');

        $this->assertFalse($user->canAccessPanel($this->panel('unexpected')));
    }

    public function test_soft_deleted_and_unsaved_users_are_denied(): void
    {
        $deletedUser = $this->createUser('superadmin');
        $deletedUser->delete();

        $unsavedUser = new User(['name' => 'Unpersisted Superadmin', 'role' => 'superadmin']);

        $this->assertFalse($deletedUser->canAccessPanel($this->panel('admin')));
        $this->assertFalse($unsavedUser->canAccessPanel($this->panel('admin')));
    }

    private function createUser(?string $legacyRole = null): User
    {
        static $counter = 0;
        $counter++;

        return User::create([
            'name' => "Panel User {$counter}",
            'email' => "panel-user-{$counter}@example.test",
            'username' => "panel_user_{$counter}",
            'password' => 'test-password',
            'role' => $legacyRole,
        ]);
    }

    private function panel(string $id): Panel
    {
        return Panel::make()->id($id);
    }
}
