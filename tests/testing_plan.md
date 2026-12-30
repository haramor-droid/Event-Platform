# Test Plan and Results

- Project: Event Discovery and Management Platform
- Document: Test Plan and Results
- Student: PJ-Amor Harakuta (224063596)
- Programme: BSc Computer Science (Software Engineering)
- Module: WIL
- Placement: Work-integrated learning at Teco IT Solutions
- Industry supervisor: Mr Samuel Moyo
- Academic supervisor: Dr. Kapuire
- Requirements version: 0.4 (draft, waiting for supervisor approval)
- Build tested: Git commit XXXXXXX dated DD/MM/2026
- Test period: 21/12/26 to 25/12/26
- Document date: 21 December 2026


## 1. Project Overview and Testing Objectives

The Event Discovery and Management Platform is a web application for finding and publishing local events. It is designed for phones first. Attendees can browse and save events. Organisers can publish them. An administrator approves every listing before the public can see it.

This document is the test plan for the platform. It also records what I found when I tested it.

I wrote the test cases from the requirements specification, version 0.4. Each case names the requirement it checks. This shows which requirements I have tested and which I have not.

My objectives are to:

- check that each Must Have and Should Have feature that is built works as the requirement says
- check that wrong input is refused
- check that each role can only open its own pages and data
- check the basic security protections, such as SQL injection, script injection, forged forms and unsafe uploads
- check that the main steps work on a phone and in Chrome, Firefox and Edge
- record the results honestly, including what I did not run and what failed

Each case has a letter for its area and a number, for example B12. The priority follows the specification. M means Must Have, S means Should Have and C means Could Have.


## 2. Testing Scope

In scope: every Must Have and Should Have feature that is built. Also the Could Have items that have a test case.

Out of scope, because they are not built:

- recurring events and series (OR-11 to OR-13, UR-12, SYS-04, SYS-05)
- password reset (UR-15)
- phone notifications (UR-16)
- publishing fees (OR-19)
- further images on a listing (OR-10, a Should Have that is not built yet)
- the daily engagement summary (OR-17)
- duplicating an archived listing (OR-18)
- trusted organisers who skip approval (AR-09)
- any other Could Have item that has no test case

The security cases in area G are checks that I do by hand with a browser and its developer tools. They are not a penetration test.

I test on one computer. Results on a different setup may not be the same.


## 3. Test Environment and Test Data

Environment: Windows with XAMPP. This gives me Apache, MySQL and PHP 8.x. I use Chrome, Firefox and Edge. I also use one real phone on the same Wi-Fi.

I use phpMyAdmin to check the database. I use Chrome developer tools and Lighthouse for layout, accessibility and speed.

Validation cases: the browser stops wrong input before it reaches the server. It does this with required, minlength, maxlength, the date minimum and the email and url types. For the server checks (A5, A15, B4, B5, B6 and B7), I add novalidate to the form tag in the browser tools and also delete any maxlength attribute on the field being tested, because novalidate does not remove maxlength. Then I submit the form

I create these test accounts first. Each password has at least 8 characters.

| Account | Role | Used for |
|---|---|---|
| admin1 | Admin | Review, moderation, users and categories |
| orgA | Organiser | Main organiser |
| orgB | Organiser | Ownership and access tests |
| attA | Attendee (with interests) | Saving, calendar, reminders and notifications |
| attB | Attendee | Second saver and suspension tests |

I create the test events through the site. Where needed, I change the status in phpMyAdmin. I need these events:

- one draft
- one pending
- one published in the future
- one published that starts today
- one rejected
- one removed
- one cancelled
- one archived
- one for each price type: Free, Amount and Range
- one in each town I use


## 4. Testing Approach and Methodology

All testing is manual and I do it myself. I follow the steps in each case. I compare what happens with the expected result. I record the outcome in section 6. These are the types of testing I use:

| Type | What it checks | How |
|---|---|---|
| Functional | Each feature works as its requirement says | Follow the steps and compare with the expected result |
| Validation | Wrong or missing input is refused with a clear message | Enter wrong data on purpose |
| Access control | Each role can only open its own pages and data | Open pages and change requests as the wrong role |
| Security | SQL injection, script injection, forged forms, unsafe uploads and exposed passwords | Try wrong input and changed requests by hand (area G) |
| Data checks | The database holds the right rows after each action | Look at the tables in phpMyAdmin |
| Layout and usability | The pages work at 360 px wide on a phone without sideways scrolling | Browser device mode and a real phone |
| Accessibility | Keyboard use, labels, contrast and alt text | Keyboard only, Lighthouse and zoom |
| Compatibility | The main steps work in Chrome, Firefox, Edge and a phone browser | Repeat the main steps in each |
| Speed | Browse and event pages load in about 3 seconds on a slow mobile connection | Browser throttling |
| Installation | A new person can set up the system from the README | Fresh install on an empty database |
| Regression | An earlier fix did not break something else | Run the cases in section 8 again |


### Status values

- Not run: I have not run the case yet. Every case starts here.
- Pass: what happens matches the expected result. No PHP warning or error shows on screen or in the log file C:\xampp\apache\logs\error.log.
- Fail: anything else. I write what happened, take a screenshot and add a line to the defect log in section 7.
- Blocked: another defect stops me from running the case. I write which one.
- Not built: the feature is not built yet, so there is nothing to test.


### Evidence

I save a screenshot for every Fail. I also save one when a picture helps. The files go in docs/test-evidence/. I name each file after its case, for example B12-1.png. The Evidence column in section 6 lists the file names.


### Entry criteria

Testing starts when all of these are true:

- schema.sql imports into an empty database with no errors
- every page in the menus opens with no PHP error or warning
- the test accounts and test events exist
- an administrator exists, made with bin/create_admin.php


