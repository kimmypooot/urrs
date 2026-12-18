<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Support\OfficeScope;
use PDO;

final class LegacyExportService
{
    public const ORREC_FIELDS = [
        ['ORNO', 'C', 10, 0],  ['ORDATE', 'D', 8, 0],  ['AGENCY', 'C', 40, 0], ['PAYOR', 'C', 100, 0],
        ['FUND_NO', 'C', 5, 0], ['FUNDDESC', 'C', 75, 0], ['TOTAL', 'N', 15, 2], ['TRANSTYP', 'N', 1, 0],
        ['CHKBANK', 'C', 10, 0], ['CHKNO', 'C', 15, 0], ['CHKDATE', 'D', 8, 0], ['MONO', 'C', 15, 0],
        ['MODATE', 'D', 8, 0], ['COLOFF', 'C', 100, 0], ['CANCEL', 'L', 1, 0],
    ];

    public const ORDET_FIELDS = [
        ['ORNO', 'C', 10, 0], ['ORDATE', 'D', 8, 0], ['FUND_NO', 'C', 5, 0], ['FUNDDESC', 'C', 75, 0],
        ['CODE', 'C', 20, 0], ['NATURE', 'C', 75, 0], ['DESCRIPT', 'C', 50, 0], ['AMOUNT', 'N', 15, 2],
        ['CANCEL', 'L', 1, 0],
    ];

    /**
     * Cut to $width, recording a truncation entry when anything is lost.
     *
     * Measured in the BYTES the file will actually hold, not in characters.
     * DbfWriter::encodeField converts to cp1252 and then hard-cuts to $width
     * bytes, and that conversion can expand: this PHP build's iconv returns
     * false outright for a peso sign or a CJK character, so toCp1252() falls
     * back to replacing each non-ASCII BYTE with '?' — one peso sign becomes
     * three bytes. Measuring in characters would report a "stored" value the
     * operator could not find in the file. Trimming a character at a time and
     * re-measuring keeps the value UTF-8 (so encodeField still converts it
     * correctly) while guaranteeing it survives the byte cut untouched.
     */
    private function fit(?string $v, int $width, string $orNo, string $field, array &$trunc): string
    {
        $flat = DbfWriter::flatten((string) ($v ?? ''));
        if (strlen(DbfWriter::toCp1252($flat)) <= $width) {
            return $flat;
        }

        $kept = $flat;
        while ($kept !== '' && strlen(DbfWriter::toCp1252($kept)) > $width) {
            $kept = mb_substr($kept, 0, mb_strlen($kept) - 1);
        }
        $trunc[] = ['or_no' => $orNo, 'field' => $field, 'width' => $width,
            'original' => $flat, 'stored' => $kept,
            'lost' => mb_strlen($flat) - mb_strlen($kept)];

        return $kept;
    }

    /**
     * The single gate that decides whether a package may be produced.
     *
     * Extracted so the rule is unit-testable rather than living only inside a
     * controller branch: everything this feature promises the Commission on
     * Audit depends on it returning false for a bad period.
     *
     * @param  array{passed:bool}  $validation
     * @param  array{passed:bool}  $reconcile
     */
    public function isExportable(array $validation, array $reconcile, int $orrecCount): bool
    {
        return $orrecCount > 0
            && ($validation['passed'] ?? false)
            && ($reconcile['passed'] ?? false);
    }

    /**
     * True when the whole period falls after the legacy system stopped issuing.
     *
     * The legacy database is not empty and is not replaced: this export is a
     * transfer file that VFP APPENDs into the live tables. The legacy holds
     * receipts up to its own cutoff, and the two systems ran in parallel for a
     * time, so 58 OR numbers exist in both. Appending a period that reaches
     * back into that overlap would file those receipts twice and double-count
     * them in a COA report — which is why a period must start strictly after
     * the cutoff, not merely avoid ending before it.
     */
    public function periodAfterLegacy(string $from, string $cutoff): bool
    {
        return $from > $cutoff;
    }

