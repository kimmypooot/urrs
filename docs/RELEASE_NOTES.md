# CSC RO VIII Unified Receipts and Reporting System (URRS)
# What's New

**Civil Service Commission Regional Office No. VIII**
For Internal Use Only

---

## Version 3.0.0 — the new URRS

**Released:** 2026

---

### URRS is rebuilt and now signs in through IMIS

URRS now runs on the same platform and look as IMIS. Everything the old system did is still here: issuing, editing, cancelling and printing receipts, every report, collections and deposits, maintenance, backup, and the legacy import and export.

**What changed for you**

- **Signing in.** Open URRS from the IMIS portal. There is no separate username or password, and no password change here.
- **Roles.** Three roles: **Collecting Officer** (issues receipts and reads the reports of their own office), **Regional Viewer** (reads every office, changes nothing) and **Administrator** (everything, across all offices). IMIS decides who has which.
- **Users.** The user list and the user export and import are gone. People come from IMIS. Receipts keep the username of whoever issued them.
- **Print forms** (the official receipt, DCAR, collection reports, cash book, fund remittance, RAAF) are the same as before.
- **Transfer Codes & Fees** now carries the extra fee options too (legal research, photo capture, multiple copies), which the old export left out.
- **Backups** run on the schedule you set while the Windows scheduled task for URRS is on.

**What is not carried over:** the old web service for other programs (`/api`), and the old Google Drive backup upload.

---

### One URRS for every office

URRS now issues receipts for all the CSC field and satellite offices, and for HRD, MSD and ESD, which have their own cashiers.

- **Each office is separate.** OR numbers, ranges, signatories, deposits, remarks and reports belong to one office. A collecting officer sees only their own office; Regional Viewers and Administrators see all of them.
- **Collecting Officers page.** Roles and office reassignments are managed from URRS and kept in step with IMIS. Administrators are never flagged for office checks.
- **Issue OR is a window** over the receipts list, and the account code now shows once a fund is chosen.
- **Search-as-you-type lists** for fund, account code, collecting officer, bank, participant names and the main fund and officer pickers.
- **Alternate Cashier** role: a colleague designated to issue while the collecting officer is away. They are never named as the collecting officer; signatories now have a **Bonded** flag that decides who can be.
- **Administrators can issue for another office** (or a **Test office**, whose receipts stay out of the all-offices lists), recorded in the Audit Log as issued by them for that office.
- **Administrators save for one office at a time.** A DCAR, RAAF details, a deposit, a remark or a Data Sync import goes to the office chosen at the top of the page, and is refused while all offices are shown. Before, it could change another office's records. Regional Viewers can no longer save a DCAR or RAAF details.
- **Editing a receipt is checked like issuing one.** A changed OR number must be in one of the office's ranges, and an amount with no account code is refused instead of left out. No receipt can be dated after today.
- **The Audit Log keeps the whole receipt before and after each edit**, and says what was changed. It also keeps the whole of a deleted receipt. It used to keep only the payor and the old total.
- **A restore first backs up the database as it is**, and does not start if that backup cannot be made. The message names the file, so a wrong restore can be put right.
- **Data Sync checks every receipt before adding it.** One with a wrong date, fund, payment detail or total is refused and listed with the reason, and the rest are still added. Before, it was added as it was, or stopped the whole import.
- **The Audit Log names the office** whose record each entry is about, and can be filtered by it. Entries made before this version show no office.
- **Changing a receipt that is already reported now gives a warning.** If a saved DCAR, deposit or RAAF counts it, URRS names them before you edit, cancel or delete it, and records it in the Audit Log.
- **Legacy System Export is separate for each office.** Export History lists only your own office's exports, and only your office can open or download them. Before, any collecting officer could download another office's package.
- **A receipt is not issued twice when the connection drops.** If no confirmation arrives, URRS says so. Click Issue receipt again on the same form: if the receipt was already saved, URRS opens it instead of making a second one.
- **OR number ranges are checked more strictly.** A range takes digits only, its end cannot come before its start, and its numbers cannot be on another office's receipts. A range whose numbers are on receipts can no longer be deleted. Two offices adding ranges at the same moment cannot take the same numbers.
- **Every receipt and OR number range now belongs to an office.** An administrator with no office chooses one before issuing or adding a range. The OR Number Ranges page shows administrators the office chosen at the top. A legacy import is filed under the office it was uploaded for, even when an administrator of another office runs it.
- **An OR number range needs an ending number, and adding one no longer makes it active.** The range in use goes on issuing until someone activates another. The page shows how many numbers each range has left.
- **Activating a range asks for confirmation with the details**: the office, both ranges and the numbers left in each. Leaving a range that still has numbers needs a reason. A used-up range is refused, and so is a choice made from an out-of-date page.
- **Deleting a receipt of a used-up range needs a bonded officer's approval, with remarks.** An officer who approves their own request is recorded as self-approved. The new **Deleted receipts** page, opened from Official Receipts, keeps every deleted receipt viewable with its reason and remarks.
- **Collections and Deposits compares each office on its own.** With "All offices" shown, offices were added together, so one office's shortage could be hidden by another's over-deposit on the same day. Each office now has its own row, variance and status (page, PDF and CSV). Totals are unchanged.
- **Every office's remarks are shown with "All offices".** Two offices' remarks for the same fund and date used to show as one, in the Daily Collection and in Collections and Deposits (page, PDF and CSV). Each now appears with its office. To add or change a remark, choose the office first.
- **The DCAR and the RAAF are for one office at a time.** With "All offices" shown they ask for an office before opening, so one office's count, remarks or signatories cannot pass for the region's.
- **Reports of a chosen office use that office's signatories.** An administrator used to get their own office's "Prepared by" default, and their own office's names on the RAAF.
- **Each office has its own settings.** The receipt printer, Legacy Cutoff Date, low OR number alert and print confirmation in System Settings now belong to one office; an administrator chooses the office at the top of the page. The present values stay with the first office. Other offices start with **no printer and no cutoff date**, so set these for each. The agency name is still one for all.
- **An export of all offices to the legacy system follows every office's cutoff date.** It must start after the latest one, and is refused while an office with receipts has none.
- **Restoring the database takes two administrators.** One asks, with the file and a reason; another sees what would be lost and approves. Before, one administrator could replace every office's records alone.
- **Nobody can work in URRS while it is being restored**, so nothing is saved halfway. A restore that fails now puts the database back as it was by itself.
- **Receipts made after the backup are not forgotten.** Each office gets a list of the ones to enter again, and their OR numbers are held for them.
- **Receipts listed for all offices name their office.** With "All offices" shown, the Daily Collection, Report of Collection, Official Cash Book and the transactions of the Collection Analysis have an Office column, in the PDFs too. One office's reports are unchanged.
- **The Report of Collection PDF counts all its pages.** When the certification moved to a page of its own, that page had no number and was left out of "Page 1 of …", and the page before it lost its footer.
- **The Collections and Deposits PDF prints the right number of pages.** Some reports said one page more than they had, such as "Page 1 of 4" on a report of 3 pages.
- **Every report names its office**, or says "All offices": on the page, in the PDF, in the CSV exports and in the file name (for example `DCAR_20260701_LFO-I.pdf`). The Collections and Deposits CSV has a new last column, Office.
- Offices cannot be deleted once they have receipts or users, and an office's IMIS code cannot be changed once set. The old "installation office" is gone.

---

## Version 2.42.2

**Released:** November 2026

---

### Legacy Data Import: large imports finish on slower computers

Importing tens of thousands of old receipts could stop after 30 minutes on a slower computer, and the person importing then saw "Your session expired". Nothing was imported, but the history still offered the batch as ready to import.

**Import** now writes the receipts in groups, which is faster, and is no longer stopped while it is still making progress. While it runs, URRS keeps answering in your other tabs, and you stay signed in when it finishes. If an import is stopped anyway, the batch is marked **Failed** with the reason, and nothing is imported. The page of a large batch also opens much faster.

**Undo** of a large import is faster too, and is no longer stopped after 30 minutes. If an undo is stopped anyway, nothing is changed and the attempt is listed as failed, with the reason; **Undo all legacy imports** then goes on with the next batch instead of trying the same one again.

For a large import, the system administrator should first give MySQL more memory: Installation Guide, Part B step 9.

---

## Version 2.42.1

**Released:** November 2026

---

### Detailed Collection Report: the Certification lists only the receipts on the report

The Certification at the end of the **Detailed Collection Report** PDF used to name one range, from the period's lowest OR number to its highest, as if every number in between had been issued. When a period skipped numbers (a cancelled or deleted receipt, or a new OR booklet), that range was wrong.

It now names only the OR numbers of the receipts the report lists, grouped into runs of consecutive numbers, for example "Official Receipt Nos. 11553105 - 11554000 and 11904001 - 11904710". A period with one unbroken run prints exactly as before. A long list continues onto the next page and always stays with the signatures. The report's figures are unchanged.

### Legacy Data Import and Export: a clear message when ZIP files are turned off

On a computer where PHP's zip extension is turned off (a fresh XAMPP's setting), **Legacy Data Import** and **Legacy System Export** now say so, and say how to fix it, instead of failing with a technical error. The upload and the Generate button are greyed out until it is fixed. The Installation Guide has a new step for it (Part B, step 8), and the installer warns when it is off.

---

## Version 2.42.0

**Released:** November 2026

---

### A clearer menu

- Screens that move data into or out of URRS are now together under **Import & Export**: Data Sync, Transfer Codes, Fees & Users (until now "Import / Export Data"), Legacy System Export and Legacy Data Import.
- Reports are grouped into **Daily**, **For a period** and **Analysis**. The Daily Collection Accountability Report is listed as **Accountability (DCAR)**, so it is no longer confused with Daily Collection.
- **Settings** is now **System Settings**. The highlighted entry always matches the page you are on.
- The **Reports** link at the start of each report's breadcrumb now works for everyone who has a report.
- Nothing else changes: the same screens, the same addresses and the same permissions.

---

### Livelier main buttons

- Pointing at **Log In**, at **Issue Official Receipt** on the dashboard or at **Issue New OR** on the Official Receipts list makes the button glow and sends soft rings outward from its edge, one after another. Moving away lets them fade.
- Pressing Tab to reach one of these buttons shows a clear outline, so keyboard users always see where they are.
- On phones and tablets, and on computers set to reduce motion, the rings are not shown.
- Signing in works exactly as before, including Enter to sign in and the button that shows or hides the password. Alt+I still opens Issue Official Receipt.

---

### Jump to the first or last page of receipts

- Below the Official Receipts list, **First** and **Last** now take you straight to the first and the last page, next to the page numbers.
- On the first page **First** and **«** are greyed out; on the last page **»** and **Last** are.
- Your search, fund and dates stay applied on every page. After you type in the search box, the buttons count only the matching receipts.

---

### Today's total opens the day's report

- On the Dashboard, click the **Today** card to open the **Daily Collection Report** for today.
- The card looks the same, and it shows the same figures. It opens the report only for users who have the Daily Collection permission; for everyone else it stays a plain card.

---

### Smoother everyday buttons