### Defect severity

| Level | Meaning | Examples |
|---|---|---|
| Critical | Security hole, lost data, or the system cannot be used | A guest can open admin pages. An upload runs as code |
| High | A feature is broken or gives wrong results | Approve does not publish. A filter shows the wrong events |
| Medium | A feature works but has a clear fault | Wrong message text. A count is wrong |
| Low | It looks wrong but works | Spacing or spelling |


### Exit criteria

Testing is complete when all of these are true:

- every Must Have (M) case has been run and passes
- no Critical or High defect is open
- every Should Have (S) case has been run, and each failure is fixed or recorded as a known issue with a reason
- the remaining Medium and Low defects are in the defect log
- the regression cases in section 8 pass on the final build


## 5. Test Cases and Expected Results

M means Must Have, S means Should Have and C means Could Have. This section gives the steps and the expected result. I record the outcome of each case in section 6.


### 5.1 A. Accounts and Profiles

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| A1 | UR-01, UR-02 | M | Register as an attendee, tick two interests | Redirected to login with "Registered". `users` row with role attendee and a `$2y$` hash. Two `user_interests` rows |
| A2 | OR-01, BR-12 | M | Register as an organiser with no organisation name | Message asks for the name. No rows created |
| A3 | OR-01 | M | Register as an organiser with a name | `users` row (organiser) and an `organiser_profiles` row with that name. No interest rows |
| A4 | UR-01 | M | Register with an email that already exists | "That email is already registered". No extra row |
| A5 | NFR-04 | M | Register with a 7-character password, a 73-character password, and mismatched confirmation | Each is refused with its own message |
| A6 | NFR-05 | M | Remove the role dropdown choice and post `account_type=admin` (browser tools) | Refused. No admin account is created |
| A7 | UR-01, OR-01, AR-01 | M | Log in as an attendee, an organiser, and an admin | Each lands on its own home page (browse, My events, admin Events) |
| A8 | NFR-04 | M | Log in with a wrong password, then with an unknown email | Same message for both: "Invalid email or password." |
| A9 | AR-07 | S | Log in with a suspended account | "This account is not available." |
| A10 | UR-01 | M | Press Log out in the menu. Press the browser Back button. Open `logout.php` in the address bar | Logged out with a message. Back shows no private data. The address bar visit does nothing |
| A11 | AR-07 | S | Suspend an account while its owner is logged in | On their next click they are logged out and cannot log in |
| A12 | UR-01 | M | Profile: change name and email. Use another user's email | Changes save and the menu name updates. Duplicate email refused |
| A13 | UR-01 | M | Profile: change password with a wrong current password, then correctly | Wrong one refused. Correct one works and the new password logs in |
| A14 | UR-02 | M | Profile: tick and untick interests and save | `user_interests` matches the ticks |
| A15 | OR-01 | M | Organisation profile: save all fields, then blank the optional ones. Enter a bad phone and bad email | Blank fields stored as NULL. Invalid values refused |
| A16 | OR-14, UR-13 | C | Add two social links, remove one. Add a link without https | Saved links match. The link without https is refused |
| A17 | UR-01, NFR-04 | M | Register `att@x.na`, then register `ATT@X.NA` | The second attempt is refused as already registered |
| A18 | UR-13 | C | Add an Instagram link on the organiser profile, then open one of that organiser's published events as a guest | The link shows on the event page and opens in a new tab |


### 5.2 B. Organiser: Creating and Managing Events

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| B1 | OR-03 | M | Create an event with no poster, press Save draft | Row with status draft and `poster_path` NULL |
| B2 | OR-02, OR-03 | M | Same form, press Submit for approval | Refused. Message asks for a poster |
| B3 | OR-02, NFR-03 | M | Submit with a 3MB phone photo | Status pending, `submitted_at` set. A smaller WebP (or JPG) and a `t_` thumbnail in `uploads/`, not rotated wrongly |
| B4 | OR-02 | M | Submit with each required field empty, one at a time | A clear message for each field |
| B5 | OR-02 | M | Start date in the past. End before start | Both refused |
| B6 | BR-20, OR-02 | M | Price Free, Amount 80, Range 50 to 120. Then Amount 0, Range 120 to 50, text | Correct columns stored (Free: both NULL. Amount: min only. Range: both). Invalid ones refused |
| B7 | OR-08 | S | Ticket link or video link without https | Refused |
| B8 | OR-04, OR-05 | M | Open My events. Use each status chip. Load more with more than 10 events | Rows and counts match the database. Chips filter correctly |
| B9 | BR-02, NFR-08 | M | Delete a draft. Try deleting a pending event and another organiser's draft (forged id) | Draft, row, and poster files gone. The other two are refused |
| B10 | OR-03 | M | Edit a draft, save it, then submit it | Changes saved. Becomes pending |
| B11 | OR-04 | M | Edit a pending event | Changes saved. `submitted_at` unchanged |
| B12 | OR-06, BR-06, BR-08, SYS-03 | M | Edit venue and price of a published event | Stays published. Live at once. `event_change_log` has a row per changed field |
| B13 | BR-08, BR-15, UR-11 | S | With `attB` having saved the event: change the start time. Then change only the price | Time change creates a "changed" notification. Price-only change creates none |
| B14 | OR-07, BR-06, BR-07 | M | Edit a published event's description | Status becomes pending. The event disappears from public pages |
| B15 | SYS-02 | M | With an approved version stored, change the description and change it back exactly. Save | Stays published |
| B16 | OR-04, BR-17 | M | Open a rejected and a removed event | The admin's reason is shown. Resubmitting makes it pending |
| B17 | OR-09, BR-09 | S | Cancel a published event | Status cancelled. Savers get a "cancelled" notification |
| B18 | OR-20, BR-14 | S | Undo the cancellation. Try again for an event that has ended | Published again, savers get "back on". Refused for an ended event |
| B19 | NFR-05 | M | As `orgB`, open `edit_event.php?id=` for `orgA`'s event. Forge the id in a delete or cancel request | "Not found" or refused every time |
| B20 | BR-06, BR-07, OR-07 | M | On a published event, change only the poster, save, and get it approved. Repeat with only the title, then only the category | Each change on its own sends the event to Pending and hides it from public pages |
| B21 | BR-03 | S | Publish three current events as one organiser | All three show in browse at the same time |
| B22 | OR-02 | M | Fill the create form and press Submit. Refresh the page after the redirect. On a second attempt, double-click Submit | One event per submission. The refresh creates nothing and the double-click creates no duplicate |


