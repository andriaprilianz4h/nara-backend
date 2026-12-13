<?php

namespace Tests\Unit;

use App\Domains\Access\MenuTree;
use PHPUnit\Framework\TestCase;

final class MenuTreeTest extends TestCase
{
    private function row(int $id, string $role, ?string $permission, ?int $parent = null, bool $group = false): object
    {
        return (object) ['menu_id' => $id, 'public_id' => 'item-'.$id, 'code' => 'ITEM_'.$id, 'label' => 'Menu', 'icon' => 'Icon', 'sort_order' => 1, 'route_name' => $group ? null : 'demo', 'parent_id' => $parent, 'role' => $role, 'permission' => $permission, 'enabled' => $permission !== null, 'is_active' => true];
    }

    public function test_every_requirement_and_ancestor_must_pass_for_one_role(): void
    {
        $tree = new MenuTree;
        $rows = [];
        foreach (['a', 'b'] as $role) {
            $rows[] = $this->row(1, $role, 'x', null, true);
            $rows[] = $this->row(2, $role, 'y', 1);
            $rows[] = $this->row(3, $role, 'x');
            $rows[] = $this->row(3, $role, 'y');
        }
        $this->assertSame([], $tree->build(['a' => ['x'], 'b' => ['y']], $rows));
        $items = $tree->build(['a' => ['x', 'y'], 'b' => ['x', 'y']], array_reverse($rows));
        $this->assertSame(['ITEM_1', 'ITEM_3'], array_column($items, 'code'));
        $this->assertSame(['ITEM_2'], array_column($items[0]['children'], 'code'));
    }

    public function test_empty_group_inactive_menu_empty_mapping_and_revoked_permission(): void
    {
        $tree = new MenuTree;
        $inactive = $this->row(2, 'a', 'x', 1);
        $inactive->is_active = false;
        $revoked = $this->row(3, 'a', 'y');
        $revoked->enabled = false;
        $rows = [$this->row(1, 'a', 'x', null, true), $inactive, $revoked, $this->row(3, 'a', 'x'), $this->row(4, 'a', null)];
        $this->assertSame([], $tree->build(['a' => ['x', 'y']], $rows));
        $rows[0]->is_active = false;
        $inactive->is_active = true;
        $this->assertSame([], $tree->build(['a' => ['x', 'y']], $rows));
    }
}
