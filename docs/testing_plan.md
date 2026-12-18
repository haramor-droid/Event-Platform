# Test Plan and Results

- **Project:** Event Discovery and Management Platform
- **Requirements version tested against:** 0.4
- **Build tested:** v0.9 (core complete)
- **Tester:** PJ-Amor Harakuta (224063596)
- **Test period:** `____ to ____`

---

## 1. Purpose and Scope

This document defines what is tested, how it is tested, and what counts as a pass. Every test case is linked to a requirement ID from the specification so the results show which requirements are met.

- **In scope:** every Must Have and Should Have feature that has been built.
- **Out of scope (not built):** recurring events and series (`OR-11` to `OR-13`, `UR-12`, `SYS-04`, `SYS-05`), password reset (`UR-15`), phone notifications (`UR-16`), publishing fees (`OR-19`), and Could Have items not listed in the test cases.

---

## 2. Types of Testing

| Type                     | What it checks                           |            How                  |

| Functional | Each feature does what its requirement says | Follow the steps, compare with the expected result |
| Validation (negative) | Bad or missing input is refused with a clear message | Enter wrong data on purpose |
| Access control | Each role can only reach its own pages and data | Open pages and forge requests as the wrong role |
| Security | SQL injection, XSS, CSRF, unsafe uploads, exposed credentials | Attack the system with test input (Section G) |
| Data integrity | The database holds the right rows after each action | Check the tables in phpMyAdmin |
| Usability and responsive | Works at 360px width on a phone, no sideways scrolling | Browser device mode and a real phone |
| Accessibility | Keyboard use, labels, contrast, alt text | Keyboard only, Lighthouse, zoom |
| Compatibility | Works in Chrome, Firefox, Edge and a phone browser | Repeat the key flows |
| Performance | Discovery and event pages load in about 3 seconds on mobile | Browser throttling |
| Installation | A new person can set the system up from the README | Fresh install on an empty database |
| Regression | An earlier fix did not break something else | Re-run the cases listed in Section 6 |

---

## 3. Test Environment and Data

**Environment:** Windows, XAMPP (Apache, MySQL, PHP 8.x), Chrome, Firefox, Edge, and one real phone on the same Wi-Fi.

**How to test:** Browser checks (`required`, `minlength`, `maxlength`, the date `min`, `type=email`, and `type=url`) stop bad input before it reaches the server. For the server-side validation cases (**A5, A15, B4, B5, B6, B7**), add `novalidate` to the `<form>` tag in F12, or delete the attributes, before submitting.

**Test accounts** (create these first; all passwords at least 8 characters):

| Account | Role | Used for |

| `admin1` | Admin | Review, moderation, users, categories |
| `orgA` | Organiser | Main organiser |
| `orgB` | Organiser | Ownership and access tests |
| `attA` | Attendee (with interests) | Saving, calendar, reminders, notifications |
| `attB` | Attendee | Second saver, and suspension tests |

**Test events** (create through the site, then change the status in phpMyAdmin where needed): one draft, one pending, one published (future), one published starting today, one rejected, one removed, one cancelled, one archived, one with price Free, one Amount, one Range, and one in each town used.

---

## 4. Test Criteria

### Entry criteria (testing may start when)
- `schema.sql` imports into an empty database without errors.
- Every page in the menus opens without a PHP error or warning.
- The test accounts and test events exist.
- An administrator exists, created with `bin/create_admin.php`.

### Pass or fail rule for a test case
- **Pass:** the actual result matches the expected result exactly, and no PHP warning, notice, or error appears on screen or in `C:\xampp\apache\logs\error.log` during the test.
- **Fail:** anything else. Record what happened, take a screenshot, and add it to the defect log (Section 7).
- **Blocked:** the test cannot be run because of another defect. Note which one.

### Defect severity

| Level | Meaning | Examples |

| Critical | Security hole, data loss, or the system cannot be used | A guest can open admin pages; an upload runs as code |
| High | A feature is broken or gives wrong results | Approve does not publish; a filter returns wrong events |
| Medium | A feature works but with a clear fault | Wrong message text; a count that is off |
| Low | Cosmetic | Spacing, spelling |

### Exit criteria (testing is complete when)
- Every Must Have (`M`) test case has been run and passes.
- No Critical or High defect is open.
- Every Should Have (`S`) test case has been run. Failures are fixed or recorded as known issues with a reason.
- Medium and Low defects that remain are listed in the defect log.
- The regression cases (Section 6) pass on the final build.

---

## 5. Test Cases