### 5.3 C. Administrator: Review and Moderation

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| C1 | AR-02, BR-19 | M | Open the admin Events page with several pending events | Oldest first, with waiting times. Chip counts match |
| C2 | AR-03, BR-04 | M | Approve a pending event | Status published. Row in `event_approved_versions`. Row in `moderation_actions`. Shows as Published for the organiser |
| C3 | AR-03, BR-05 | M | Reject with no reason, then with a reason | First refused. Second sets rejected and the organiser sees the reason |
| C4 | SYS-02 | M | Change a published event's poster and description. Open it as admin | Tags on the card. "Changed since approved" panel with before and after. Approving updates the approved version and deletes the replaced poster file |
| C5 | AR-04 | M | Remove a published event with no reason, then with one | First refused. Second removes it from public pages and the organiser sees the reason |
| C6 | AR-04, BR-17 | M | Restore a removed event. Send another to Pending | Restore: published, no review. Send to Pending: appears in the queue |
| C7 | AR-05 | M | Archive a published event and a cancelled event | Both become archived |
| C8 | BR-02, NFR-08 | S | Delete permanently (confirm the prompt) | Event, its approved version, and image files are gone. Cancelling the prompt changes nothing |
| C9 | BR-04 | M | Prepare in phpMyAdmin: set a pending event's `end_datetime` in the past, and set another pending event's `poster_path` to NULL. Try to approve both | Both refused with a message |
| C10 | AR-02 | S | Search the queue by title and by organisation | Correct results. "No events match" when none |
| C11 | NFR-05 | M | Open each admin page and `admin_action.php` as an attendee and an organiser | "Access denied" or "Method not allowed" every time |
| C12 | AR-03, AR-04 | M | Open the same pending event in two admin tabs. Approve it in one, then reject it in the other | Only the first decision applies. The second shows a message and there is one moderation row |


### 5.4 D. Public Discovery

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| D1 | UR-03, BR-01, BR-18 | M | Open browse as a guest | Only published, upcoming events. No account needed |
| D2 | BR-04 | M | Look for a draft, pending, rejected, and removed event. Open their URLs as a guest | Not listed. "not found" by direct link. The owner and admin see a "Preview only" banner |
| D3 | UR-04 | M | Use each category chip, and tap the active one | Results match. Tapping again clears it |
| D4 | UR-04 | M | Filter by each town | Only events in that town |
| D5 | UR-04, BR-20 | M | Filter by Free, up to N$100, N$100 to N$300, over N$300 | Each band returns the right events. Up to N$100 includes Free events. A Range event is placed by its lowest price. Exactly N$100 belongs to "Up to N$100", and "N$100 to N$300" means above 100 up to 300. |
| D6 | UR-04 | M | Filter by Today, This weekend, This week, and a picked date | Each returns the right events, including multi-day events |
| D7 | UR-04, NFR-04 | M | Search by title, venue, and organisation. Search `100%` and `_` | Correct results. Special characters do not match everything |
| D8 | UR-04 | M | Combine filters. Use a combination with no results | Combined results correct. Empty state with a working Clear filters button |
| D9 | UR-05 | M | Open an event page | Poster, title, category, description, date, time, venue, full address, price, and organiser are all shown |
| D10 | UR-07, UR-08, UR-18 | S | Press Purchase ticket, Open in maps, and Share | Each opens the right place in a new tab. Share opens WhatsApp with the title and link |
| D11 | BR-09, SYS-07 | S | Cancel an event. Check browse. Set `cancelled_at` to 25 hours ago. Check again | Listed with a Cancelled tag, then gone from browse but still reachable by link with a Cancelled banner |
| D12 | BR-02, SYS-01 | M | Set `end_datetime` to a day before today. Load a page | Status becomes archived, leaves browse. The link shows an Archived banner |
| D13 | SYS-09 | S | Open an event three times as a guest, once as its owner | One view counted for the guest. None for the owner |
| D14 | UR-02 | M | Log in as `attA` and open browse | Events in `attA`'s interests carry "Matches your interests" |
| D15 | UR-14 | C | Open an event with others in the same category | Similar events shown, not including itself |
| D16 | UR-18 | S | View the page source of a public event | `og:title`, `og:description`, and `og:image` tags present |
| D17 | UR-04 | S | With more than 12 published events, press Load more on browse | The next 12 appear and the filters are kept |
| D18 | BR-13, NFR-13 | M | Create an event for 7:00 PM. Check phpMyAdmin, the card, the detail page, and the admin page. Run `SELECT NOW();` | Stored as 19:00:00 and shown as 7:00 PM everywhere. NOW() matches Windhoek time and the waiting times are right |
| D19 | OR-02, NFR-04 | S | Create an event titled `Lüderitz café night` with an apostrophe and an ampersand in the description | The text is stored and shown exactly on the card, the detail page and the admin review page |


