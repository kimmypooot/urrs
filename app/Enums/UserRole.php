<?php

namespace App\Enums;

/**
 * A staff member's URRS role. The values are the `application_roles.code`
 * IMIS sends at sign-in; IMIS is the only place they are granted.
 *
 * Mapped from the five legacy accounts: the two operators held the first
 * pattern, the administrators (and the developer account) held the rest.
 */
enum UserRole: string
{
    /** Issues receipts and runs the day-to-day collection reports. */
    case CollectingOfficer = 'collecting-officer';

    /** A colleague designated to issue while the collecting officer is away: the same access, but never named as the collecting officer on a receipt. */
    case AlternateCashier = 'alternate-cashier';

    /** Controls everything: maintenance, deposits, backups and legacy import/export. */
    case Administrator = 'administrator';

    /** Reads the reports of every office; issues and changes nothing. */
    case RegionalViewer = 'regional-viewer';

    public function label(): string
    {
        return match ($this) {
            self::CollectingOfficer => 'Collecting Officer',
            self::AlternateCashier => 'Alternate Cashier',
            self::Administrator => 'Administrator',
            self::RegionalViewer => 'Regional Viewer',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => Permission::cases(),
            self::RegionalViewer => [
                Permission::ReportDaily, Permission::ReportAnalysis, Permission::ReportDetailed,
                Permission::ReportSummary, Permission::ReportRaaf, Permission::ReportFundRemittance, Permission::ReportDcar,
                Permission::DocManual, Permission::DocWhatsNew,
            ],
            // The collecting officer also keeps the office's signatories (who is bonded); an Alternate Cashier does not, so cannot make themselves bonded.
            // Their office's legacy import and export and its Data Sync files. Transfer Codes & Fees and Backup stay with the administrator, and so does undoing imports.
            self::CollectingOfficer => [...self::AlternateCashier->permissions(), Permission::Signatories, Permission::DataSync, Permission::LegacyExport, Permission::LegacyImport],
            self::AlternateCashier => [
                Permission::OrIssue, Permission::OrCancel, Permission::OrDelete, Permission::OrEdit,
                Permission::ReportDaily, Permission::ReportAnalysis, Permission::ReportDetailed,
                Permission::ReportSummary, Permission::ReportRaaf, Permission::ReportFundRemittance, Permission::ReportDcar, Permission::ReportSave, Permission::Deposits, Permission::OrRanges,
                Permission::DocManual, Permission::DocWhatsNew,
            ],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
