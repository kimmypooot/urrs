<?php

namespace App\Services;

use App\Support\ClassificationRules as Rules;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Collection categories and subcategories: how an account code is filed on the
 * Fund Remittance report. A port of the legacy CollectionCategoryModel. Every
 * change locks both tables, re-checks what the person saw (a stale window is
 * refused, never merged), and returns the audit before/after — or null when
 * nothing changed.
 */
final class Classifications
{
    /** Code of the RuntimeException thrown when the entry changed after the window opened. */
    public const STALE = 409;

    private const STALE_MESSAGE = 'Someone else changed this entry after you opened the window. Nothing was saved. Open the window again to make your change.';

    /** @return list<array{id:int,name:string,sort_order:int}> active categories */
    public static function categories(): array
    {
        return self::rows('SELECT id, name, sort_order FROM collection_categories WHERE is_active = 1 ORDER BY sort_order, name');
    }

    /** @return list<array{id:int,category_id:int,name:string,sort_order:int}> active subcategories */
    public static function subcategories(): array
    {
        return self::rows('SELECT id, category_id, name, sort_order FROM collection_subcategories WHERE is_active = 1 ORDER BY category_id, sort_order, name');
    }

    /** Null when the pair is allowed for an account code, else why not. */
    public static function validatePair(?int $categoryId, ?int $subcategoryId): ?string
    {
        if ($categoryId === null) {
            return $subcategoryId === null ? null : 'A subcategory cannot be set without a category.';
        }
        $cat = self::rows('SELECT id, name FROM collection_categories WHERE id = ? AND is_active = 1', [$categoryId])[0] ?? null;
        if (! $cat) {
            return 'The selected category does not exist.';
        }
        $available = array_values(array_filter(self::subcategories(), fn ($s) => (int) $s['category_id'] === $categoryId));
        if ($subcategoryId === null) {
            return $available ? "Please select a subcategory for {$cat['name']}." : null;
        }
        if (! $available) {
            return "{$cat['name']} does not use subcategories.";
        }
        foreach ($available as $s) {
            if ((int) $s['id'] === $subcategoryId) {
                return null;
            }
        }

        return "The selected subcategory does not belong to {$cat['name']}.";
    }

    /** The page's tree: every category with its subcategories and how many codes use each. */
    public static function tree(): array
    {
        $cats = [];
        foreach (self::rows(
            'SELECT c.id, c.name, c.sort_order, c.is_active,
                    (SELECT COUNT(*) FROM account_codes a WHERE a.category_id = c.id) AS codes,
                    (SELECT COUNT(*) FROM account_codes a WHERE a.category_id = c.id AND a.subcategory_id IS NULL) AS direct
               FROM collection_categories c ORDER BY c.sort_order, c.name'
        ) as $c) {
            $cats[(int) $c['id']] = [
                'id' => (int) $c['id'], 'name' => $c['name'], 'active' => (int) $c['is_active'] === 1,
                'codes' => (int) $c['codes'], 'direct' => (int) $c['direct'], 'subs' => [],
            ];
        }
        foreach (self::rows(
            'SELECT s.id, s.category_id, s.name, s.is_active, s.subtotal_group,
                    (SELECT COUNT(*) FROM account_codes a WHERE a.subcategory_id = s.id) AS codes
               FROM collection_subcategories s ORDER BY s.sort_order, s.name'
        ) as $s) {
            $cats[(int) $s['category_id']]['subs'][] = [
                'id' => (int) $s['id'], 'name' => $s['name'], 'active' => (int) $s['is_active'] === 1,
                'subtotal' => self::subtotalOf($s), 'codes' => (int) $s['codes'],
            ];
        }

        return array_values($cats);
    }

    public static function addCategory(string $rawName, ?int $after): array
    {
        $name = Rules::name($rawName, 'category name');

        return DB::transaction(function () use ($name, $after): array {
            [$cats] = self::lockAll();
            self::refuseDuplicateCategory($name, 0);
            DB::insert('INSERT INTO collection_categories (name, sort_order) VALUES (?, ?)', [$name, self::nextOrder($cats)]);
            $id = (int) DB::getPdo()->lastInsertId();
            $pos = self::reorder('collection_categories', array_merge(array_keys($cats), [$id]), $id, $after, $cats);

            return ['id' => $id, 'old' => null, 'new' => ['name' => $name, 'position' => $pos, 'is_active' => 1]];
        });
    }