### 5.5 E. Attendee Features

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| E1 | UR-06, BR-18 | M | Press the bookmark as a guest. Then as `attA` on a card and on the detail page | Guest is sent to login. `attA` toggles without a page reload. `saved_events` matches |
| E2 | UR-06, BR-09 | M | Open Saved events. Cancel a saved event. Reopen | Cards in date order. The cancelled one stays, labelled. Pressing its bookmark removes it |
| E3 | UR-09 | S | Add to calendar. Open My calendar. Remove | Event appears under its date. Removing deletes the row |
| E4 | SYS-09, OR-16 | S | Save and add to calendar once each. Double-click the button | `event_stats_daily` increases by one each. Organiser stat tiles update |
| E5 | UR-10 | S | Set 24 h, then 1 h, then None on a calendar event. Check a reminder that is already too late | Row replaced each time. The late option is disabled |
| E6 | UR-10, SYS-06, SYS-08 | S | Force `remind_at` into the past. Load any page. Repeat using `bin/run_tasks.php` | One "reminder" notification. The reminder is marked sent and does not repeat |
| E7 | UR-10 | S | Set a reminder, cancel the event, force it due | Reminder marked sent, no extra notification |
| E8 | UR-17, BR-16 | S | Open Notifications. Open one. Mark all as read | Newest first, unread dot. Opening marks read and goes to the event. Bell count updates |
| E9 | UR-11 | S | Cancel, undo, and change time of a saved event | The three matching notifications arrive |
| E10 | NFR-05 | M | As admin, open Saved, Calendar, and Notifications | "Access denied" |


### 5.6 F. Administrator: Users, Categories, Activity

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| F1 | AR-07 | S | Open Users. Search. Use each chip | Admins never listed. Counts add up. Organisers show organisation and person |
| F2 | AR-07 | S | Suspend (confirm) and reactivate an account | Name shown in the prompt. Status and counts update |
| F3 | AR-07 | S | Forge the `user_id` of an admin in a suspend request | "That account cannot be changed here" |
| F4 | AR-06 | S | Add, rename, hide, and show categories. Duplicate name. Hide the last visible one | Changes appear in browse, forms, and interests. Duplicate and last-visible refused. Existing events keep a hidden category |
| F5 | AR-08 | S | Open Activity. Use each chip | Submissions, grouped edits, removals, and new accounts shown newest first. Cards open the event or account |
| F6 | AR-07, BR-02 | S | Suspend an organiser who has two published events, one pending event and one cancelled event | Only the two published events become Archived and leave browse. The others are unchanged. The confirm prompt mentions archiving |
| F7 | AR-07 | S | Reactivate that organiser. Repeat with an event whose end time passed during the suspension | Archived by suspension events are Published again. The one that ended stays Archived. `archived_by_suspension` is 0 for all |
| F8 | AR-06, BR-06 | S | Hide the category of an existing event, then open and save that event as its organiser | The form still shows the category selected, and a venue change saves and goes live |


### 5.7 G. Security

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| G1 | NFR-04 | M | Enter `' OR '1'='1` as the login email, in the search boxes, and in URL filters | No error, no login, no strange results |
| G2 | NFR-04 | M | Create an event titled `<script>alert(1)</script>` and an organisation with the same name | Shown as plain text on every page (cards, detail, admin, activity, notifications) |
| G3 | NFR-05 | M | On each form type, delete the hidden `csrf` field and submit (register, login, profile, create, edit, actions, admin actions, reminders, logout) | Every one is refused with "This form has expired" or equivalent. Logout without the token: you stay logged in and land on your home page. That counts as refused. |
| G4 | NFR-05 | M | As a guest, attendee, organiser, and admin, open pages that belong to other roles | Redirected to login, or "Access denied" |
| G5 | NFR-05 | M | As `orgB`, try to edit, delete, or cancel `orgA`'s event by changing ids | Never allowed |
| G6 | NFR-06 | M | Upload a text file renamed `.jpg`, a 6MB image, and an image over the size limit. Copy a `.php` file into `uploads/` and open it | All uploads refused. The PHP file returns 403 and does not run. Stored names are random |
| G7 | NFR-04 | M | Check `password_hash` in the database | Hashes only, no plain passwords |
| G8 | NFR-07 | M | Search the project folder and GitHub for the real database password | Found only in `config/config.php`, which is not in Git |
| G9 | NFR-04 | M | Set `debug` to false and cause an error | Friendly page, no technical details. The real error is in `error.log` |
| G10 | NFR-04 | M | Inspect the session cookie after login | `HttpOnly` and `SameSite` are set. The session id changes after login. `Secure` is only set over HTTPS. On localhost check `HttpOnly` and `SameSite`, and repeat the `Secure` check on the live site. |
| G11 | NFR-04 | M | Save an event link as `javascript:alert(1)` | Refused, and never shown as a link |
| G12 | NFR-05 | S | Change the hidden `back` value on a save button to another site | You stay on this site |
| G13 | NFR-04 | M | Check the response headers on a normal page and on an error page | `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy` are present on both |
| G14 | NFR-04 | S | Submit 20 wrong passwords in a row for one account | Known gap: nothing blocks this yet. Record it as a defect and retest when rate limiting is added |
| G15 | NFR-05 | M | Type the address of `event_action.php`, `save_action.php`, `admin_action.php` and `reminder_action.php` | Each refuses the request (method not allowed or a redirect) and nothing changes |
| G16 | NFR-06, NFR-07 | M | On the live site, request `/database/schema.sql`, `/config/config.php` and a `.php` file inside `/uploads/` | All three are denied or not found |


