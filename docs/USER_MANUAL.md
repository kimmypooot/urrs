> **Note for the new URRS:** sign-in, passwords, the Users page and the user export/import described in this manual were replaced when URRS moved to IMIS. You open URRS from the IMIS portal, and roles (Collecting Officer, Administrator) are set in IMIS. Everything about receipts, reports, deposits and maintenance applies as written.

# CSC RO VIII Unified Receipts and Reporting System (URRS)
# User's Manual

**Version:** 2.8.0 | **Last Updated:** June 2026
**Civil Service Commission Regional Office No. VIII** | For Internal Use Only

---

## 1. Introduction

### 1.1 Welcome to the URRS

Welcome. This manual is your complete guide to using the CSC RO VIII Unified Receipts and Reporting System (URRS), the official digital platform of the Civil Service Commission Regional Office No. VIII for managing official receipts, collections, deposits, and financial reports.

You do not need to be a computer expert to use the URRS. If you can use a web browser and a keyboard, you can use this system.

### 1.2 Purpose of This Manual

This manual helps you:

- Log in and navigate the system
- Issue, search, edit, and print Official Receipts
- Enter participant names for eligible transactions
- Record deposits and generate deposit summaries
- Generate all required official financial reports
- Manage user accounts, office records, and system settings
- Use the in-system documentation viewer

### 1.3 Who Should Use This Manual

| Role | Primary Functions |
|------|------------------|
| Designated Cashier / Collector | Issue ORs, record collections |
| CSC Personnel | Record deposits, generate reports |
| Supervisor | Review reports, verify collections |
| ICT Focal Person / Administrator | User management, office management, backups, maintenance |

---

## 2. System Overview

### 2.1 What Is the URRS?

The URRS is a web-based application that replaces manual receipt books and Excel ledgers. It runs in any standard web browser on any computer connected to the office network. No internet connection is required for daily operations.

### 2.2 Key Benefits

- Printed receipts with complete, accurate information
- Automatic computation of all totals, with no manual addition required
- One-click PDF report generation, with no manual Excel preparation
- Instant search by name, OR number, date, amount, description, or participant name
- Every action automatically recorded with the user and timestamp
- Report date ranges auto-filled with the current financial period
- Office name on official reports configured once and applied automatically

### 2.3 Scope of Implementation

The URRS is designed for deployment across all CSC Regional Offices and Field Offices. Each installation can be independently configured with its own office identity, which is used automatically on official reports such as the Official Cashbook. No source code modification is required when deploying to a new office.

### 2.4 System Modules

| Module | Purpose |
|--------|---------|
| Dashboard | Real-time summary of daily transactions and recent activity |
| Official Receipts | Issue, view, edit, cancel, and print Official Receipts |
| Collections and Deposits | Record, track, and monitor bank deposits per fund |
| Reports | Generate all required official financial reports in PDF |
| Maintenance | Manage account codes, preset fees, signatories, and OR ranges |
| User Management | Create and manage user accounts and access permissions |
| Office Management | Maintain the offices, the funds each office may use for new receipts and its default fund, and this installation's own office |
| System Settings | Configure office-wide preferences and printer settings |
| Audit Log and Data Sync | Monitor all system activity and synchronize data between offices |
| Backup and Restore | Create and restore complete database backups |
| Import and Export Data | Transfer account codes, fees, and user records between installations |
| Documentation | Access the User's Manual and What's New |

---

## 3. Logging In and Logging Out

### 3.1 How to Log In

1. Open your web browser. Chrome or Edge is recommended.
2. In the address bar, type the system address provided by IT, for example `http://192.168.1.100/csc_or`, and press Enter.
3. Type your Username and Password and click Log In.

Your username is displayed throughout the system exactly as it was created, for example `rjMarasigan`. When logging in, the username is not case-sensitive; you can type it in any casing and still sign in. Your password, however, remains case-sensitive.

After 5 incorrect login attempts, your account is locked for 15 minutes. Wait and try again, or contact your administrator.

### 3.2 First-Time Login

On first login, the system will ask you to change your password. Choose a password of at least 8 characters. Never share your password with anyone.

### 3.3 How to Log Out

Click your username in the top-right corner, then click Log Out.

The system automatically logs you out after 60 minutes of inactivity to protect your account.

---

## 4. Dashboard and Navigation

### 4.1 Dashboard Overview

The Dashboard is the first screen after login. It shows summary statistics including ORs issued today, total collections by fund, and recent transactions. The main navigation sidebar appears on the left.

You will only see menu items you have permission to access. Contact your administrator if a section is missing.

### 4.1.1 What the Dashboard shows

The Dashboard is assembled from your permissions, so two staff members may see different panels.

**Top of the page.** Your name and role, the office shown, the **current reporting period** (the same period used by the reports, §6.2) and today's date, with the single action you are most likely to need. For staff who issue receipts that is **Issue Official Receipt**; for others it is the first report they are allowed to open. **Alt+I** opens Issue Official Receipt from the Dashboard, and **Refresh** reads the figures again.

**Figures for the current reporting period.**

| Card | What it shows |
|------|---------------|
| Today | Collections for today, the number of receipts issued today, and any cancelled. Click it to open the **Daily Collection Report** for today (Daily Collection permission only) |
| Receipts issued | Receipts issued this period, with cancellations stated separately |
| Collections this period | Total collected, and the average per receipt |
| Deposits this period | Total deposited and any over- or under-deposit (deposits permission only); otherwise the average per receipt |

Cards link to the module they come from. Cancelled and deleted receipts are excluded from all money figures.

**Panels below.** The collection trend for the period, by **Collections** or by **Receipts** (with "view the chart as a table" for printing or screen readers), collections by fund, collections by payment mode, and the most recent receipts (for staff who issue them). These load a moment after the figures; if one cannot load it shows a short message and a **Retry** button without affecting the rest of the page.

**Quick actions.** Up to eight shortcuts to modules you are permitted to open. It is a shortcut list, not a second sidebar.

**Notices.** Shown only when the records call for them: no active OR number range, OR numbers at or below the Low OR Number Alert Threshold (System Settings), numbers used up, a deposit difference for the period, or, for administrators, backups that need attention. Each is labelled Action needed, Attention or Notice.

**Administration.** Administrators also see counts of URRS accounts, offices, funds and account codes. No financial figures appear in that panel.

**All modules.** The last section lists every module your account can open, grouped as in the sidebar.

If you have no receipt, report or deposit permission, the Dashboard shows the header and your shortcuts without collection figures.

### 4.2 Navigating the Sidebar

The sidebar groups related screens under expandable headings. Only one group stays open at a time; opening a group automatically closes any other open group. You see only the entries your account may open, and a heading appears only when at least one entry under it is yours.

| Section | Entries (in order) |
|---|---|
| (top) | Dashboard |
| Transactions | Official Receipts |
| Reports | *Daily:* Daily Collection, Accountability (DCAR). *For a period:* Collections & Deposits, Detailed Collection, Summary Collection, Official Cash Book, Fund Remittance, Accountable Forms. *Analysis:* Collection Analysis |
| Maintenance | Funds, Account Codes, Preset Fees, Signatories, OR Number Ranges |
| Import & Export | Data Sync, Transfer Codes, Fees & Users, Legacy System Export, Legacy Data Import |
| Administration | User Management, Office Management, System Settings, Backup & Restore, Audit Log |
| Documentation | User's Manual, What's New |

**Changed in version 2.42.0.** The four screens that move data into or out of URRS now sit together under **Import & Export**: Data Sync (until now under Administration, named "Sync / Export-Import"), Transfer Codes, Fees & Users (under Maintenance, named "Import / Export Data"), Legacy System Export (under Maintenance) and Legacy Data Import (under Administration). The Daily Collection Accountability Report is listed as **Accountability (DCAR)**, so it is no longer confused with Daily Collection. **Settings** is now **System Settings**, and Official Cash Book is spelled the same everywhere. Only names and places changed: every screen, address and permission is as before.

The screen you are currently viewing is always highlighted in the sidebar with a bold label and a colored left indicator, so you can tell at a glance where you are. If you refresh the page, the sidebar automatically re-opens the correct group and re-highlights the current screen.

### 4.2.1 Appearance (v2.22.0)

From version 2.22.0 the system uses the Peoplo visual design: a calm cool-grey page, a deep CSC navy frame (the top bar across the window and the menu joined beneath it), rounded buttons and fields, and dialogs that open on a blurred backdrop. Every screen shares one appearance: the same cards, buttons, tables, form fields and dialogs throughout. The module you are working in is highlighted in the sidebar with a lavender pill, heavier text, a coloured icon and a bar at its edge, so it is clear without depending on colour alone.

**The top bar and the menu stay where they are.** From version 2.27.0 only the page itself scrolls; the top bar (menu button, office, your account) and the menu on the left never move, so they are always within reach. The footer with the version number is at the end of each page. If the menu is taller than your screen, it scrolls on its own while the ☰ button stays in the top bar. On a phone the menu opens over the page from the menu button and closes with the same button, by tapping beside it, or with Esc.

Figures count up briefly when a screen opens and cards lift slightly under the pointer. If your computer is set to reduce motion, these are skipped and figures appear immediately.

The screens use the **Geist** typeface, which is installed with URRS — nothing needs to be set up on each computer. If a machine cannot load it, everything falls back to **Arial** and remains fully usable.

Printed reports and generated PDFs are produced separately, still use Arial, and are unchanged by any of this. If a screen looks half-styled immediately after an upgrade, refresh once with Ctrl+F5.

#### The menu panel

The navigation menu sits as its own panel on the left with space around it.

| | |
|---|---|
| **Narrow it** | The ☰ button at the top left switches between the full menu and a strip of icons. Hold the pointer over an icon to see what it is. URRS remembers your choice on that computer. |
| **On a phone or small tablet** | The menu is hidden. Tap ☰ to slide it in over the page; close it with ☰ again or by tapping the dimmed area. |
| **Long menus** | The panel scrolls on its own; the ☰ button in the top bar is always reachable. |
| **Where you are** | The current module is shown with a lighter highlight, bold white text, a white icon and a bar at its edge. If you are inside a submenu, its parent stays open. |

You only see the modules your account may open. The menu never grants access on its own — every screen checks your permissions again when you open it.

#### The bar across the top of every page

| What you see | What it is |
|---|---|
| Building icon and a name | The **office** you are working in. Every figure on the page belongs to it. Hidden on narrow screens; the Dashboard also names it. |
| Circle with your initial | Your **account menu**: your name and username, Change Password, and Logout. |

Small screens hide the office to leave room; it remains available from the Dashboard.

### 4.3 Loading Indicator

When you navigate to a new page, save a record, or perform an operation, a brief loading indicator appears on screen. This confirms the system is working and also prevents accidental duplicate submissions. For PDF downloads and print actions, a short message appears while the file is prepared.

### 4.4 Messages and Confirmations (v2.32.0)

URRS shows all of its messages in its own windows and notices. The browser's own pop-up boxes are no longer used.

- **Result of an action.** After you save, delete or activate something, a message appears at the top of the page. A green (success) or blue (information) message closes by itself after a few seconds. A red (error) or amber (warning) message stays until you close it with ×, because it explains why something did not happen.
- **Notices in the corner.** Some pages report a problem in the lower-right corner, for example when report data could not be loaded. Errors and warnings stay until closed; other notices close by themselves.
- **Confirmation windows.** Before an action that is hard to undo (activating an OR range, deleting an office, clearing remarks, restoring or downloading a backup), a window explains what will happen and shows the details, such as the range numbers or the file name. Nothing happens until you choose the action's button. **Cancel**, × and the Esc key all cancel. Clicking outside the window does nothing. Clicking the button twice does not repeat the action.
- **Error wording.** If a database or system problem stops an action, the message says so in plain words and asks you to try again or tell the ICT administrator. Technical details go to the system log, not to the screen.

---

## 5. Official Receipts Workflow