    public static function editCategory(int $id, string $rawName, string $seenName, ?int $after): ?array
    {
        $name = $rawName === $seenName ? $seenName : Rules::name($rawName, 'category name');

        return DB::transaction(function () use ($id, $name, $seenName, $after): ?array {
            [$cats, $subs] = self::lockAll();
            $cat = $cats[$id] ?? throw new RuntimeException('The category does not exist.');
            if ($cat['name'] !== $seenName) {
                throw new RuntimeException(self::STALE_MESSAGE, self::STALE);
            }
            $old = $new = [];
            if ($name !== $cat['name']) {
                self::refuseDuplicateCategory($name, $id);
                $mine = self::labels($subs, $id);
                Rules::refuseNewClash($cat['name'], $mine, $name, $mine);
                DB::update('UPDATE collection_categories SET name = ? WHERE id = ?', [$name, $id]);
                $old['name'] = $cat['name'];
                $new['name'] = $name;
            }
            self::noteMove('collection_categories', $cats, $id, $after, $old, $new);

            return $new ? ['id' => $id, 'old' => ['name' => $cat['name']] + $old, 'new' => ['name' => $name] + $new] : null;
        });
    }

    public static function addSubcategory(int $categoryId, string $rawName, string $choice, string $newName, ?int $after): array
    {
        $name = Rules::name($rawName, 'subcategory name');

        return DB::transaction(function () use ($categoryId, $name, $choice, $newName, $after): array {
            [$cats, $subs] = self::lockAll();
            $cat = $cats[$categoryId] ?? throw new RuntimeException('The category does not exist.');
            if ((int) $cat['is_active'] !== 1) {
                throw new RuntimeException('This category is inactive. Reactivate it before adding a subcategory.');
            }
            self::refuseDuplicateSubcategory($categoryId, $name, 0);
            $siblings = array_filter($subs, fn (array $s): bool => (int) $s['category_id'] === $categoryId);
            $before = self::labels($subs, $categoryId);
            $subtotal = self::chosenSubtotal($before, $choice, $newName);
            Rules::refuseNewClash($cat['name'], $before, $cat['name'], array_merge($before, [['name' => $name, 'subtotal' => $subtotal]]));
            DB::insert(
                'INSERT INTO collection_subcategories (category_id, name, sort_order, subtotal_group) VALUES (?, ?, ?, ?)',
                [$categoryId, $name, self::nextOrder($siblings), $subtotal]
            );
            $id = (int) DB::getPdo()->lastInsertId();
            $pos = self::reorder('collection_subcategories', array_merge(array_keys($siblings), [$id]), $id, $after, $siblings);

            return [
                'id' => $id, 'old' => null,
                'new' => ['category' => $cat['name'], 'name' => $name, 'subtotal_group' => $subtotal, 'position' => $pos, 'is_active' => 1],
                'first' => ! $siblings,
                'codes' => (int) DB::scalar('SELECT COUNT(*) FROM account_codes WHERE category_id = ? AND subcategory_id IS NULL', [$categoryId]),
            ];
        });
    }

    public static function editSubcategory(int $id, string $rawName, string $choice, string $newName, string $seenName, string $seenSubtotal, ?int $after): ?array
    {
        $name = $rawName === $seenName ? $seenName : Rules::name($rawName, 'subcategory name');

        return DB::transaction(function () use ($id, $name, $choice, $newName, $seenName, $seenSubtotal, $after): ?array {
            [$cats, $subs] = self::lockAll();
            $sub = $subs[$id] ?? throw new RuntimeException('The subcategory does not exist.');
            $cat = $cats[(int) $sub['category_id']];
            $was = self::subtotalOf($sub);
            if ($sub['name'] !== $seenName || (string) $was !== $seenSubtotal) {
                throw new RuntimeException(self::STALE_MESSAGE, self::STALE);
            }
            $before = self::labels($subs, (int) $cat['id']);
            $subtotal = self::chosenSubtotal($before, $choice, $newName);
            $after2 = $before;
            $after2[$id] = ['name' => $name, 'subtotal' => $subtotal];
            Rules::refuseNewClash($cat['name'], $before, $cat['name'], $after2);
            $old = $new = [];
            if ($name !== $sub['name']) {
                self::refuseDuplicateSubcategory((int) $cat['id'], $name, $id);
                $old['name'] = $sub['name'];
                $new['name'] = $name;
            }
            if ($subtotal !== $was) {
                $old['subtotal_group'] = $was;
                $new['subtotal_group'] = $subtotal;
            }
            if ($new) {
                DB::update('UPDATE collection_subcategories SET name = ?, subtotal_group = ? WHERE id = ?', [$name, $subtotal, $id]);
            }
            $siblings = array_filter($subs, fn (array $s): bool => (int) $s['category_id'] === (int) $cat['id']);
            self::noteMove('collection_subcategories', $siblings, $id, $after, $old, $new);
            $whose = ['category' => $cat['name']];

            return $new ? ['id' => $id, 'old' => $whose + ['name' => $sub['name']] + $old, 'new' => $whose + ['name' => $name] + $new] : null;
        });
    }

