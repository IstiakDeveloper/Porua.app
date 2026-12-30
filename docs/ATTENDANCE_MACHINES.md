# Attendance machines (ZKTeco ADMS)

Machines call the server directly; no office PC is needed. Everything is managed on **Attendance > Attendance Machines**.

## Rules

- On the machines: active teachers and staff, and active students of the current session. The list is compared every five minutes and whenever a machine calls.
- Numbers the software does not know are shown, never changed. Removing more than 20 people (or 20%) at once waits for approval.
- Every punch is saved in `attendance_punches` before attendance is worked out. First punch is in; the last one at least 60 minutes later is out, across campuses.
- Automatic absence needs a class start date, a passed cut-off, every active machine online since the cut-off, and at least one punch that day.
- Logs are cleared only if the server holds at least as many punches as the machine reports.

## Server setup

1. Run `php artisan migrate --force`.
2. Cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
3. Many machines cannot use HTTPS. `/iclock/*` must then answer over plain HTTP without a redirect.
4. Before starting a queue worker, clear old `SendPushNotificationJob` rows from `jobs`, or guardians get stale messages.

## First machine

Test with one person before the rest: punch, add, delete, read user list, then log cleaning. Turn on automatic cleaning last.

## Tests

`php vendor/bin/pest -c phpunit.mysql.xml` (needs an empty MySQL database named `porua_test`).