Priority: **M** = Must Have, **S** = Should Have, **C** = Could Have. Record **Pass**, **Fail**, or **Blocked** in the Result column.

### A. Accounts and Profiles

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| A1 | UR-01, UR-02 | M | Register as an attendee, tick two interests | Redirected to login with "Registered"; `users` row with role attendee and a `$2y$` hash; two `user_interests` rows | | |
| A2 | OR-01, BR-12 | M | Register as an organiser with no organisation name | Message asks for the name; no rows created | | |
| A3 | OR-01 | M | Register as an organiser with a name | `users` row (organiser) and an `organiser_profiles` row with that name; no interest rows | | |
| A4 | UR-01 | M | Register with an email that already exists | "That email is already registered"; no extra row | | |
| A5 | NFR-04 | M | Register with a 7-character password, a 73-character password, and mismatched confirmation | Each is refused with its own message | | |
| A6 | NFR-05 | M | Remove the role dropdown choice and post `account_type=admin` (browser tools) | Refused; no admin account is created | | |
| A7 | UR-01, OR-01, AR-01 | M | Log in as an attendee, an organiser, and an admin | Each lands on its own home page (browse, My events, admin Events) | | |
| A8 | NFR-04 | M | Log in with a wrong password, then with an unknown email | Same message for both: "Invalid email or password." | | |
| A9 | AR-07 | S | Log in with a suspended account | "This account is not available." | | |
| A10 | UR-01 | M | Press Log out in the menu; press the browser Back button; open `logout.php` in the address bar | Logged out with a message; Back shows no private data; the address bar visit does nothing | | |
| A11 | AR-07 | S | Suspend an account while its owner is logged in | On their next click they are logged out and cannot log in | | |
| A12 | UR-01 | M | Profile: change name and email; use another user's email | Changes save and the menu name updates; duplicate email refused | | |
| A13 | UR-01 | M | Profile: change password with a wrong current password, then correctly | Wrong one refused; correct one works and the new password logs in | | |
| A14 | UR-02 | M | Profile: tick and untick interests and save | `user_interests` matches the ticks | | |
| A15 | OR-01 | M | Organisation profile: save all fields, then blank the optional ones; enter a bad phone and bad email | Blank fields stored as NULL; invalid values refused | | |
| A16 | OR-14 | C | Add two social links, remove one; add a link without https | Saved links match; the link without https is refused | | |

### B. Organiser: Creating and Managing Events

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| B1 | OR-03 | M | Create an event with no poster, press Save draft | Row with status draft and `poster_path` NULL | | |
| B2 | OR-02, OR-03 | M | Same form, press Submit for approval | Refused; message asks for a poster | | |
| B3 | OR-02, NFR-03 | M | Submit with a 3MB phone photo | Status pending, `submitted_at` set; a smaller WebP (or JPG) and a `t_` thumbnail in `uploads/`, not rotated wrongly | | |
| B4 | OR-02 | M | Submit with each required field empty, one at a time | A clear message for each field | | |
| B5 | OR-02 | M | Start date in the past; end before start | Both refused | | |
| B6 | BR-20, OR-02 | M | Price Free, Amount 80, Range 50 to 120; then Amount 0, Range 120 to 50, text | Correct columns stored (Free: both NULL; Amount: min only; Range: both); invalid ones refused | | |
| B7 | OR-08 | S | Ticket link or video link without https | Refused | | |
| B8 | OR-04, OR-05 | M | Open My events; use each status chip; Load more with more than 10 events | Rows and counts match the database; chips filter correctly | | |
| B9 | BR-02 | M | Delete a draft; try deleting a pending event and another organiser's draft (forged id) | Draft, row, and poster files gone; the other two are refused | | |
| B10 | OR-03 | M | Edit a draft, save it, then submit it | Changes saved; becomes pending | | |
| B11 | OR-04 | M | Edit a pending event | Changes saved; `submitted_at` unchanged | | |
| B12 | OR-06, BR-08, SYS-03 | M | Edit venue and price of a published event | Stays published; live at once; `event_change_log` has a row per changed field | | |
| B13 | BR-08, UR-11 | S | With `attB` having saved the event: change the start time; then change only the price | Time change creates a "changed" notification; price-only change creates none | | |
| B14 | OR-07, BR-07 | M | Edit a published event's description | Status becomes pending; the event disappears from public pages | | |
| B15 | SYS-02 | M | With an approved version stored, change the description and change it back exactly; save | Stays published | | |
| B16 | OR-04, BR-17 | M | Open a rejected and a removed event | The admin's reason is shown; resubmitting makes it pending | | |
| B17 | OR-09, BR-09 | S | Cancel a published event | Status cancelled; savers get a "cancelled" notification | | |
| B18 | OR-20, BR-14 | S | Undo the cancellation; try again for an event that has ended | Published again, savers get "back on"; refused for an ended event | | |
| B19 | NFR-05 | M | As `orgB`, open `edit_event.php?id=` for `orgA`'s event; forge the id in a delete or cancel request | "Not found" or refused every time | | |