### 5.1 What Is an Official Receipt?

An Official Receipt (OR) is a government document issued to acknowledge collection of money. Every payment received must be covered by an OR.

### 5.2 Viewing the List of Official Receipts

Each filter above the list carries a label, and the two date boxes state which is the start of the range and which is the end. The line above the table — for example "**2,146** receipts on record" — follows what you have filtered to, and reads "match these filters" once a filter is applied.

A receipt covering several fees shows the first two on the list; hold the pointer over the description to see all of them, and the printed list shows every line. The receipt's own page always shows the full detail.

When nothing matches, the page says which filter to widen rather than only reporting that nothing was found.

Click Official Receipts in the sidebar. The list shows OR Number, Date, Payor Name, Fund, Description, Payment Mode, and Total. Most recent receipts appear at the top.

The list shows 15 receipts a page. Below it, **First** and **Last** go straight to the first and the last page, **«** and **»** go one page back or forward, and the numbers open a nearby page; the current page is highlighted. On the first page **First** and **«** are greyed out, and on the last page **»** and **Last** are. Every page keeps your search, fund and dates.

The Description column shows the Preset Fee Description or Picker Label for each receipt, which is the exact description selected from the preset-fee picker when the OR was issued, for example Career Service Examination - Professional, HGE, Training Fee, or Authentication Fee. When a receipt covers more than one line item, each distinct description appears on its own line.

When you open a receipt, the Issued By field under Receipt Information shows the full name of the staff member who issued it, in proper Title Case.

### 5.3 Issuing a New Official Receipt

**Step 1: Open the New OR Form**
Click Official Receipts in the sidebar, then click **Issue OR**. The form opens as a window over the list, so closing it with **Cancel** (or the X) puts you back where you were. A receipt you issue is numbered from **your own office's** OR range only (section 9.4).

**How the form is arranged (v2.39.0).** On a computer screen the form has two columns:

| Left column | Right column |
|-------------|--------------|
| **Receipt Header**: OR Number, OR Date, Agency, Collecting Officer | **Fund** and **Payor** |
| **Payment Mode** and its details | **Nature of Collection**: the lines and the **Total Amount** |

**Cancel** and **Issue receipt** are at the bottom of the window. On a tablet or phone the parts are shown one below the other in the same order. When the lines card is narrow, each line's search box takes its own row and the Copies, Unit Price and Amount boxes are labelled under it.

**If receipt numbers are running low.** When the OR numbers left (in the active range, plus any numbers returned by deleted receipts) are at or below the **Low OR Number Alert Threshold**, a **Low Official Receipt Number Alert** window opens with the active OR range, the number remaining and the threshold. Choose **OK, I understand** and continue; a yellow notice stays at the top of the form. From v2.36.0 the window comes back after the number of issued receipts set in **Low OR Number Alert Frequency** (section 10.3; after every receipt unless changed). Reloading the page, opening a new tab or signing in again does not bring it back by itself. If the numbers run out, a red **Official Receipt Numbers Used Up** window appears and receipts cannot be numbered until an administrator activates a new range (section 9.4). The page re-checks every two minutes and when you return to it, so receipts issued by other users are taken into account.

**Step 2: Fill in Payor Information**
Enter the payor's full name and confirm the Date. **Collecting Officer** is chosen from your office's active signatories (Maintenance, Signatories); an officer who is not listed must be added there first.

From v2.40.0 the form opens with the cursor already in **Payor**, so you can type the payor's name straight away. If the browser kept a name from before, it is selected and your typing replaces it. If the Low OR Number Alert opens first, the cursor returns to Payor after **OK, I understand**.

**Step 3: Select the Fund**
Fund, account code, collecting officer, bank and participant names are **combobox** fields: click the box and choose from the list, or start typing to narrow the list, then press **Enter** (or click) to pick; **Up/Down** move through the list and **Esc** closes it. Fund, account code and collecting officer accept only what is in their list. Bank and participant names also accept a new entry: keep typing and it is used as typed (it will be offered next time).

The Fund list shows only the funds your office may use for new receipts (v2.38.0). If your office has a default fund, it is already selected and its account codes are ready in the first line; choose another fund from the list if the receipt belongs to it. If the form says **New receipts cannot be issued**, your office has no active funds, is inactive, or your account's office no longer exists: ask an administrator (section 10.2).

Choose the correct fund:

| Code | Fund |
|------|------|
| 01 | General Fund |
| 02 | Trust Fund |
| 03 | Training Fund |
| 04 | Special Fund |

Ask your supervisor if unsure.

**Step 4: Add Line Items**
The form opens with one blank line ready, so you can enter the first item without clicking anything. Press **Alt+L** at any time to jump to the first line's search box.
1. Choose a fund first (the account code box stays disabled until you do). Then, in the account code box, type the fee name or code. The list narrows as you type.
2. Click the correct fee. The system fills in the description and standard amount automatically.
3. Review the amount and edit it if the actual amount differs from the preset.
4. If the receipt has more than one item, click **Add Line** (or press **Alt+A**) for each additional item.

A line you added but left completely blank is ignored when you issue the receipt. A line with anything in it must be complete: if a line has an amount or text but no account code chosen from the list, or an account code but no amount, the receipt is not issued and the line is marked with what is missing. Complete the line or remove it with its trash button.

The Total Amount at the bottom updates automatically as you add or modify items.

Some fees bring other fees with them. If the fee you chose is set up to include the Legal Research Fee or the Photo Capture fee, those lines appear immediately, shaded and marked with a padlock and a note saying they were added automatically. The total includes them.

You cannot type in an automatic line. To remove one, change or remove the fee that brought it in — the automatic line follows. If you had already added the Legal Research Fee yourself it stays exactly as you entered it, and is not added a second time.

These two fees exist under the Trust Fund only, so they are never added to a receipt under another fund.

**Editing a receipt you already issued.** When you open an issued receipt, its automatic fee lines are shown exactly as they were collected — the same account code, description and amount. They are not recalculated from today's Preset Fee settings, so a receipt keeps what it was issued with even if an administrator changes those settings later.

An automatic line on an issued receipt has a delete button. It is removed only if you delete it deliberately; editing another line on the same receipt never removes it. Delete it only when the fee genuinely should not have been collected.

**Step 5: Choose the Payment Mode**
Under Payment Mode, select how the payor paid. Only the fields for the mode you select are shown:

| Mode | Required Fields |
|------|----------------|
| Cash | None |
| Check | Drawee Bank (pick a bank used before, or type a new one), Check Number, Check Date |
| Money Order | MO Number, MO Date |
| LDDAP | LDDAP Number, LDDAP Date |
| EFT | EFT Source, Reference Number, EFT Date |

For LDDAP, enter the LDDAP number and its date. The receipt will not save if either is blank.

For EFT, choose the EFT Source from the list: Landbank Link.Biz, PESONet, InstaPay, GCash, or Maya. You may also type another approved channel. Then enter the Reference Number and EFT Date. All three are required.

Switching the payment mode instantly hides the previous mode's fields and shows the new one's. Nothing is carried over by mistake.

**Step 6: Enter Participant Names (if required)**
Some fees, particularly Training Fund fees, take an individual participant name for each copy. When you select such a fee, a Participants section appears below the line item with one box per copy: **Participant 1**, **Participant 2**, and so on. With 1 copy there is one box. Change the number of copies and the boxes follow at once; names already typed are kept.

- Enter the full name of each participant, or pick one already used on this office's receipts. Names are automatically converted to uppercase.
- A name may be left blank. A blank box, or one with only spaces, is not saved and nothing is printed for it: no empty line, no "N/A". The receipt is saved without it.
- The names never change the amount: the amount follows the number of copies.
- The names are printed on the receipt in the order they were typed, numbered 1, 2, 3, skipping the blank ones.

**One copy only.** If an administrator has turned off **Allow Multiple Copies** for a fee (Maintenance, Preset Fees, section 9.2), its Copies box shows 1 and cannot be changed; pointing at it says why. Choose another fee on the line and Copies can be changed again. A receipt that still asks for more than one copy of such a fee is refused, with the line named, and nothing is saved.

**Step 7: Review and Submit**
Double-check all information, then click **Issue Receipt**. An OR number is assigned automatically.

**If no confirmation arrives.** When the connection drops while a receipt is being issued, URRS says it has no confirmation. Keep the form open and click **Issue receipt** again. If the receipt was already saved, URRS opens it and no second one is made; check that it matches what you entered. If you closed the form, look for the receipt in the list before issuing it again: a new form makes a new receipt.

**Using a different OR number.** The OR Number box is locked. To use another number, click **Edit OR Number** and type it; **Use Automatic Number** locks the box again. The number must be in your office's active range, written the way the range writes its numbers, and not already on a receipt; otherwise the receipt is refused and nothing is saved. Every number changed by hand is recorded in the Audit Log with the user, the time, the number URRS would have assigned and the number used. Numbers you skip are not lost: URRS still issues them.

If something required is missing (the OR date, fund, payor, collecting officer, or a detail of the chosen payment mode), the receipt is not sent: each missing field is marked with a short message beside it, the cursor goes to the first one, and everything you typed stays on the form. Fill in the marked fields and click Issue Receipt again.

If the account codes of the selected fund cannot be loaded, a red message appears above the lines with a **Try again** button. Click it to load them again. Lines are never filled with another fund's codes.

### 5.4 Editing an Existing Receipt

Find the receipt in the OR list and click the Edit (pencil) button.

Any field can be edited, including the fund, account code, amount, and participant names. The OR date cannot be after today, here and when issuing. A line with an amount but no account code is refused: choose the code or remove the line.

**Every edit is kept in the Audit Log.** The entry holds the whole receipt before and after, including its lines and participant names, and its note says what was changed. The entry of a deleted receipt holds the whole receipt too. Entries made before this version show only the payor and the old total.

The OR Number box is locked. Click **Edit OR Number** to change it, or **Keep the Original Number** to undo. The new number must be in one of the office's OR number ranges, written the way the range writes its numbers, and not on another receipt. The old and new numbers are recorded in the Audit Log.

If you change the Number of Copies: existing participant names are preserved and new blank fields are added if the quantity increases, or excess fields are removed if the quantity decreases. This happens immediately without a page refresh. A blank name is not saved, as when issuing.

**A fee later set to one copy.** A line issued with more copies of a fee that has since been set to one copy keeps its copies: the Copies box is locked and pointing at it says the line is kept as issued. The receipt can be edited and saved as it is. Raising the copies of such a line, or adding a new line of that fee with more than one copy, is refused.

Click Save Changes when done.

**If the account codes do not load (v2.33.1).** A red message says why, for example that the server could not be reached. The receipt then **cannot be saved**: without the account codes the form cannot show every participant name, and saving it could remove them. Choose **OK**, reload the page and make your changes again. If it keeps happening, tell the ICT administrator.

**Participant names are always shown.** The saved names are shown on the receipt's first line that takes participant names, wherever it is on the receipt, with at least one box per saved name, so they are kept when you save. When a description no longer ends with "(N copies)", the copies are worked out from the amount and the fee.

**A receipt that is already reported.** When a saved DCAR, a recorded deposit or a saved RAAF already counts the receipt, the page names them and asks before saving. It also asks when the new date or fund is already reported. You can choose **Save anyway**; then check those reports, and save or submit them again if they changed. Cancelling or deleting shows the same notice. The Audit Log marks the entry "Already reported" and lists the reports. URRS knows only what was saved in it, so a report that was only printed gives no notice.

Only users with Edit OR permission can access this function. Edit only receipts that have not yet been officially submitted. If a receipt has been used, cancel it and issue a new one.

### 5.5 Cancelling a Receipt

Find the receipt and click Cancel. Confirm when prompted. The status changes to Cancelled. Cancelled receipts are never deleted; they remain in the system for audit compliance.

### 5.6 Printing a Receipt

