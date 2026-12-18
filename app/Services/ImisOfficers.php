<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * IMIS's URRS API (new-imis `/api/v1/urrs`): who holds a URRS role and the
 * offices, and the changes the Collecting Officers page sends back. Every
 * failure comes out as a RuntimeException whose message is fit to show.
 */
final class ImisOfficers
{
    /**
     * The IMIS offices that have a cashier: every field and satellite office, and only the
     * regional support units named in `urrs.cashier_divisions`. A parent kept for plantilla only
     * (Leyte, above Tacloban and Palo) issues nothing.
     *
     * @param  list<array<string, mixed>>  $offices
     * @return list<array<string, mixed>>
     */
    public static function cashierOffices(array $offices): array
    {
        return array_values(array_filter($offices, fn (array $o) => ! ($o['plantilla_only'] ?? false) && match ($o['type'] ?? '') {
            'field_office', 'satellite_office' => true,
            'regional_support_unit' => in_array($o['code'], config('urrs.cashier_divisions'), true),
            default => false,
        }));
    }

    public function configured(): bool
    {
        return config('services.imis.api_url') !== null && config('services.imis.api_token') !== null;
    }

    /** @return array{data: list<array<string, mixed>>, offices: list<array<string, mixed>>} */
    public function users(): array
    {
        return $this->call('get', 'users');
    }

    /** Everyone active in one office, by its IMIS unit code.
     *
     * @return list<array<string, mixed>>
     */
    public function officeStaff(string $officeCode): array
    {
        return $this->call('get', 'staff', ['office_code' => $officeCode])['data'];
    }

    /** @return list<array<string, mixed>> */
    public function staff(string $search): array
    {
        return $this->call('get', 'staff', ['search' => $search])['data'];
    }

    /** @return array<string, mixed> the person after the change */
    public function setRole(int $imisUserId, int $actingImisUserId, ?string $roleCode): array
    {
        return $this->call('put', "users/{$imisUserId}/role", ['acting_user_id' => $actingImisUserId, 'role_code' => $roleCode])['data'];
    }

    /**
     * @param  array{to_unit_id: int, effective_date: string, order_number?: ?string, order_date?: ?string, remarks?: ?string}  $move
     * @return array<string, mixed> the person after the move
     */
    public function reassign(int $imisUserId, int $actingImisUserId, array $move): array
    {
        return $this->call('post', "users/{$imisUserId}/reassign", ['acting_user_id' => $actingImisUserId] + $move)['data'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('IMIS is not connected. Set IMIS_API_URL and IMIS_API_TOKEN.');
        }

        try {
            return Http::withToken((string) config('services.imis.api_token'))->acceptJson()->timeout(15)
                ->{$method}(config('services.imis.api_url').'/'.$path, $data)
                ->throw()->json() ?? [];
        } catch (RequestException $e) {
            $json = $e->response->json();
            $first = is_array($json['errors'] ?? null) ? collect($json['errors'])->flatten()->first() : null;

            throw new RuntimeException($first ?: ($json['message'] ?? null) ?: 'IMIS refused the request.', previous: $e);
        } catch (Throwable $e) {
            throw new RuntimeException('IMIS could not be reached. Try again in a moment.', previous: $e);
        }
    }
}
