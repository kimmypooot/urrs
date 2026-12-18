<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The manual and what's new: markdown files in /docs, shown as pages. */
class DocumentationController extends Controller
{
    public function manual(): Response
    {
        return $this->show("User's Manual", 'USER_MANUAL.md');
    }

    public function whatsNew(): Response
    {
        return $this->show("What's New", 'RELEASE_NOTES.md');
    }

    private function show(string $title, string $file): Response
    {
        $path = base_path('docs/'.$file);
        $md = is_file($path) ? file_get_contents($path) : "# Document not found\n\nThe file `{$file}` is missing from the `docs` folder.";
        $html = Str::markdown($md, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // Give each heading an id and collect the ## ones for the contents list.
        $toc = [];
        $html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function ($m) use (&$toc) {
            $id = Str::slug(strip_tags($m[2])).'-'.count($toc);
            $m[1] === '2' && $toc[] = ['id' => $id, 'text' => trim(strip_tags($m[2]))];

            return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
        }, $html);

        return Inertia::render('Docs/Show', [
            'title' => $title, 'html' => $html, 'toc' => $toc,
            'updated' => is_file($path) ? date('F j, Y', filemtime($path)) : null,
            'version' => config('urrs.version'),
        ]);
    }
}