### 5.8 H. Usability and Responsive Layout

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| H1 | NFR-01 | M | Device mode at 360px. Open every screen. Run `document.documentElement.scrollWidth > document.documentElement.clientWidth` in the console | Prints `false` on every page (chip rows may scroll on purpose) |
| H2 | NFR-01 | M | Open the menu at 360px | Every item readable. Log out works |
| H3 | NFR-01 | M | Fill and submit the register and create-event forms on a real phone | Usable, no overlapping or cut-off fields |
| H4 | NFR-05 | M | Open `event.php?id=99999`, and as an attendee open `admin_events.php` | Styled "Page not found" and "Access denied" pages that keep the site menu |


### 5.9 I. Accessibility

| ID | Req | Pri | Steps | Expected result |
|---|---|---|---|---|
| I1 | NFR-09 | M | Use browse, register, and create-event with the keyboard only | Every control reachable. Visible focus outline. Escape closes the menu |
| I2 | NFR-09 | M | Press Tab on a fresh page | First stop is "Skip to main content", and it works |
| I3 | NFR-09 | M | Inspect every form | Every field has a label |
| I4 | NFR-09 | M | Run Lighthouse Accessibility on browse, event, login, create-event, and admin Events | Score recorded for each page and the issues listed in the notes. No target score is required |
| I5 | NFR-09 | M | Check posters | Each poster image has alt text |
| I6 | NFR-09 | S | Look at statuses and selected chips | Meaning is clear without relying on colour |
| I7 | NFR-09 | S | Zoom to 200% | Nothing cut off |


### 5.10 J. Compatibility and Performance

| ID | Req    | Pri |                                               Steps                                                                      |     Expected result    |
|----|--------|-----|--------------------------------------------------------------------------------------------------------------------------|------------------------|
| J1 | NFR-10 | M | Register, log in, create an event, browse with filters, save, and log out in Chrome, Firefox, and Edge                    |Same result in all three |
| J2 | NFR-10 | M | Browse and open an event on a phone browser                                                                                | Works |
| J3 | NFR-02 | S | First create at least 30 events (copy rows with SQL). Throttle to Slow 4G. Load browse and an event page with at least 30 events | Loads in about 3 seconds. List pages use thumbnails |


### 5.11 K. Installation and Maintenance

| ID |        Req     | Pri | Steps | Expected result |
|----|----------------|-----|-------|-----------------|
| K1 | NFR-11, NFR-12 | M | On an empty database, follow the README from step 1. Create an admin with the script | The system runs and the main flows pass |
| K2 |     NFR-11     | M | Compare `schema.sql` with the live database structure | They match |
| K3 |   SYS-08       | S | Run `bin/run_tasks.php` by hand and from Task Scheduler | Prints a result. Archives ended events and sends due reminders |
| K4 |       NFR-08   | S | Back up the database with mysqldump, restore it into an empty database, point the app at it and log in | Users, events, categories and notifications are intact and posters still display |
| K5 |      NFR-11    | M | Run `bin/create_admin.php` with a short password, mismatched passwords, a bad email, an existing email, then valid details | The first four are refused with a message. The last creates an admin who can log in |


## 6. Actual Test Results and Evidence

I fill in this section as I test. Status is Not run, Pass, Fail, Blocked or Not built. The Evidence column lists the screenshot files in docs/test-evidence/. Every case starts as Not run.


### 6.1 A. Accounts and Profiles

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| A1 | Pass | Registered a new attendee with two interests. Redirected to login with the "Registered" message. | | 22/12/2026 |
| A2 | Pass | Organiser registration with no organisation name was refused with a message. No rows created. | | 22/12/2026 |
| A3 | Pass | Organiser registered with an organisation name. Account and organisation profile created. | A3.png | 22/12/2026 |
| A4 | Pass | Registering with an email that already exists was refused as already registered. | A4.png | 22/12/2026 |
| A5 | Fail | The 7-character password and the mismatched confirmation were each refused with their own message. The 73-character password was accepted: the field has maxlength="72", so the browser silently cut the text to 72 characters and no message about the limit was ever shown. See DEF-002. Retest after the fix. | A5.png | 23/12/2026 |
| A6 | Pass | Posted account_type=admin by replacing the Role dropdown in the browser tools. The form refused it ("Please choose a role.") and no admin account was created. | A6.png | 28/12/2026 |
| A7 | Pass | Logged in as attendee, organiser and admin; each landed on its own home page (browse, My events, admin Events). |  | 23/12/2026 |
| A8 | Pass | Wrong password and unknown email both returned the same message: "Invalid email or password." | A8-1.png, A8-2.png | 22/12/2026 |
| A9 | Pass | Suspended account (`attB@nust.na`) blocked at login: "This account is not available." | A9.png | 22/12/2026 |
| A10 | Pass | Logged out from menu; browser Back did not expose sensitive/private data; opening `logout.php` directly in the address bar did nothing. | A10.png | 23/12/2026 |
| A11 | Pass | Suspending a logged-in account caused the user to be logged out on the next request and unable to log back in. | | 23/12/2026 |
| A12 | Pass | Profile name/email update saved and menu name updated. Using another user's email (`attA@test.na`) refused: "That email is already registered." | A12.png | 23/12/2026 |
| A13 | Pass | Wrong current password refused ("Your current password is not correct."); correct change succeeded ("Password changed.") and new password logged in. | A13-1.png, A13-2.png | 23/12/2026 |
| A14 | Pass | Ticking and unticking interests saved correctly; `user_interests` matched the selected ticks. |  | 23/12/2026 |
| A15 | Pass | Organisation profile saved all fields; blank optional fields stored as NULL; invalid phone/email refused. | A15.png | 23/12/2026 |
| A16 | Pass | Added and removed social links ("Link removed."); link without a valid URL refused ("Please enter a URL."). | A16.png | 23/12/2026 |
| A17 | Pass | Registered `att@x.na`, then tried `ATT@X.NA`; refused as already registered (case-insensitive check). | A17.png | 22/12/2026 |
| A18 | Pass | Added an Instagram link on the organisation profile. As a guest, the link showed on the organiser's published event page and opened in a new tab. | A18.png | 28/12/2026 |