    /**
     * The Visual FoxPro program that appends a package to the live legacy tables.
     *
     * Every check runs before the first APPEND FROM, so a refusal leaves the
     * legacy data untouched. The duplicate check is the one place that sees the
     * legacy tables as they actually are at import time: the export screen can
     * only warn from URRS's own export history, and the cutoff date says nothing
     * about receipts entered in the old system later. Both legacy tables are
     * scanned in physical order rather than through their indexes, because an
     * index left stale by an earlier append would silently miss matches. ORDET
     * is checked as well as ORREC because the legacy ordet holds detail lines for
     * OR numbers that no longer appear in orrec.
     *
     * Visual FoxPro is not available to the test suite, so tests assert the
     * script's structure instead: checks precede appends, blocks balance, and
     * lines end in CRLF.
     */
    public function appendScript(): string
    {
        return implode("\r\n", [
            '* URRS -> legacy transfer. APPENDS records; does not replace tables.',
            '* Needs the Visual FoxPro development environment, not the runtime.',
            '*   1. Copy the URRS_IMPORT folder into the legacy data directory.',
            '*   2. In the Command window:  CD <legacy data directory>',
            '*   3. DO URRS_IMPORT\APPEND.PRG',
            '*   4. Then run "Reindex all Data Files" in the receipt system.',
            '*',
            '* All checks run BEFORE anything is written. If any OR number in this',
            '* package already exists in the legacy orrec or ordet table, NOTHING is',
            '* appended and the numbers are listed in URRS_IMPORT\DUPLICATES.TXT.',
            '* Records marked deleted in the legacy tables are not counted.',
            '',
            'LOCAL lcDir, lnImpRec, lnImpDet, lnOldRec, lnOldDet, lnDup, lcDup, loErr, llOk',
            'CLOSE ALL',
            'SET TALK OFF',
            'SET SAFETY OFF',
            'SET DELETED ON',
            'SET EXACT ON',
            'lcDir = SYS(5) + CURDIR()',
            '',
            '* --- 1. Right folder -------------------------------------------------',
            'IF !FILE("orrec.dbf") OR !FILE("ordet.dbf")',
            '   MESSAGEBOX("orrec.dbf and ordet.dbf were not found in:" + CHR(13) + lcDir + CHR(13) + CHR(13) + ;',
            '      "Use CD to change to the legacy data directory first." + CHR(13) + "Nothing was changed.", 16, "URRS import stopped")',
            '   RETURN',
            'ENDIF',
            'IF !FILE("URRS_IMPORT\ORREC.DBF") OR !FILE("URRS_IMPORT\ORDET.DBF")',
            '   MESSAGEBOX("The URRS_IMPORT folder was not found in:" + CHR(13) + lcDir + CHR(13) + CHR(13) + ;',
            '      "Nothing was changed.", 16, "URRS import stopped")',
            '   RETURN',
            'ENDIF',
            '',
            '* --- 2. Exclusive access ---------------------------------------------',
            'llOk = .T.',
            'TRY',
            '   USE orrec IN 0 EXCLUSIVE ALIAS legrec',
            '   USE ordet IN 0 EXCLUSIVE ALIAS legdet',
            '   USE URRS_IMPORT\ORREC.DBF IN 0 SHARED ALIAS imprec',
            '   USE URRS_IMPORT\ORDET.DBF IN 0 SHARED ALIAS impdet',
            'CATCH TO loErr',
            '   llOk = .F.',
            '   MESSAGEBOX("Could not open the tables." + CHR(13) + ;',
            '      "Close the receipt system on every PC, then try again." + CHR(13) + CHR(13) + ;',
            '      loErr.Message + CHR(13) + CHR(13) + "Nothing was changed.", 16, "URRS import stopped")',
            'ENDTRY',
            'IF !llOk',
            '   CLOSE ALL',
            '   RETURN',
            'ENDIF',
            '',
            '* --- 3. Package present and structure identical ----------------------',
            'lnImpRec = RECCOUNT("imprec")',
            'lnImpDet = RECCOUNT("impdet")',
            'IF lnImpRec = 0 OR lnImpDet = 0',
            '   MESSAGEBOX("The package contains no records." + CHR(13) + "Nothing was changed.", 16, "URRS import stopped")',
            '   CLOSE ALL',
            '   RETURN',
            'ENDIF',
            'IF !StructMatch("imprec", "legrec") OR !StructMatch("impdet", "legdet")',
            '   MESSAGEBOX("The package table structure does not match the legacy tables." + CHR(13) + ;',
            '      "Nothing was changed.", 16, "URRS import stopped")',
            '   CLOSE ALL',
            '   RETURN',
            'ENDIF',
            '',
            '* --- 4. Duplicate OR numbers, read in physical order (no index) -------',
            'SELECT DISTINCT orno FROM imprec INTO CURSOR c_imp READWRITE',
            'INDEX ON orno TAG orno',
            'CREATE CURSOR c_dup (orno C(10), src C(5))',
            'SELECT legrec',
            'SET ORDER TO',
            'SCAN',
            '   IF SEEK(legrec.orno, "c_imp", "orno")',
            '      INSERT INTO c_dup VALUES (legrec.orno, "ORREC")',
            '   ENDIF',
            'ENDSCAN',
            'SELECT legdet',
            'SET ORDER TO',
            'SCAN',
            '   IF SEEK(legdet.orno, "c_imp", "orno")',
            '      INSERT INTO c_dup VALUES (legdet.orno, "ORDET")',
            '   ENDIF',
            'ENDSCAN',
            'SELECT DISTINCT orno FROM c_dup INTO CURSOR c_dupu',
            'lnDup = _TALLY',
            'IF lnDup > 0',
            '   lcDup = ""',
            '   SELECT c_dupu',
            '   SCAN',
            '      lcDup = lcDup + ALLTRIM(c_dupu.orno) + CHR(13) + CHR(10)',
            '   ENDSCAN',
            '   STRTOFILE("OR numbers already present in the legacy tables:" + CHR(13) + CHR(10) + lcDup, "URRS_IMPORT\DUPLICATES.TXT")',
            '   MESSAGEBOX(TRANSFORM(lnDup) + " OR number(s) in this package already exist in the legacy tables." + CHR(13) + ;',
            '      "They are listed in URRS_IMPORT\DUPLICATES.TXT." + CHR(13) + CHR(13) + ;',
            '      "Nothing was appended.", 16, "URRS import stopped")',
            '   CLOSE ALL',
            '   RETURN',
            'ENDIF',
            '',
            '* --- 5. Append, then confirm the counts ------------------------------',
            'USE IN SELECT("imprec")',
            'USE IN SELECT("impdet")',
            'lnOldRec = RECCOUNT("legrec")',
            'lnOldDet = RECCOUNT("legdet")',
            'SELECT legrec',
            'APPEND FROM URRS_IMPORT\ORREC.DBF',
            'SELECT legdet',
            'APPEND FROM URRS_IMPORT\ORDET.DBF',
            'IF RECCOUNT("legrec") - lnOldRec <> lnImpRec OR RECCOUNT("legdet") - lnOldDet <> lnImpDet',
            '   MESSAGEBOX("The number of records added does not match the package." + CHR(13) + ;',
            '      "orrec: added " + TRANSFORM(RECCOUNT("legrec") - lnOldRec) + " of " + TRANSFORM(lnImpRec) + CHR(13) + ;',
            '      "ordet: added " + TRANSFORM(RECCOUNT("legdet") - lnOldDet) + " of " + TRANSFORM(lnImpDet) + CHR(13) + CHR(13) + ;',
            '      "Restore the backup of the legacy data directory.", 16, "URRS import CHECK FAILED")',
            '   CLOSE ALL',
            '   RETURN',
            'ENDIF',
            'CLOSE ALL',
            'SET SAFETY ON',
            'MESSAGEBOX("Appended " + TRANSFORM(lnImpRec) + " ORREC and " + TRANSFORM(lnImpDet) + " ORDET records." + CHR(13) + CHR(13) + ;',
            '   "Next: open the receipt system and run Reindex all Data Files," + CHR(13) + ;',
            '   "then move the URRS_IMPORT folder out of the data directory.", 64, "URRS import complete")',
            'RETURN',
            '',
            '* Field names, types, widths and decimals must match exactly.',
            'FUNCTION StructMatch(tcA, tcB)',
            '   LOCAL lnI',
            '   LOCAL ARRAY laA[1], laB[1]',
            '   IF AFIELDS(laA, tcA) <> AFIELDS(laB, tcB)',
            '      RETURN .F.',
            '   ENDIF',
            '   FOR lnI = 1 TO ALEN(laA, 1)',
            '      IF !(UPPER(laA[lnI, 1]) == UPPER(laB[lnI, 1]) AND laA[lnI, 2] == laB[lnI, 2] AND laA[lnI, 3] = laB[lnI, 3] AND laA[lnI, 4] = laB[lnI, 4])',
            '         RETURN .F.',
            '      ENDIF',
            '   ENDFOR',
            '   RETURN .T.',
            'ENDFUNC',
        ])."\r\n";
    }