### C. Administrator: Review and Moderation

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| C1 | AR-02, BR-19 | M | Open the admin Events page with several pending events | Oldest first, with waiting times; chip counts match | | |
| C2 | AR-03, BR-04 | M | Approve a pending event | Status published; row in `event_approved_versions`; row in `moderation_actions`; shows as Published for the organiser | | |
| C3 | AR-03 | M | Reject with no reason, then with a reason | First refused; second sets rejected and the organiser sees the reason | | |
| C4 | SYS-02 | M | Change a published event's poster and description; open it as admin | Tags on the card; "Changed since approved" panel with before and after; approving updates the approved version and deletes the replaced poster file | | |
| C5 | AR-04 | M | Remove a published event with no reason, then with one | First refused; second removes it from public pages and the organiser sees the reason | | |
| C6 | AR-04, BR-17 | M | Restore a removed event; send another to Pending | Restore: published, no review; Send to Pending: appears in the queue | | |
| C7 | AR-05 | M | Archive a published event and a cancelled event | Both become archived | | |
| C8 | BR-02 | S | Delete permanently (confirm the prompt) | Event, its approved version, and image files are gone; cancelling the prompt changes nothing | | |
| C9 | BR-04 | M | Prepare in phpMyAdmin: set a pending event's `end_datetime` in the past, and set another pending event's `poster_path` to NULL. Try to approve both | Both refused with a message | | |
| C10 | AR-02 | S | Search the queue by title and by organisation | Correct results; "No events match" when none | | |
| C11 | NFR-05 | M | Open each admin page and `admin_action.php` as an attendee and an organiser | "Access denied" or "Method not allowed" every time | | |

### D. Public Discovery

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| D1 | UR-03, BR-18 | M | Open browse as a guest | Only published, upcoming events; no account needed | | |
| D2 | BR-04 | M | Look for a draft, pending, rejected, and removed event; open their URLs as a guest | Not listed; "not found" by direct link; the owner and admin see a "Preview only" banner | | |
| D3 | UR-04 | M | Use each category chip, and tap the active one | Results match; tapping again clears it | | |
| D4 | UR-04 | M | Filter by each town | Only events in that town | | |
| D5 | UR-04, BR-20 | M | Filter by Free, up to N$100, N$100 to N$300, over N$300 | Each band returns the right events. Up to N$100 includes Free events. A Range event is placed by its lowest price. Exactly N$100 belongs to "Up to N$100", and "N$100 to N$300" means above 100 up to 300. | | |
| D6 | UR-04 | M | Filter by Today, This weekend, This week, and a picked date | Each returns the right events, including multi-day events | | |
| D7 | UR-04, NFR-04 | M | Search by title, venue, and organisation; search `100%` and `_` | Correct results; special characters do not match everything | | |
| D8 | UR-04 | M | Combine filters; use a combination with no results | Combined results correct; empty state with a working Clear filters button | | |
| D9 | UR-05 | M | Open an event page | Poster, title, category, description, date, time, venue, full address, price, and organiser are all shown | | |
| D10 | UR-07, UR-08, UR-18 | S | Press Purchase ticket, Open in maps, and Share | Each opens the right place in a new tab; Share opens WhatsApp with the title and link | | |
| D11 | BR-09, SYS-07 | S | Cancel an event; check browse; set `cancelled_at` to 25 hours ago; check again | Listed with a Cancelled tag, then gone from browse but still reachable by link with a Cancelled banner | | |
| D12 | BR-02, SYS-01 | M | Set `end_datetime` to a day before today; load a page | Status becomes archived, leaves browse; the link shows an Archived banner | | |
| D13 | SYS-09 | S | Open an event three times as a guest, once as its owner | One view counted for the guest; none for the owner | | |
| D14 | UR-02 | M | Log in as `attA` and open browse | Events in `attA`'s interests carry "Matches your interests" | | |
| D15 | UR-14 | C | Open an event with others in the same category | Similar events shown, not including itself | | |
| D16 | UR-18 | S | View the page source of a public event | `og:title`, `og:description`, and `og:image` tags present | | |
| D17 | UR-04 | S | With more than 12 published events, press Load more on browse | The next 12 appear and the filters are kept | | |
| D18 | BR-13, NFR-13 | M | Create an event for 7:00 PM. Check phpMyAdmin, the card, the detail page, and the admin page. Run `SELECT NOW();` | Stored as 19:00:00 and shown as 7:00 PM everywhere. NOW() matches Windhoek time and the waiting times are right | | |

