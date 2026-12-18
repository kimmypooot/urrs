<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Services\Classifications;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Collection classifications: the categories and subcategories the Fund Remittance report groups collections under. */
class ClassificationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Maintenance/Classifications', ['categories' => Classifications::tree()]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_categories', fn () => [Classifications::addCategory($this->text($request, 'name'), $this->position($request)), 'Category added.']);
    }

    public function updateCategory(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_categories', fn () => [Classifications::editCategory($this->id($request), $this->text($request, 'name'), $this->text($request, 'seen_name'), $this->position($request)), 'Category updated.']);
    }

    public function categoryStatus(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_categories', function () use ($request) {
            $on = $this->text($request, 'active') === '1';

            return [Classifications::setCategoryActive($this->id($request), $on), $on ? 'Category reactivated.' : 'Category deactivated. It is no longer offered for account codes.'];
        }, inWindow: false);
    }

    public function storeSubcategory(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_subcategories', function () use ($request) {
            $r = Classifications::addSubcategory((int) $this->text($request, 'category_id'), $this->text($request, 'name'), $this->text($request, 'subtotal'), $this->text($request, 'subtotal_new'), $this->position($request));
            $message = 'Subcategory added. It appears on the report once account codes use it and have collections.';
            if ($r['first'] && $r['codes'] > 0) {
                $message .= " {$r['codes']} account code".($r['codes'] === 1 ? ' is' : 's are').' still filed directly under this category; choose a subcategory for '.($r['codes'] === 1 ? 'it' : 'them').' in Account Codes.';
            }

            return [$r, $message];
        });
    }

    public function updateSubcategory(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_subcategories', fn () => [Classifications::editSubcategory(
            $this->id($request), $this->text($request, 'name'), $this->text($request, 'subtotal'), $this->text($request, 'subtotal_new'),
            $this->text($request, 'seen_name'), $this->text($request, 'seen_subtotal'), $this->position($request),
        ), 'Subcategory updated.']);
    }

    public function subcategoryStatus(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_subcategories', function () use ($request) {
            $on = $this->text($request, 'active') === '1';

            return [Classifications::setSubcategoryActive($this->id($request), $on), $on ? 'Subcategory reactivated.' : 'Subcategory deactivated. It is no longer offered for account codes.'];
        }, inWindow: false);
    }

    public function renameSubtotal(Request $request): RedirectResponse
    {
        return $this->save($request, 'collection_subcategories', fn () => [Classifications::renameSubtotal((int) $this->text($request, 'category_id'), $this->text($request, 'seen_subtotal'), $this->text($request, 'name')), 'Shared subtotal renamed.']);
    }

    /**
     * Runs one change and audits it. A refusal ("already exists", "someone else changed this")
     * is shown as the error and nothing is saved.
     *
     * @param  Closure(): array{0: ?array, 1: string}  $change
     */
    private function save(Request $request, string $table, Closure $change, bool $inWindow = true): RedirectResponse
    {
        try {
            [$done, $message] = $change();
        } catch (RuntimeException $e) {
            // A window stays open with the reason and what was typed; a status button has no window to keep.
            return $inWindow ? back()->withErrors(['name' => $e->getMessage()]) : back()->with('error', $e->getMessage());
        }
        if ($done === null) {
            return back()->with('status', 'Nothing was changed.');
        }
        AuditEntry::record($done['old'] === null ? 'record_add' : 'record_edit', $table, (string) $done['id'], $done['old'], $done['new'], $request->user()->username);

        return back()->with('status', $message);
    }

    private function text(Request $request, string $key): string
    {
        $v = $request->input($key, '');

        // A form sends strings, the Inertia forms send numbers as numbers; anything else is nothing.
        return is_scalar($v) ? (string) $v : '';
    }

    private function id(Request $request): int
    {
        return (int) $this->text($request, 'id');
    }

    /** "Place after": the chosen entry's id (0 = first), or null when it was left as it was. */
    private function position(Request $request): ?int
    {
        $after = $this->text($request, 'after');

        return ctype_digit($after) && $after !== $this->text($request, 'seen_after') ? (int) $after : null;
    }
}