### 6.2 B. Organiser: Creating and Managing Events

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| B1 | Pass | Event created with no poster and saved as a draft. | B1 - B2.png | 23/12/2026 |
| B2 | Pass | Submitting without a poster was refused with a message asking for a poster. | B1 - B2.png | 23/12/2026 |
| B3 | Pass | Submitted an event with a phone photo of about 3MB. Status became pending and submitted_at was set. uploads/ has a much smaller file and a t_ thumbnail, and the poster is the right way up. | B3-1.png, B3-2.png, B3-3.png | 28/12/2026 |
| B4 | Pass | Each required field was left empty one at a time and each gave a clear message. No screenshot per field. | | 23/12/2026 |
| B5 | Pass | A start date in the past and an end before the start were both refused. | B5.png, B5-2.png, B5 - 2.png | 23/12/2026 |
| B6 | Pass | Free, Amount and Range were stored correctly. Amount 0, a reversed range and text were refused. | B6.png, B6-2.png | 23/12/2026 |
| B7 | Pass | A ticket link and a video link without https were refused. Observation: the user is not clearly told what is wrong or that the link must start with https://. See DEF-003. | | 23/12/2026 |
| B8 | Pass | My events rows and counts match the database. The status chips filter correctly. | B8.png | 23/12/2026 |
| B9 | Pass | Deleting a draft removed the row and its poster files. A forged delete of a pending event and a forged delete of another organiser's draft were both refused, and both rows still exist. | B9.png | 28/12/2026 |
| B10 | Pass | A draft was edited, saved, then submitted and became pending. | | 23/12/2026 |
| B11 | Pass | A pending event was edited and saved. Its submitted_at did not change. | | 23/12/2026 |
| B12 | Pass | Venue and price of a published event changed. It stayed published and went live at once. event_change_log has a row per changed field. | | 23/12/2026 |
| B13 | Pass | With attB having saved the event, a start time change created a "changed" notification and a price-only change created none. | | 23/12/2026 |
| B14 | Pass | Editing a published event's description made it pending and hid it from public pages. Observation: there should be a warning before the change is saved in case the message above the form is missed. See DEF-004. | | 23/12/2026 |
| B15 | Pass | The description was changed and changed back exactly. The event stayed published. | | 23/12/2026 |
| B16 | Pass | The admin's reason showed for a rejected and a removed event. Resubmitting made them pending. | B16.png, B16-2.png | 23/12/2026 |
| B17 | Pass | Cancelling a published event set it to cancelled and savers got a cancelled notification. | B17.png | 23/12/2026 |
| B18 | Pass | Undoing the cancellation published the event again and savers got "back on". It was refused for an ended event. | | 23/12/2026 |
| B19 | Pass | As orgB, edit_event.php for orgA's event gave "Event not found." A forged cancel and a forged delete of orgA's published event were both refused, and the event stayed published. | | 28/12/2026 |
| B20 | Pass | Changing only the poster, only the title and only the category each sent the event to pending and hid it from public pages. | | 23/12/2026 |
| B21 | Pass | Three current events from one organiser all showed in browse at the same time. | B21.png | 23/12/2026 |
| B22 | Pass | Pressing Submit created one event. Refreshing after the redirect created nothing and a double-click created no duplicate. | | 23/12/2026 |
 


### 6.3 C. Administrator: Review and Moderation

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| C1 | Pass | Admin Events page listed the pending events oldest first with waiting times. Chip counts matched the database. While opening a pending event for review, the page crashed the first time with DEF-001 (screenshot C1-1.png). After the fix, it opened normally. | C1.png, C1-1.png | 24/12/2026 |
| C2 | Pass | Approved a pending event. Status became Published. A row was added to event_approved_versions and to moderation_actions. The organiser sees it as Published. | C2.png | 24/12/2026 |
| C3 | Pass | Rejecting with no reason was refused. Rejecting with a reason set the event to rejected, and the organiser sees the reason. | C3-1.png, C3-2.png | 24/12/2026 |
| C4 | Pass | After changing a published event's poster and description, the admin saw the tags on the card and the "Changed since approved" panel with before and after. Approving updated the approved version and deleted the replaced poster file. | C4-1.png, C4-2.png | 24/12/2026 |
| C5 | Pass | Removing a published event with no reason was refused. Removing it with a reason set it to removed and hid it from the public pages. The organiser sees the reason. | C5-1.png, C5-2.png | 28/12/2026 |
| C6 | Pass | Restoring a removed event made it published again with no review. Sending another removed event to Pending put it in the review queue. | C6-1.png, C6-2.png | 28/12/2026 |
| C7 | Pass | Archiving a published event and a cancelled event made both archived. | C7-1.png, C7-2.png | 28/12/2026 |
| C8 | Pass | Deleting permanently, after confirming the prompt, removed the event, its approved version and its image files. Cancelling the prompt changed nothing. | C8.png | 28/12/2026 |
| C9 | Pass | A pending event with an end date in the past was refused on approval (C9-1.png). A pending event with its poster set to NULL (by SQL) was also refused, and stayed pending (C9-3.png). | C9-1.png, C9-2.png, C9-3.png | 29/12/2026 |
| C10 | Pass | Search by title and by organisation returned the correct events. A search with no match showed "No events match your search." | C10-1.png, C10-2.png, C10-3.png | 29/12/2026 |
| C11 | Pass | As an attendee and as an organiser, every admin page returned "Access denied", and admin_action.php refused the request. No admin page loaded. | C11-1.png, C11-2.png | 29/12/2026 |
| C12 | Pass | After approving in one tab, rejecting the same event in the other tab was refused with "This event has changed since you opened it." The event stayed published and there is only one moderation row. | C12-1.png, C12-2.png | 29/12/2026 |