    /**
     * Fields that identify a receipt or its account. A value too long for one of
     * these cannot be shortened, even knowingly: the legacy record would point at
     * a different receipt, fund or account.
     */
    public const BLOCKING_TRUNCATION_FIELDS = ['ORNO', 'FUND_NO', 'CODE'];

    /**
     * Split truncations into those that must stop the export and those the user
     * may knowingly accept after reviewing them. Nothing is shortened silently
     * either way: every truncation is listed before generation.
     *
     * @return array{blocking:array, acceptable:array}
     */
    public function classifyTruncations(array $truncations): array
    {
        $blocking = $acceptable = [];
        foreach ($truncations as $t) {
            if (in_array($t['field'], self::BLOCKING_TRUNCATION_FIELDS, true)) {
                $blocking[] = $t;
            } else {
                $acceptable[] = $t;
            }
        }

        return ['blocking' => $blocking, 'acceptable' => $acceptable];
    }

    /**
     * URRS figures for the period, computed with aggregate SQL independently of
     * collect() and the mapping, so reconciliation compares two separate paths.
     *
     * @return array{receipts:int, details:int, total:float}
     */
    public function sourceTotals(PDO $db, string $from, string $to): array
    {
        // Imported legacy receipts are left out here as in collect(), so the
        // two paths compare the same receipts.
        $office = OfficeScope::sql('office_id');
        $hOffice = OfficeScope::sql('h.office_id');
        $notImported = LegacyImportService::ready($db)
            ? ' AND id NOT IN (SELECT header_id FROM legacy_import_records)' : '';
        $h = $db->prepare(
            'SELECT COUNT(*) AS receipts, COALESCE(SUM(total), 0) AS total
               FROM or_headers
              WHERE is_deleted = 0 AND or_date BETWEEN ? AND ?'.$notImported.$office[0]
        );
        $h->execute([$from, $to, ...$office[1]]);
        $hr = $h->fetch(PDO::FETCH_ASSOC) ?: ['receipts' => 0, 'total' => 0];

        $d = $db->prepare(
            'SELECT COUNT(*)
               FROM or_items i
               JOIN or_headers h ON h.id = i.header_id
              WHERE i.is_deleted = 0 AND h.is_deleted = 0 AND h.or_date BETWEEN ? AND ?'
            .str_replace(' id NOT IN', ' h.id NOT IN', $notImported).$hOffice[0]
        );
        $d->execute([$from, $to, ...$hOffice[1]]);

        return [
            'receipts' => (int) $hr['receipts'],
            'details' => (int) $d->fetchColumn(),
            'total' => round((float) $hr['total'], 2),
        ];
    }