From v2.34.0 every Print goes through the same checks, whether you click **Print** (or press **Alt+P**) on the receipt's page, the print icon on the receipt list, or a button on the print view.

1. URRS reads the receipt again from the database and shows a **Print OR No. …** window with the OR number, date, payor, amount and fund. **Check that the paper form loaded in the printer has the same OR number.**
2. Click **Open PDF to Print** (or press Enter). The PDF opens in a **new tab whose title is "OR Number: …"**. Print from that tab, and close it when done. Each receipt always opens in its own new tab; an older tab never changes to show a different receipt.
3. If the receipt already has a recorded print request, URRS shows **This Official Receipt Has Been Printed Before**, with the date, time, user and outcome of the last recorded attempt. **Cancel** stops; **Print Again** prints the same receipt and records it as a reprint.

**When the Print OR No. … window does not appear (v2.35.0).** An administrator can turn off step 1 under **System Settings → OR Pre-Print Confirmation** (section 10.3). Print then opens the receipt's PDF directly; from the receipt list it opens in the same tab, and **Back** returns to the receipt. Check the OR number on the PDF against the paper form before you print it. The **Printed Before** warning still appears for a receipt that was printed before, and every print is still recorded in Print History.

**Print History.** The receipt's page shows a Print History panel: every print request made through URRS, by whom and when, and how far it went:

| Shown as | Meaning |
|----------|---------|
| Print request initiated / Reprint requested | You confirmed the print; the PDF had not been delivered yet |
| PDF opened for printing | The PDF was delivered to your browser |
| Sent to the printer queue | The LX-300 job was accepted by Windows |
| Print dialog opened | The print view's print dialog opened |
| Print request failed | Nothing was printed; the reason is shown |

None of these means the paper came out correctly: URRS cannot see the printer. Check every printed receipt. Receipts issued before v2.34.0 was installed show **History unknown**: they may have been printed before tracking began.

**LX-300 (dot-matrix) printing.** The LX-300 button is no longer on the receipt's page. Receipts are printed from their PDF.

**Deleting a receipt of a used-up range.** Deleting frees the OR number, which puts a used-up range back in use. If the receipt belongs to a range with no numbers left, it is not deleted at once: your request and reason go to a **bonded officer** of the same office.
- The receipt stays, and counts in reports, until the request is approved.
- Any bonded officer of the office decides, including the one who asked. Approving your own request is allowed, and is recorded as **Self-approved** in the Audit Log and on the Deleted Receipts page. The officer must be marked **Bonded** under Signatories and sign in with their own account. An Alternate Cashier cannot approve.
- Both approving and rejecting need **remarks**.
- If the receipt was changed after the request, it cannot be approved. Reject the request and ask again.

**Deleted receipts.** Go to **Official Receipts**, then **Deleted receipts**. It lists every deleted receipt of your office with who deleted it or asked, the reason, who approved it and the remarks. Choose the eye button to see the whole receipt. Requests waiting for approval are at the top, and the dashboard tells the officers who can decide. Receipts deleted before the Audit Log named the office are shown to administrators only.

**Deleting a printed receipt.** If a print request is recorded for a receipt, the Delete window warns you. Deleting gives the OR number to the **next** receipt issued, so if the paper form was already printed on, use **Cancel OR** instead. A reissued number that was printed under a deleted receipt triggers the Printed Before warning.

Participant names appear on the printed receipt when present.

The printed receipt layout is identical for every payment mode. Cash, LDDAP, and EFT are marked with an X in the Cash box. LDDAP shows its number and date, and EFT shows its source, reference number, and date, in the same area used for Check and Money Order details.

---

## 6. Search and Filtering

### 6.1 Using the Search Bar

Type any part of the information you are looking for:

- Payor name
- OR number
- Amount
- Participant name
- Description or Picker Label, for example Professional, HGE, Authentication, or Training

The list updates automatically after a brief pause. Press Enter to search immediately.

Typing "Juan Dela Cruz" finds all ORs where that name appears as the payor or as a participant in a Training Fund or other eligible receipt.

### 6.2 Using Date Filters

Use Date From and Date To to filter by date range. These fields are pre-filled automatically with the current financial period each time you open the page. Change them manually if you need a different period.

The financial period rules used for the automatic defaults are:

- January 1 to January 20 for the first financial period of the year
- November 21 to December 31 for the final financial period of the year
- The 21st of a month to the 20th of the following month for all other financial periods

### 6.3 Using Fund Filters

Use the Fund dropdown to view records for a specific fund only. Combine with date and search filters for precise results.

---

## 7. Collections and Deposits Workflow

### 7.1 Recording a New Deposit

1. Click Collections and Deposits, then New Deposit.
2. Fill in Collection Date, Fund, Deposit Date, Deposit Mode (Cash, Check, EFT, or LDDAP), and Amount.
3. Additional fields appear based on deposit mode:
   - Check: Bank Name and Check Number
   - EFT: Reference Number
   - LDDAP: Office and LDDAP Number
4. Add Remarks if needed. Click Save Deposit.

Record a separate deposit for each fund. Do not combine multiple funds in one deposit entry.

### 7.2 Summary of Collections and Deposits PDF

Apply date and fund filters, then click Download PDF. The report lists, for each fund, every collection date with its OR numbers, the amount collected, the deposit details, and how that day's deposit compared with that day's collections.

**Daily Deposit Variance.** This column answers one question for a single date: was that day's deposit short, over, or exact?

    Daily Deposit Variance = Amount Deposited - Total Collections (for that collection date)

| Value | Meaning | Status |
|-------|---------|--------|
| Positive, e.g. +700.00 | The deposit exceeded that day's collections by 700.00 | Over-Deposit |
| Negative, e.g. -250.00 | The deposit was 250.00 less than that day's collections | Under-Deposit |
| 0.00 | The deposit matched the collections exactly | Balanced |

The variance belongs only to its own date. A discrepancy on one day is never carried forward onto later days, so every balanced day shows 0.00.

Before v2.18.0 this column was called Running Balance and showed a cumulative figure with the opposite sign. An over-deposit of 700.00 printed as -700.00 and then repeated on every following day, which made balanced days look unbalanced. Reports issued before that version should be read with this in mind.

**Overall Deposit Variance.** At the foot of each fund, and on the index page for multi-fund reports:

    Overall Deposit Variance = Total Deposits - Total Collections (for the whole period)

It is the same subtraction over the whole period, so the daily variances always add up to it. The report checks this automatically and prints a note if the two ever disagree.

**REMARKS.** Below the table, before the signatures, the report explains each date that needs explaining, for example:

    1. 08/25/2026 - Over-deposit of PHP 700.00. Amount deposited was PHP 1,060.00 against total collections of PHP 360.00.

Balanced days are not listed. If a deposit carries a remark recorded when it was entered, that remark is quoted as the explanation. The report never invents a reason for a variance: if no one recorded one, none is shown. To document a reason, edit the deposit (Collections and Deposits, then the pencil icon) and type it in the Remarks field; it then appears in this section.

If every day balances, the section states that no daily deposit variance was identified, so a reviewer can tell that the check was made.

The same figures appear on screen in Collections and Deposits and in the CSV export.

**With all offices shown** (administrators), each office has its own row for a fund and date, with its own variance, status and remarks, so one office's shortage is not hidden by another's over-deposit. The totals cover all offices. To add or change a remark, choose the office first.

### 7.3 Remarks, with or without a deposit

A Remark explains the status of a collection date: why a deposit was not made, when it will be, or anything a reviewer should know. **You do not need a deposit to write one.**

1. In Collections and Deposits, click the **Remarks** button (the speech bubble) on the row for that date and fund. It is on every row, whether or not the date has a deposit. For a date that has no row at all, such as an office-closed day, click **Remarks** at the top of the page and choose the date and fund.
2. Type the remark. You may use several lines. It can be up to 1,000 characters; if it is longer, URRS tells you and keeps what you typed.
3. Click **Save Remarks**. To remove a remark, click **Clear Remarks**.

Saving a remark **does not record a deposit** and does not change any collection, deposit or balance figure. A deposit date, mode and amount are needed only when you record an actual deposit with **Add Deposit**. A note typed on a deposit stays with that deposit; both appear in the reports.

Remarks appear in the Daily Collection Report (section 8.5), in Print Preview and in the PDF.

---

## 8. Reports Module

### 8.1 Overview

Open **Reports** in the sidebar and choose a report. The **Reports** link at the start of every report's breadcrumb opens a page with a tile for each report your account may open. Date range fields are pre-filled with the current financial period automatically. Change them manually if needed.

### 8.2 Available Reports

| Report | Description |
|--------|-------------|
| Daily Collection Report | Collections for a selected date range, with totals per fund |
| Collection Analysis | Collections, requests and copies for a period, by service, fund and payment mode (see 8.2.1) |
| Official Cashbook | Formal cashbook per fund, formatted for printing, with the active deployment office name |
| Detailed Collection Report | All ORs with amounts broken down per fund column |
| Daily Collection Accountability Report (DCAR) | Reconciles a day's physical cash, checks, money orders, LDDAP, and EFT against system records; reports BALANCED, OVER, or SHORT per fund and overall |
| Summary Collection Report | Annual or custom-period collection summary |
| Accountable Forms (RAAF) | Report of Accountability for Accountable Forms |
| Fund Remittance Report | Two-page A4 PDF for Trust and Training funds |
| Summary of Collections and Deposits | Running balance and variance per fund |

The sidebar label for the Daily Collection Accountability Report is **Accountability (DCAR)**. The full official title appears on the report header and in the generated PDF.

#### Navigation Labels vs. Official Report Titles

Sidebar and menu names are chosen for easy navigation and may differ from the official title printed on the generated PDF. The two are maintained separately, so the navigation name a report is filed under never affects the official title on the printed document. The two collection reports are the clearest example:

| Sidebar / menu label | Official title on the generated PDF |
|----------------------|-------------------------------------|
| Summary Collection | Summary Report of Collection |
| Detailed Collection | Report of Collection |

If an administrator renames a menu item in a future update, the official report and form titles stay exactly the same.

#### Detailed Collection Report: the Certification

The Certification at the end of the Detailed Collection Report PDF names exactly the OR numbers listed in the report, that is, the receipts dated in the selected period that are not cancelled or deleted. Consecutive numbers are written as one range; a gap (a cancelled or deleted receipt, a receipt dated in another period, or a new OR booklet) starts a new range:

- one range: "Official Receipt Nos. 11904711 - 11905112 inclusive were actually issued by me";
- several: "Official Receipt Nos. 11553105 - 11554000 and 11904001 - 11904710 were actually issued by me";
- one receipt: "Official Receipt No. 11905256 was actually issued by me".

A long list wraps over several lines and, if needed, continues on the next page; the end of the list always stays with the second paragraph and the signatures. The configured OR ranges are not used: only receipts actually on the report are certified.

#### 8.2.1 Collection Analysis

Go to **Reports**, then **Collection Analysis**. The page opens already showing the current reporting period; you do not have to run anything first.

**Choosing what to analyse.** Set **From** and **To**, or use a shortcut: Today, This Week, This Month, Current Reporting Period or Previous Reporting Period. Optionally choose a **Service / Collection** or a **Fund**. Under **Advanced filters** you can also narrow by **Payment mode** or **Account code**. Choosing a shortcut or changing a list updates the page immediately. After typing a date or an account code, press **Analyze** to update the figures; until you do, the line above the figures says which period they still show.

**The service list matches your filters.** **Service / Collection** lists only the services actually collected for the chosen dates, fund, payment mode and account code, and it updates as soon as you change them. If the service you had chosen is still available, it stays selected. If it is not, the list goes back to **All services**, a note tells you, and the figures update. A period with no collections shows only **All services**. If the From date is later than the To date, a message appears and nothing runs until you correct it.

**The four headline figures.**