- On the maintenance, report, deposit, office, settings, backup and sync pages (and for Filter and Clear on the Official Receipts list, Preview Export, Upload and read, and Show), pointing at a button now fills it with a quick, smooth colour sweep: deeper blue on blue buttons, a soft blue tint on white and outlined ones. Moving away restores the button exactly as it was.
- Reaching a button with Tab shows the same fill and a clear outline. On phones and tablets the fill appears only while you press.
- Green, red, amber and teal buttons, Issue New OR, and the buttons for issuing, editing, cancelling and printing receipts look and behave exactly as before.
- Every button does exactly what it did before.

---

### See every legacy import, and undo one safely

- **Legacy Data Import** now keeps a full history of every import, including refused and failed ones, with filters and an audit trail.
- **Preview undo** shows exactly what an undo would remove and what it would keep, and why, before anything changes. Only receipts that the import added and that nobody changed or used since are removed.
- **Undo all legacy imports** undoes every import batch, one at a time, with real progress; it can be continued or stopped if the page is closed.
- OR number ranges, settings and receipts issued in URRS are never touched. Two new permissions: **Undo a legacy import** and **Undo all legacy imports**.

---

## Version 2.41.0

**Released:** November 2026

---

### Bring your old OR records into URRS

Administrators with the new **Legacy Data Import** permission can now bring the receipts of the old OR system into URRS: **Administration, Legacy Data Import**. Upload a ZIP of the old system's data folder, check the field and fund mapping, and validate. Nothing is imported until you confirm.

- Receipts with a question (for example a total that differs from its lines, or an OR number already in URRS) wait in a review list, and you decide **Import** or **Skip** for each.
- Amounts that had no account code in the old system are imported under **UNCLASSIFIED**.
- Imported receipts appear in reports on their original dates. They cannot be printed, edited, cancelled or deleted, and are never sent back to the old system.
- A recent verified backup is required before importing, and a whole batch can be undone.
- The page tells you what to do next at every step: what is still missing, why, and a button to fix it (including **Set it in System Settings** for the cutoff and **Make a backup now**).
- Every old fund must be given a URRS fund or an explicit **Do not import**, so no receipts are left out by accident.

---

### Legacy Cutoff Date is now in System Settings