    /**
     * The URRS-versus-export table shown before generation. Every row must match.
     *
     * @param  array{receipts:int, details:int, total:float}  $source
     * @return array{passed:bool, rows:array<int,array{label:string,urrs:int|float,export:int|float,money:bool,match:bool}>}
     */
    public function reconciliationTable(array $source, array $orrec, array $ordet): array
    {
        $exportTotal = 0.0;
        foreach ($orrec as $r) {
            $exportTotal += (float) $r['TOTAL'];
        }
        $detailTotal = 0.0;
        foreach ($ordet as $d) {
            $detailTotal += (float) $d['AMOUNT'];
        }

        $rows = [
            ['label' => 'OR records',            'urrs' => (int) $source['receipts'], 'export' => count($orrec), 'money' => false],
            ['label' => 'OR detail records',     'urrs' => (int) $source['details'],  'export' => count($ordet), 'money' => false],
            ['label' => 'Total amount',          'urrs' => round((float) $source['total'], 2), 'export' => round($exportTotal, 2), 'money' => true],
            ['label' => 'Total of detail lines', 'urrs' => round((float) $source['total'], 2), 'export' => round($detailTotal, 2), 'money' => true],
        ];

        $passed = true;
        foreach ($rows as $i => $row) {
            $rows[$i]['match'] = $row['money']
                ? abs($row['urrs'] - $row['export']) < 0.005
                : $row['urrs'] === $row['export'];
            $passed = $passed && $rows[$i]['match'];
        }

        return ['passed' => $passed, 'rows' => $rows];
    }