| Figure | What it counts |
|--------|----------------|
| Total collections | The sum of the receipt lines in the period, after filters |
| Requests | The number of official receipts issued (not the number of lines) |
| Copies requested | The number of copies those receipts cover — see below |
| Average per request | Total collections divided by requests |

**Requests and copies are different numbers.** One receipt can cover several copies: a request for ten authenticated copies is one request and ten copies. Ask for "how many requests" and "how many copies" from the same screen.

**Services are listed once, whatever the number of copies.** Receipts record the copies in the description, for example "AUTHENTICATION OF ELIG. (1 copy)" and "AUTHENTICATION OF ELIG. (10 copies)". The Service / Collection list shows that service once, and choosing it includes every one of those receipts. Names that genuinely contain brackets, such as "SDC TRACK 1 (May 4-7, 2026)" or "LEGAL RESEARCH FEE (LRF)", are listed exactly as they are. The receipt itself is never changed, and **Show transactions** includes a **Description as recorded** column showing the original wording with its copy count.

**How copies are worked out.** URRS does not store a copy count. A line for ten copies is recorded as one amount of ₱500.00 against an account code whose fee is ₱50.00, so the system divides the amount by the code's unit fee. Where a code has no unit fee, or the fee is ₱0.00 because the price varies per event, copies cannot be worked out. The page then says **not determinable** and tells you how many receipt lines are affected. Those lines are still included in every peso amount.

**Below the figures.**

- **Collection trend** — a chart by day, week or month depending on the length of the period. Use the buttons to switch between Collections, Requests and Copies. "View the chart as a table" shows the same numbers as text.
- **Services** — requests, copies and collections for each service, highest first.
- **Collections by fund** and **by payment mode** — each with its share of the period.
- **Transactions behind these figures** — click **Show transactions** for the individual receipts, 50 at a time.

**Comparison with the previous period.** Under Total collections the page states the difference from the preceding period of the same length, as an amount and a percentage. It reports the difference only; it does not judge whether collections are good or bad.

**Print and export.** **Print** produces a clean printout without the filter controls. **Export** downloads the same figures as a CSV spreadsheet. Both use exactly the figures shown on screen.

**What is excluded.** Cancelled and deleted receipts are left out of every figure on this page.

### 8.3 Generating a Report

1. Go to the report from the sidebar.
2. Verify or adjust the From Date and To Date.
3. Click Generate or View Report to preview on screen.
4. Click Download PDF or Print PDF to save or print.

For best PDF results, use Chrome or Edge.

### 8.4 Official Cashbook

The Official Cashbook displays a formal chronological record of all collections for a selected fund and period. The location line on the Cashbook header displays the name of the active deployment office as configured by your administrator under Administration, Office Management. This ensures every installation automatically prints the correct office name without any manual editing.

### 8.5 Daily Collection Accountability Report (DCAR)

The DCAR is the official daily collection reconciliation tool. It compares what the collecting officer physically has on hand against what URRS recorded for a chosen day, fund by fund, and reports whether each fund and the day overall is BALANCED, OVER, or SHORT. All funds with collections that day are reconciled on one screen.

**For administrators and Regional Viewers.** The DCAR and the Accountable Forms report (RAAF) are made by each office for itself; there is no combined one for the region. While all offices are shown, these two pages ask you to choose an office first.

1. Open Reports, then Accountability (DCAR). The Collection Date defaults to today; change it to review any past day. The screen automatically lists every fund that had collections on that date.

2. Summary card at the top of the page: a large, color-coded panel shows Total Collections Recorded, Total Counted, the Difference, and the overall accountability status. You can tell at a glance whether the day balances without scrolling.

3. For each fund the screen shows its own card:
   - The system-generated collection summary and OR number range (read-only)
   - A Cash Count table: enter the quantity of each bill and coin; amounts and the cash total update instantly. The 200-peso bill is included.
   - A Non-Cash table: enter the count and amount for Checks, Money Orders, LDDAP, and EFTs
   - A live reconciliation result with a BALANCED, OVER, or SHORT badge and the peso difference for that fund

4. Grand Reconciliation at the bottom lists every fund side by side and rolls them into the overall total and status. Add an optional Remark to explain a variance.

5. Totals and statuses recompute automatically as you type. There is no Recalculate button. Press Tab or Enter to move to the next field.

6. Click Save DCAR to record the report for that date. Use Print Preview or Download PDF for an audit-ready A4 copy.

7. **Remarks.** A panel below the Grand Reconciliation shows the remarks recorded in Collections and Deposits for the selected date (section 7.3), fund by fund, including any note typed on a deposit. They are printed in a **Remarks** section after the Grand Reconciliation, in both Print Preview and the PDF, together with the report's own remark. A date with no remarks has no Remarks section. Remarks are edited in Collections and Deposits, not here.

A cancelled OR is still counted in a fund's Total ORs Issued because the receipt number was used, but it contributes nothing to that fund's recorded collections.

---

## 9. Master Data Maintenance

### 9.1 Account Codes

Go to Maintenance, then Account Codes to add, edit, or search account codes. Each code is linked to a fund and carries a Nature of Collection description.

**Adding a code.** Choose the fund, then choose or type the Nature of Collection. When the codes of that nature are numbered one after the other (as the seminar fees are), the next code is filled in and cannot be changed. For any other nature, type the code yourself.

When you create a new account code and you have permission to manage Preset Fees, the system will offer to take you directly to the Preset Fees screen to set the standard amount for the new code. This guided workflow saves time and prevents orphaned codes without fees.

### 9.2 Preset Fees

Go to Maintenance, then Preset Fees to manage the standard amounts and labels for each account code. The Preset Fee Description is the label that appears in the OR picker and on the OR list's Description column.

**Adding a fee.** Choose the fund, then the Nature of Collection. When the codes of that nature are numbered one after the other (as the seminar fees are: 622-01-1, 622-01-2 and so on), the form fills in the next code, which cannot be changed. It follows the existing codes and is not an official approval. Saving creates the account code and its fee together. For any other nature, choose an existing code, or add one in Account Codes first.

**OR Description (Default).** Optional, up to 100 characters (86 on 613-series codes). It fills the Description when the fee is chosen on a receipt, where it can still be changed for that receipt only. When it is blank, the Picker Label is used. Changing it does not change receipts already issued.

To take individual participant names for a fee (for example, Training Fund examination fees), turn on **Require Individual Payee Names?** for that fee. The Participants section then appears on the OR form whenever an OR includes that fee, with one box per copy (one box for one copy). The names are optional: a box left blank is not saved or printed.

**Allow Multiple Copies.** Each preset fee has its own **Allow Multiple Copies** switch, in the Add and Edit Preset Fee windows. It is on for every fee unless you turn it off.
- **On:** the cashier sets Copies on the Issue Official Receipt form, as before.
- **Off:** Copies is fixed at 1 for that fee. The form shows 1 and does not let it be changed, and the server refuses a receipt that asks for more than one copy of the fee, an amount above one copy, or a description saying more than one copy. A fee set to one copy shows a **1 copy only** label in the list.
- Turning it off or on changes only new receipts and new or changed lines. Receipts already issued, and their reprints, are not changed.
- The switch is shown as **Not available yet** until the system administrator has imported `database/csc_or_preset_fee_copies.sql` (ask the system administrator). Until then every fee allows multiple copies.

**Category and Subcategory.** Each fee carries a Category and a Subcategory, which decide the section it prints under on the Trust Fund Remittance Report. Choose the Category first; the Subcategory list then shows only the subcategories belonging to it.

You may change these at any time. The report reflects the change the next time it is generated — no past receipt is altered.

A collection you leave unclassified prints under UNCLASSIFIED on the report rather than disappearing, so you can see what still needs attention.

**Subtotal grouping.** Subcategories that share a subtotal on the Trust Fund Remittance Report are grouped by the `subtotal_group` value on the subcategory. By default PPT, COMEX and Other Examinations share the "Examination-Related Fees" subtotal, and Special Eligibilities subtotals on its own. An administrator changes this in **Maintenance → Collection Classifications** (§9.2.4); the report follows it automatically.

**Add Legal Research Fee / Add Photo Capture Fee.** Switch either of these on and the corresponding line is added automatically whenever an OR includes this fee. Both switches appear for Trust Fund (02) fees only, because those two account codes exist under the Trust Fund alone.

The amount charged is the amount on the Legal Research Fee or Photo Capture fee record in this same screen. Change it here and every receipt issued afterwards uses the new figure.

### 9.2.1 Reading the Trust Fund Remittance Report

The Trust page of the Fund Remittance Report is arranged in levels, from the widest grouping down to the individual collection:

| Level | What it shows | How it looks |
|-------|---------------|--------------|
| Section | A. Examination-Related, B. Non-Examination-Related | Dark full-width bar |
| Subgroup | PPT, COMEX, Clearance/Certification, and so on | Light indented bar |
| Collection | The individual collections and their amounts | Ordinary indented rows |
| SUBTOTAL | The total for one subgroup or band | Bold, ruled above |
| TOTAL | The total for a whole section | Bold, ruled more heavily |
| GRAND TOTAL | All Trust collections for the period | Heaviest, most prominent |

Special Eligibilities has its own SUBTOTAL and is not included in the Examination-Related Fees subtotal. Both are then added into TOTAL — Examination-Related Collections, so nothing is counted twice.

**If an amber warning line appears** at the foot of the report, the collections it printed do not add up to the Trust Fund total recorded for that period. This nearly always means a collection uses an account code that has not been set up in Account Code Maintenance; such collections print under UNCLASSIFIED. Report it to your administrator before submitting the report. The report deliberately does not adjust itself to balance.

Collections that do not belong to any of the named non-examination groups appear as **Others/Miscellaneous**, the fourth subtotal within section B, and are included in the Non-Examination total.

The groupings come from the Category and Subcategory of each account code, set in Account Codes (§9.2.2) or Preset Fees (§9.2). The categories and subcategories themselves are kept in Collection Classifications (§9.2.4). Changing a classification there changes the report the next time it is generated; no past receipt is altered.

### 9.2.1a Reading the Training Fund Remittance Report

The first column, **Nature of Collection**, shows the **Description entered when each OR was issued**, for example "Orientation-Workshop on the 2025 ORA OHRA (November 18-19, 2026)", not only the fee's Picker Label ("2025 ORA OHRA").

- Receipts with the same description **and** the same rate print as **one line**, even under different account codes. Their totals and participants are added. Descriptions count as the same when they differ only in capital letters or spacing; any other difference, such as a date or a note like "(LESS 20%)", keeps them apart.
- The same description at **different rates** prints as separate lines, one per rate, so every line shows its rate.
- **Total no. of participants** is the line total divided by the rate, as before.
- A receipt with **no** description prints under its fee's Picker Label, joining the line of receipts whose description reads the same. With no Picker Label either, it prints on its own line under its account description.
- Lines are combined only within the same section (Trainings Conducted, Other Income). The grand total is not affected.

To have receipts appear on one line, give them the same description when issuing them. The report reads the descriptions as they were saved; no receipt is changed.

### 9.2.3 Account Description on reports

The **Account Description** column on the Summary Report of Collection and on the Official Cash Book shows the description recorded on the receipt line — the text entered when the OR was issued. Where a line carries no description of its own, the account code's Nature of Collection is shown instead.

Both reports show the same text for the same receipt line, on screen and in the PDF.

**Copy counts are combined.** Clearance and certification receipts record how many copies were paid for — "(1 copy)", "(3 copies)". On the Summary Report those are added together into a single line without the count:

```
613-02   PPT EXAMINATION FEE               600.00
```

rather than one line per copy count. The receipt itself is unchanged and still prints the count, and the Official Cash Book still shows it, because that report lists each receipt line separately. Only the Summary Report combines them, and only the description is shortened — never an amount.

A description is shortened only when it *ends* with a count in brackets. Wording such as "Copy of Certificate Fee" is left exactly as written.

**Why the Summary Report may show a code more than once.** Because the description comes from the receipt line, and the same account code can be collected under different descriptions, the Summary Report shows one row per description:

