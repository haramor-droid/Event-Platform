# Event Discovery and Management Platform

A mobile first web platform that puts local events in one place. Attendees find events by price, place and date. Organisers publish listings in minutes. An administrator reviews every listing, so what people see is current.

Built as the work-integrated learning project at Teco IT Solutions by PJ-Amor Harakuta (NUST).

## What it does

- Attendees browse without an account, filter and search, save events, add them to a calendar, set reminders and get notified when an event is cancelled or changed.
- Organisers create events with a poster, save drafts, submit for approval, edit, cancel and undo a cancellation. They see views, saves and calendar adds for their events.
- Administrators approve or reject listings with a reason, see a before and after view of changes, remove and restore listings, manage users and categories, and follow an activity feed.
- Past events archive on their own. Nothing is deleted except drafts and admin-removed junk.

## Built with

PHP 8.3, MySQL (PDO), Bootstrap 5, a little JavaScript, and Git. Every tool is free.

## Quick start (Windows)

1. Install XAMPP with PHP 8.3, then start Apache and MySQL.
2. In phpMyAdmin, create a database called `event_platform` and a user called `event_app` with SELECT, INSERT, UPDATE and DELETE on that database only.
3. Import `database/schema.sql` into `event_platform`.
4. Put the project in `C:\xampp\htdocs\Event-Platform`.
5. Copy `config/config.example.php` to `config/config.php` and enter the `event_app` password. Never commit `config.php`.
6. Create the first administrator: `C:\xampp\php\php.exe bin\create_admin.php`
7. Open `http://localhost/Event-Platform/public/`.

The full setup notes, including time zone settings, are in [docs/setup.md](docs/setup.md).

## Background tasks

Archiving ended events and creating reminder notifications also run when pages load. For on-time reminders, schedule the script every few minutes:

```
schtasks /Create /SC MINUTE /MO 5 /TN "EventPlatformTasks" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\Event-Platform\bin\run_tasks.php"
```

## Project layout

| Folder | Contents |
|---|---|
| `public/` | The pages. This is the only folder the web server should expose. |
| `src/Models/` | The rules and database queries (events, moderation, discovery, users, reminders, categories). |
| `src/Helpers/` | Sign-in and sessions, validation, uploads, formatting. |
| `src/Views/` | The shared header, footer and form. |
| `database/` | `schema.sql`. |
| `bin/` | Command line scripts. |
| `docs/` | Requirements, survey summary, wireframes, setup and test plan. |

## Documents

- [Requirements specification](docs/requirements/requirements-specification.md)
- [Survey summary](docs/survey-summary.md)
- [Wireframes](docs/design/Wireframes/README.md)
- [Test plan](docs/testing_plan.md)

## Status

Accounts, event creation and editing, admin review, browse and event pages, saved events, calendar, reminders and notifications, and the admin and organiser management screens are built. Recurring events, password reset and phone notifications are not built yet. Automated tests are planned, and the manual test plan is in `docs/testing_plan.md`.