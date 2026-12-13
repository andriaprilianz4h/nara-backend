<?php

namespace App\Domains\Access;

final class MenuTree
{
    /** DB-011 menjamin parent_id lebih kecil dari menu_id. */
    public function build(array $grants, array $rows): array
    {
        $menus = [];
        foreach ($rows as $row) {
            if (isset($grants[$row->role]) && $row->is_active) {
                $menus[$row->role][$row->menu_id][] = $row;
            }
        }
        $accepted = [];
        foreach ($menus as $role => $items) {
            $visible = [];
            ksort($items, SORT_NUMERIC);
            foreach ($items as $id => $requirements) {
                $menu = $requirements[0];
                if ($menu->parent_id !== null && ! isset($visible[$menu->parent_id])) {
                    continue;
                }
                foreach ($requirements as $rule) {
                    if (! $rule->enabled || ! $rule->permission || ! in_array($rule->permission, $grants[$role], true)) {
                        continue 2;
                    }
                }
                $visible[$id] = $menu;
            }
            foreach ($visible as $menu) {
                $accepted[$menu->public_id] = $menu;
            }
        }
        $children = [];
        foreach ($accepted as $menu) {
            $children[$menu->parent_id][] = $menu;
        }

        return $this->branch($children, null);
    }

    private function branch(array &$children, ?int $parent): array
    {
        $items = $children[$parent] ?? [];
        usort($items, fn ($a, $b) => ($a->sort_order <=> $b->sort_order) ?: strcmp($a->code, $b->code));
        $result = [];
        foreach ($items as $menu) {
            $nested = $this->branch($children, $menu->menu_id);
            if ($menu->route_name === null && ! $nested) {
                continue;
            }
            $result[] = ['public_id' => $menu->public_id, 'code' => $menu->code, 'label' => $menu->label, 'icon' => $menu->icon,
                'route_name' => $menu->route_name, 'sort_order' => $menu->sort_order, 'children' => $nested];
        }

        return $result;
    }
}