### 6.4 D. Public Discovery

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---| 
| D1 | Pass | Browse as a guest listed only published, upcoming events, with no account needed. | D1.png | 29/12/2026 |
| D2 | Pass | As a guest, the draft, pending, rejected and removed events were not listed and their direct links showed "Event not found." The owner and admin saw the "Preview only" banner. | D2-1.png, D2-2.png, D2-3.png | 30/12/2026 |
| D3 | Pass | Each category chip returned the matching events. Tapping the active chip cleared the filter. | D3-1.png, D3-2.png | 29/12/2026 |
| D4 | Pass | Filtering by each town returned only events in that town. | D4.png | 29/12/2026 |
| D5 | Pass | The price bands Free, up to N$100, N$100 to N$300 and over N$300 returned the right events. The price filter was then changed to a typed minimum and maximum, so this case must be rewritten and run again. | D5-1.png, D5-2.png | 29/12/2026 |
| D6 | Fail | Today, This weekend and This week returned the right events. Picking a date failed: after typing the first digit of the year the page reloaded, so a full year could not be entered. See DEF-005. Retest after the fix. | D6-1.png, D6-2.png, D6-3.png | 29/12/2026 |
| D7 | Pass | Search by title, venue and organisation returned the correct events. Searching for 100% and _ did not match everything. | D7-1.png, D7-2.png, D7-3.png | 29/12/2026 |
| D8 | Pass | Combined filters returned the correct events. A combination with no results showed the empty state with a working Clear filters button. | D8.png | 29/12/2026 |
| D9 | Pass | The event page showed the poster, title, category, description, date, time, venue, address, price and organiser. | D9.png | 29/12/2026 |
| D10 | Pass | Purchase ticket, Open in maps and Share each opened the right place in a new tab. Share opened WhatsApp with the event title and link. | D10-1.png, D10-2.png | 30/12/2026 |
| D11 | Pass | A cancelled event stayed in browse with a Cancelled tag. With `cancelled_at` set to 25 hours ago it left browse but could still be opened by its link, with a Cancelled banner. | D11.png | 30/12/2026 |
| D12 | Pass | With `end_datetime` set to a day before today, loading a page changed the status to archived and the event left browse. Its link showed an Archived banner. | D12.png | 30/12/2026 |
| D13 | Pass | Opening an event three times as a guest counted one view. Opening it as its owner counted none. | D13.png | 29/12/2026 |
| D14 | Pass | Logged in as attA, events in attA's interests carried "Matches your interests". | D14.png | 29/12/2026 |
| D15 | Pass | The event page showed similar events from the same category, and the event itself was not in the list. | D15.png | 30/12/2026 |
| D16 | Pass | The page source of a public event contained the og:title, og:description and og:image tags. | D16.png | 30/12/2026 |
| D17 | Pass | With more than 12 published events, Load more showed the next events and the selected filters were kept. | D17-1.png, D17-2.png | 30/12/2026 |
| D18 | Pass | An event created for 7:00 PM was stored and shown as 7:00 PM. SELECT NOW() returned 2026-12-30 14:04:29, which matched the computer clock (2:05 pm, Windhoek time) in the same screenshot, so the database and the waiting times use the correct time zone. | D18.png | 30/12/2026 |
| D19 | Pass | The title with an apostrophe and ampersand and the accented characters were stored and shown exactly on the card, the event page and the admin review page. | D19.png | 30/12/2026 |


### 6.5 E. Attendee Features

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| E1 | Not run | | | |
| E2 | Not run | | | |
| E3 | Not run | | | |
| E4 | Not run | | | |
| E5 | Not run | | | |
| E6 | Not run | | | |
| E7 | Not run | | | |
| E8 | Not run | | | |
| E9 | Not run | | | |
| E10 | Not run | | | |


### 6.6 F. Administrator: Users, Categories, Activity

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| F1 | Not run | | | |
| F2 | Not run | | | |
| F3 | Not run | | | |
| F4 | Not run | | | |
| F5 | Not run | | | |
| F6 | Not run | | | |
| F7 | Not run | | | |
| F8 | Not run | | | |


### 6.7 G. Security

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| G1 | Not run | | | |
| G2 | Not run | | | |
| G3 | Not run | | | |
| G4 | Not run | | | |
| G5 | Not run | | | |
| G6 | Not run | | | |
| G7 | Not run | | | |
| G8 | Not run | | | |
| G9 | Not run | | | |
| G10 | Not run | | | |
| G11 | Not run | | | |
| G12 | Not run | | | |
| G13 | Not run | | | |
| G14 | Not run | | | |
| G15 | Not run | | | |
| G16 | Not run | | | |


### 6.8 H. Usability and Responsive Layout

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| H1 | Not run | Deferred until the UI redesign. | | |
| H2 | Not run | Deferred until the UI redesign. | | |
| H3 | Not run | Deferred until the UI redesign. | | |
| H4 | Not run | | | |