    /** Renames a subtotal shared by several subcategories of one category. */
    public static function renameSubtotal(int $categoryId, string $from, string $rawName): ?array
    {
        $to = Rules::name($rawName, 'shared subtotal name');

        return DB::transaction(function () use ($categoryId, $from, $to): ?array {
            [$cats, $subs] = self::lockAll();
            $cat = $cats[$categoryId] ?? throw new RuntimeException('The category does not exist.');
            $before = self::labels($subs, $categoryId);
            $members = array_filter($before, fn (array $s): bool => $s['subtotal'] === $from);
            if ($from === '' || ! $members) {
                throw new RuntimeException(self::STALE_MESSAGE, self::STALE);
            }
            if ($to === $from) {
                return null;
            }
            $after = $before;
            foreach (array_keys($members) as $id) {
                $after[$id]['subtotal'] = $to;
            }
            self::refuseExistingSubtotal(array_diff_key($before, $members), $to);
            Rules::refuseNewClash($cat['name'], $before, $cat['name'], $after);
            foreach (array_keys($members) as $id) {
                DB::update('UPDATE collection_subcategories SET subtotal_group = ? WHERE id = ?', [$to, $id]);
            }
            $whose = ['category' => $cat['name'], 'subcategories' => array_values(array_column($members, 'name'))];

            return ['id' => $categoryId, 'old' => $whose + ['subtotal_group' => $from], 'new' => $whose + ['subtotal_group' => $to]];
        });
    }

    public static function setCategoryActive(int $id, bool $active): ?array
    {
        return DB::transaction(function () use ($id, $active): ?array {
            [$cats] = self::lockAll();
            $cat = $cats[$id] ?? throw new RuntimeException('The category does not exist.');
            if (((int) $cat['is_active'] === 1) === $active) {
                return null;
            }
            if ($active) {
                DB::update('UPDATE collection_categories SET is_active = 1 WHERE id = ?', [$id]);
            } elseif (DB::update('UPDATE collection_categories SET is_active = 0 WHERE id = ? AND NOT EXISTS (SELECT 1 FROM account_codes WHERE category_id = ?)', [$id, $id]) !== 1) {
                throw new RuntimeException('This category is still used by account codes, so it cannot be deactivated. Give those codes another category in Account Codes first.');
            }

            return ['id' => $id, 'old' => ['name' => $cat['name'], 'is_active' => $active ? 0 : 1], 'new' => ['name' => $cat['name'], 'is_active' => $active ? 1 : 0]];
        });
    }

    public static function setSubcategoryActive(int $id, bool $active): ?array
    {
        return DB::transaction(function () use ($id, $active): ?array {
            [$cats, $subs] = self::lockAll();
            $sub = $subs[$id] ?? throw new RuntimeException('The subcategory does not exist.');
            $cat = $cats[(int) $sub['category_id']];
            if (((int) $sub['is_active'] === 1) === $active) {
                return null;
            }
            if ($active) {
                if ((int) $cat['is_active'] !== 1) {
                    throw new RuntimeException('Its category is inactive. Reactivate the category first.');
                }
                DB::update('UPDATE collection_subcategories SET is_active = 1 WHERE id = ?', [$id]);
            } elseif (DB::update('UPDATE collection_subcategories SET is_active = 0 WHERE id = ? AND NOT EXISTS (SELECT 1 FROM account_codes WHERE subcategory_id = ?)', [$id, $id]) !== 1) {
                throw new RuntimeException('This subcategory is still used by account codes, so it cannot be deactivated. Give those codes another subcategory in Account Codes first.');
            }
            $whose = ['category' => $cat['name'], 'name' => $sub['name']];

            return ['id' => $id, 'old' => $whose + ['is_active' => $active ? 0 : 1], 'new' => $whose + ['is_active' => $active ? 1 : 0]];
        });
    }