### E. Attendee Features

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| E1 | UR-06, BR-18 | M | Press the bookmark as a guest; then as `attA` on a card and on the detail page | Guest is sent to login; `attA` toggles without a page reload; `saved_events` matches | | |
| E2 | UR-06, BR-09 | M | Open Saved events; cancel a saved event; reopen | Cards in date order; the cancelled one stays, labelled; pressing its bookmark removes it | | |
| E3 | UR-09 | S | Add to calendar; open My calendar; remove | Event appears under its date; removing deletes the row | | |
| E4 | SYS-09 | S | Save and add to calendar once each; double-click the button | `event_stats_daily` increases by one each; organiser stat tiles update | | |
| E5 | UR-10 | S | Set 24 h, then 1 h, then None on a calendar event; check a reminder that is already too late | Row replaced each time; the late option is disabled | | |
| E6 | UR-10, SYS-06, SYS-08 | S | Force `remind_at` into the past; load any page; repeat using `bin/run_tasks.php` | One "reminder" notification; the reminder is marked sent and does not repeat | | |
| E7 | UR-10 | S | Set a reminder, cancel the event, force it due | Reminder marked sent, no extra notification | | |
| E8 | UR-17, BR-16 | S | Open Notifications; open one; Mark all as read | Newest first, unread dot; opening marks read and goes to the event; bell count updates | | |
| E9 | UR-11 | S | Cancel, undo, and change time of a saved event | The three matching notifications arrive | | |
| E10 | NFR-05 | M | As admin, open Saved, Calendar, and Notifications | "Access denied" | | |

### F. Administrator: Users, Categories, Activity

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| F1 | AR-07 | S | Open Users; search; use each chip | Admins never listed; counts add up; organisers show organisation and person | | |
| F2 | AR-07 | S | Suspend (confirm) and reactivate an account | Name shown in the prompt; status and counts update | | |
| F3 | AR-07 | S | Forge the `user_id` of an admin in a suspend request | "That account cannot be changed here" | | |
| F4 | AR-06 | S | Add, rename, hide, and show categories; duplicate name; hide the last visible one | Changes appear in browse, forms, and interests; duplicate and last-visible refused; existing events keep a hidden category | | |
| F5 | AR-08 | S | Open Activity; use each chip | Submissions, grouped edits, removals, and new accounts shown newest first; cards open the event or account | | |
| F6 | AR-07 | S | Suspend an organiser who has published and cancelled events; check the feed; reactivate | Their published and cancelled events are archived and leave the feed, with rows in `moderation_actions`; reactivating restores only those events | | |

### G. Security

| ID | Req | Pri | Steps | Expected result | Result | Notes |
|
| G1 | NFR-04 | M | Enter `' OR '1'='1` as the login email, in the search boxes, and in URL filters | No error, no login, no strange results | | |
| G2 | NFR-04 | M | Create an event titled `<script>alert(1)</script>` and an organisation with the same name | Shown as plain text on every page (cards, detail, admin, activity, notifications) | | |
| G3 | NFR-05 | M | On each form type, delete the hidden `csrf` field and submit (register, login, profile, create, edit, actions, admin actions, reminders, logout) | Every one is refused with "This form has expired" or equivalent. Logout without the token: you stay logged in and land on your home page. That counts as refused. | | |
| G4 | NFR-05 | M | As a guest, attendee, organiser, and admin, open pages that belong to other roles | Redirected to login, or "Access denied" | | |
| G5 | NFR-05 | M | As `orgB`, try to edit, delete, or cancel `orgA`'s event by changing ids | Never allowed | | |
| G6 | NFR-06 | M | Upload a text file renamed `.jpg`, a 6MB image, and an image over the size limit; copy a `.php` file into `uploads/` and open it | All uploads refused; the PHP file returns 403 and does not run; stored names are random | | |
| G7 | NFR-04 | M | Check `password_hash` in the database | Hashes only, no plain passwords | | |
| G8 | NFR-07 | M | Search the project folder and GitHub for the real database password | Found only in `config/config.php`, which is not in Git | | |
| G9 | NFR-04 | M | Set `debug` to false and cause an error | Friendly page, no technical details; the real error is in `error.log` | | |
| G10 | NFR-04 | M | Inspect the session cookie after login | `HttpOnly` and `SameSite` are set; the session id changes after login. `Secure` is only set over HTTPS. On localhost check `HttpOnly` and `SameSite`, and repeat the `Secure` check on the live site. | | |
| G11 | NFR-04 | M | Save an event link as `javascript:alert(1)` | Refused, and never shown as a link | | |
| G12 | NFR-05 | S | Change the hidden `back` value on a save button to another site | You stay on this site | | |

