# Test Plan and Results

- **Project:** Event Discovery and Management Platform
- **Requirements version tested against:** 0.3 (update to 0.4 once the spec revision is finalised)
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

| Type | What it checks | How |
|---|---|---|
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

**Test accounts** (create these first; all passwords at least 8 characters):

| Account | Role | Used for |
|---|---|---|
| admin1 | Admin | Review, moderation, users, categories |
| orgA | Organiser | Main organiser |
| orgB | Organiser | Ownership and access tests |
| attA | Attendee (with interests) | Saving, calendar, reminders, notifications |
| attB | Attendee | Second saver, and suspension tests |

**Test events** (create through the site, then change the status in phpMyAdmin where needed): one draft, one pending, one published (future), one published starting today, one rejected, one removed, one cancelled, one archived, one with price Free, one Amount, one Range, and one in each town used.

---