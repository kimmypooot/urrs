<?php

namespace App\Http\Controllers;

use App\Exceptions\RestoreRefused;
use App\Services\Backup\Restores;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Restoring the database: asked for by one administrator, approved by another. */
class RestoreController extends Controller
{
    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'confirm_text' => ['required', 'string', $this->typed(...)],
            'sql_file' => ['required', 'file', 'max:262144', function (string $field, mixed $file, Closure $fail) {
                preg_match('/\.sql(\.gz)?$/i', $file->getClientOriginalName()) || $fail('Only .sql or .sql.gz backup files are accepted.');
            }],
            'include_users' => ['boolean'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['sql_file.required' => 'Choose the backup file to restore.', 'reason.required' => 'Say why the database must be restored.']);

        return $this->answer(function () use ($request, $data) {
            Restores::ask($request->file('sql_file'), (bool) ($data['include_users'] ?? false), trim($data['reason']), $request->user());

            return 'The file was checked and nothing has changed yet. The restore starts when another administrator approves it on this page, within a day.';
        });
    }

    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate(['id' => ['required', 'string'], 'confirm_text' => ['required', 'string', $this->typed(...)]]);

        return $this->answer(fn () => Restores::approve($data['id'], $request->user()));
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $id = $request->validate(['id' => ['required', 'string']])['id'];

        return $this->answer(function () use ($id, $request) {
            Restores::withdraw($id, $request->user());

            return 'The restore was withdrawn and its file deleted from the server. Nothing was changed.';
        });
    }

    private function typed(string $field, mixed $value, Closure $fail): void
    {
        strtoupper(trim((string) $value)) === 'RESTORE' || $fail('Restore cancelled. You must type RESTORE to confirm.');
    }

    /** @param  Closure(): string  $do */
    private function answer(Closure $do): RedirectResponse
    {
        try {
            return to_route('backup.index')->with('status', $do());
        } catch (RestoreRefused $e) {
            return to_route('backup.index')->with('error', $e->getMessage());
        }
    }
}
