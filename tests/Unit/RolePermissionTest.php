<?php

use App\Http\Middleware\CheckPermission;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Schema::dropIfExists('permission_role');
    Schema::dropIfExists('role_user');
    Schema::dropIfExists('permissions');
    Schema::dropIfExists('roles');
    Schema::dropIfExists('users');

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('username')->nullable()->unique();
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->string('phone')->nullable();
        $table->string('avatar')->nullable();
        $table->string('status')->default('active');
        $table->timestamp('last_login_at')->nullable();
        $table->string('last_login_ip')->nullable();
        $table->rememberToken();
        $table->softDeletes();
        $table->timestamps();
    });

    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->string('slug')->unique();
        $table->text('description')->nullable();
        $table->timestamps();
    });

    Schema::create('permissions', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->string('slug')->unique();
        $table->text('description')->nullable();
        $table->string('module')->nullable();
        $table->timestamps();
    });

    Schema::create('role_user', function (Blueprint $table) {
        $table->id();
        $table->foreignId('role_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->timestamps();
    });

    Schema::create('permission_role', function (Blueprint $table) {
        $table->id();
        $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
        $table->foreignId('role_id')->constrained()->cascadeOnDelete();
        $table->timestamps();
    });

    PermissionRegistry::sync();
});

test('permission registry syncs all authoritative permissions idempotently', function () {
    $expectedCount = count(PermissionRegistry::all());
    expect(Permission::count())->toBe($expectedCount);

    // Re-running sync must not duplicate permissions
    PermissionRegistry::sync();
    expect(Permission::count())->toBe($expectedCount);

    expect(Permission::where('slug', 'edit_students')->exists())->toBeTrue();
    expect(Permission::where('slug', 'manage_device_settings')->exists())->toBeTrue();
    expect(Permission::where('slug', 'view_courses')->exists())->toBeTrue();
    expect(Permission::where('slug', 'approve_leaves')->exists())->toBeTrue();
    expect(Permission::where('slug', 'manage_salary')->exists())->toBeTrue();
});

test('admin with edit_students permission passes permission checks and canEditOrDeleteRecords', function () {
    $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
    $editPerm = Permission::where('slug', 'edit_students')->firstOrFail();
    $adminRole->permissions()->sync([$editPerm->id]);

    $admin = User::factory()->create(['status' => 'active']);
    $admin->roles()->attach($adminRole->id);
    $admin->load('roles.permissions');

    expect($admin->hasPermission('edit_students'))->toBeTrue();
    expect($admin->canEditOrDeleteRecords())->toBeTrue();

    // Verify CheckPermission middleware allows Admin with edit_students
    $middleware = new CheckPermission();
    $request = Request::create('/students/1/edit', 'GET');
    $request->setUserResolver(fn () => $admin);

    $response = $middleware->handle($request, fn () => response('OK'), 'edit_students');
    expect($response->getContent())->toBe('OK');
});

test('admin without edit_students permission is blocked by CheckPermission middleware', function () {
    $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
    $viewPerm = Permission::where('slug', 'view_students')->firstOrFail();
    $adminRole->permissions()->sync([$viewPerm->id]);

    $admin = User::factory()->create(['status' => 'active']);
    $admin->roles()->attach($adminRole->id);
    $admin->load('roles.permissions');

    expect($admin->hasPermission('edit_students'))->toBeFalse();
    expect($admin->canEditOrDeleteRecords())->toBeFalse();

    $middleware = new CheckPermission();
    $request = Request::create('/students/1/edit', 'GET');
    $request->setUserResolver(fn () => $admin);

    expect(fn () => $middleware->handle($request, fn () => response('OK'), 'edit_students'))
        ->toThrow(HttpException::class);
});

test('management routes no longer have restrict.admin.mutations or hardcoded role middleware', function () {
    $studentEditRoute = Route::getRoutes()->getByName('students.edit');
    $studentUpdateRoute = Route::getRoutes()->getByName('students.update');
    $deviceSettingsRoute = Route::getRoutes()->getByName('device-settings.index');

    expect($studentEditRoute)->not->toBeNull();
    expect($studentUpdateRoute)->not->toBeNull();
    expect($deviceSettingsRoute)->not->toBeNull();

    foreach ([$studentEditRoute, $studentUpdateRoute, $deviceSettingsRoute] as $route) {
        $middlewares = $route->gatherMiddleware();
        expect($middlewares)->not->toContain('restrict.admin.mutations');
        foreach ($middlewares as $mw) {
            expect(str_starts_with((string) $mw, 'role:'))->toBeFalse();
        }
    }
});