```
628-06   CORRECT. PERSONAL INFO RECORD    1,500.00
628-06   CORRECTION OF BIRTHDATE            750.00
```

Each row carries only the amount collected under that wording. Fund totals and the grand total are the same as they have always been — the money is simply shown across more lines.

A receipt keeps the description it was issued with. Renaming an account code today does not change how earlier receipts read on either report.

Account Description is not the same as Category or Subcategory. Those decide which **section** a collection prints under on the Trust Fund Remittance Report.

### 9.2.2 Classifying an Account Code

**Maintenance → Account Codes** is where an account code's classification is set. This decides the section its collections print under on the Trust Fund Remittance Report.

Add or edit a code and choose:

- **Category** — the active categories in Collection Classifications (§9.2.4), for example Examination-Related Collections and Non-Examination-Related Collections.
- **Subcategory** — the list shows only the subcategories belonging to the Category you chose, so an invalid combination cannot be selected. A Category with no subcategories shows **N/A** and the field is disabled.

Both are optional. Codes outside the Trust fund need no classification, and a Trust code left unclassified prints under **UNCLASSIFIED** on the report rather than being left off — so nothing is ever lost, and you can see what still needs attention in the Classification column of the list.

**This is the same classification shown in Preset Fee Maintenance (§9.2), not a separate one.** Change it in either screen and both — and every report — follow immediately. Account Codes is the more complete screen, because it reaches codes that have no preset fee.

Only users who can manage Account Codes can change a classification. Every change is recorded in the audit log with its before and after values.

**When the change takes effect.** Reports classify using the code's current setting at the time the report is generated. If you reclassify a code and then re-run an earlier period's report, that report shows the new grouping. No receipt is altered and the Grand Total never changes — only the section a collection prints under. If you have filed a report with COA, keep the filed PDF.

### 9.2.4 Managing the Categories and Subcategories

**Maintenance → Collection Classifications** holds the lists that Account Codes and Preset Fees offer under Category and Subcategory. They set the sections, order and subtotals of the Trust Fund Remittance Report. The page is for administrators: it needs the **Collection Classifications** permission, which is off for everyone until an administrator ticks it in User Management, under Maintenance. It applies from the user's next sign-in.

Each category is a card with its subcategories. The numbers show how many account codes use each entry.

- **Add a category.** Click **Add Category**, type the name and choose its position. It goes last unless you choose another place.
- **Add a subcategory.** Click **Add Subcategory** on the category's card. The category is filled in and cannot be changed, so a subcategory always belongs to the card you started from.
- **Edit.** Click the pencil button to change a name, a position or, for a subcategory, its subtotal. Account codes keep their classification; they simply show the new name.
- **Move.** In the Add or Edit window, set **Position** to First or to After another entry.
- **Deactivate.** An entry that no account code uses has a **Deactivate** button. It is then no longer offered for account codes. Nothing is deleted, and **Reactivate** brings it back. To deactivate an entry that is in use, first give its account codes another classification in Account Codes.

Names are saved in capitals and can have up to 80 characters. URRS refuses a name that is already used, and a name that would make two different lines of the report read the same.

**Subtotal on report.** A subcategory has its own subtotal, or shares one with others in the same category. Choose **A new shared subtotal** and name it for the first subcategory, then choose it for the others. To rename a shared subtotal for all its subcategories at once, click **Rename** at the foot of the card. Subcategories that share a subtotal are printed together, where the first of them stands.

**What changes on reports.** A new entry prints only when account codes use it and have collections in the period. Until then every report is exactly as before. A changed name, position or subtotal appears on every Trust Fund Remittance Report generated afterwards, **including one for a past period**. Receipts, amounts and the Grand Total never change. Keep the PDF of each report you have submitted.

If someone else changed the same entry while your window was open, URRS saves nothing and shows the current details. Open the window again to make your change. Every change is recorded in the Audit Log with its old and new values.

### 9.3 Signatories

Signatories belong to your **own office**: each office keeps its own list and its own Prepared by / Approved by defaults.

**Bonded collecting officer.** Tick this on a signatory who is a bonded collecting officer. Only those names are offered in **Collecting Officer** on Issue OR, and an Alternate Cashier may choose only those. Everyone already listed starts as bonded; untick the ones who are not.

Go to Maintenance, then Signatories to manage the authorized signatories whose names appear on official reports. Keep this information current before generating end-of-period reports.

### 9.4 OR Number Ranges

Ranges, recycled numbers and low-number alerts are kept **per office**. You see and activate only your own office's ranges. An administrator sees the office chosen at the top of the page, else their own; the page says whose ranges it shows.

Go to Maintenance, then OR Number Ranges to add and activate receipt booklet number series. Enter the Received Date and whether the booklet was newly received or carried over as a beginning balance. The system automatically skips OR numbers that have already been issued when activating a range.

**Adding a range.** A new range is saved for later. It does **not** become active, and the range in use goes on issuing. This is so even for an office's first range: activate it when you are ready to issue from it. The list shows how many numbers each range has and how many are left.

**What a range must be.** Digits only, as printed on the forms, with a starting and an ending number, both required. The ending number cannot be before the starting one. Its numbers must be free: not in a range any office already has, and not on another office's receipt. URRS names the office that has them.

**Deleting a range.** Only a range entered by mistake can be deleted. The active range, and a range whose numbers are on receipts, are kept, so another office cannot register the same numbers. A range entered twice can be deleted when another range of your office covers the same receipts.

**Which number comes next (v2.33.2).** New receipts are numbered only from the **active range**, start and end included:
1. First, a number freed by a deleted receipt (the recycled pool), oldest first, **if it belongs to the active range**.
2. Otherwise the range's next unused number. A number already on a receipt, for example one entered by hand, is skipped.

Recycled numbers from other ranges stay in the pool, listed on this page, and are used again only if their range is activated again. When the active range is used up, nothing is issued until another range is activated.

**Activating a range.** Choose **Activate** on a range that still has numbers. A window shows the office, the range you are activating and the range now in use, with the numbers left in each. Choose **Activate range** to go ahead, or close the window to change nothing. If the range in use still has numbers, give a reason. The result then appears at the top of the page:
- **Success:** the range and its next OR number.
- **Error:** the range is used up or no longer exists, or someone changed the active range after you opened the page. Nothing is changed and the active range stays active.

Every range added, activated, recomputed or deleted is recorded in the Audit Log: who did it, the range activated and the one it replaced, the numbers left and the reason. A refused activation is recorded as **or_range_refused**.

### 9.5 Legacy System Export

Go to **Import & Export**, then **Legacy System Export**. You need the **Legacy System Export** permission, which an administrator grants in User Management under the Maintenance section. Without it the menu entry does not appear. Permissions load when you log in, so log out and back in after it is granted.

**What this function does.** It converts receipts issued in URRS into the database files required by the CSC legacy system, `ORREC.DBF` and `ORDET.DBF`, so the legacy system can use them for the required COA reports. URRS never changes the legacy database itself, and generating files never changes any receipt in URRS.

- **Do not manually edit** the generated DBF files.
- **Do not rename** the generated files.
- **Always back up** the existing legacy database before updating any legacy database files.

> **IMPORTANT.** Never manually modify, rename, or partially replace `ORREC.DBF` or `ORDET.DBF`, and never copy them directly over the legacy system's own files — add them with the import program in Step 8. Always back up the existing legacy database before importing. If the legacy system is open or being used on another workstation, close it before updating the database.

#### Before You Begin

1. Make sure the receipts to be exported have already been **issued in URRS**.
2. Confirm the correct **date / coverage period**.
3. Make sure you can reach the **legacy system database folder** on the legacy computer.
4. Make sure the **legacy system is not being used** when its database files will be updated.
5. **Back up the existing legacy database** before copying the generated files.
6. **Never manually edit** the generated DBF files.

#### How to Export Receipts to the Legacy System

The same ten steps appear on the screen beside the form, with the step you are on highlighted.

**In URRS**

**Step 1 — Select the Coverage Period.** Choose the dates of the issued receipts you want to send to the legacy system, then click **Preview Export**. Example — From: July 21, 2026 · To: August 19, 2026. Receipts dated on or before your office's **Legacy Cutoff Date** (System Settings, section 10.3) are already in the legacy system, so URRS will not let you export them. If the date has not been set, the page says so and nothing can be exported until an administrator sets it.

**Step 2 — Review the Records.** URRS shows how many receipts and receipt details the period contains, the total amount, and whether the URRS figures and the export figures match. Read them carefully. The reconciliation table has four lines, and every one must say **MATCH**:

| Line | URRS | Export |
|---|---|---|
| OR records | Receipts in URRS for the period | Records in `ORREC.DBF` |
| OR detail records | Receipt lines in URRS | Records in `ORDET.DBF` |
| Total amount | Total of the receipts in URRS | Total of `ORREC.DBF` |
| Total of detail lines | Total of the receipts in URRS | Total of `ORDET.DBF` |

**Step 3 — Check for Problems.** If URRS lists a problem, **do not continue**. Each problem says which receipt is affected and what to correct. Fix it in URRS, then click Preview Export again.

- *Shortened values.* Some legacy fields are smaller than in URRS — a receipt line description holds 120 characters in URRS but 50 in the legacy system — so a few long values may have to be shortened. URRS lists every one, with the OR number, the field, the original text, what will be stored and how many characters are lost. Continue only if you accept them. An OR number, fund number or account code can never be shortened: if one does not fit, the export is stopped.
- *Exported before.* URRS tells you if the period, or any of its receipts, was exported before: the same period, an overlapping period, or individual OR numbers. For the same period it shows: "This coverage period has previously been exported. Generating the files again will create a new export package containing the selected records. No existing URRS records will be modified." The legacy import in Step 8 refuses receipts that are already there, so nothing is added twice.

**Step 4 — Generate the Legacy Database Files.** Tick the confirmation box and click **Generate Legacy DBF Files**. URRS creates `ORREC.DBF` and `ORDET.DBF`, checks both files, and tells you when it is done. Nothing in URRS is changed. If there are shortened values or an earlier export, there is a tick box for each as well. If a receipt changed after you previewed, URRS asks you to preview again.

When it finishes, the **EXPORT COMPLETE** page shows the Export ID (for example `EXP-20260914-0001`), the coverage period, the number of OR records and details, the total, and confirms the files passed the URRS export validation.

**Step 5 — Download and Save the Files.** Click **Download Legacy Export**. You receive **one ZIP file** containing a folder named `URRS_IMPORT`. Both `ORREC.DBF` and `ORDET.DBF` are inside it, so you always get them together. Save it where you can find it, such as the Desktop or a USB drive. **Do not rename the files, and do not open them in Excel or any other program.**

The folder also holds `APPEND.PRG` (the import program), `READ-ME-FIRST.txt` and `EXPECTED-TOTALS.txt`. You can download the same package again from Export History for 30 days.

**On the legacy system computer**

**Step 6 — ⚠ Back Up the Legacy Database.** On the legacy computer, copy the **entire legacy database folder** (normally `C:\OR\Data`) to a safe place before changing anything. **Keep this backup.** Step 9 permanently removes records that were deleted in the legacy system. After that, this backup is the only copy of them.

**Step 7 — ⚠ Close the Legacy System.** Close the receipt system on **every computer** that uses it. If it is open anywhere, the database files are locked and could be damaged.

**Step 8 — Add the Receipts to the Legacy Database.** Copy the **whole `URRS_IMPORT` folder** from the ZIP into the legacy database folder. **Do not** take `ORREC.DBF` or `ORDET.DBF` out of the folder on their own: they have the same names as the legacy system's own files and would replace every receipt already there.

**Check before continuing:** the file `C:\OR\Data\URRS_IMPORT\APPEND.PRG` must exist. If it is in another folder (for example `Downloads`), the import cannot run.

Then add the receipts with the import program included in the folder:

1. Start **Visual FoxPro 9** (not the receipt system).
2. In the Command window type `CD C:\OR\Data` and press Enter.
3. Type `DO URRS_IMPORT\APPEND.PRG` and press Enter.

**Wait for the message "Appended … ORREC and … ORDET records."** If that message does not appear, stop here and do not reindex. If Visual FoxPro says the file does not exist, the `URRS_IMPORT` folder is not inside `C:\OR\Data`; copy it there and type the two commands again.

The program checks everything before it writes. If any receipt is already in the legacy system, it adds nothing and lists the OR numbers in `URRS_IMPORT\DUPLICATES.TXT`. No `.CDX`, `.IDX` or `.DBT` files are included. They are not needed: the legacy system rebuilds its own index in Step 9.

**Step 9 — Reopen the Legacy System.** Open the receipt system normally and choose **Reindex all Data Files**, so it can find the new receipts. When it finishes, move the `URRS_IMPORT` folder out of the database folder so it cannot be added twice.

**Step 10 — Verify the Legacy Reports.** Generate the required COA report for the same period. Compare it with `EXPECTED-TOTALS.txt` in the ZIP and with this export in URRS: the number of receipts, receipt numbers, dates, amounts, details and totals must all match. If they do not match, restore the backup from Step 6 and report the difference to the system administrator, quoting the Export ID.

#### If something goes wrong

URRS shows a short message and an Export ID such as `EXP-20260914-0007`. Give that ID to the system administrator; the technical detail is in the system logs under the same ID. No package is produced from a failed export.

#### Payment modes

The legacy system recognises only Cash, Check and Money Order. LDDAP and EFT receipts are exported as Check, with the LDDAP or EFT reference number and date carried in the cheque fields. The payment mode will read as Check in legacy reports.

#### Export History

The foot of the screen lists recent exports: Export ID, date and time, user, coverage period, OR and detail counts, total, file names, validation result and status (Ready to download, Downloaded, Failed). Every export is also written to the audit log.

You see, open and download only your own office's exports. Administrators see every office's, with the office named. An export that is not tied to one office, such as one made while all offices were shown, is for administrators only.

---

## 10. Administration

### 10.1 User Management

Go to Administration, then User Management to create, edit, and deactivate user accounts.

Each user account has the following permission groups:

| Group | Controls |
|-------|---------|
| Maintenance | Funds, account codes, preset fees, signatories, OR ranges, backup, data import/export, legacy system export, system settings |
| Transactions | Issue, edit, cancel, and delete ORs |
| Reports | Access to each individual report module |
| Administration | Audit log, data sync, collections and deposits, office management |

Permissions within each group are assigned independently. Grant only the permissions each user needs for their role. Users who do not have any permission in a group will not see that group's menu section.

**Who is in URRS, and their office, role and password come from IMIS.** Staff sign in only through IMIS (there is no URRS password). Roles are:

| Role | What it can do |
|------|----------------|
| **Collecting Officer** | Issues, edits and cancels receipts for **their own office only**; runs every monthly report (including Collections & Deposits, Fund Remittance, RAAF and the Cash Book); records deposits; keeps the office's OR number ranges, since they know which booklets are on hand, and keeps the office's signatories (including who is bonded). Someone with no office cannot issue. |
| **Alternate Cashier** | A colleague designated to issue receipts for their own office while the collecting officer is away. Same access as a Collecting Officer, but cannot be named as the collecting officer on a receipt: the name must be a bonded signatory (section 9.3). The receipt and the Audit Log still record who actually issued it. Remove the role in IMIS (or on the Collecting Officers page) when the officer returns. |
| **Regional Viewer** | Reads the receipts and reports of **every office**, and can narrow by office. Cannot issue or change anything, including the DCAR count and the RAAF details. |
| **Administrator** | The developer or focal person. Not tied to an office: sees every office, manages offices, officers, funds, codes and fees. Office checks (such as "Not in URRS") are never shown for administrators. |

Change a role or an office in **Collecting Officers** (section 10.2a), not here.

### 10.2 Office Management

Go to Administration, then Office Management. Each office that **issues receipts** is listed here: the CSC field offices and satellite offices, plus the regional support units that have their own cashier (**HRD, MSD and ESD**). Other divisions (ORD, PSED, PALD, LSD) have no cashier and are not listed.

Every office is its own island for receipts: its OR numbers, ranges, signatories, deposits, remarks and reports are separate. An office does not see another office's receipts; only Administrators and Regional Viewers see all of them.

**Every receipt has an office.** An administrator who belongs to no office must choose the office before issuing a receipt or adding an OR number range. Someone else whose account is not placed in an office cannot save until their unit is set in IMIS. A legacy import is saved for the office it was uploaded for, whoever runs it.

**Saving as an administrator.** A DCAR, RAAF details, a deposit, a remark or a Data Sync import is saved for one office. Choose that office at the top of the page first; the page then says which office you are saving for. While all offices are shown, nothing is saved. The Audit Log names the office when it is not your own.

| Setting | What it does |
|---------|--------------|
| **IMIS unit code** | Links the office to IMIS so staff land in the right office. Required when adding an office and **cannot be changed once set**. |
| **Office status** (Active / Inactive) | Whether the office is in use. Personnel in an inactive office cannot issue new receipts. |
| **Funds for new Official Receipts** and **Default Fund for OR Issuance** | Which funds personnel of the office may choose on Issue OR, and which one is preselected. |

**The office list.** Search by name, address or contact, and filter by status or by fund setup (**Funds selected**, **Not set yet (every fund)**, **No active funds**). Each row shows status, funds (default starred), and a link to the office's collecting officers. A **Details needed** badge marks an office whose address or contact is still "N/A" (offices added by a sync from IMIS start that way). **View** opens an office; **Edit** changes it.

**Adding or editing an office.** Click **Add Office** (or **Edit**). Fill in the office information (name, address, contact, IMIS unit code, status), then choose the funds personnel may use and the default fund. If a change removes a fund or leaves the office with no funds, URRS shows what will happen and asks you to confirm. Receipts already issued never change.

**Deleting an office.** Not allowed once the office has issued receipts or has users. Make it **Inactive** instead.

**Who may use which fund on Issue OR:**