### H. Usability and Responsive Layout

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| H1 | NFR-01 | M | Device mode at 360px; open every screen; run `document.documentElement.scrollWidth > document.documentElement.clientWidth` in the console | Prints `false` on every page (chip rows may scroll on purpose) | | |
| H2 | NFR-01 | M | Open the menu at 360px | Every item readable; Log out works | | |
| H3 | NFR-01 | M | Fill and submit the register and create-event forms on a real phone | Usable, no overlapping or cut-off fields | | |
| H4 | NFR-05 | M | Open `event.php?id=99999`, and as an attendee open `admin_events.php` | Styled "Page not found" and "Access denied" pages that keep the site menu | | |

### I. Accessibility

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| I1 | NFR-09 | M | Use browse, register, and create-event with the keyboard only | Every control reachable; visible focus outline; Escape closes the menu | | |
| I2 | NFR-09 | M | Press Tab on a fresh page | First stop is "Skip to main content", and it works | | |
| I3 | NFR-09 | M | Inspect every form | Every field has a label | | |
| I4 | NFR-09 | M | Run Lighthouse Accessibility on browse, event, login, create-event, and admin Events | 90 or more on each; issues listed in notes | | |
| I5 | NFR-09 | M | Check posters | Each poster image has alt text | | |
| I6 | NFR-09 | S | Look at statuses and selected chips | Meaning is clear without relying on colour | | |
| I7 | NFR-09 | S | Zoom to 200% | Nothing cut off | | |

### J. Compatibility and Performance

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| J1 | NFR-10 | M | Register, log in, create an event, browse with filters, save, and log out in Chrome, Firefox, and Edge | Same result in all three | | |
| J2 | NFR-10 | M | Browse and open an event on a phone browser | Works | | |
| J3 | NFR-02 | S | First create at least 30 events (copy rows with SQL). Throttle to Slow 4G; load browse and an event page with at least 30 events | Loads in about 3 seconds; list pages use thumbnails | | |

### K. Installation and Maintenance

| ID | Req | Pri | Steps | Expected result | Result | Notes |

| K1 | NFR-11 | M | On an empty database, follow the README from step 1; create an admin with the script | The system runs and the main flows pass | | |
| K2 | NFR-11 | M | Compare `schema.sql` with the live database structure | They match | | |
| K3 | SYS-08 | S | Run `bin/run_tasks.php` by hand and from Task Scheduler | Prints a result; archives ended events and sends due reminders | | |

---

## 6. Regression Cases

After any fix, re-run at least: **A7, B3, C2, D1, E1, G3, H1**.

---

## 7. Defect Log

| ID | Test | Severity | What happened | Status (open, fixed, retested, known issue) | Date fixed |

| DEF-001 | | | | | |
| DEF-002 | | | | | |

---

## 8. Results Summary

| Area | Run | Passed | Failed | Blocked |

| A Accounts | | | | |
| B Organiser events | | | | |
| C Admin moderation | | | | |
| D Public discovery | | | | |
| E Attendee features | | | | |
| F Admin management | | | | |
| G Security | | | | |
| H Responsive | | | | |
| I Accessibility | | | | |
| J Compatibility and performance | | | | |
| K Installation | | | | |
| **Total** | | | | |

- **Exit criteria met?** Yes / No
- **Known issues carried forward:**
- **Signed off by:** `____________________`  **Date:** `____________`

---

## References and Standards Alignment

The structure of this test plan follows the principles of the sources below (it is not claimed to be formally compliant with any standard):

- **ISO/IEC/IEEE 29119-3:2021** — Software testing documentation (main modern reference; replaced IEEE 829).
- **IEEE Std 829-2008** — Older standard for software and system test documentation (Level Test Plan structure).
- **ISTQB Foundation Level Syllabus** — Test planning concepts (entry/exit criteria, requirements-based prioritisation, defect severity). *(Verify exact section number against the syllabus PDF before citing.)*
- **Requirements Traceability Matrix (RTM)** — Requirement IDs link each test case to the specification.