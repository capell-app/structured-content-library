<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\StructuredContentLibrary\Models\StructuredContentItem;
use Capell\StructuredContentLibrary\Tests\StructuredContentWithLayoutBuilderTestCase;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(StructuredContentWithLayoutBuilderTestCase::class);

beforeEach(function (): void {
    config(['permission.teams' => true]);
    $registrar = resolve(PermissionRegistrar::class);
    $registrar->teams = true;
    $registrar->forgetCachedPermissions();
});

afterEach(function (): void {
    $registrar = resolve(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId(null);
    $registrar->teams = false;
    $registrar->forgetCachedPermissions();
    config(['permission.teams' => false]);
});

it('declares every right that a role on one site needs for its items, the bin included', function (): void {
    $manifest = capell_json_file_array(dirname(__DIR__, 3) . '/capell.json');
    $declared = $manifest['permissions'] ?? [];
    assert(is_array($declared));

    $own = Site::factory()->create();
    $other = Site::factory()->create();
    resolve(PermissionRegistrar::class)->setPermissionsTeamId($own->id);
    $role = Role::findOrCreate('content-manager', 'web');

    foreach ($declared as $permission) {
        assert(is_string($permission));
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    $person = User::factory()->create();
    $person->assignRoleForSite($own, $role);

    $gate = Gate::forUser($person);
    $item = StructuredContentItem::factory()->create(['site_id' => $own->id]);
    $foreign = StructuredContentItem::factory()->create(['site_id' => $other->id]);
    $shared = StructuredContentItem::factory()->create(['site_id' => null]);

    foreach (['deleteAny', 'restoreAny', 'forceDeleteAny'] as $ability) {
        expect($gate->allows($ability, StructuredContentItem::class))->toBeTrue($ability);
    }

    foreach (['delete', 'restore', 'forceDelete'] as $ability) {
        expect($gate->allows($ability, $item))->toBeTrue($ability)
            ->and($gate->allows($ability, $foreign))->toBeFalse($ability)
            ->and($gate->allows($ability, $shared))->toBeFalse($ability);
    }
});