| The user's office | Funds offered |
|-------------------|---------------|
| Funds never set | Every fund, nothing preselected |
| Active funds set | Only those, with the default preselected |
| No active funds, or inactive office | None: the form explains and Issue receipt is disabled |
| No office (not an Administrator) | None: "Your account is not placed in an office"; ask an administrator |
| Administrator | Every fund (their own office's default is preselected) |

### 10.2a Collecting Officers

Go to Administration, then **Collecting Officers**. This page keeps URRS and IMIS in step. A person is a collecting officer **only through their IMIS role**; there is no other way in.

- **Sync from IMIS** pulls the offices and officers from IMIS: adds missing cashier offices (with their IMIS code) and updates the role, position and office of people who have signed in before.
- **Give someone a URRS role.** Search IMIS staff by name, choose a role, and save.
- **Change a role** inline in the table. Changes are sent to IMIS and recorded in the Audit Log.
- **Reassign to another office.** Choose the new office, the effective date, order number and remarks. This is recorded in IMIS as a real HR reassignment, so you need the IMIS permission to reassign employees; otherwise URRS says to ask HR.
- **Remove** takes away the URRS role in IMIS.

You cannot change your own role or office here. A reassignment dated in the future reaches URRS only after IMIS applies it (at the person's next sign-in, or **Sync from IMIS**). If IMIS cannot be reached, the page says so and changes nothing.

### 10.3 System Settings

Go to Administration, then System Settings to configure the office name shown in certain reports, the dot-matrix printer name for ESC/P printing, and other office-wide settings.

**Whose settings.** The agency name is one for all offices. Every other setting belongs to one office. Administrators see and change the office chosen at the top of the page, or their own when all offices are shown; the card names it. An office that has not saved its own yet uses the earlier shared values, except the printer and the Legacy Cutoff Date, which start empty.

**LX-300 Printer Name.** The office's own dot-matrix printer, as a shared path such as `\\computer\printer`. The job is sent by the URRS server, so the server must be able to reach that printer. A receipt goes only to the printer of the office that issued it. Leave it empty if the office prints from the PDF.

**Low OR Number Alert Threshold.** A whole number from 1 to 999 (10 unless changed). When that many OR numbers or fewer remain, staff issuing receipts see a warning on Issue Official Receipt, and the dashboard shows it too. A change takes effect immediately. Any other value is refused when you save.

**Low OR Number Alert Frequency (v2.36.0).** How many more receipts must be issued before the Low Official Receipt Number Alert window appears again, while the numbers stay at or below the threshold. A whole number from 1 to 999; **1** unless changed, which shows it after every receipt, as before v2.36.0. The threshold still decides *whether* numbers are low; this decides only *how often* the window appears.

- **First alert.** When the numbers first reach the threshold, each user gets the window the next time they open Issue Official Receipt.
- **After that.** The window appears again for that user once the set number of receipts has been issued after they chose **OK, I understand**. Receipts issued by anyone count. With 10: at once, then after 10 more receipts, then 10 more, and so on.
- **What counts.** Only receipts actually issued. A refused or abandoned receipt does not count, and neither does viewing, printing, editing or cancelling a receipt.
- **Reloading.** Reloading the page, opening a new tab or signing in again does not bring the window back by itself.
- **Changing the number.** It applies to the receipts counted since your last OK. If that count already reaches the new number, the window appears once at once.
- **A new OR range,** or numbers that stop being low (the threshold lowered, the range extended), starts again: the next time numbers are low, the window appears at once.
- **Not affected.** The yellow notice on Issue Official Receipt and the dashboard notice always show while numbers are low. **Official Receipt Numbers Used Up** and **No Active OR Number Range** always appear at once, whatever this setting says, and receipts still cannot be numbered beyond the active range.

Only users who can open System Settings can change it, and it applies to everyone in that office. Receipts issued by other offices do not count. Your ICT administrator must import `csc_or_low_or_alert_acks.sql` once; until then the window appears after every receipt.

**OR Pre-Print Confirmation (v2.35.0).** A switch, **On** unless changed. It applies to everyone in the office and only users who may open System Settings can change it.

- **On:** every Print first shows the **Print OR No. …** window: the receipt's OR number, date, payor, amount and fund, a reminder to check that the paper form in the printer has the same OR number, and the print history. The PDF opens only after **Open PDF to Print**.
- **Off:** Print skips that window and opens the PDF directly.

Turning it off does **not** turn off the other safeguards. URRS still reads the receipt fresh from the database and refuses to print if it does not match the OR number on screen. It still shows **This Official Receipt Has Been Printed Before** for a receipt printed before, and still records every print in Print History. Each change of the switch is recorded in the audit log. The change applies from the next Print, also on pages already open. After **Save Settings**, a message confirms the new state; if the save fails, the message says so and nothing is changed.

**Legacy Cutoff Date (v2.41.0).** The last day this office's legacy OR system issued receipts of its own, before URRS took over. Each office sets its own; for the Regional Office it is 5 May 2026. Check it against the newest `ORDATE` of the office's own receipts in the legacy `orrec.dbf`.

- The **Legacy System Export** (section 9.5) only exports periods that start the day after it, so receipts already in the legacy system are never sent there twice. The page shows the first day an export may start.
- **All offices together:** the export must start after the latest cutoff date of the offices that have receipts. It does not run while one of them has no date.
- **Not set:** the export does not run and says so. Leave it empty if the office never used the legacy system.
- The date must be a real date and cannot be in the future. Changing a saved date asks you to confirm first; **Keep** puts the saved date back. Each change, with the old and new date, is recorded in the audit log.
- Until v2.40.0 this date was in the program's configuration file, so every office installed from a package received the Regional Office's date. After updating to v2.41.0, set it here; until you do, the export will not run.

### 10.4 Backup and Restore

**Automated backups.** Go to Administration, Backup and Restore, Automated Backups. URRS makes a complete backup of the database at the end of every reporting period (the 20th of January to November, and December 31) and every calendar month, without anyone signing in. The ICT administrator must set up the scheduled task once (the system administrator knows how).

On this page you can:

- See the last good backup, when the scheduled task last ran, and the next backups due.
- Read alerts. Backup problems also appear on your dashboard.
- Press **Create full backup now** for a backup at any time. A window asks you to confirm, shows the backup while it runs, then shows the file, size and check results. It does not affect the scheduled ones, and others can keep working, though pages may be slower. If you leave the page, the backup continues and its result appears in the history.
- Press **Test configuration** to check the folder, tools and permissions.
- Read the history. **Restore tested** means the backup was actually loaded into a temporary database and matched. **File checks only** means the file looked complete but no restore could be tried. **Late** means it was made after its due date, usually because the server was off, and holds the data as of when it was made.
- Download a backup. It holds every record in URRS, including user accounts, so keep it secure. Each download is recorded in the Audit Log.
- Change the settings: the due time, the backup folder, alert email, Google Drive and automatic deletion.
- Add a daily backup: under Settings, tick **Also make a daily backup** and choose the time. It starts within about 5 minutes of that time if the server is on. If the server is off, one backup is made soon after it next starts.
- Change the backup folder with **Change…**. You see the drives and folders on the server, not on your own computer. Open a folder, or create one, then press **Use this folder**. URRS says whether it can be used and refuses unsafe places. Backups already made stay where they are.

Files are named for their cutoff date, for example `Full-SQL-Backup-as-of-Nov-20-2026.sql`. Only users with the Backup and Restore permission can see this page.

**Restoring.** A restore replaces the data of **every office**, so it takes two administrators.

1. The first administrator chooses the backup file on the Backup and Restore page, gives a **reason**, types RESTORE and selects **Ask for this restore**. The file is checked in full. Nothing changes yet.
2. Another administrator opens the same page. It shows who asked and why, when the backup was made, and **what would be lost**: receipts made, changed or deleted after the backup, and how many other records there are now and in the backup.
3. That administrator types RESTORE and selects **Approve and restore**, or withdraws it. The one who asked cannot approve. A request not approved within a day lapses, and its file is deleted from the server.

While it runs, everyone else sees that URRS is closed for a moment, and nothing they send is saved. The restore waits for saves already under way; if one takes too long, it does not start. URRS first makes a backup of the database as it is; if that backup cannot be made, nothing is restored. The page then names that file, which is also listed under Automated Backups, so a wrong restore can be put right by restoring it. To put user accounts back as well, switch on **Include user accounts** when asking.

**If a restore fails,** URRS puts the database back as it was, by itself. If that is not possible, or the server stops halfway, URRS stays closed: administrators can open Backup and Restore only, and must restore the file it names. If that page does not open either, the ICT administrator must load that file on the server. After a repair on the server, `php artisan restore:unblock` opens URRS again.

**Receipts to Enter Again.** Payors still hold the paper copies of receipts made after the backup. Each office finds its own from the notice on its dashboard:

- **Enter again:** issue the receipt from its paper copy, typing its own OR number, with the same total. The number is held for that receipt: it is not given to any other. The receipt then leaves the list by itself. If its range is missing too, add the range first.
- **Change again** or **Delete again:** do so, then tick it off.

Deposits, remarks and saved reports made after the backup are counted, not listed, and must be done again.

If the message says the backup is from an older version, the ICT administrator must run `php artisan migrate` on the server before anyone continues.

Keep at least one copy away from the server computer, on Google Drive or an external device.

**The office in the Audit Log.** Each entry names the office whose record it is about, which can differ from the office of the person who made the change. Use the **Office** filter to see one office's entries. A dash means the entry is about something all offices share (such as a fund, a user or a backup), covers all offices, or was made before offices were recorded.

### 10.5 Import and Export Data

Go to Import & Export, then Transfer Codes, Fees & Users to transfer account codes, preset fees, and user records between URRS installations. This module is useful when setting up a new Field Office installation with the same account codes as an existing office.

**Data Sync.** Import & Export, then Data Sync, takes receipts, deposits and remarks to another office as a CSV file, or adds another office's. An import only adds: a receipt that is already here is never changed. Each receipt is checked first, and one that cannot be right is refused and listed with the reason, while the rest are still added. A receipt is refused when:

- its OR number is not valid, or is in the file more than once;
- a date does not exist or is after today;
- its fund or mode of payment is unknown, or a payment detail (such as the check number) is missing;
- it has no lines, or its lines do not add up to its total.

Correct it at the office it came from, export again and import the new file; what was already added is skipped. Do not open and save the file in Excel, because that changes the dates. Receipts whose number is outside this office's OR number ranges are added, but listed so you can check that the file is for this office. The Audit Log names every receipt an import added.

### 10.6 Legacy System Export

From v2.42.0 this module is under Import & Export. See §9.5.

### 10.7 Legacy Data Import (v2.41.0)

Brings the receipts of your office's old OR system (the legacy Visual FoxPro program) into URRS, once. Go to **Import & Export, Legacy Data Import**. You need the **Legacy Data Import** permission (User Management, Administration card), and the **Legacy Cutoff Date** must be set in System Settings (§10.3). Nothing is written to URRS until the last step, and that step can be undone.

**Before you start.** Make sure Automated Backups are set up (§10.4): the import needs a verified backup made in the last 24 hours. On the legacy computer, ZIP the whole legacy folder (for example `C:\OR`) while nobody is using the old program.

**The steps.**

1. **Upload.** Choose the ZIP and select **Upload**. An archive with unsafe contents is refused as a whole. If the same file was already imported, a warning says by which batch.
2. **Choose folder.** URRS lists every folder that holds `orrec.dbf` and `ordet.dbf`. Choose the folder the old program really used (at the Regional Office, `OR/Data`). Folders whose names suggest a backup or a test copy are marked, and a URRS export package (a folder with `APPEND.PRG`) cannot be chosen.
3. **Check mapping.** **What to do now** at the top lists the three things to do and how many old funds still need a choice.
   - *Do these receipts look right?* Check the first receipts as URRS reads them. If names show odd characters or the dates or amounts look wrong, do not continue: choose another folder, or ask your ICT administrator. If a file is cut short, the page says so; the other receipts are read normally.
   - *Which URRS fund does each old fund go to?* An old fund with the same number and name as a URRS fund is chosen for you. Any other old fund starts as **Choose a fund…** and must be given a URRS fund, or **Do not import these receipts** (its receipts are then rejected). Beside each fund, **Check** says whether the choice has the same number and name, or needs a second look.
   - *Confirm.* Tick **I checked the receipts and the funds above** and select **Confirm the mapping**. The button stays unavailable, with a note saying why, until every old fund has a choice and the box is ticked.
4. **Validate and preview.** The page shows what is needed: the confirmed mapping and the **Legacy Cutoff Date**. If the date is not set, the page explains it and offers **Set it in System Settings** (or says who to ask). Choose the **Import Starting Date**, the first OR date to import, then select **Validate and preview**; a message asks you to keep the page open while URRS reads the receipts (about a minute for a large office). URRS reads every receipt and sorts it. Nothing is imported yet.
   - **Eligible:** will be imported.
   - **To review:** you decide (see step 5).
   - **Excluded:** dated before the Import Starting Date, deleted in the old system, dated after the Legacy Cutoff Date (a URRS receipt the export sent to the old system), or already imported.
   - **Rejected:** cannot be stored as it is, for example an unknown fund or payment mode, or an OR number inside your active OR range.

   **Import Starting Date.** It opens with January 1, 2018; change it to any date. Receipts dated on or after it are included, with their lines; earlier ones stay only in the old system. There is no end date to choose: URRS finds the latest eligible receipt in the old files and shows it as **Latest eligible OR date found**, never later than the Legacy Cutoff Date. The preview also shows how many receipts are left out as too early, and how many have a missing or invalid OR date (these are rejected; URRS never gives them a date). If no eligible receipt is dated on or after your date, the page says so.

   To use another date, select **Change it and validate again**. Until you do, the figures stay those of the date last validated and **Import** stays closed. Only the receipts in the preview can be imported. To bring in older receipts after an import, upload the files again and choose an earlier date; receipts already imported are left out.

   The summary shows the totals by fund and year, the reasons, and the lines without an account code, which are imported under **UNCLASSIFIED**. The CSV download lists the exceptions (or every receipt) for checking.
5. **Decide.** The page opens with **What to do now**: three steps, each saying what is still missing.
   - *Step 1, decide the receipts that need your review.* Select **Decide them now**. Each reason has a card that says in plain words what it means and what to check. Press **Import** or **Skip** on each receipt's row (one click), or use **Import all** or **Skip all** on a card. **Undo choice** makes a receipt undecided again. A receipt whose OR number is already in URRS can only be skipped: the receipt in URRS is never replaced. The progress bar shows how many are left; after the last decision the page moves on to step 3 by itself.
   - *Step 2, a recent backup.* If no verified backup was made in the last 24 hours, the page says so. With the Backup & Restore permission, select **Make a backup now** and wait about a minute on the page. Without it, ask a user who has it.
6. **Confirm and import.** *Step 3* lists what will happen: how many receipts are imported, skipped and not imported. If something is still missing, a **You cannot import yet** box names it, with the fix next to it. When nothing is missing, tick the confirmation and select **Import**. URRS writes everything in one step and checks the result; if anything does not match, nothing is imported. A large import can take several minutes: keep the page open until the result appears. If the batch shows *The import was stopped because it took longer than this computer allows*, nothing was imported; ask the administrator to give MySQL more memory (Installation Guide, Part B step 9), then validate the batch again and import it.
7. **Reconcile.** The batch shows what was imported and skipped, with totals by fund and year. Compare them with the old system's reports.

**After the import.** Imported receipts appear in the receipt list and in reports on their original dates. They are read-only: they cannot be printed, edited, cancelled or deleted, and the Legacy System Export never sends them back to the old system. Their page says they were imported.

**Import history (v2.42.0).** The Legacy Data Import page lists every import attempt, newest first, including uploads that were refused and imports that failed. Filter by date, by who started it, by status, by file name or by undo status, and sort the list. Each row has **View details** and, for an imported batch, **Preview undo**. When an action is not possible, the button is greyed out and the reason is written under it. At the bottom, **Import and undo audit trail** lists every step of every import and undo; these entries cannot be edited or deleted.

**Inspecting a batch.** **View details** opens the batch: the file, who imported it and when, the counts, the receipts with what happened to each (imported, skipped, removed by undo, or kept by an undo and why), the undo attempts and the batch's own audit trail.

**Undo one import.** You need the **Undo a legacy import** permission.

1. Open the batch and select **Preview undo** (or use **Preview undo** in the history). The preview changes nothing. It says whether a **complete**, a **partial** or **no** undo is possible, and shows how many receipts would be removed with their lines, how many are kept and why, and anything to note first.
2. Read the reasons any receipt is kept, and the notes (for example, a DCAR saved later for the same dates, or a Data Sync export of these dates).
3. Make sure a verified backup from the last 24 hours exists; **Make a backup now** is on the page if you have the Backup & Restore permission.
4. Tick the confirmation, type the batch code and select **Undo this import**, then confirm in the dialog.

The undo removes only the receipts this import added, and only the lines it added with them, in one step: all of them or none. It never touches receipts issued in URRS, other batches, OR number ranges, the next OR number, funds, account codes, offices or settings. The batch, its history and the audit trail stay.

**Why a receipt can be kept (blocked).** A receipt is removed only if it is exactly as imported. It is kept, and the reason shown, when it was changed after the import, a line was added to it or one of its lines is gone, participant names were added to it (removing the receipt would delete them too), it has print history (a printed receipt is a paper record), or it is no longer marked as imported by this batch. Resolve the reason if that is appropriate (for example, remove participant names that are not needed), then undo again: the next preview includes it. A printed receipt needs an authorized correction, not an undo.

**Partial and interrupted undo.** If some receipts are kept, the batch becomes **Partly undone**; undo it again later for the rest. If anything goes wrong while an undo runs, the whole step is rolled back, nothing is changed, and the attempt is recorded as failed; you can try again. An undo of many receipts can take a few minutes: keep the page open until the result appears. If an attempt shows *The undo was stopped because it took longer than this computer allows*, ask the administrator to give MySQL more memory (Installation Guide, Part B step 9), then undo again. If the preview no longer matches (something changed after you opened it), the undo is refused and changes nothing; open the preview again.

**Undo all legacy imports.** You need the **Undo all legacy imports** permission. Select **Undo all legacy imports…** on the Legacy Data Import page. The preview lists every batch that still has receipts in URRS, newest import first, with what would be removed and kept for each; **Inspect** opens a batch's own preview. Tick the confirmation, type **UNDO ALL LEGACY IMPORTS**, and select **Start Undo All**. The page then undoes one batch at a time and shows real progress. A batch that changed since the preview is left untouched and reported. Keep the page open; if it is closed or the connection drops, the batches already undone stay undone, and the job can be continued or stopped later from the Legacy Data Import page. The final result says which batches were undone completely, partly, or not at all.

**What an undo cannot do.** It cannot recall paper receipts, printouts, reports already submitted, or receipts already sent to another office by Data Sync. The preview warns when it can tell that reports or a Data Sync export were made after the import.

**Imports made before version 2.42.0.** Receipts imported by version 2.41.0 were recorded when URRS was updated to 2.42.0, and can be undone in the same way. A change made to them before that update cannot be detected; the preview says so.

**Cancel.** A batch that has not been imported can be cancelled; its uploaded files are deleted. Uploaded files are also deleted automatically 30 days after a batch ends.

**"PHP's zip extension is turned off on this computer."** The URRS computer cannot open ZIP files yet, so the upload is greyed out. Nothing was stored or imported. The administrator turns on `extension=zip` in `C:\xampp\php\php.ini`, then clicks **Stop** and **Start** beside Apache in the XAMPP Control Panel (Installation Guide, Part B). Then upload the ZIP again. The Legacy System Export needs the same setting and shows the same message.

---

## 11. Documentation Module

The Documentation section in the sidebar provides in-system access to:

| Page | Content |
|------|---------|
| User's Manual | This manual |
| What's New | Release notes for current and past versions |

Use the search bar at the top of any documentation page to find specific topics. Type at least 2 characters to begin searching. Matching text is highlighted. Press Enter to cycle through matches.

---

## 12. Keyboard Shortcuts

| Shortcut | Action |
|----------|--------|
| Alt+I | Issue a new Official Receipt (Dashboard and Official Receipts list) |
| Alt+A | Add line item on the OR form |
| Alt+L | Go to the first line item on the OR form |
| Alt+F | Focus the fund selector on the OR form |
| Enter (in search box) | Search immediately |
| Tab or Shift+Tab | Move between form fields |
| Escape | Close a dialog or clear search |
| Arrow keys | Navigate the account code dropdown |
| Ctrl+P | Print from the PDF viewer |

---

## 13. Troubleshooting

**Cannot Log In**
Re-type credentials carefully and check Caps Lock. Wait 15 minutes if locked after 5 failed attempts. Contact your administrator if the account remains inaccessible.

**Cannot See a Menu Item**
Contact your administrator to grant the required permission. Reports and Maintenance sections only appear when you have at least one permission in that group.

**Participant Name Fields Not Appearing**
Verify the selected account code has **Require Individual Payee Names?** turned on in Maintenance, Preset Fees (613-series codes never take names). Try re-selecting the code from the dropdown to refresh the participant block.

**The Copies box shows 1 and cannot be changed**
The fee is set to one copy: Allow Multiple Copies is off for it in Maintenance, Preset Fees. Ask an administrator if the fee should allow more copies.

**Date Fields Show Wrong Default Period**
The system pre-fills dates with the current financial period on page load. If dates seem incorrect, manually set the desired range and click Generate. Contact IT if the issue persists; the server clock may need adjustment.

**Office Name Not Appearing on Cashbook**
An administrator must configure the active deployment office under Administration, Office Management. Select the correct office and click Save. The Cashbook will immediately use the selected name on the next report generation.

**A fund is missing from the Fund list on Issue Official Receipt, or the form says New receipts cannot be issued (v2.38.0).** The list shows only the funds active for your office. An administrator can check your office in User Management and its funds in Office Management (section 10.2). A fund removed from your office while you had the form open is refused when you issue: reload the form.

**Print Button Does Not Work**
Verify the printer name in Maintenance, System Settings, matches the Windows printer name exactly. Check printer power and connections. Try Chrome or Edge with pop-up blockers disabled for the system address.

**A PDF Is Not Generating**
Allow pop-ups for the system address in your browser settings. Check the Downloads bar at the bottom of the browser. Wait a few seconds and try again.

---

## 14. Frequently Asked Questions

**Q: Can I search for a receipt by the participant's name?**
A: Yes. Type the participant's name in the OR list search bar. The system finds all ORs where that person is listed as a participant.

**Q: Why are the date fields already filled when I open a report?**
A: The system calculates the current financial period and pre-fills From Date and To Date automatically. You can always change them.

**Q: What if I increase the Number of Copies on an existing OR?**
A: New participant name fields appear immediately. Existing names are preserved. No page refresh is needed. If the fee is set to one copy (Allow Multiple Copies off), the copies cannot be raised.

**Q: Must every participant name be filled in?**
A: No. A name left blank is not saved and nothing is printed for it. The number of copies, and so the amount, stays as entered.

**Q: What happens to cancelled receipts?**
A: They remain in the system marked as Cancelled and are never deleted. This is required for government audit compliance.

**Q: How does the Cashbook know which office to display?**
A: An administrator configures the active deployment office under Administration, Office Management. The Cashbook reads that setting automatically every time a report is generated.

**Q: Can two people use the system at the same time?**
A: Yes, with separate user accounts. Never share login credentials.

**Q: Can I export data to Excel?**
A: PDF reports are generated directly. CSV exports are available via Transfer Codes, Fees & Users and the Data Sync module (both under Import & Export).

---

## 15. Best Practices

**For All Users**
Use your own username and password. Log out when leaving your computer, even briefly. Double-check all information before saving. Use the correct fund for each transaction. Report any errors or unusual behavior to your administrator immediately.

**For Cashiers**
Issue the OR as soon as payment is received. Verify the payor's name spelling before saving. Enter participant names completely and accurately when the Participants section appears. If you make a mistake, use Edit if permitted, or cancel and reissue. Never alter a printed receipt by hand.

**For Accounting Staff**
Record deposits on the same day they are made. Match the deposit mode to the bank transaction slip. Review the Summary of Collections and Deposits at least weekly to detect discrepancies early.

**For Administrators**
Check Automated Backups regularly: it should show recent backups and no alerts. Keep a copy away from the server computer, on Google Drive or an external device. Configure the active deployment office under Administration, Office Management immediately after installation. Enable the need_payee flag in Maintenance, Preset Fees for all Training Fund and other eligible fee codes. Review the Audit Log periodically for unusual activity. Deactivate (do not delete) accounts of staff who have left.

---

## 16. Glossary of Terms

| Term | Definition |
|------|-----------|
| Account Code | Government number classifying a fee type |
| Audit Log | Automatic record of every system action |
| Cashbook | Government report listing all collections chronologically |
| COA | Commission on Audit |
| Collection | Money received, acknowledged by OR |
| Deposit | Bringing collected money to the bank |
| EFT | Electronic Fund Transfer |
| Financial Period | Official accounting cycles: Jan 1 to 20 (first), Nov 21 to Dec 31 (last), otherwise the 21st of the prior month to the 20th of the current month |
| Fund | Classification of government money: 01 General, 02 Trust, 03 Training, 04 Special |
| LDDAP | List of Due and Demandable Accounts Payable, Advice to Debit Account |
| Office Management | Administration module for maintaining the offices, each office's funds for new receipts and default fund, and the installation office |
| OR / Official Receipt | Legal government document acknowledging receipt of payment |
| OR Number Range | Series of OR numbers from a physical receipt booklet |
| Participant | Individual named in an OR for each copy of a qualifying fee; a name may be left blank |
| PDF | Portable Document Format, used for printing and digital submission |
| RAAF | Report of Accountability for Accountable Forms |
| Signatory | Authorized person whose name appears on official documents |
| URRS | CSC RO VIII Unified Receipts and Reporting System |

---

## 17. Contact and Support

| Issue | Contact |
|-------|---------|
| Forgotten password or account locked | System administrator |
| Missing permission | System administrator |
| Participant fields not working | System administrator (need_payee flag configuration) |
| Office not appearing on Cashbook | System administrator (Office Management configuration) |
| Printer issues | IT staff |
| System not loading or server error | IT staff |
| Incorrect data | Immediate supervisor or administrator |
| Report questions | Accounting or Finance officer |
| Bugs or feature requests | System administrator or IT staff |

---

*CSC RO VIII URRS | User's Manual | Version 2.8.0 | June 2026 | For Internal Use Only*


### Description line breaks on the Official Receipt

The **Description** on each collection line is what prints on the Official Receipt. Two things control how it appears:

**Automatic wrapping.** If a description is wider than the description column on the OR form, it continues on the next line automatically. It will never run into the Account Code column.

**Manual line breaks.** To decide where a line ends yourself, press **Alt + Enter** in the Description field. A new line starts at the cursor. The break is saved with the OR and is kept when the OR is edited or reprinted.

Pressing **Enter** on its own inside the Description field does nothing — it will not submit the form and will not add a line break. Use **Alt + Enter** for a new line.

A description can print on up to three lines. Anything longer is shortened with "…" so it cannot overlap the payee names or the Total on the pre-printed form. If that happens, shorten the description.



### Session expiry warning

URRS signs you out automatically after a period of inactivity, for security. Two minutes before that happens a message appears with a countdown:

- **Stay Logged In** — continue working on the same page. Your session is renewed in full.
- **Log Out** — end the session now and return to the login page.

If you do not respond before the countdown reaches zero, the session ends and you are returned to the login page with a "session expired" notice. You can log in again immediately.

The warning is the last two minutes of the normal inactivity period, not extra time. Unsaved work on the page is lost when a session ends, so choose **Stay Logged In** if you are part-way through entering an Official Receipt.

### Description length on Official Receipts

Each collection line's Description accepts up to 100 characters. A counter beneath the field shows how many you have used; it turns amber near the limit and red beyond it. If you exceed it, saving will tell you which line item is too long and by how many characters.

The limit on what you can type is separate from how the description prints. Long descriptions wrap automatically across printed lines, and **Alt + Enter** still inserts a line break where you choose.

Because the OR form has a fixed number of printed rows, very long descriptions use several of them — especially on the dot-matrix printer, where the description column is narrow. Descriptions of about 75 characters or fewer give the cleanest printed receipts.


### CFAG Remittance

The **Fund Remittance Report** (Reports → Fund Remittance Report) covers three funds, each on its own page: Trust, Training and **CFAG**.

Select the period and generate the report as usual. The CFAG page lists collections grouped by their nature — Rent Income, Income from Operations, Interest Income, Grants and Donations, Miscellaneous Income, Fines and Penalties, and Gain/Loss on Sale of Disposed Assets.

Any CFAG collection whose account code does not belong to one of those groups is shown under **Other Receipts**. Nothing is omitted from the report.

Each CFAG line shows the **Description entered when the OR was issued**, for example "Donation for the 2026 PCSA Fun Run on Sep 13, 2026". Receipts of the same account code with the same description and rate print as one line; a receipt with no description prints under the fee's Picker Label, else its account description.

Totals are taken from the actual Official Receipts issued in the period. Cancelled and deleted ORs are not included.