    /**
     * Identifies exactly what the user previewed. Generate recomputes it from the
     * database and refuses if anything changed in between. The encoding is used
     * only as input to the hash; nothing is stored.
     */
    public function previewFingerprint(string $from, string $to, array $orrec, array $ordet, array $truncations): string
    {
        $shortened = array_map(
            static fn (array $t): array => [$t['or_no'], $t['field'], $t['stored']],
            $truncations
        );

        return hash('sha256', serialize([$from, $to, $orrec, $ordet, $shortened]));
    }

    /**
     * Re-read generated files and prove they hold exactly what was intended.
     *
     * Structure comes from DbfValidator, which shares no encoding code with
     * DbfWriter. On top of that: every stored value equals the intended value,
     * which catches unexpected truncation; every detail belongs to a receipt in
     * ORREC; every receipt has details whose sum equals its total; each detail
     * repeats its receipt's date and fund; OR numbers are unique; and the file
     * total equals the intended total.
     *
     * @return array{passed:bool, errors:array<int,string>, orrec_count:int, ordet_count:int, total:float}
     */
    public function verifyPackage(string $orrecBin, string $ordetBin, array $orrec, array $ordet): array
    {
        $errors = [];
        $vr = DbfValidator::check($orrecBin, self::ORREC_FIELDS, count($orrec));
        $vd = DbfValidator::check($ordetBin, self::ORDET_FIELDS, count($ordet));
        foreach ($vr['errors'] as $e) {
            $errors[] = 'ORREC.DBF: '.$e;
        }
        foreach ($vd['errors'] as $e) {
            $errors[] = 'ORDET.DBF: '.$e;
        }
        if ($errors !== []) {
            return ['passed' => false, 'errors' => $errors, 'orrec_count' => 0, 'ordet_count' => 0, 'total' => 0.0];
        }

        $compare = function (array $fileRows, array $intended, array $fields, string $file) use (&$errors): void {
            foreach ($intended as $i => $row) {
                foreach ($fields as [$name, $type, $width, $dec]) {
                    $v = $row[$name] ?? null;
                    $want = match ($type) {
                        'C' => rtrim(substr(DbfWriter::toCp1252(DbfWriter::flatten((string) ($v ?? ''))), 0, $width), ' '),
                        'N' => ($v === null || $v === '') ? '' : number_format((float) $v, $dec, '.', ''),
                        'D' => ($v === null || $v === '' || str_starts_with((string) $v, '0000'))
                                   ? '' : str_replace('-', '', substr((string) $v, 0, 10)),
                        'L' => ((int) $v === 1 || $v === true || $v === 'T') ? 'T' : 'F',
                        default => '',
                    };
                    $got = $fileRows[$i][$name] ?? null;
                    if ($got !== $want) {
                        $errors[] = sprintf('%s record %d (OR %s), %s: the file holds "%s" but "%s" was intended.',
                            $file, $i + 1, $row['ORNO'] ?? '?', $name, (string) $got, $want);
                    }
                }
            }
        };
        $compare($vr['rows'], $orrec, self::ORREC_FIELDS, 'ORREC.DBF');
        $compare($vd['rows'], $ordet, self::ORDET_FIELDS, 'ORDET.DBF');

        $receipts = [];
        foreach ($vr['rows'] as $i => $r) {
            if (isset($receipts[$r['ORNO']])) {
                $errors[] = "ORREC.DBF: OR {$r['ORNO']} appears more than once.";
            }
            $receipts[$r['ORNO']] = $r;
        }

        $detailSums = [];
        foreach ($vd['rows'] as $i => $d) {
            $parent = $receipts[$d['ORNO']] ?? null;
            if ($parent === null) {
                $errors[] = 'ORDET.DBF: detail record '.($i + 1)." refers to OR {$d['ORNO']}, which is not in ORREC.DBF.";

                continue;
            }
            if ($d['ORDATE'] !== $parent['ORDATE'] || $d['FUND_NO'] !== $parent['FUND_NO']) {
                $errors[] = 'ORDET.DBF: detail record '.($i + 1)." for OR {$d['ORNO']} does not repeat its receipt's date and fund.";
            }
            $detailSums[$d['ORNO']] = ($detailSums[$d['ORNO']] ?? 0.0) + (float) $d['AMOUNT'];
        }

        $fileTotal = 0.0;
        foreach ($receipts as $orNo => $r) {
            $fileTotal += (float) $r['TOTAL'];
            if (! isset($detailSums[$orNo])) {
                $errors[] = "ORREC.DBF: OR {$orNo} has no detail records in ORDET.DBF.";
            } elseif (abs(round($detailSums[$orNo], 2) - round((float) $r['TOTAL'], 2)) >= 0.005) {
                $errors[] = sprintf('OR %s: its detail lines total %s but the receipt total is %s.',
                    $orNo, number_format($detailSums[$orNo], 2), number_format((float) $r['TOTAL'], 2));
            }
        }

        $intendedTotal = 0.0;
        foreach ($orrec as $r) {
            $intendedTotal += (float) $r['TOTAL'];
        }
        if (abs(round($fileTotal, 2) - round($intendedTotal, 2)) >= 0.005) {
            $errors[] = sprintf('The files total %s but %s was intended.',
                number_format($fileTotal, 2), number_format($intendedTotal, 2));
        }

        return [
            'passed' => $errors === [],
            'errors' => array_slice($errors, 0, 25),
            'orrec_count' => count($vr['rows']),
            'ordet_count' => count($vd['rows']),
            'total' => round($fileTotal, 2),
        ];
    }