### 6.9 I. Accessibility

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| I1 | Not run | Deferred until the UI redesign. | | |
| I2 | Not run | Deferred until the UI redesign. | | |
| I3 | Not run | Deferred until the UI redesign. | | |
| I4 | Not run | Deferred until the UI redesign. | | |
| I5 | Not run | Deferred until the UI redesign. | | |
| I6 | Not run | Deferred until the UI redesign. | | |
| I7 | Not run | Deferred until the UI redesign. | | |


### 6.10 J. Compatibility and Performance

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| J1 | Not run | | | |
| J2 | Not run | Deferred until the UI redesign. | | |
| J3 | Not run | Deferred until the UI redesign. | | |


### 6.11 K. Installation and Maintenance

| ID | Status | Actual result and notes | Evidence | Date |
|---|---|---|---|---|
| K1 | Pass | Dropped and recreated the empty database, imported schema.sql with no errors, created an admin. | | 21/12/2026 |
| K2 | Pass | Tables and columns in phpMyAdmin match schema.sql. | | 21/12/2026 |
| K3 | Pass | Ran bin/run_tasks.php by hand and it printed a result with no errors. Backdated an event and it was archived. Ran it from Task Scheduler and it completed. | | 22/12/2026 |
| K4 | Pass | Backed up and restored. Users, events, categories and notifications were intact and posters displayed. | | 22/12/2026 |
| K5 | Pass | A short password, mismatched passwords, a bad email and an existing email were each refused with a message. | | 21/12/2026 |


## 7. Defect Log

Every Fail gets a line here. Status is open, fixed, retested or known issue.

| ID | Test | Severity | What happened | Status | Date found | Date fixed |
|---|---|---|---|---|---|---|
| DEF-001 | C1, C2 | High | Opening a pending event in admin review gave a fatal error, "Call to undefined function price_label()" at admin_review.php line 47. The page stopped before the Approve and Reject buttons, so the admin could not approve or reject any listing. Cause: admin_review.php did not include src/Helpers/events.php. | fixed | 22/12/2026 | 22/12/2026 |
| DEF-002 | A5 | Low | Typing or pasting more than 72 characters into a password field silently cuts the text at 72, with no warning. The message about the 72-character limit is never shown to the user. Planned fix: remove maxlength="72" from the new-password fields so the server message appears. | open | 23/12/2026 | |
| DEF-003 | B7 | Low | When a ticket or video link has no https, the form refuses it but does not tell the user clearly what to fix. Planned fix: add a hint under both link fields, "Must start with https://", and show errors next to the field. | open || DEF-004 | B14 | Low | Editing the title, category, description or poster of a published event hides it until it is approved, but the only warning is the notice above the form, which is easy to miss. Planned fix: ask for confirmation before saving such a change. | open | 23/12/2026 | |
| DEF-005 | D6 | Medium | In the browse filters, choosing "Pick a date" and typing a year reloads the page after the first digit, so a full year such as 2026 cannot be entered. Cause: index.php submits the form on every change of the date field, and the browser reports a valid date as soon as the first year digit is typed (year 0002). Planned fix: only submit when the year is 2000 or later. | open | 29/12/2026 | |
| DEF-006 |  |  |  |  |  |  |


## 8. Regression Testing

After any fix, I run at least these cases again:

| Case | What it checks |
|---|---|
| A7 | Log in as an attendee, an organiser, and an admin |
| B3 | Submit with a 3MB phone photo |
| C2 | Approve a pending event |
| D1 | Open browse as a guest |
| E1 | Press the bookmark as a guest. Then as attA on a card and on the detail page |
| G3 | On each form type, delete the hidden csrf field and submit (register, login, profile, create, edit, actions, admin actions, reminders, logout) |
| H1 | Device mode at 360px. Open every screen. Run document.documentElement.scrollWidth > document.documentElement.clientWidth in the console |
| B20 | On a published event, change only the poster, save, and get it approved. Repeat with only the title, then only the category |
| C12 | Open the same pending event in two admin tabs. Approve it in one, then reject it in the other |
| G15 | Type the address of event_action.php, save_action.php, admin_action.php and reminder_action.php |


## 9. Test Summary and Sign-off

I complete this table after testing. Cases is the number of test cases in each area.

| Area | Cases | Run | Passed | Failed | Blocked | Not built |
|---|---|---|---|---|---|---|
| A Accounts and Profiles | 18 |  |  |  |  |  |
| B Organiser: Creating and Managing Events | 22 |  |  |  |  |  |
| C Administrator: Review and Moderation | 12 |  |  |  |  |  |
| D Public Discovery | 19 |  |  |  |  |  |
| E Attendee Features | 10 |  |  |  |  |  |
| F Administrator: Users, Categories, Activity | 8 |  |  |  |  |  |
| G Security | 16 |  |  |  |  |  |
| H Usability and Responsive Layout | 4 |  |  |  |  |  |
| I Accessibility | 7 |  |  |  |  |  |
| J Compatibility and Performance | 3 |  |  |  |  |  |
| K Installation and Maintenance | 5 |  |  |  |  |  |
| Total | 124 |  |  |  |  |  |

Exit criteria met (yes or no): ____________

Known issues carried forward: ______________________________________________

| Role | Name | Signature | Date |
|---|---|---|---|
| Tester | PJ-Amor Harakuta |  |  |
| Industry supervisor |  |  |  |
| Academic supervisor |  |  |  |


## 10. References

The layout follows the ideas in these sources. It does not claim to follow any of them in full.

- ISO/IEC/IEEE 29119-3:2021, Software and systems engineering: Software testing, Test documentation.
- IEEE Std 829-2008, Standard for Software and System Test Documentation.
- ISTQB Foundation Level Syllabus: test planning, entry and exit criteria, and defect severity.
- Requirements specification, version 0.4 (docs/requirements/requirements-specification.md).