    /** Both tables, row-locked, keyed by id. @return array{0: array<int,array>, 1: array<int,array>} */
    private static function lockAll(): array
    {
        $by = fn (array $rows): array => $rows ? array_combine(array_map('intval', array_column($rows, 'id')), $rows) : [];

        return [
            $by(self::rows('SELECT id, name, sort_order, is_active FROM collection_categories ORDER BY sort_order, name FOR UPDATE')),
            $by(self::rows('SELECT id, category_id, name, sort_order, is_active, subtotal_group FROM collection_subcategories ORDER BY sort_order, name FOR UPDATE')),
        ];
    }

    private static function rows(string $sql, array $params = []): array
    {
        return array_map(fn ($r) => (array) $r, DB::select($sql, $params));
    }

    private static function subtotalOf(array $row): ?string
    {
        $g = trim((string) ($row['subtotal_group'] ?? ''));

        return $g === '' ? null : $g;
    }

    /** @return array<int,array{name:string,subtotal:?string}> */
    private static function labels(array $subs, int $categoryId): array
    {
        $out = [];
        foreach ($subs as $id => $s) {
            if ((int) $s['category_id'] === $categoryId) {
                $out[$id] = ['name' => $s['name'], 'subtotal' => self::subtotalOf($s)];
            }
        }

        return $out;
    }

    private static function refuseDuplicateCategory(string $name, int $exceptId): void
    {
        $row = self::rows('SELECT is_active FROM collection_categories WHERE name = ? AND id <> ?', [$name, $exceptId])[0] ?? null;
        if ($row) {
            throw new RuntimeException('There is already a category with this name'.((int) $row['is_active'] === 1 ? '.' : '. It is inactive and can be reactivated.'));
        }
    }

    private static function refuseDuplicateSubcategory(int $categoryId, string $name, int $exceptId): void
    {
        $row = self::rows('SELECT is_active FROM collection_subcategories WHERE category_id = ? AND name = ? AND id <> ?', [$categoryId, $name, $exceptId])[0] ?? null;
        if ($row) {
            throw new RuntimeException('This category already has a subcategory with this name'.((int) $row['is_active'] === 1 ? '.' : '. It is inactive and can be reactivated.'));
        }
    }

    private static function refuseExistingSubtotal(array $labels, string $name): void
    {
        foreach ($labels as $s) {
            if ($s['subtotal'] !== null && mb_strtoupper($s['subtotal'], 'UTF-8') === $name) {
                throw new RuntimeException('This category already has a shared subtotal with this name.');
            }
        }
    }

    /** 'own' = its own subtotal (null); 'new' = a new shared name; 'group:X' = join the shared subtotal X. */
    private static function chosenSubtotal(array $labels, string $choice, string $newName): ?string
    {
        if ($choice === 'own') {
            return null;
        }
        if ($choice === 'new') {
            $name = Rules::name($newName, 'shared subtotal name');
            self::refuseExistingSubtotal($labels, $name);

            return $name;
        }
        $wanted = str_starts_with($choice, 'group:') ? substr($choice, 6) : '';
        if ($wanted !== '' && in_array($wanted, array_column($labels, 'subtotal'), true)) {
            return $wanted;
        }
        throw new RuntimeException('Choose how this subcategory is subtotalled on the report.');
    }

    private static function nextOrder(array $siblings): int
    {
        return $siblings ? max(array_map('intval', array_column($siblings, 'sort_order'))) + 1 : 1;
    }

    /** Renumbers siblings when the entry is placed after another; returns its 1-based position. */
    private static function reorder(string $table, array $ids, int $id, ?int $after, array $siblings): int
    {
        if ($after === null) {
            return (int) array_search($id, $ids, true) + 1;
        }
        $placed = Rules::place($ids, $id, $after);
        if ($placed !== $ids) {
            foreach ($placed as $i => $rowId) {
                if ((int) ($siblings[$rowId]['sort_order'] ?? -1) !== $i + 1) {
                    DB::update("UPDATE {$table} SET sort_order = ? WHERE id = ?", [$i + 1, $rowId]);
                }
            }
        }

        return (int) array_search($id, $placed, true) + 1;
    }

    private static function noteMove(string $table, array $siblings, int $id, ?int $after, array &$old, array &$new): void
    {
        $ids = array_keys($siblings);
        $was = (int) array_search($id, $ids, true) + 1;
        $now = self::reorder($table, $ids, $id, $after, $siblings);
        if ($now !== $was) {
            $old['position'] = $was;
            $new['position'] = $now;
        }
    }
}