The **Legacy Cutoff Date** (the last day your office's old OR system issued receipts of its own) is now set in **System Settings**, so each office has its own date. It was a fixed setting in the program, and every office received the Regional Office's date.

**After updating:** if your office uses the **Legacy System Export**, an administrator must set this date in System Settings (for the Regional Office, 5 May 2026). Until it is set, the export does not run.

---



**Released:** November 2026

---

### Start typing the payor straight away

**Issue Official Receipt** now opens with the cursor in the **Payor** box, so you can type the payor's name without clicking it first. Everything else on the form is filled in as before.

---



**Released:** November 2026

---

### A clearer Issue Official Receipt form

- **Receipt Header** and **Payment Mode** are on the left. **Fund** and **Payor** are at the top right, above the collection lines and the **Total Amount**. **Cancel** and **Issue Receipt** are at the bottom right.
- If you forget something required, such as the payor or a check number, the form now marks it and keeps everything you typed. Before, the form came back empty.
- If a fund's account codes cannot be loaded, a message above the lines offers **Try again**.
- On narrower screens, each line's search box has its own row and the number boxes are labelled.

---

## Version 2.38.0

**Released:** November 2026

---

### Each office has its own funds for new receipts

Administrators can now choose, for each office, which funds its personnel may use when they issue a new Official Receipt, and which one is selected automatically.

- **Office Management** has a new look. Find an office by name and filter by status or fund setup. Open an office to see its funds, its default fund and the users assigned to it.
- Adding or editing an office has two parts: **Office information**, and **Fund configuration**, where you tick the **Active funds** and choose the **Default Fund for OR Issuance** from those funds only.
- In **User Management**, each user can be assigned an **Office for issuing receipts**. Users without one follow the installation office.
- On **Issue Official Receipt**, the Fund list shows only your office's funds, with its default already selected and its account codes ready. You can still choose another of your office's funds.

**Nothing changes until an administrator sets it up.** After the update, every office still uses every fund until its funds are saved. Receipts already issued keep their fund.

---

## Version 2.37.0

**Released:** November 2026

---

### Issue Official Receipt opens with one line ready

**Issue Official Receipt** now opens with one blank line, so you can type the first item straight away. Click **Add Line** (or press **Alt+A**) only when the receipt has more items.

Press **Alt+L** to jump to the first line's search box from anywhere on the form.

A line you added but left completely blank is ignored when you issue the receipt. A line that is only partly filled in (an amount or text without an account code chosen from the list, or an account code without an amount) stops the receipt and is marked so you can complete or remove it. Before, an amount typed without an account code was silently left off the receipt.

On a phone-sized screen, the account code search box now has its own row instead of being squeezed beside the amounts.

---

## Version 2.36.0

**Released:** November 2026

---

### Choose how often the low OR number warning appears

While Official Receipt numbers are running low, the **Low Official Receipt Number Alert** used to appear after every receipt you issued. **System Settings** now has **Low OR Number Alert Frequency**: how many more receipts must be issued before it appears again. It stays at 1 (after every receipt) unless an administrator changes it.

The warning still appears at once when numbers first become low, and again at once for a new OR range. Reloading the page or signing in again no longer repeats a warning you have already acknowledged. The yellow notice on Issue Official Receipt and the dashboard notice still always show. **Official Receipt Numbers Used Up** and **No Active OR Number Range** are never delayed.

Your ICT administrator must import `csc_or_low_or_alert_acks.sql` once for the setting to take effect.

## Version 2.35.0

**Released:** November 2026

---

### Choose whether Print shows the receipt details first

**System Settings** has a new switch, **OR Pre-Print Confirmation**. When it is **On** (as before, and as every installation starts), each Print first shows the **Print OR No. …** window with the receipt's details and a reminder to check the paper form. When it is **Off**, Print opens the receipt's PDF (or sends it to the LX-300) directly.

Turning it off removes only that window. URRS still checks that the receipt it prints is the one on your screen. It still warns before printing a receipt that was printed before, and still records every print in Print History. Only users who can open System Settings can change it, and the change applies to everyone from their next Print.

## Version 2.34.1

**Released:** November 2026

---

### A clear message when XAMPP is too old

URRS needs XAMPP with PHP 8.2 or newer (8.5.12 recommended). On an older XAMPP it now says so, and which version it found, instead of showing a blank "HTTP ERROR 500". The installation and update packages check this before changing anything. If URRS ever does stop with an error, the reason is now written to the system log for your ICT administrator.

## Version 2.34.0

**Released:** November 2026

---

### Printing checks the receipt first, and warns before a reprint

When you print a receipt, URRS now shows its OR number, date, payor and amount first, read fresh from the database, so you can check the receipt and the paper form before anything prints. The PDF always opens in a new tab titled with the OR number.

If the receipt has been printed before, URRS says so, with the date, time and user of the last attempt, and asks before printing it again. Each receipt's page shows its Print History. Receipts issued before this version show "History unknown".

Printing to the LX-300 now reports honestly. If the printer setting is not a shared printer path, URRS says nothing was sent; before, it could report success without printing. If you delete a receipt that was printed, URRS warns you that its number will go to the next receipt.

Your ICT administrator must import `csc_or_or_print_requests.sql` once for the print history and the reprint warning to work.

## Version 2.33.2

**Released:** November 2026

---

### OR numbers from the active range only

New receipts now always take their number from the active OR number range. Numbers freed by deleted receipts are reused only when they belong to that range, so after you activate a new booklet the first receipt gets the booklet's first number. Freed numbers from other booklets are listed on the OR Number Ranges page.

## Version 2.33.1

**Released:** November 2026

---

### Editing a receipt

Editing an Official Receipt no longer shows "The account codes for this fund could not be loaded". The fault also meant that saving an edited receipt could remove its participant names; this no longer happens. If the account codes ever fail to load, URRS now says why and does not let the receipt be saved until the page is reloaded. Your ICT administrator can check whether any earlier edits removed participant names.

## Version 2.33.0

**Released:** November 2026

---

### Training Fund Remittance Report: one line per Picker Label

On the Training page of the Fund Remittance Report, fees that share the same Picker Label (the Short Description in Preset Fee Maintenance) now appear as one line, with their totals and participants added together. To combine two fees on the report, give them the same Picker Label. Totals and the grand total are unchanged.

## Version 2.32.1

**Released:** November 2026

---

### OR range activations in the Audit Log

Activating an OR number range is now recorded in the Audit Log. Each entry shows who activated the range, which range it replaced, and the next OR number. Search the Audit Log for "activated" or for the range number to find it.

## Version 2.32.0

**Released:** November 2026

---

### Clearer messages and confirmations

URRS no longer uses the browser's grey pop-up boxes. Confirmations now open in a URRS window that explains what will happen and shows the details, such as the OR range numbers or the backup file name. Nothing happens until you choose the action's button, and Cancel or Esc always cancels. Error messages stay on screen until you close them and are written in plain words. Activating an OR range now reports exactly which range was activated, or why it was not.

## Version 2.31.1

**Released:** November 2026

---

### Warning when OR numbers run low

The **Low OR Number Alert Threshold** in System Settings now works. When the OR numbers left reach that number or fewer, Issue Official Receipt shows a **Low Official Receipt Number Alert** with how many remain. Arrange the next booklet with your administrator. If the numbers run out, the warning turns red and receipts cannot be numbered until a new range is activated. The dashboard shows the same warning.

## Version 2.31.0

**Released:** November 2026

---

### Daily backups

You can now have URRS make a backup every day at a time you choose. On the Automated Backups page, under Settings, tick **Also make a daily backup** and set the time. Your ICT administrator needs to apply a small database update and re-run the task installer first.

## Version 2.30.2

**Released:** November 2026

---

### Creating a backup yourself

**Create full backup now** on the Automated Backups page now opens a proper window. It shows the backup while it runs, then tells you the file name, size and whether it passed its checks. A Google Drive problem is shown separately, because your local backup is still safe. Other users can keep working during a backup.

## Version 2.30.1

**Released:** November 2026

---

### Backup folder safety

A security update to the backup folder picker. Network paths such as `\\server\share` can no longer be typed in. Local and USB drives work as before.

## Version 2.30.0

**Released:** November 2026

---

### Choose the backup folder yourself

On the Automated Backups page, press **Change…** beside **Backup folder**. You can browse the server's drives and folders, create a new folder, or type a path, then press **Use this folder**. URRS checks the folder first and tells you if it cannot be used. Backups already made stay where they are and can still be downloaded.

## Version 2.29.2

**Released:** November 2026

---

### Backups on newer database versions

Full backups could fail verification with "The file does not begin like a database dump" on servers with a recent MariaDB. This is fixed. If you saw this alert, press **Create full backup now** again after updating.

## Version 2.29.1

**Released:** November 2026

---

### Backup configuration test

A security fix to **Test configuration** on the Automated Backups page. Nothing changes in how you use it.

## Version 2.29.0

**Released:** November 2026

---

### Automatic backups

URRS can now back up the whole database by itself at the end of every reporting period and every month, even if nobody is signed in. Your ICT administrator needs to set up the scheduled task once before this starts.

- Open **Administration, Backup and Restore, Automated Backups** to see the last backup, what is due next, and the full history.
- Each backup is test-restored into a temporary database before it is kept. **Restore tested** in the history means this was done.
- Files are named for their cutoff date, for example `Full-SQL-Backup-as-of-Nov-20-2026.sql`.
- Press **Create full backup now** whenever you need one.
- If a backup fails or is missed, an alert appears on the dashboard of users who manage backups.
- Optional: backups can also be copied to Google Drive once it has been set up.

**Please note:** the old **Download Full Backup** button only ever saved 11 of the 27 tables. It is now called **Download Core Tables**. For a complete backup, use Automated Backups.

## Version 2.28.3

**Released:** November 2026

---

### Sidebar and wide reports

The header and sidebar already stay in place while you scroll. This release fixes what went wrong around them:

- On a narrow window or a phone, part of some wide reports and tables was cut off with no way to reach it. A wide table now scrolls sideways inside its own box.
- On a short screen, the menu entry for the page you are on could be hidden. It now comes into view when the page opens.
- With the sidebar collapsed, pages inside a menu group opened with that group's menu sitting over your work. They now open with it closed.
- With the sidebar collapsed on a short screen, the icons can now be scrolled, and menus stay fully on the screen.

## Version 2.28.2

**Released:** November 2026

---

### "Page not found" screen

The "Page not found" screen now looks like the rest of URRS and displays properly when the office has no internet. It also fits a phone screen. Before, it depended on an outside website for its styling, and appeared unstyled without internet.

## Version 2.28.1

**Released:** November 2026

---

### New browser tab icon

URRS now shows the Civil Service Commission logo in the browser tab, in bookmarks and on shortcuts. At tab size it shows the swoosh and "CSC" only, because the lettering would be too small to read; larger shortcuts show the full logo. If a browser still shows the old icon, close and reopen it.

## Version 2.28.0

**Released:** November 2026

---

### Collection Analysis: the service list matches the period

The **Service / Collection** list now shows only the services actually collected for the dates you choose, instead of everything ever recorded. If only CSE-PPT Professional and Subprofessional were collected on November 3–4, those are the only two listed, beside All services.

- Change a date and the list updates straight away. Press **Analyze** to update the figures; until you do, the line above the figures says which period they still show. The quick date buttons, Fund and Payment mode still apply at once.
- If the service you chose is still available, it stays selected. If not, the list goes back to All services, a note tells you, and the figures update.
- A period with no collections shows only All services and says so.
- If the From date is later than the To date, you get a message and nothing runs until you correct it.
- Pressing Analyze or a quick date button while the page is still calculating now works; it used to be ignored.

No figure, total or receipt has changed.

## Version 2.27.5

**Released:** October 2026

---

### Report column headings

Long column headings now wrap onto a second line inside their own column. Before, a heading such as "Account Code" or a fund name held its column wider than the report intended, and on a smaller screen it pushed the table past the edge of the page. This affected the Detailed Collection, Summary, Official Cash Book, Collections & Deposits and the other reports.

- On screen, a heading wraps only when its column is too narrow for it. Short headings stay on one line, and dates and amounts never break.
- When a report is printed from the browser, the heading row repeats at the top of every page.
- In the PDFs, a long fund name wraps inside its column instead of running into the next one. The heading row of the Fund Remittance PDF is slightly taller, so its two-line headings are no longer cut off at the top.

No wording, figure or total has changed.

## Version 2.27.4

**Released:** October 2026

---

### Prepared for newer PHP versions

Behind-the-scenes maintenance so URRS keeps working when the server's PHP is upgraded to version 8.3, 8.4 or 8.5. Nothing changes on screen, in printouts, or in exported files.

## Version 2.27.3

**Released:** October 2026

---

### Editing an Official Receipt

If you change the fund while a receipt is still opening for editing, the form now starts cleanly for the new fund instead of showing the receipt's old lines underneath. The account-code box on the edit screen also stops waiting forever when a fund's codes cannot be loaded; it says "No matching codes" instead.

## Version 2.27.2

**Released:** October 2026

---

### Account codes on the Official Receipt form

Typing an account code straight after choosing the fund now shows the matching codes at once, instead of only on the next key you press. Nothing else on the form changes.

## Version 2.27.1

**Released:** October 2026

---

### Faster screens

The system now loads less on every screen, so pages, including the Official Receipt form, appear sooner. The Official Receipts list and its search respond in about half the time they did.

Nothing else changes: receipts, numbering, fees, reports and printing work exactly as before, and the screens look the same.

## Version 2.27.0

**Released:** October 2026

---

### The top bar and the menu now stay in place

When you scroll a page, **only the page moves**. The top bar (menu button, office, receipt search and your account) and the menu on the left stay where they are, so they are always within reach, however long the page.

The menu is joined to the top bar again instead of floating as a separate card, and the URRS logo now sits at the left of the top bar. The version line is at the end of each page. If the menu is taller than your screen, it scrolls on its own while its collapse button stays at the bottom.

On a phone, the menu still slides in from the menu button.

Printing works as before: a printed page includes the whole page, not just what is on the screen.

## Version 2.26.2

**Released:** October 2026

---

### Fee descriptions on the Official Receipt

Short descriptions such as **CSE-PR EVALUATION FEE** and **CSE-PR PROCESSING FEE** now print on one line in the Official Receipt PDF instead of breaking off the word "FEE". The description may now use a little of the unused Account Code column. Long descriptions still wrap, line breaks you type with Alt+Enter are kept, and nothing else on the receipt moves.

Receipts printed directly on the **LX-300** are unchanged, because that printout uses the Account Code column.

## Version 2.26.1

**Released:** October 2026

---

### Safer CSV exports

When a Collections and Deposits remark begins with `=`, `+`, `-` or `@`, Excel could treat it as a formula the moment someone opened the exported file. The export (and the data-transfer file) now marks such text as plain text. In the spreadsheet you will see a single apostrophe in front of that remark; nothing else in the file changes, and amounts stay numbers.

Remarks themselves are stored exactly as you typed them, and importing a data-transfer file restores them exactly.

## Version 2.26.0

**Released:** October 2026

---

### Remarks without a deposit

In Collections and Deposits you can now write a Remark for any collection date **even when no deposit was made**, for example "No deposit today. Deposit on the next banking day." You no longer have to record a deposit just to explain one.

- Every row has a **Remarks** button, and the **Remarks** button at the top of the page lets you write one for a date that has no collections at all (an office-closed day, for instance).
- The Remarks form asks only for the remark. It does not record a deposit and it does not change any collection, deposit or balance figure.
- You can change a remark later, or clear it.

### The Daily Collection Report now prints them

The remarks you write in Collections and Deposits appear in a **Remarks** section of the **Daily Collection Report**, in both **Print Preview** and **Download PDF**. Long remarks wrap onto several lines, line breaks are kept, and the section is left out when there is nothing to say. The report's own remark now prints in Print Preview too; it used to appear only in the PDF.

### Two problems fixed along the way

- **The Daily Collection Report PDF could not be created** for any date that had collections. It works again.
- Remarks containing **&** or **"** used to appear as `&amp;` and `&quot;` in the reports, and text after a **<** was lost. They now appear as typed.

### One step for the administrator

Run the database update `csc_or_collection_remarks.sql` once. Until it is run, everything works as before and the Remarks form says what is missing.

## Version 2.25.1

**Released:** October 2026

---

### The menu and the top bar are now separate

The menu on the left used to start right at the top of the window and run into the top bar, because both were the same navy and met at the corner. The top bar now runs the full width of the window on its own, and the menu sits underneath it with a small gap, the same gap it keeps from the bottom bar.

Nothing inside the top bar moved: the menu button, the office name, the search box and your account menu are where they were.

**On shorter screens**, which includes most laptops, the menu is spaced a little more tightly so that every section and the collapse button still fit without scrolling. Nothing was removed.

**On a phone**, the ✕ button in the menu now closes it. Before, the CSC RO VIII label sat on top of the button, so tapping it opened the Dashboard instead of closing the menu.

Printed reports and generated PDFs are unaffected.

## Version 2.25.0

**Released:** October 2026

---

### A navy frame

The screens now share the deep CSC navy of the login page. The menu on the left is navy with the white CSC logo, a navy band runs behind the top bar, and a matching rounded navy band closes the page at the bottom, with a little space between it and your content. The area where your work sits is a plain, calm grey, so the figures and tables stand out.

Everything is exactly where it was. The only thing that moved is the footer line (the system name, version and year), which now lives in the bottom band.

**On a phone**, the menu slides in over the page as before. It is now navy as well, and two things that were wrong are fixed: the items and headings were centred instead of left-aligned, and the ✕ button covered part of the CSC RO VIII label.

**When you narrow the menu to icons**, the pop-out submenus (Reports, Maintenance and so on) now open properly beside it. They were not meant to be clipped by the menu, but a fault in the previous version could have done exactly that.

Printed reports and generated PDFs are unaffected.

## Version 2.24.1

**Released:** October 2026

---

### A CSC navy login screen

The left-hand side of the login screen is now a deep CSC navy gradient instead of a pale tint, with the white CSC logo on it. The log-in box itself is unchanged — same fields, same buttons, same white background.

Nothing about signing in has changed.

## Version 2.24.0

**Released:** September 2026

---

### The menu now floats

The navigation menu sits as its own rounded panel with space around it, instead of filling the left edge of the window. Everything in it is exactly where it was — same sections, same order, same items.

**You can narrow it.** The menu button at the top left switches between the full menu and a slim strip of icons, which gives wide reports and tables more room. Hold the pointer over an icon and it tells you what it is. **URRS remembers your choice** for next time, on that computer.

**On a phone or small tablet**, the menu now slides in over the page when you tap the menu button, and you close it with the ✕ or by tapping the dimmed area beside it. Before, it took up space permanently.

**If the menu is longer than your screen**, it now scrolls on its own — so the button at the bottom that narrows it is always reachable.

Nothing about permissions changed: you still see only the modules your account may open.

## Version 2.23.1

**Released:** September 2026

---

### A keyboard shortcut for issuing a receipt

On the Dashboard, press **Alt + I** to open Issue Official Receipt without reaching for the mouse. It works whether or not Caps Lock is on. The same shortcut already worked on the Official Receipts list and still does.

Rest the pointer on the button and it tells you the shortcut. It will not fire while you are typing in a search box or any other field.

If your account cannot issue receipts, the Dashboard button is a report instead and the shortcut does not apply.

## Version 2.23.0

**Released:** September 2026

---

### The login screen has been redesigned

It keeps the same shape you are used to — the system described on the left, the log-in box on the right — restyled to match the rest of URRS. The fields are rounded, each one now has a label above it, and the background is the same soft tint the application uses instead of a photograph.

**Nothing about logging in has changed.** Same username and password, same box, the cursor still starts in the username field, and if you mistype your password the username you typed is kept so you only retype the password. Your password manager will still recognise the fields.

### It should open a little faster

Two files the page was downloading and never using have been removed, along with the background photograph — 186 KB that served no purpose. It now shares the same stylesheet and font as the rest of URRS, which adds 110 KB but is already stored by your browser from normal use. Net effect: a slightly lighter page, most noticeable on the first log-in of the day.

## Version 2.22.0

**Released:** September 2026

---

### A new look

URRS has been restyled again, this time after the **Peoplo** dashboard design. The change is to appearance only — every figure, report, permission and calculation is exactly as before.

What you will notice:

- A soft **tinted background** behind the pages, instead of flat grey.
- The **sidebar** is now a white panel that floats on it, and the screen you are in is marked with a lavender pill, heavier text, a coloured icon and a bar at its edge.
- **Rounded buttons and fields** throughout, and softer, rounder cards.
- At the top of the sidebar, the **CSC logo** now appears beside **URRS**, with **© CSC RO VIII** underneath. The version number moved off that line — it is still at the bottom of every page, and hovering the logo shows it too.
- Pop-up dialogs open on a gently blurred background. As before, **clicking outside a dialog will not close it** — use Cancel or the ✕.
- On the Dashboard, all four figure cards are white. **Move the pointer over one and it turns blue**, so you can see at a glance which card you are about to open. Moving away returns it to white.

### A new typeface on screen

The screens now use **Geist**, the typeface the design was drawn in. It is installed with URRS, so nothing needs to be set up on each computer — and if a machine cannot load it for any reason, everything falls back to **Arial** and looks exactly as it did before.

**Printed reports and generated PDFs still use Arial**, on purpose: they are filed documents and their appearance is unchanged.

### Easier to read than the design it came from

The design we based this on was drawn for large display figures. Three of its colours were too faint for the small text and peso amounts URRS actually shows — grey captions, white text on the lighter blue, and white text over the pale blue-green in the header card. All three were darkened until they meet the accessibility standard, while keeping the look. Every piece of coloured text in the system is now checked automatically against that standard whenever the tests run.

Nothing needs to be installed or run. If a screen looks half-styled right after the upgrade, refresh once with Ctrl+F5.

## Version 2.21.0

**Released:** September 2026

---

### URRS has been redesigned

Every screen now shares one appearance. Cards, buttons, tables, form fields and dialogs look and behave the same wherever you are, instead of drifting from module to module.

The **sidebar** is now light, with the module you are in marked by a blue highlight, heavier text and a bar at its edge — clear at a glance, and not by colour alone.

The **dashboard** figures sit in tiles with an icon, a label and the amount in large type, with a chip showing whether deposits are balanced, over or under.

The rest of the dashboard was finished to match:

- **Shortcuts** are now small tiles with an icon, two to a row, so all of them are visible without scrolling.
- **Collections by fund** and **by payment mode** now show each line's **share** of the period — the percentage and a short bar — so you can see the split without doing the arithmetic.
- **Recent receipts** show the fund as a small tag, red if the receipt was cancelled.
- The **collection trend** chart has a **Collections / Receipts** switch, so you can look at the same period by amount or by how many receipts were issued.

### The bar across the top

Every page now shows, at the top: the **office** you are working in, a **search box** for receipts (if you issue or view them), and your **account menu** — your name, Change Password and Logout. Typing in the search box and pressing Enter takes you to Official Receipts with that search already applied.

### Screens that were tidied up

- **Official Receipts.** Each filter now has a label above it, so the two date boxes say which is the start of the range and which is the end. Receipts with several fees no longer make the row four lines tall — the description shows two lines, and hovering it shows the rest. The count above the table now follows what you have filtered to instead of always showing the total. When nothing matches, the page tells you what to change.
- **Reports.** The nine reports were each a different colour for no reason. They are now one consistent set of cards with an icon each, and the whole card is clickable.
- **Issue Official Receipt.** Field labels sit above their boxes instead of beside them, so long ones like "Collecting Officer" are no longer squeezed onto three lines.
- **Report filters.** Every report's From / To / Fund bar is now the same shape and size.
- **Dialogs.** A dialog that deletes something still looks different from one that saves something, but the heavy coloured bars are gone.

### Easier to read

Small grey text — field labels, descriptions, the line under a heading — was too light against white to meet the accessibility standard. It has been darkened throughout. Table headings also pick up the new look, which they were not doing before.

Text is slightly larger and better spaced for long working sessions. **Arial remains the system font.**

### Small touches

Cards lift slightly under the pointer, panels arrive in one quick pass rather than snapping in, and the figures count up when a screen opens. If your computer is set to reduce motion, all of that is skipped and the numbers appear immediately.

### Nothing about your work changed

Figures, reports, permissions, receipt numbering and every calculation are exactly as before. **Printed reports and generated PDFs are unaffected** — they are produced separately from the screen design. The **login page is unchanged**.

Nothing needs to be installed or run. If a screen looks half-styled right after the upgrade, refresh once with Ctrl+F5.


## Version 2.20.0

**Released:** September 2026

---

### A dashboard that tells you where things stand

Signing in now opens a page built around your work rather than a fixed set of tiles.

**At the top** — your name, the office, and the **reporting period you are working in** (the 21st-to-20th period the rest of URRS uses; the old dashboard counted the calendar month). Beside it, the one button you are most likely to need: **Issue Official Receipt** if you issue receipts, otherwise your first available report.

**The figures** cover the current reporting period: collections and the average per receipt, receipts issued with cancellations counted separately, today's collections, and — if you use the deposits module — deposits with any over- or under-deposit stated plainly. Each card links to the module behind it.

**Below that** — a collection trend chart for the period, collections by fund and by payment mode, your most recent receipts, and up to eight shortcuts to the modules you are allowed to open.

### Notices that mean something

The dashboard tells you only what the records actually say:

- **No active OR number range** — receipts cannot be issued until one is activated.
- **Fewer than 100 receipt numbers left** in the active range, with the number remaining.
- **A deposit difference** for the period, described as an over-deposit or an under-deposit.

Each notice is labelled in words as well as colour, and appears only for staff who can act on it.

### You see what you are allowed to see

The dashboard is assembled from your permissions. Collection figures appear only for accounts with receipt-issuing, reporting or deposit permissions; the administration panel only for administrators. Shortcuts to modules you cannot open are not shown.

### Quicker to open

The page shows your figures immediately, then fills in the chart, the breakdown tables and the recent receipts. If one of those panels cannot load, it says so in place with a **Retry** button and the rest of the page keeps working.

Nothing needs to be installed or run for this update.


## Version 2.19.0

**Released:** September 2026

---

### Collection Analysis now answers your questions directly

Reports → Collection Analysis has been rebuilt. Choose a period, optionally a service or fund, and the page shows at once:

- **Total collections** for the period
- **Requests** — how many official receipts were issued
- **Copies requested** — how many copies those receipts cover
- **Average per request**

**Requests and copies are not the same number.** For example, 35 requests for authentication covered 100 copies. You no longer have to count receipts by hand to find either figure.

Below the figures you get a **collection trend** chart (switchable between collections, requests and copies), a **services table** showing requests, copies and collections side by side, and breakdowns **by fund** and **by payment mode**.

### Quicker to use

- Date shortcuts: Today, This Week, This Month, Current Reporting Period and Previous Reporting Period.
- Changing the service or fund updates the page immediately — no reloading.
- **Show transactions** lists the receipts behind the figures, 50 at a time.
- **Export** gives you the same figures as a spreadsheet, and **Print** produces a clean printout.

### Honest about what the data can support

The system does not record a "number of copies" field, so copies are worked out from each account code's unit fee. Where a fee varies per event (some training courses), the page says **not determinable** instead of guessing, and tells you how many lines that affects. The peso amounts are always complete.

The page also compares the period with the one before it and states the difference as an amount and a percentage. It does not offer opinions about whether collections are "good".

Nothing needs to be installed or run for this update.


## Version 2.18.1

**Released:** September 2026

---

### Fixed: explanation text running off the edge of the report

In version 2.18.0 the short explanation printed under each fund's totals ran past the right-hand border of the report and was cut off at the edge of the page.

It now sits in its own full-width row beneath the totals and wraps onto a second line when it does not fit, so the whole sentence is readable and stays inside the border. Everything below it — the REMARKS section and the Prepared by / Reviewed and Approved by lines — moves down accordingly instead of being overlapped.

No figures changed. Simply replace the files; nothing needs to be run.

---

## Version 2.18.0

**Released:** September 2026

---

### The Collections and Deposits report now shows each day on its own

The column that used to be called **Running Balance** is now **Daily Deposit Variance**, and it answers one question about one date: was that day's deposit short, over, or exactly right?

- **+700.00** means the deposit was 700.00 **more** than that day's collections (over-deposit).
- **-250.00** means the deposit was 250.00 **less** than that day's collections (under-deposit).
- **0.00** means they matched.

Before, one day's difference was carried forward and shown again on every later day, so days that actually balanced still displayed a difference, and an over-deposit was shown with a minus sign. That is fixed: the difference stays on the day it happened.

The period total at the foot of each fund is now **Overall Deposit Variance** (total deposits minus total collections), using the same plus and minus meaning. The daily figures always add up to it, and the report checks this for you.

### A REMARKS section you can hand to COA

Under the table, before the signatures, the report now explains each date that needs explaining:

> 1. 08/25/2026 - Over-deposit of PHP 700.00. Amount deposited was PHP 1,060.00 against total collections of PHP 360.00.

Days that balanced are not listed. If every day balanced, the section says so, so it is clear the check was made.

**To record why a difference happened,** open Collections and Deposits, edit the deposit, and type the reason in the Remarks field. It then appears in the report as the explanation. The report never guesses a reason on its own.

### Also in this version

- A deposit entered for a date with no collections used to be left out of the report altogether. It now appears as an over-deposit.
- The CSV export was showing blank Balance, Status and Over/Under columns. It now exports Fund, Daily Deposit Variance, Status and any Explanation, with a subtotal per fund.
- The Collections and Deposits screen shows the same single variance column as the report.

Nothing needs to be installed or run for this update beyond the usual file replacement.
---

## Version 2.17.0

**Released:** September 2026

---

### Legacy System Export has moved to Maintenance

Find it at **Maintenance → Legacy System Export**, just below Import / Export Data. Anyone who could use it before keeps access after the upgrade, but must **log out and log back in** once. Administrators now grant it in the **Maintenance** section of User Management.

### Step-by-step guidance on the screen

The page now explains what the export does and what never to do with the files, lists what to check before you begin, and shows a 10-step guide next to the form. The guide highlights where you are and has "More detail" under each step. The same steps are in the User Manual.

### Fewer ways for an export to go wrong

- **Preview first, then generate.** Previewing never creates files. If a receipt changes after you preview, URRS asks you to preview again.
- **URRS and the export are compared side by side**, and every line must say MATCH.
- **Shortened values are shown before you generate.** If an OR number, fund number or account code would not fit, the export is stopped. Other shortened values must be accepted with a tick box.
- **Exporting the same period again** is allowed for corrections, but URRS tells you which earlier export it repeats and asks you to confirm.
- **The files are checked after they are made.** If anything in them is not exactly right, no download is produced.

### Export IDs and a result page

Each export gets an ID such as **EXP-20260914-0001**. After generating you see **EXPORT COMPLETE** with a **Download Legacy Export** button, and you can download it again from the history for 30 days. If something fails, quote the Export ID to your system administrator.

---

## Version 2.16.2

**Released:** September 2026

---

### Importing the same receipts twice is now stopped

Before adding anything to the legacy system, `APPEND.PRG` now checks whether any receipt in the package is already there. If even one OR number is found, **nothing is added**. A message tells you how many were found, and the numbers are saved in `URRS_IMPORT\DUPLICATES.TXT`.

This protects the COA totals in three cases: a package is imported twice, two export periods overlap, or a receipt was also entered directly in the old system.

The script also stops without changing anything if it's run from the wrong folder, if the receipt system is still open on another PC, or if the package doesn't match the legacy tables.

This version also fixes a problem that would probably have made the first import fail with the message "Structural .CDX file is not found".

**Before relying on it:** these checks haven't been run in Visual FoxPro yet. When you rehearse the import on a copy of the legacy data, run the same package a second time and confirm it's refused.

---

## Version 2.16.1

**Released:** September 2026

---

### Legacy System Export can now be switched on for staff

Version 2.16.0 gave no way to grant access to the new Legacy System Export, so nobody could see it. An administrator can now open **User Management**, edit a user, and tick **Legacy System Export** in the Reports section.

Once it is ticked, that user must **log out and log back in** before Reports → Legacy System Export appears.

---

## Version 2.16.0

**Released:** September 2026

---

### Send issued receipts to the legacy system for COA reports

The Commission on Audit asks for reports produced by the old receipting system. Until now there was no way to get receipts issued in URRS into it.

Go to **Reports → Legacy System Export**. Choose a period, press Preview, and you will see exactly what would be sent:

```
Period               July 21, 2026 – August 19, 2026
ORREC records        51
ORDET records        79
URRS source total    ₱95,593.50
DBF export total     ₱95,593.50
ORDET detail total   ₱95,593.50
Difference           ₱0.00
Reconciliation       PASSED
```

If the three totals agree and every check passes, the **Export to Legacy System** button becomes available and produces a ZIP. If anything is wrong, the button stays disabled and the problems are listed with the OR numbers concerned. The system will not let you download a package whose figures do not tie out to URRS.

### Importing the package

**Back up the legacy database first.** The package *adds* receipts to the legacy tables — it does not replace them, and the old system still holds its own receipts from before URRS. Never copy `ORREC.DBF` or `ORDET.DBF` straight over the legacy files.

Inside the ZIP is a folder called `URRS_IMPORT` and a `READ-ME-FIRST.txt` repeating these steps. Make sure nobody is using the legacy system while you do them.

1. Back up the entire legacy data directory, and **keep** the backup.
2. Copy the whole `URRS_IMPORT` folder into it.
3. Open **Visual FoxPro 9** (not the receipt system). In its Command window type `CD` followed by the legacy data folder, then `DO URRS_IMPORT\APPEND.PRG`. If any receipt in the package is already in the legacy system, nothing is added and the OR numbers are listed in `URRS_IMPORT\DUPLICATES.TXT`.
4. Open the receipt system and choose **Reindex all Data Files**.
5. Generate the COA reports and check the totals against `EXPECTED-TOTALS.txt`.
6. Move the `URRS_IMPORT` folder out of the data directory so the same receipts can't be added a second time.

If the totals do not match, restore your backup and report it before trying again.

**About step 4.** Reindex all Data Files also permanently removes records that were deleted in the old system. They don't appear on its reports, but after this step the backup from step 1 is the only place they still exist.

### Periods you cannot export

Receipts dated **on or before 5 May 2026 cannot be exported.** The two systems were both in use between 1 April and 5 May 2026, and 58 receipts were recorded in each. Because the package adds records rather than replacing them, exporting that period would enter those receipts a second time and double the COA totals. The export refuses those dates rather than risk it.

### Things you may see

**"N values will be shortened."** Some fields in the old system are smaller than in URRS — a receipt line description holds 120 characters here but only 50 there. Anything too long is shortened, and every instance is listed with the original text, what will be stored, and how many characters are lost. Nothing is shortened without telling you.

**"Already exported previously."** Those OR numbers went out in an earlier export. You can still proceed — a corrected re-issue sometimes needs it — but doing so will create duplicates in the legacy system.

**LDDAP and EFT receipts appear as cheques.** The old system has no LDDAP or EFT payment type. The reference number and date are kept, but the payment mode reads as Check.

### Who can use it

A new permission controls access. In **User Management**, edit the user and tick **Legacy System Export** in the Reports section, then have that user log out and back in. Without it the menu entry does not appear and the export cannot be run.

### Legacy compatibility test result

**PASSED** on 14 September 2026, on a copy of the legacy system rather than the live one. The receipt system opened the added records without errors and rebuilt its indexes. It found the new receipts by OR number, and its report for 21 July – 19 August 2026 totalled **₱95,593.50**, the same as URRS. Existing receipts were unaffected.

Step 3, the Visual FoxPro 9 step, wasn't part of that test. Watch it closely the first time, and rehearse it on a copy of the data before using it on the live system. Details are in `docs/LEGACY_EXPORT_REPORT.md` §12.

---

## Version 2.15.3

**Released:** August 2026

---

### Copy counts no longer split rows on the Summary Report of Collection

When a clearance or certification fee is issued, the receipt line records how many copies were paid for — "(1 copy)", "(3 copies)", and so on. On the Summary Report that was producing a separate row for every different copy count.

They are now combined. Instead of:

```
613-02   PPT EXAMINATION FEE (1 copy)      100.00
613-02   PPT EXAMINATION FEE (2 copies)    200.00
613-02   PPT EXAMINATION FEE (3 copies)    300.00
```

you will see:

```
613-02   PPT EXAMINATION FEE               600.00
```

**Your totals do not change.** The same money, on fewer lines.

### What has not changed

**The receipt is untouched.** An OR still prints "(3 copies)" exactly as before, and the stored record still holds it. Nothing has been rewritten.

**The Official Cash Book still shows the copy count.** It lists every receipt line separately, where knowing the number of copies is useful. The Summary Report adds those lines up, and there the copy count only gets in the way.

**Only this report changed.** Daily Collection, Detailed Collection, Collection Analysis and both remittance reports behave exactly as before.

### Descriptions that legitimately mention copies

A description is only shortened when it *ends* with a count in brackets. Text such as "Copy of Certificate Fee" or "Certified True Copy Fee" is left exactly as written.

### Rows that should stay separate, do

Two different account codes never merge, however similar their descriptions. And if one account code was collected under two genuinely different descriptions, those still appear as two rows — only the copy count is disregarded.

---

## Version 2.15.2

**Released:** August 2026

---

### Account Description now shows what was written on the receipt

Both the **Summary Report of Collection** and the **Official Cash Book** now show, under Account Description, the description recorded on the receipt line — the same text your cashier sees when issuing the OR. Where a line carries no description of its own, the account code's description is shown instead.

**The Official Cash Book looks exactly as it did before v2.15.1.** If you installed that version, this restores it.

### What changes on the Summary Report

Because the description comes from the receipt line, and different receipts under the same account code can be described differently, the Summary Report now shows **one row per description**.

For example, if account code 628-06 was collected three times — twice as "CORRECT. PERSONAL INFO RECORD" and once as "CORRECTION OF BIRTHDATE" — you will now see:

```
628-06   CORRECT. PERSONAL INFO RECORD    1,500.00
628-06   CORRECTION OF BIRTHDATE            750.00
```

rather than a single line of ₱2,250. Every amount sits under the wording it was actually collected with.

**Your fund totals and grand total do not change.** The same money is shown across more lines. Expect the report to be longer than before for codes used with varied descriptions.

### A printing fix

If a cashier entered a description across more than one line (using Alt+Enter), a stray character could appear in that spot on the printed Cash Book. Descriptions are now shown as a single line on both reports, so this no longer happens.

### Unchanged

A receipt keeps the description it was issued with. Classification — Category and Subcategory — is a separate matter and is untouched; account code 681 remains classified as before.

---

## Version 2.15.1

**Released:** August 2026

---

### Account Description now matches between the Summary Report and the Cash Book

The **Summary Report of Collection** and the **Official Cash Book** both have a column headed Account Description, and they were filling it from two different places:

- The Cash Book showed the description the cashier typed on the receipt line.
- The Summary Report showed the account code's own description.

Wherever a cashier had typed something on the line, the two reports disagreed.

Both now show the **account code's description** — the same text, from the same place, in the report on screen and in the PDF.

### What you will notice on the Cash Book

Its Account Description column now shows the account code's description first. Anything the cashier typed on that line still appears, just underneath it (or after a dash on the printed copy), and only when it adds something the account description does not already say.

**No amount, total or date range has changed.** The same information is on the page; the column heading is now accurate.

If you file the Cash Book with COA, print one for a past period and compare it with your filed copy before you roll this out, so nobody is surprised by the layout.

### Why the account code's description is the right one

An account description belongs to the account code. Every collection under one code should read the same, whoever paid and whatever was typed that day — otherwise the same code appears under several different names across a report, and the Summary Report, which adds up all collections per code, has no single description to show for the group.

### What has not changed

A receipt keeps the description it was issued with. If an administrator renames an account code today, receipts issued before the change still show the old description on both reports — as they always did.

Classification (Category and Subcategory) is a separate matter and is untouched. Account code 681 still shows its own description, not "Others/Miscellaneous", and remains classified as before.

---

## Version 2.15.0

**Released:** August 2026

---

### You can now set an Account Code's classification directly

Until now the Category and Subcategory could only be set while editing a **Preset Fee**. Codes without a preset fee could not be classified at all without help — which is why account code 681's collections were printing under UNCLASSIFIED.

Go to **Maintenance → Account Codes**, add or edit a code, and choose its Category and Subcategory. The Subcategory list shows only the subcategories belonging to the Category you picked, so a wrong combination cannot be chosen. A Category with no subcategories shows **N/A**.

The list now has a Classification column, so you can see at a glance which codes still need attention.

**This is the same classification as in Preset Fee Maintenance** — not a second one. Change it in either place and every report follows.

Only users who can already manage Account Codes can do this. No new permission was created and nobody's access changed.

### Account Code 681

681 is now classified as **Non-Examination-Related Collections → Others/Miscellaneous**. Its collections appear under Others/Miscellaneous on the Trust Fund Remittance Report, in that subtotal and in the Non-Examination total.

**The Grand Total does not change.** No receipt has been altered — 681's collections were always counted; they were printing under UNCLASSIFIED and now print where they belong.

### One thing to be aware of

Classification is applied **when a report is generated**, using the code's current setting. So if you reclassify a code today and then re-run last month's Trust Fund Remittance Report, that report shows the new grouping.

Nothing about any receipt changes and the Grand Total is always the same. But if you have already filed a report with COA and re-print it later, the section breakdown may differ from the filed copy. Keep the filed PDF.

### Adding future codes

If you create a new account code and classify it, it appears in the right place on the report immediately. No programming change is needed, ever, for a new code.

---

## Version 2.14.2

**Released:** August 2026

---

### Trust report column heading

The first column of the Trust Fund Remittance Report now reads **NATURE OF COLLECTION** rather than TYPE OF EXAMINATION, both on screen and on the printed report.

The page lists clearance fees, filing fees, fines and penalties and miscellaneous income as well as examinations, so the old heading described only part of what was underneath it.

Nothing else changes — same report title, same columns, same figures, same signatories. The Training and CFAG pages keep their own headings.

---

## Version 2.14.1

**Released:** August 2026

---

### Others/Miscellaneous now sits inside Non-Examination-Related Collections

In v2.14.0 these collections printed as their own section C at the end of the report. They now appear where you asked for them — as the fourth subtotal inside Non-Examination-Related Collections:

**B. NON-EXAMINATION-RELATED COLLECTIONS**
- SUBTOTAL — Accreditation/Clearance/Certification Fees
- SUBTOTAL — Filing/Service Fees for Quasi-Judicial Matters
- SUBTOTAL — Fines and Penalties on Administrative Cases
- **SUBTOTAL — Others/Miscellaneous**
- **TOTAL — NON-EXAMINATION-RELATED COLLECTIONS** (all four added)

### What changes on the report

**The Non-Examination total gets bigger**, by exactly the amount that used to print under section C.

**The GRAND TOTAL does not change.** Nothing has happened to any receipt. The same collections are on the report; they are printed under a different heading.

If your office reports the Non-Examination figure to COA separately, tell them the definition has changed and from which reporting period.

### Collections that still need classifying

If an account code has not been given a category in Maintenance, its collections still print under **UNCLASSIFIED** — they were not swept into Others/Miscellaneous. That is deliberate: it tells you a code needs setting up, and hiding it inside a miscellaneous total would remove the only warning you get.

---

## Version 2.14.0

**Released:** August 2026

---

### The Trust Fund Remittance Report is now easier to read and to audit

The Trust page previously listed collections under group headings with a single Sub-Total at the bottom. To answer "how much came from Special Eligibilities?" you had to add figures yourself.

Every figure is now printed for you:

**A. EXAMINATION-RELATED COLLECTIONS**
- PPT, COMEX and Other Examinations, each listed
- **SUBTOTAL — Examination-Related Fees**
- Special Eligibilities, listed separately
- **SUBTOTAL — Special Eligibilities**
- **TOTAL — Examination-Related Collections**

**B. NON-EXAMINATION-RELATED COLLECTIONS**
- **SUBTOTAL** for Clearance/Certification Fees
- **SUBTOTAL** for Filing/Service Fees for Quasi-Judicial Matters
- **SUBTOTAL** for Fines and Penalties on Administrative Cases
- **TOTAL — Non-Examination-Related Collections**

**C. OTHERS**, with its own total.

Then the **GRAND TOTAL**, the most prominent figure on the page.

Special Eligibilities is counted once: it has its own subtotal and is deliberately excluded from the Examination-Related Fees subtotal, then both are added into the section total.

### Reading the levels

Section headings are dark and full width. Subgroup headings are lighter and indented. Individual collections are indented further. Subtotals are ruled above; section totals are ruled more heavily still; the Grand Total is heaviest. The levels are distinguished by weight and indentation as well as shading, so the structure survives a black-and-white or dot-matrix printout.

The printed report title, the four columns, the signatories and the footer are unchanged.

### A new safeguard

The report now checks its own arithmetic. It adds up everything it printed and compares that against the Trust Fund collections recorded for the period. If the two disagree, an amber warning line appears on the screen and in the PDF stating both figures and the difference.

**The report will not quietly adjust itself to balance.** A difference almost always means a collection carries an account code that is not set up in Account Code Maintenance. Report it before submitting.

### Where the groupings come from

The same Category and Subcategory you set in **Maintenance → Preset Fees**. There is no second list to maintain, and changing a classification there changes the report the next time it is generated.

### Note on Others/Miscellaneous

Collections under OTHERS currently print as their own section C rather than inside Non-Examination-Related Collections. If your office wants them counted within Non-Examination, that is a Maintenance change, not a program change — ask your administrator to create an OTHERS/MISCELLANEOUS subcategory under NON-EXAMINATION-RELATED COLLECTIONS and move the codes into it. The Grand Total is the same either way; only the section totals differ.

---

## Version 2.13.2

**Released:** August 2026

---

### Fixed: the fee still did not show when editing, even after updating

If you installed v2.13.1 and the Legal Research Fee still did not appear on the editing screen — while the View screen showed it correctly — this update fixes it.

**Your receipts were never wrong.** The View screen was showing the truth: the fee was stored, with the right amount, all along. The editing screen was failing to draw it because your browser was still using an old copy of one of the system's script files.

**You no longer need to clear your browser cache after an upgrade.** The system now labels its script files with the version number, so browsers pick up new copies automatically.

**And a stored line will now always be shown**, even if a script file is missing or damaged. If that happens the fee appears as an ordinary editable line rather than a locked one — plainer to look at, but there, with the correct amount.

---

## Version 2.13.1

**Released:** August 2026

---

### Fixed: automatic fees vanished when you reopened a receipt

If you issued a receipt with the Legal Research Fee or the Photo Capture fee, the lines appeared correctly while you were issuing it — but when you searched for that receipt and opened it for editing, the fee was gone from the Nature of Collection. Saving from that screen removed it from the receipt for good.

**The fees were never actually lost from the database.** Every receipt you issued still has them stored. The editing screen was rebuilding the list instead of reading it, and rebuilt it wrongly. As soon as this update is installed, those receipts display correctly again. Nothing needs to be re-entered and no past receipt has been altered.

### What changed

**Your issued receipts are now read exactly as they were saved.** The editing screen shows the account code, description and amount that were actually collected — not what today's Preset Fee settings would produce.

This matters when settings change. If you issue a receipt on 19 August with the Legal Research Fee, and an administrator switches that fee off on 20 August, the 19 August receipt still shows the Legal Research Fee. It always will.

**The fee lines can be removed, but only by you.** On the editing screen an automatic line now has a delete button. It is never removed on its own — not by a settings change, and not by you editing a different line on the same receipt. If a fee genuinely should not have been collected, delete it deliberately.

**Opening a receipt never changes it.** You can open and close the same receipt as often as you like. The fee appears exactly once, every time.

**Multi-office sync.** Receipts sent between offices now carry the automatic-fee marking with them. Amounts and account codes were always correct; this makes the receiving office show the line the same way the issuing office does.

---

## Version 2.13.0

**Released:** August 2026

---

### Important: a change to the Trust Fund Remittance Report

Three groups of collections now print in a different **section** of the Trust Fund Remittance Report:

- Interest Income (`664`)
- Miscellaneous Income and Sale of Manuals (all `678` codes)
- Gain or Loss on Sale (`682`)

These previously appeared under **NON-EXAMINATION-RELATED COLLECTIONS**. They now appear under **OTHERS**.

**The section subtotals change. The report's grand total does not.** Nothing about any past receipt has been altered — only the section each collection is printed under. If your office reconciles against the subtotals rather than the grand total, expect different figures from the first report you run after the upgrade, and let COA know if they track the sections separately.

If any of these should sit somewhere else, you can move them yourself — see below.

---

### New: you decide how Trust collections are grouped

Until now the grouping on the Trust Fund Remittance Report was fixed in the program. Changing it meant asking for a new version of the system.

It is now yours to set. Go to **Maintenance → Preset Fees**, edit a fee, and choose its **Category** and **Subcategory**. The Trust Fund Remittance Report picks the change up immediately.

The categories supplied are:

**EXAMINATION-RELATED COLLECTIONS** — PPT, COMEX, Other Examinations, Special Eligibilities

**NON-EXAMINATION-RELATED COLLECTIONS** — Accreditation/Clearance/Certification Fees, Filing/Service Fees for Quasi-Judicial Related Matters, Fines and Penalties on Administrative Cases

**OTHERS** — everything not assigned to the above

A collection you have not classified prints under **UNCLASSIFIED** rather than disappearing, so nothing can drop off the report unnoticed.

---

### New: Legal Research and Photo Capture fees are added for you

Some fees are always collected together with the Legal Research Fee, the Photo Capture fee, or both. You no longer have to remember to add them.

**Setting it up.** In **Maintenance → Preset Fees**, edit the fee and switch on **Add Legal Research Fee** or **Add Photo Capture Fee**. These switches appear for Trust Fund (02) fees only, because that is the only fund the two codes exist under.

**Issuing a receipt.** Pick the fee as you always do. The extra lines appear straight away, shaded, with a padlock and a note saying they were added automatically. The total updates with them.

- You cannot edit or delete an automatic line directly. Remove or change the fee that brought it in and the line follows.
- If you had already added the Legal Research Fee yourself, it is left exactly as you entered it and is not added twice.
- Changing to a fee that does not include the extra charge removes the line again.

**Amounts come from Preset Fee Maintenance.** If the Legal Research Fee changes, update it in Maintenance once and every new receipt follows. No new version of the system is needed.

**Editing an existing receipt.** Opening and saving a receipt re-applies the current settings to it. If a fee has since been switched off for that preset fee, the automatic line is removed when you save. Lines you entered yourself are never touched. If you only want to look at a receipt, use **View** rather than **Edit**.

---

## Version 2.12.0

**Released:** August 2026

---

### New: CFAG in the Fund Remittance Report

**Reports → Fund Remittance Report** now includes a **CFAG** section, alongside the existing Trust and Training fund pages.

It works exactly like the sections you already use: choose the period, view it on screen, and print or generate the PDF. The signatories, footer and formatting all follow the same conventions, and the same permission controls access.

CFAG collections are grouped by nature — Rent Income, Income from Operations, Interest Income, Grants and Donations, Miscellaneous Income, Fines and Penalties, and so on. Any collection whose account code does not fall into one of those groups appears under **Other Receipts**, so nothing is ever left off the report.

Totals come entirely from actual OR transactions for the period. Cancelled and deleted receipts are excluded, exactly as in the other fund sections.

---

### What has not changed

The Trust and Training fund sections are untouched and produce identical output to before. Official Receipts, preset fees, account codes, the cashbook, the Daily Collection Report, Collection Analysis and all other reports behave exactly as they did.

No database changes were required for this release.

---

## Version 2.11.0

**Released:** August 2026

---

### New: warning before your session expires

If you leave URRS idle, your session still ends after the configured inactivity period — but you are now warned first instead of losing your place without notice.

**Two minutes before your session ends**, a message appears with a live countdown:

```
Session Expiring
Your session is about to expire due to inactivity.
                  01:59
     [ Stay Logged In ]   [ Log Out ]
```

**Stay Logged In** keeps you working on the same page with a full fresh session — you are not sent back to the login screen.

**Log Out** ends the session immediately and returns you to the login page.

**If you do nothing**, the session ends when the countdown reaches zero, you are returned to the login page, and a "session expired" notice is shown. You can log straight back in.

Two important points. The warning is the **final two minutes of the existing timeout**, not extra time added on — nothing about how long you can stay idle has changed. And because unsaved work on a page is lost when a session ends, use **Stay Logged In** if you are part-way through issuing an OR.

---

### Improved: description limit on Official Receipts

The Description on each collection line now accepts up to **100 characters**, and a counter under the field shows how many you have used. It turns amber as you approach the limit and red if you go past it.

If a description is too long, saving shows a message naming the line item and how many characters to remove. Nothing you typed is trimmed or discarded without telling you.

This is separate from how the description **prints**. The printed line width on the OR form has not changed — long descriptions still wrap across lines automatically, and Alt+Enter still inserts a break where you want one.

A practical note: the OR form has a limited number of printed rows. A description close to 100 characters will use several of them, particularly on the LX-300 dot-matrix printer where the description column is narrow. For the tidiest printed receipts, keeping descriptions to around 75 characters works best.

---

### Also improved

If your session ends while a page is loading data in the background, the system now handles it cleanly — you are taken to the login page with a clear notice, instead of seeing an unexplained error or a page that appears to work but silently fails.

---

### What has not changed

Your inactivity timeout is unchanged. OR numbering, account codes, preset fees, funds, payment modes, payor and participant details, signatories, reports, the cashbook, permissions and the login page all behave exactly as before.

---

## Version 2.10.0

**Released:** August 2026

---

### New: control over how the Description prints on an Official Receipt

**Descriptions now wrap automatically.** A description too long for the description column on the OR form is split onto the next line instead of running into the Account Code column. This happens on the PDF, on the LX-300 dot-matrix printout, and in the browser print view.

**You can now force a line break yourself.** Press **Alt + Enter** in the Description field to start a new line exactly where you want it. The field grows as you type and the break is kept when you save, when you edit the OR later, and when you print it.

For example, typing `Civil Service Examination`, pressing Alt + Enter, then typing `Professional` prints as:

```
Civil Service Examination
Professional
```

Pressing Enter on its own inside the Description field does nothing — it will not submit the form and will not create a line break. This is deliberate, so a receipt is never changed by an accidental keypress. Use Alt + Enter when you want a new line.

**Long descriptions are no longer cut off on the dot-matrix printer.** Previously anything past the 14th character was silently dropped from the printed receipt. It now continues onto the next line.

**A note on very long descriptions.** The OR form has a limited number of printed rows. A description is allowed up to three printed lines; beyond that it is shortened with "…" so it can never print over the payee names or the Total. If you see that happen, shorten the description.

---

### Also fixed

The Description field allowed 75 characters but the database column only stored 50, so unusually long descriptions were already being cut short when saved. The column has been widened and this no longer occurs.

---

### What has not changed

OR numbering, account codes, preset fees, fund, payment modes, payment details, payor, participant names, number of copies, signatories, OR status, editing, searching, cancellation, the cashbook and every report all behave exactly as before. The OR layout, font size and spacing are unchanged — descriptions simply wrap instead of overflowing.

Descriptions saved before this release contain no manual breaks and print exactly as they always did.

---

## Version 2.9.1

**Released:** July 2026

---

### Fixed: "Session expired" message after logging in with a correct password

Some users saw **"Your session expired. Please log in again."** immediately after entering valid credentials — most often after logging out and logging back in, or when returning to a login page that had been left open for a while.

**What was happening.** The inactivity timer was being applied to the login page itself, not just to logged-in users. If the login screen sat open longer than the one-hour inactivity limit, the system treated the act of submitting the login form as an expired session. It cancelled the request before checking the password at all and sent the user back to the login page with the expiry notice. The password was never actually wrong — the login simply never got the chance to happen. Because the same step also cleared the form's security token, trying again straight away could fail a second time for what looked like a different reason.

**What changed.** The inactivity timer now applies only after a user is logged in. It starts when a login succeeds and is cleared on logout, so a fresh login can never be mistaken for an expired one. Logging out now fully ends the session and clears the session cookie from the browser, and logging back in always creates a completely new session.

**If you are genuinely inactive for an hour while logged in, the timeout still works exactly as before** — you will be signed out and shown the expiry notice, which is the intended protection.

There is nothing you need to do differently. Log in, log out, and log back in as normal.

---

## Version 2.9.0

**Released:** July 2026

---

### What's New

This release is a **security and reliability hardening release** conducted as part of pre-deployment preparation for multi-office rollout across CSC Regional and Field Offices. It resolves every Critical and High finding from a full system audit. No report format, receipt numbering sequence, or day-to-day workflow changed. Your existing data is fully compatible.

---

### For Administrators: Actions Required Before Going Live

**Run these two SQL scripts in phpMyAdmin before replacing any application files:**

1. `database/csc_or_user_protection.sql` — adds a protection flag to user accounts and marks the `ADMIN` account as protected. The updated code reads this column; the system will error on User Management if the column is missing.

2. `database/csc_or_login_attempts.sql` — creates the table that stores login attempt counters. If you skip this the system still works but logs a warning; brute-force protection falls back to weaker per-session counters.

**After copying files, verify web access is blocked.** Each of these must return 403 Forbidden — never file contents:

```
http://[server-IP]/csc_or/config/database.php
http://[server-IP]/csc_or/database/csc_or_schema.sql
http://[server-IP]/csc_or/docs/USER_MANUAL.md
http://[server-IP]/csc_or/storage/logs/
```

If any returns content, the `.htaccess` protection files were not copied or `AllowOverride All` is not enabled. Stop and fix before going live.

---

### What Was Fixed

#### Your database credentials were reachable over the network

In the standard XAMPP layout the application is installed at `htdocs\csc_or\` and accessed at `.../csc_or/public/`. This placed `config\database.php` (your database username and password), all PHP source files, SQL schemas, audit logs, and git history inside the served web root — reachable by anyone on the LAN who knew the URL. This release adds `.htaccess` deny files to every sensitive directory. Dot-files, SQL files, markdown manuals, log files, and operator scripts are now also blocked at the root level.

#### The database restore could be exploited for privilege escalation

An administrator with Backup & Restore permission could upload a crafted SQL file containing an `INSERT INTO users` statement with a chosen password hash and full permissions, creating an unauthorised administrator account silently. The restore now validates the entire file before executing a single statement. Only the statement shapes produced by this system's own backup function are accepted; anything else is refused and nothing changes. Uploading a file with a `CREATE TRIGGER`, `UPDATE`, `DELETE`, `GRANT`, or any statement targeting an unknown table is now refused outright.

#### The Collection Analysis PDF threw a fatal error

Requesting the Collection Analysis PDF without first selecting an Account Description produced a PHP fatal error visible to users instead of a helpful redirect message. Fixed.

#### OR numbers could be silently lost on a failed save

When issuing a receipt, the system allocated the OR number in one database transaction, then wrote the receipt in a second. If anything failed between those two steps — a database error, a network interruption — the number was permanently consumed with no receipt to account for it. The allocation and the write now share one transaction so any failure returns the number cleanly.

#### Login lockout could be bypassed

The 5-attempt login lockout was stored in the browser session. An attacker who discarded their session cookie between attempts received a fresh counter on every request. Attempt counters now live server-side in the database, keyed by IP address and username, where session manipulation cannot reach them. The JSON API login endpoint now also participates in the same lockout.

#### Network printing to the LX-300 was likely broken

A path-quoting error in the ESC/P print function doubled every backslash before passing it to PowerShell, corrupting UNC share paths such as `\server\printer`. Network printing to the LX-300 should now work correctly. Local USB printing was unaffected.

#### Passwords were only checked for length

The minimum length rule (8 characters) allowed passwords such as `12345678` or a user's own username. Passwords must now be at least 10 characters, contain at least one letter and one number, must not include the username, and must not match a list of very common passwords. The minimum length and other rules are configurable by administrators in `config/app.php`.

#### Stack trace was shown to users on PDF errors

When a PDF failed to generate, the full PHP exception message and stack trace were displayed in the browser, disclosing internal file paths and application structure. Errors are now logged server-side and a generic message is shown.

#### CSRF failure could redirect users off-site

After a failed security token check the system redirected to the browser-supplied Referer header, which is attacker-controlled. It now redirects to a fixed internal page.

#### Account protection was name-dependent

The guard that prevented modification of the `ADMIN` account checked for that exact username string and could not protect equally privileged accounts under a different name. Protection is now flag-based: any account marked `is_protected = 1` in the database cannot be edited, deactivated, or deleted through the interface. Separately, the system now refuses to deactivate or delete the last account holding User Management permission, preventing an accidental lockout.

---

### Nothing Else Changed

The following are unchanged in this release:

- All report formats and official document titles
- OR numbering sequence and issuance logic (observable behaviour)
- All collection calculations and financial period logic
- All filter, search, export, and print functions
- The login page branding and layout
- User permissions and role assignments

---

## Version 2.8.2

**Released:** June 2026

### What's New

This release corrects the official titles shown on two PDF reports and locks in a safeguard so it cannot happen again.

### Official Report Titles Restored

When the Reports menu was renamed for clearer navigation, the titles printed inside two generated PDFs were unintentionally changed at the same time. This is now fixed.

The menu still reads **Summary Collection** and **Detailed Collection** for easy navigation. The generated PDFs once again print their correct official titles:

- Summary Collection PDF -> **Summary Report of Collection**
- Detailed Collection PDF -> **Report of Collection**

Nothing else about these reports changed. The data, totals, date filters, print preview, page layout, fonts, and margins are all exactly as before — only the printed title text was put back.

### Why It Won't Happen Again

Each report now keeps its menu name and its official document title as two separate settings. Renaming a menu item for usability no longer has any effect on the official title printed on a report or form. Your administrators can rename navigation labels freely in the future without any risk to official document formats.

No action is required after upgrading. There is no database change.

---

## Version 2.8.0

**Released:** June 2026

### What's New

This release introduces Office Management, a new administration module that lets administrators maintain a directory of CSC Regional and Field Offices and configure which office this URRS installation belongs to. The active office name is now displayed automatically on the Official Cashbook, replacing the previous fixed location text.

### Office Management

A new **Administration, Office Management** section is now available. Administrators can add, edit, and manage Regional and Field Office records, each with a complete name, address, contact details, and an Active or Inactive status.

From the same screen, an administrator selects the **Current Deployment Office** from a dropdown. Once saved, this selection is stored in the system and stays in effect after logging out, closing the browser, or restarting the server. No manual re-entry is needed after system updates.

Duplicate office names are not allowed. The office currently set as the active deployment office cannot be deleted; a clear message explains why if deletion is attempted.

### Official Cashbook Now Shows Your Office

The location line on the Official Cashbook now shows the name of the active deployment office instead of a fixed text. Once your administrator has configured Office Management, every Cashbook you generate will automatically reflect the correct office. No changes to your reporting workflow are needed.

### Access

A new **Office Management** permission appears under Administration in Add or Edit User. After upgrading, it is granted automatically to users who already have User Management access. Grant it to other administrators as needed.

---

## Version 2.7.2

**Released:** June 2026

### What's New

This release updates the system branding to the new official Civil Service Commission logo.

### New Official Logo

The new CSC logo now appears in the sidebar on every page and on the login page's left panel, displayed in white for clarity against the dark background. The login form panel retains the existing dark logo so it stays clearly visible.

The logo maintains correct proportions at every screen size and looks sharp on high-resolution displays.

---

## Version 2.7.1

**Released:** June 2026

### What's New

This patch improves the loading indicator so it no longer appears when opening PDF reports or using the print receipt function.

### PDF and Print Actions No Longer Show a Loading Overlay

When you click to view or download a PDF report, or when you click Print Receipt, no loading overlay will appear. These actions open in a new tab or start a file download immediately, so the overlay is not needed and was causing confusion. All other actions that require waiting for the server continue to show the indicator as expected.

---

## Version 2.7.0

**Released:** June 2026

### What's New

The system now shows a loading indicator whenever a page is loading, a record is being saved, or a report is being prepared.

### Loading Feedback Throughout the System

Whenever you click a menu item, save a form, or generate a report, a clear message appears on screen to confirm the system is working. For save and delete operations, the message tells you specifically what is happening, for example "Saving, please wait." For longer operations, an additional line appears after a couple of seconds to reassure you the system has not stopped.

A double-click on a Save button can no longer accidentally create a duplicate record. The form is locked while the first submission is in progress.

This feedback is built into the system automatically. Every current and future page inherits it without any extra steps.

---

## Version 2.6.1

**Released:** June 2026

### What's New

This patch fixes the Description column on the Official Receipts listing.

### Description Column Fixed After Search

After typing in the search bar on the Official Receipts page, the Description column was sometimes blank and the other columns shifted out of place. This is now fixed. The OR listing and search results both show the Description column consistently in the correct position.

---

## Version 2.6.0

**Released:** June 2026

### What's New

This release fixes the peso sign in the DCAR PDF, the Print Preview blank page, and the permission label for the Daily Collection Accountability Report.

### Peso Sign Correct in DCAR PDF

The generated DCAR PDF was showing a question mark wherever the peso sign should appear, for example 125,750.00 instead of the correct amount with the peso symbol. This is now fixed. All currency amounts in the DCAR PDF display the correct peso sign.

### DCAR Print Preview Fixed

Clicking Print Preview on the DCAR screen was showing a blank page. The report content now prints correctly, showing the overall status, per-fund breakdowns, grand reconciliation, and signatories.

### Clearer Permission Label in User Management

The Daily Collection Accountability Report permission in User Management now shows its full name to clearly distinguish it from the separate Daily Collection report. A brief note below the Reports section explains the difference. No existing access has changed.

---

## Version 2.5.0

**Released:** June 2026

### What's New

After creating a new account code, the system now offers to take you directly to the Preset Fees screen to set the standard amount for that code.

### Guided Account Code Workflow

When you add a new account code and you have permission to manage Preset Fees, a prompt will appear after saving: "Would you like to add a Preset Fee for this Account Code now?" Clicking Yes takes you straight to the Preset Fees screen with the new code already filled in, ready for you to enter the standard amount.

This step is optional. Clicking Not Now takes you back to the account codes list as before. The prompt only appears when creating a new code, not when editing an existing one.

---

## Version 2.4.1

**Released:** June 2026

### What's New

This patch fixes three issues in the Daily Collection Accountability Report (DCAR). No new features are added and no database update is required.

### Print Preview Now Works

Clicking Print Preview on the DCAR screen was showing a blank page. This is now fixed. The report prints exactly as it appears on screen: overall status, per-fund breakdowns, grand reconciliation, and signatories.

### Peso Sign Correct in PDF

The DCAR PDF was showing a question mark instead of the peso sign. This is now corrected. All currency figures in the DCAR PDF display the proper peso symbol.

### Clearer Permission Label

The Daily Collection Accountability Report (DCAR) permission is now clearly labeled in User Management so it cannot be confused with the separate Daily Collection report. Existing access is unchanged.

---

## Version 2.4.0

**Released:** June 2026

### What's New

You can now issue Official Receipts for LDDAP and Electronic Fund Transfer (EFT) payments, in addition to Cash, Check, and Money Order.

### Issuing an OR with LDDAP

On the Issue Official Receipt screen, choose LDDAP under Payment Mode. Two fields appear: LDDAP Number and LDDAP Date. Both are required; the receipt will not save if either is blank.

### Issuing an OR with EFT

Choose EFT under Payment Mode. Three fields appear: EFT Source, EFT Reference Number, and EFT Date. Pick the source from the list (Landbank Link.Biz, PESONet, InstaPay, GCash, Maya) or type another approved channel. All three fields are required.

### The Printed Receipt Looks the Same

The official receipt layout has not changed. Reference details for LDDAP and EFT print in the same area used for Check and Money Order information. Margins, fonts, and signatories are untouched.

### DCAR Now Includes LDDAP

The Daily Collection Accountability Report now has an LDDAP entry line for non-cash counting, next to the existing EFT line.

---

## Version 2.3.0

**Released:** June 2026

### What's New

The Daily Collection Accountability Report (DCAR) now reconciles every fund from a single screen.

### Reconcile All Funds at Once

When you open the DCAR and pick a date, every fund that had collections that day appears automatically. You no longer need to switch between funds or open separate pages. Each fund shows its own cash denomination count, non-cash entry fields, and a BALANCED, OVER, or SHORT result.

### See the Result at a Glance

A summary card at the top of the screen shows Total Collections Recorded, Total Counted, the Difference, and the overall BALANCED, OVER, or SHORT status in large, color-coded text. You can confirm whether the day balances without scrolling.

### Faster Entry

Totals and statuses update instantly as you type. Changing the date reloads that day's funds without a full page refresh. Press Tab or Enter to move through the fields quickly.

**For administrators:** this release includes a required database update. See the Deployment Manual for instructions. Previously saved DCAR records are not automatically converted; those dates can be re-entered under the new per-fund layout.

---

## Version 2.2.7

**Released:** June 2026

### What's New

This patch standardizes sidebar navigation across the entire system and renames one report.

### Collection by Description Is Now Collection Analysis

The report formerly called Collection by Description now appears everywhere as Collection Analysis. It works exactly as before; only the name changed. Existing bookmarks continue to work.

### Consistent Sidebar Navigation

The polished navigation behavior that the Reports section already had now applies to every menu group. Only one group stays open at a time. The active page is always highlighted. After refreshing the page, the sidebar re-opens the correct group. Any menu groups added in the future will automatically behave the same way.

---

## Version 2.2.6

**Released:** June 2026

### What's New

Two sidebar improvements: a shorter label for the DCAR in the menu, and a fix for long menu labels that were clipped.

### Shorter Sidebar Label

The sidebar and User Management permissions now show Daily Collection Report instead of the full official title. The full title Daily Collection Accountability Report (DCAR) continues to appear on the page header, the PDF, and in all documentation.

### Sidebar Menu Text No Longer Clips

Long menu labels no longer overflow or get cut off in the sidebar. All current and future menu entries wrap cleanly onto multiple lines if needed.

---

## Version 2.2.5

**Released:** June 2026

### What's New

This release introduces the Daily Collection Accountability Report (DCAR), replacing the Collection by Fund report.

### Daily Collection Accountability Report

Open Reports, then Daily Collection Report. Choose a Collection Date and the system shows that day's figures: OR number range, total ORs issued, and total collections recorded. Enter a cash denomination count and non-cash amounts (Checks, Money Orders, EFT). The system automatically shows whether the day is BALANCED, OVER, or SHORT, with the exact peso difference.

Click Save DCAR to record the report. It can be reopened, audited, and reprinted at any time.

A separate permission controls access to this report. Administrators can grant or revoke it independently from other report permissions.

---

## Version 2.2.4

**Released:** June 2026

### What's New

Four interface improvements.

### Usernames Display Exactly as Created

Usernames now appear throughout the system exactly as they were entered when the account was created. The system no longer forces them to uppercase.

### Issued By Shows the Full Name

On the Official Receipt detail screen, the Issued By field now shows the issuing staff member's full name in proper Title Case, for example Rolee Jay M. Marasigan.

### Bold Page Headers

Every page title in the system now appears in bold for clearer visual hierarchy.

### Description Column on Official Receipts

The Official Receipts listing now includes a Description column showing the fee description for each receipt. You can also search for receipts by description; for example, typing Professional, HGE, Authentication, or Training will find the matching receipts.

---

## Version 2.2.3

**Released:** June 2026

### What's New

The system font is now standardized to Arial system-wide, and the Google Fonts dependency has been removed.

### Font Standardization

All screens, forms, and reports now use Arial. The system no longer requires an internet connection to load fonts, so there is no loading delay and no inconsistency between the interface and printed output.

---

## Version 2.2.2

**Released:** June 2026

### What's New

The OR Range Report has been replaced by the new Collection Analysis report.

### Collection Analysis

The Collection Analysis report lets you generate a complete listing of Official Receipt transactions for a specific fee description within any date range. Choose the description from a dropdown (only descriptions with actual issued receipts are shown) and generate the report. Cancelled receipts appear highlighted in red and are excluded from totals. Download as PDF or print directly.

Existing bookmarks or links to the old OR Range Report automatically redirect to the new Collection Analysis page.

---

## Version 2.2.1

**Released:** May 2026

### What's New

Participant name search, automatic report date defaults, improved OR editing, and in-system documentation.

### Search by Participant Name

Type any participant's name in the Official Receipts search bar to find all receipts where that person is listed.

### Automatic Report Date Defaults

All report pages now automatically fill in the date range with the current financial period when you open the page.

### Improved OR Editing

When editing an OR and changing the Number of Copies, existing participant names are preserved and new fields appear or are removed immediately without a page refresh.

### In-System Documentation

A Documentation section is now in the sidebar with access to the User's Manual, Deployment Manual, and these Release Notes, all within the system with built-in search and print support.

### Clearer Permissions Layout

The permissions panel in User Management is reorganized so that User Management, Backup and Restore, and System Settings appear under the Administration section where they belong.

---

## Version 2.2.0

**Released:** May 2026

### What's New

Improved reports, permissions, search performance, deposit synchronization, and a new Import and Export Data module.

Fund Remittance Report improvements include using the preset fee picker label as the row description and adding a Special Eligibilities section to the Trust Fund report. RAAF and Fund Remittance Report permissions have been corrected and clarified. Search input is now more responsive. Data synchronization now includes deposit records. The RAAF PDF and the Summary of Collections and Deposits PDF have both been improved with better formatting and layout.

The new Import and Export Data module allows account codes, preset fees, and user records to be exported from one URRS installation and imported into another, simplifying setup for new Field Office deployments.

---

## Version 2.1.0

**Released:** May 2026

### What's New

The Official Cash Book now shows a grand total row per fund. The RAAF report is now generated directly by the system as a PDF. A new Fund Remittance Report is available for Trust and Training funds as a two-page A4 PDF.

---

## Version 2.0.0

**Released:** May 2026

### What's New

The login page now limits failed login attempts to protect user accounts. After 5 incorrect attempts, the account is locked for 15 minutes.

---

## Version 1.1.0

**Released:** April 2026

### What's New

The deposit listing page and related report screens now load faster due to optimized database queries.

---

## Version 1.0.0

**Released:** April 2026

### What's New

First release of the URRS, replacing the previous system.

Included: Official Receipt issuance with dot-matrix printing and PDF generation, multi-fund support, role-based access control, data synchronization between offices, database backup and restore, and a complete audit trail.

---

*CSC RO VIII URRS | What's New | Version 2.8.0 | June 2026 | For Internal Use Only*