    /** True when the formatted number will not fit the DBF numeric field. */
    public function exceedsNumeric(float $v, int $width, int $dec): bool
    {
        return strlen(number_format($v, $dec, '.', '')) > $width;
    }

    /** @return array{row:array<string,mixed>,truncations:array} */
    public function mapHeader(array $h): array
    {
        $trunc = [];
        $orNo = (string) $h['or_no'];
        $type = (int) $h['trans_type'];

        $chkBank = $h['chk_bank'];
        $chkNo = $h['chk_no'];
        $chkDate = $h['chk_date'];
        $moNo = $h['mo_no'];
        $moDate = $h['mo_date'];

        // Approved mapping: LDDAP(4) and EFT(5) ride the Check fields as TRANSTYP 2,
        // because the legacy ORREC table has no LDDAP or EFT columns at all.
        if ($type === 4) {
            $type = 2;
            $chkBank = 'LDDAP';
            $chkNo = $h['lddap_no'];
            $chkDate = $h['lddap_date'];
        } elseif ($type === 5) {
            $type = 2;
            $chkBank = $h['eft_source'];
            $chkNo = $h['eft_ref_no'];
            $chkDate = $h['eft_date'];
        }

        return [
            'row' => [
                'ORNO' => $this->fit($orNo, 10, $orNo, 'ORNO', $trunc),
                'ORDATE' => $h['or_date'],
                'AGENCY' => $this->fit($h['agency'], 40, $orNo, 'AGENCY', $trunc),
                'PAYOR' => $this->fit($h['payor'], 100, $orNo, 'PAYOR', $trunc),
                'FUND_NO' => $this->fit($h['fund_no'], 5, $orNo, 'FUND_NO', $trunc),
                'FUNDDESC' => $this->fit($h['fund_desc'], 75, $orNo, 'FUNDDESC', $trunc),
                'TOTAL' => (float) $h['total'],
                'TRANSTYP' => $type,
                'CHKBANK' => $this->fit($chkBank, 10, $orNo, 'CHKBANK', $trunc),
                'CHKNO' => $this->fit($chkNo, 15, $orNo, 'CHKNO', $trunc),
                'CHKDATE' => $chkDate,
                'MONO' => $this->fit($moNo, 15, $orNo, 'MONO', $trunc),
                'MODATE' => $moDate,
                'COLOFF' => $this->fit($h['col_off'], 100, $orNo, 'COLOFF', $trunc),
                'CANCEL' => (int) $h['is_cancelled'],
            ],
            'truncations' => $trunc,
        ];
    }

