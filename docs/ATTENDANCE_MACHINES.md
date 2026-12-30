# Attendance machines (ZKTeco ADMS)

Machines call the server directly; no office PC is needed. Everything is managed on **Attendance > Settings**.

## Rules

- On the machines: active teachers and staff, and active students of the current session. The list is compared every five minutes and whenever a machine calls.
- Numbers the software does not know are shown, never changed. Removing more than 20 people (or 20%) at once waits for approval.
- Every punch is saved in `attendance_punches` before attendance is worked out. First punch is in; the last one at least 60 minutes later is out. Any machine counts; there are no campus groups.
- Automatic absence needs a class start date, a passed cut-off, every active machine online since the cut-off, and at least one punch that day.
- Times come from the shift of the class or teacher, else the school-wide times. Other staff use their own times and weekend.
- A teacher's shift applies from its start date; earlier days keep their saved status.
- An entry made by hand stands. "Use machine record" on the Daily page undoes it.
- Student records before the date in Settings > General are hidden by a global scope (`visible`), not deleted.
- Logs are cleared only if the server holds at least as many punches as the machine reports.

## SMS

- `php artisan sms:send` runs every minute from the scheduler, not from the job queue.
- One SMS per student and event a day. The fact is checked again just before sending.
- A failed SMS is not repeated by itself, because it may have been delivered. An admin can retry it.
- Any HTTP SMS company works: address, parameters and headers are set in Settings > SMS. The API key is encrypted with `APP_KEY`.

## Security

ZKTeco machines have no password. With a static internet line, enter its IP under Allowed IP addresses. If the site is behind a proxy, configure trusted proxies first, or every machine appears to have the proxy's address.

## Server setup

1. Run `php artisan migrate --force`.
2. Cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
3. Many machines cannot use HTTPS. `/iclock/*` must then answer over plain HTTP without a redirect.
4. Before starting a queue worker, clear old `SendPushNotificationJob` rows from `jobs`, or guardians get stale messages.

## First machine

Test with one person before the rest: punch, add, delete, read user list, then log cleaning. Turn on automatic cleaning last.

## Tests

`php vendor/bin/pest -c phpunit.mysql.xml` (needs an empty MySQL database named `porua_test`).
