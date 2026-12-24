<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\SettingStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SettingController extends Controller
{
    public function institution()
    {
        return view('settings.institution', ['i' => institution()]);
    }

    public function updateInstitution(Request $request, SettingStore $store)
    {
        $image = 'nullable|file|mimes:png,jpg,jpeg,webp|mimetypes:image/png,image/jpeg,image/webp|max:1024|dimensions:max_width=3000,max_height=3000';
        $d = $request->validate([
            'app_name' => 'required|string|max:100', 'name' => 'required|string|max:255', 'address' => 'nullable|string|max:1000', 'city' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:50', 'email' => 'nullable|email|max:255', 'website' => 'nullable|url:http,https|max:255',
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'footer_text' => 'nullable|string|max:255', 'login_headline' => 'nullable|string|max:255', 'login_subtext' => 'nullable|string|max:1000',
            'report_header' => 'nullable|string|max:255', 'report_signatory_name' => 'nullable|string|max:255', 'report_signatory_title' => 'nullable|string|max:255', 'report_signatory_nip' => 'nullable|string|max:50',
            'app_logo' => $image, 'logo' => $image, 'favicon' => $image,
        ]);
        $row = Institution::first() ?? new Institution;
        foreach (['app_logo' => 'app_logo_path', 'logo' => 'logo_path', 'favicon' => 'favicon_path'] as $input => $column) {
            unset($d[$input]);
            if ($file = $request->file($input)) {
                $old = $row->$column;
                $d[$column] = $file->storeAs('brand', Str::uuid().'.'.$file->extension(), 'local');
                if ($old) {
                    Storage::disk('local')->delete($old);
                }
            }
        }
        $row->fill($d)->save();
        $store->forget();

        return back()->with('success', 'Identitas diperbarui.');
    }

    public function edit(Request $request, string $group)
    {
        $def = config("attendance.settings.$group") ?? abort(404);
        abort_unless($request->user()->can($def['permission']), 403);

        return view('settings.group', ['group' => $group, 'def' => $def]);
    }

    public function update(Request $request, string $group, SettingStore $store)
    {
        $def = config("attendance.settings.$group") ?? abort(404);
        abort_unless($request->user()->can($def['permission']), 403);
        // Titik pada nama kunci diganti "__" agar tidak dibaca Laravel sebagai larik bersarang.
        $rules = $labels = [];
        foreach ($def['items'] as $key => $item) {
            $f = str_replace('.', '__', $key);
            if ($item[1] === 'boolean') {
                $request->merge([$f => $request->boolean($f)]);
            }
            $rules[$f] = $item[3];
            $labels[$f] = mb_strtolower($item[0]);
        }
        $d = $request->validate($rules + ['change_reason' => 'nullable|string|max:255'], [], $labels);
        foreach ($def['items'] as $key => $item) {
            $store->put($key, $d[str_replace('.', '__', $key)], $d['change_reason'] ?? null);
        }

        return back()->with('success', 'Pengaturan disimpan.');
    }
}
