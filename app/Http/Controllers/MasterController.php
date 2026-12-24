<?php

namespace App\Http\Controllers;

use App\Services\Master\MasterRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MasterController extends Controller
{
    /** CRUD untuk data master; bentuk formulir dan aturannya didefinisikan di MasterRegistry. */
    public function index(Request $request, string $resource)
    {
        $def = $this->definition($request, $resource);
        $q = $def['model']::query()->with($def['with'] ?? []);
        if ($term = trim((string) $request->query('q'))) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => collect($def['search'])->each(fn ($c) => $w->orWhere($c, 'like', $like)));
        }

        return view('master.index', ['def' => $def, 'resource' => $resource, 'rows' => $q->orderBy($def['order'][0], $def['order'][1] ?? 'asc')->paginate(20)->withQueryString()]);
    }

    public function create(Request $request, string $resource)
    {
        $def = $this->definition($request, $resource);

        return view('master.form', ['def' => $def, 'resource' => $resource, 'row' => new $def['model']($def['defaults'] ?? []), 'fields' => ($def['fields'])()]);
    }

    public function store(Request $request, string $resource)
    {
        $def = $this->definition($request, $resource);
        $this->persist($request, $def, new $def['model']);

        return redirect()->route('master.index', $resource)->with('success', "{$def['singular']} ditambahkan.");
    }

    public function edit(Request $request, string $resource, int $id)
    {
        $def = $this->definition($request, $resource);

        return view('master.form', ['def' => $def, 'resource' => $resource, 'row' => $def['model']::findOrFail($id), 'fields' => ($def['fields'])()]);
    }

    public function update(Request $request, string $resource, int $id)
    {
        $def = $this->definition($request, $resource);
        $this->persist($request, $def, $def['model']::findOrFail($id));

        return redirect()->route('master.index', $resource)->with('success', 'Perubahan disimpan.');
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        $def = $this->definition($request, $resource);
        $row = $def['model']::findOrFail($id);
        foreach ($def['blockers'] ?? [] as [$model, $column, $label]) {
            if ($n = $model::where($column, $id)->count()) {
                return back()->with('error', "Tidak dapat dihapus: masih dipakai $n $label. Nonaktifkan saja bila tidak ingin dipakai lagi.");
            }
        }
        $row->delete();

        return back()->with('success', "{$def['singular']} dihapus.");
    }

    private function persist(Request $request, array $def, $row): void
    {
        $fields = ($def['fields'])();
        $rules = $labels = [];
        foreach ($fields as $name => $f) {
            $rules[$name] = array_map(fn ($r) => str_replace('{id}', (string) ($row->id ?? 'NULL'), $r), explode('|', $f['rules']));
            $labels[$name] = mb_strtolower($f['label']);
            if ($f['type'] === 'weekdays') {
                $rules[$name.'.*'] = ['integer', 'between:1,7'];
            }
        }
        foreach ($fields as $name => $f) {
            if ($f['type'] === 'boolean') {
                $request->merge([$name => $request->boolean($name)]);
            } elseif ($f['type'] === 'params') {
                $request->merge([$name => MasterRegistry::parseParams((string) $request->input($name))]);
                $rules[$name] = ['nullable', 'array', 'max:30'];
                $rules[$name.'.*'] = ['numeric'];
            }
        }
        $d = $request->validate($rules, [], $labels);
        if (isset($def['prepare'])) {
            $d = ($def['prepare'])($d, $row);
        }
        DB::transaction(function () use ($row, $d, $def) {
            $row->fill($d)->save();
            // Hanya satu baris yang boleh menjadi default/aktif untuk sumber daya tertentu.
            if (($flag = $def['exclusive'] ?? null) && $row->$flag) {
                $def['model']::whereKeyNot($row->id)->where($flag, true)->get()->each->update([$flag => false]);
            }
        });
    }

    private function definition(Request $request, string $resource): array
    {
        $def = MasterRegistry::get($resource) ?? abort(404);
        abort_unless($request->user()->can($def['permission']), 403);

        return $def;
    }
}