    /** Detail rows copy ORDATE/FUND_NO/FUNDDESC from the parent header. */
    public function mapItem(array $i, array $h): array
    {
        $trunc = [];
        $orNo = (string) $i['or_no'];

        return [
            'row' => [
                'ORNO' => $this->fit($orNo, 10, $orNo, 'ORNO', $trunc),
                'ORDATE' => $h['or_date'],
                'FUND_NO' => $this->fit($h['fund_no'], 5, $orNo, 'FUND_NO', $trunc),
                'FUNDDESC' => $this->fit($h['fund_desc'], 75, $orNo, 'FUNDDESC', $trunc),
                'CODE' => $this->fit($i['code'], 20, $orNo, 'CODE', $trunc),
                'NATURE' => $this->fit($i['nature'], 75, $orNo, 'NATURE', $trunc),
                'DESCRIPT' => $this->fit($i['descript'], 50, $orNo, 'DESCRIPT', $trunc),
                'AMOUNT' => (float) $i['amount'],
                'CANCEL' => (int) $i['is_cancelled'],
            ],
            'truncations' => $trunc,
        ];
    }

    /**
     * Two queries total — one for headers, one for all their items. No N+1.
     * Hard-deleted ORs are excluded; cancelled ORs export with CANCEL=T because
     * the legacy system retains voided receipts.
     */
    public function collect(PDO $db, string $from, string $to): array
    {
        // v2.41.0: receipts imported FROM the legacy system are never sent
        // back to it, whatever the cutoff (legacy_import_records).
        $notImported = LegacyImportService::ready($db)
            ? ' AND id NOT IN (SELECT header_id FROM legacy_import_records)' : '';
        $office = OfficeScope::sql('office_id');
        $hs = $db->prepare(
            'SELECT * FROM or_headers
              WHERE is_deleted = 0 AND or_date BETWEEN ? AND ?'.$notImported.$office[0].'
              ORDER BY or_no'
        );
        $hs->execute([$from, $to, ...$office[1]]);
        $headers = $hs->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (! $headers) {
            return ['headers' => [], 'items' => []];
        }

        $ids = array_column($headers, 'id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $is = $db->prepare(
            "SELECT * FROM or_items
              WHERE is_deleted = 0 AND header_id IN ($ph)
              ORDER BY header_id, id"
        );
        $is->execute($ids);

        $byHeader = [];
        foreach ($is->fetchAll(PDO::FETCH_ASSOC) ?: [] as $it) {
            $byHeader[(int) $it['header_id']][] = $it;
        }

        return ['headers' => $headers, 'items' => $byHeader];
    }

