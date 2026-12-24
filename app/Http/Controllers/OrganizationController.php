<?php

namespace App\Http\Controllers;

use App\Services\Employee\HierarchyService;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request, HierarchyService $hierarchy)
    {
        $tree = $hierarchy->tree();
        if (! $request->user()->can('employees.view_all')) {
            $tree = array_filter([$this->find($tree, $request->user()->employee?->id ?? 0)]);
        }

        return view('employees.organization', ['tree' => $tree]);
    }

    private function find(array $nodes, int $id): ?array
    {
        foreach ($nodes as $n) {
            if ($n['id'] === $id) {
                return $n;
            }
            if ($hit = $this->find($n['children'], $id)) {
                return $hit;
            }
        }

        return null;
    }
}
