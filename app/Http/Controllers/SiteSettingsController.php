<?php

namespace App\Http\Controllers;

use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Admin → Site: edit the content of each public page. Fields and defaults live in App\Support\Site. */
class SiteSettingsController extends Controller
{
    private const UPLOAD_DIR = 'uploads/site';

    public function show(string $page): View
    {
        $config = Site::page($page) ?? abort(404);

        return view('admin.site', [
            'pageKey' => $page,
            'config' => $config,
            'groups' => collect($config['fields'])->groupBy(fn ($f) => $f[4] ?? 'Settings', preserveKeys: true),
        ]);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        $config = Site::page($page) ?? abort(404);
        $fields = $config['fields'];

        $rules = collect($fields)->mapWithKeys(fn ($f, $name) => [$name => match ($f[0]) {
            'text' => ['nullable', 'string', 'max:160'],
            'textarea' => ['nullable', 'string', 'max:600'],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'bool' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            default => ['nullable'],
        }])->all();
        if (isset($rules['theme_color'])) {
            $rules['theme_color'][] = 'regex:/^#[0-9a-fA-F]{6}$/';
        }
        $request->validate($rules, ['theme_color.regex' => 'The embed colour must be a hex code like #d62bff.']);

        $values = [];
        foreach ($fields as $name => $f) {
            $key = "{$page}.{$name}";

            switch ($f[0]) {
                case 'bool':
                    $values[$key] = $request->boolean($name) ? '1' : '0';
                    break;

                case 'image':
                    if ($request->boolean("{$name}_reset")) {
                        $this->deleteUpload(Site::isCustom($key) ? Site::get($key) : null);
                        $values[$key] = (string) $f[2];
                    } elseif ($request->hasFile($name)) {
                        $this->deleteUpload(Site::isCustom($key) ? Site::get($key) : null);
                        $file = $request->file($name);
                        $filename = $page.'-'.$name.'-'.Str::random(8).'.'.$file->extension();
                        $file->move(public_path(self::UPLOAD_DIR), $filename);
                        $values[$key] = self::UPLOAD_DIR.'/'.$filename;
                    }
                    break;

                default:
                    // An emptied text field goes back to its default rather than showing nothing.
                    $value = trim((string) $request->input($name, ''));
                    $values[$key] = $value === '' && $f[0] !== 'url' ? (string) $f[2] : $value;
            }
        }

        Site::save($values);
        \App\Support\Activity::log('settings', "Saved {$config['label']} settings.");

        return redirect()->route('admin.site', $page)->with('status', "{$config['label']} settings saved.");
    }

    public function reset(string $page): RedirectResponse
    {
        $config = Site::page($page) ?? abort(404);

        $values = [];
        foreach ($config['fields'] as $name => $f) {
            $key = "{$page}.{$name}";
            if ($f[0] === 'image') {
                $this->deleteUpload(Site::isCustom($key) ? Site::get($key) : null);
            }
            $values[$key] = (string) $f[2];
        }
        Site::save($values);
        \App\Support\Activity::log('settings', "Reset {$config['label']} to the defaults.");

        return redirect()->route('admin.site', $page)->with('status', "{$config['label']} reset to the defaults.");
    }

    private function deleteUpload(?string $path): void
    {
        if ($path && str_starts_with($path, self::UPLOAD_DIR.'/')) {
            File::delete(public_path($path));
        }
    }
}