    /** @return array{passed:bool,errors:array<int,string>} */
    public function validate(array $orrec, array $ordet): array
    {
        $errors = [];

        // Count first, THEN key by OR number. Keying an unverified value would
        // let a duplicate silently overwrite its twin and vanish from the report.
        $counts = [];
        foreach ($orrec as $r) {
            $no = (string) $r['ORNO'];
            $counts[$no] = ($counts[$no] ?? 0) + 1;
        }
        foreach ($counts as $no => $n) {
            if ($n > 1) {
                $errors[] = "OR $no appears $n times in ORREC; each OR number must be unique.";
            }
            if (trim((string) $no) === '') {
                $errors[] = 'An ORREC record has a blank OR number.';
            }
        }

        $recByNo = [];
        foreach ($orrec as $r) {
            $recByNo[(string) $r['ORNO']] = $r;
        }
        $detByNo = [];
        foreach ($ordet as $d) {
            $detByNo[(string) $d['ORNO']][] = $d;
        }

        foreach ($detByNo as $orNo => $rows) {
            if (! isset($recByNo[$orNo])) {
                $errors[] = "ORDET references OR $orNo which has no ORREC record (orphan detail).";
            }
        }
        foreach ($recByNo as $orNo => $r) {
            if (! isset($detByNo[$orNo])) {
                $errors[] = "OR $orNo has an ORREC record but no ORDET detail rows.";

                continue;
            }
            $sum = 0.0;
            foreach ($detByNo[$orNo] as $d) {
                $sum += (float) $d['AMOUNT'];
            }
            if (round($sum, 2) !== round((float) $r['TOTAL'], 2)) {
                $errors[] = sprintf(
                    'OR %s: detail sum %.2f does not equal header total %.2f.',
                    $orNo, $sum, (float) $r['TOTAL']
                );
            }
            if ($this->exceedsNumeric((float) $r['TOTAL'], 15, 2)) {
                $errors[] = "OR $orNo: total exceeds the legacy N(15,2) capacity.";
            }
        }
        foreach ($ordet as $d) {
            if ($this->exceedsNumeric((float) $d['AMOUNT'], 15, 2)) {
                $errors[] = "OR {$d['ORNO']}: a detail amount exceeds N(15,2) capacity.";
            }
        }

        return ['passed' => $errors === [], 'errors' => $errors];
    }

    /** @return array{passed:bool,source_total:float,dbf_total:float,detail_total:float,difference:float} */
    public function reconcile(float $sourceTotal, array $orrec, array $ordet): array
    {
        $dbf = 0.0;
        foreach ($orrec as $r) {
            $dbf += (float) $r['TOTAL'];
        }
        $det = 0.0;
        foreach ($ordet as $d) {
            $det += (float) $d['AMOUNT'];
        }
        $diff = round($sourceTotal - $dbf, 2);

        return [
            'passed' => abs($diff) < 0.005 && abs(round($dbf - $det, 2)) < 0.005,
            'source_total' => round($sourceTotal, 2),
            'dbf_total' => round($dbf, 2),
            'detail_total' => round($det, 2),
            'difference' => $diff,
        ];
    }
}
