<?php

namespace Tests\Unit;

use App\Core\Modules\ModuleDefinition;
use App\Core\Modules\ModuleRegistry;
use App\Core\Support\Uuid;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Indawo;
use LogicException;

/**
 * @internal
 */
final class KernelTest extends CIUnitTestCase
{
    public function testUuidV7IsValidUniqueAndTimeOrdered(): void
    {
        $ids = [];
        for ($i = 0; $i < 200; $i++) {
            $ids[] = Uuid::v7();
            usleep(20);
        }

        foreach ($ids as $id) {
            $this->assertTrue(Uuid::isValid($id));
            $this->assertSame('7', $id[14]);
        }
        $this->assertCount(200, array_unique($ids));
        $this->assertSame(substr($ids[0], 0, 8) <= substr($ids[199], 0, 8), true);
    }

    public function testRegistryResolvesDocumentedDependencies(): void
    {
        $registry = new ModuleRegistry(config(Indawo::class)->modules);

        $this->assertContains('events', $registry->dependenciesOf('ticketing'));
        $this->assertContains('payments', $registry->dependenciesOf('ticketing'));
        $this->assertContains('accommodation', $registry->dependenciesOf('housekeeping'));
        $this->assertContains('bookings', $registry->dependenciesOf('marketplace'));
        $this->assertContains('ticketing', $registry->dependentsOf('events'));
        $this->assertSame(['core', 'organisations', 'branches', 'users', 'portal'], $registry->coreKeys());
    }

    public function testEveryPermissionBelongsToExactlyOneModule(): void
    {
        $registry = new ModuleRegistry(config(Indawo::class)->modules);
        $seen     = [];
        foreach ($registry->all() as $key => $module) {
            foreach (array_keys($module->permissions()) as $permission) {
                $this->assertArrayNotHasKey($permission, $seen, "{$permission} declared twice (again by {$key})");
                $seen[$permission] = $key;
            }
        }
    }

    public function testRoleTemplatesOnlyReferenceKnownPermissions(): void
    {
        $registry = new ModuleRegistry(config(Indawo::class)->modules);
        $known    = [];
        foreach ($registry->all() as $module) {
            $known = [...$known, ...array_keys($module->permissions())];
        }

        foreach (config(Indawo::class)->roleTemplates as $slug => $template) {
            foreach ($template['permissions'] as $grant) {
                if ($grant === '*') {
                    continue;
                }
                if (str_ends_with($grant, '.*')) {
                    $prefix = substr($grant, 0, -1);
                    $this->assertNotEmpty(array_filter($known, static fn ($k) => str_starts_with($k, $prefix)), "{$slug}: {$grant} matches nothing");

                    continue;
                }
                $this->assertContains($grant, $known, "{$slug}: unknown permission {$grant}");
            }
        }
    }

    public function testDependencyCyclesAreRejected(): void
    {
        $this->expectException(LogicException::class);
        new ModuleRegistry([CycleA::class, CycleB::class]);
    }

    public function testUnknownDependencyIsRejected(): void
    {
        $this->expectException(LogicException::class);
        new ModuleRegistry([CycleA::class]);
    }
}

final class CycleA extends ModuleDefinition
{
    public function key(): string
    {
        return 'cycle_a';
    }

    public function name(): string
    {
        return 'A';
    }

    public function dependencies(): array
    {
        return ['cycle_b'];
    }
}

final class CycleB extends ModuleDefinition
{
    public function key(): string
    {
        return 'cycle_b';
    }

    public function name(): string
    {
        return 'B';
    }

    public function dependencies(): array
    {
        return ['cycle_a'];
    }
}
