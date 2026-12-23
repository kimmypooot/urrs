<?php

namespace App\Enums;

/**
 * What a person may do in URRS. These replace the legacy bit slots
 * (users.maint_flags / trans_flags / repo_flags / misc_flags); who holds
 * which is decided by UserRole, and a role is granted in IMIS.
 * "User Management" (maint 4) is gone: accounts live in IMIS.
 */
enum Permission: string
{
    case OrIssue = 'or.issue';                         // trans 1: list, view, print, issue
    case OrCancel = 'or.cancel';                       // trans 2
    case OrDelete = 'or.delete';                       // trans 3
    case OrEdit = 'or.edit';                           // trans 4

    case ReportDaily = 'reports.daily';                // repo 1
    case ReportAnalysis = 'reports.analysis';          // repo 2: analysis and cashbook
    case ReportDetailed = 'reports.detailed';          // repo 3
    case ReportSummary = 'reports.summary';            // repo 4
    case ReportRaaf = 'reports.raaf';                  // repo 5
    case ReportFundRemittance = 'reports.fund-remittance'; // repo 6
    case ReportDcar = 'reports.dcar';                  // repo 7
    case ReportSave = 'reports.save';                  // saving a DCAR count or the RAAF details, not just reading them
    case Deposits = 'deposits';                        // misc 2

    case Funds = 'maintenance.funds';                  // maint 1
    case AccountCodes = 'maintenance.codes';           // maint 2
    case PresetFees = 'maintenance.fees';              // maint 3
    case Signatories = 'maintenance.signatories';      // maint 5
    case OrRanges = 'maintenance.or-ranges';           // maint 6
    case Classifications = 'maintenance.classifications'; // maint 11

    case Offices = 'admin.offices';                    // maint 9
    case Officers = 'admin.officers';                  // collecting officers, kept in step with IMIS
    case Settings = 'admin.settings';                  // maint 8
    case Backup = 'admin.backup';                      // maint 7
    case DataSync = 'admin.sync';                      // misc 1
    case AuditLog = 'admin.audit';                     // misc 1

    case LegacyExport = 'legacy.export';               // maint 10
    case LegacyImport = 'legacy.import';               // misc 6
    case LegacyUndo = 'legacy.undo';                   // misc 7
    case LegacyUndoAll = 'legacy.undo-all';            // misc 8

    case DocManual = 'docs.manual';                    // misc 3
    case DocWhatsNew = 'docs.whats-new';               // misc 5
}
