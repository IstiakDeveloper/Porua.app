# Porua Student and Parent App — Flutter Implementation and Release Plan

**Delivery target.** One Flutter application in `mobile/` inside the Porua repository, backed by the existing Laravel installation. Publish Android on Google Play first. Deliver the same core journeys on a real iPhone through TestFlight during the Android pilot. The release owner can then use the iOS checklist below for a public App Store release.

**Baseline.** Porua revision `367c0a6`, reviewed on 9 December 2026. Repository findings below describe that revision. Proposed paths, API contracts and acceptance tests describe work to implement. Production data quality, store ownership, signing access and scheduled jobs still require verification by their owners.

## 1. Start here in any checkout

Paths are relative to the repository root. A developer or coding agent can use this document with a local checkout, a hosted workspace or a CI runner. Keep project decisions, contracts and test evidence in the repository or its issue tracker so work can resume without the original chat.

1. Identify the checkout with `git rev-parse --show-toplevel`, record `git rev-parse --short HEAD` and inspect `git status --short --branch`. Read applicable repository instructions. If the revision has advanced, compare the entry points in section 3 with the current implementation. Reuse any mobile work already present.
2. Set up the Laravel workspace from the checked-in Composer and npm lockfiles. Use a fresh local environment derived from `.env.example`, a dedicated development database and a development application key. Select PHP and extensions compatible with the locked dependencies. The current deployment workflow uses PHP 8.4 and Node 22. Install with `composer install` and `npm ci`. Run migrations only against the intended development database. The repository's combined Composer setup script includes a forced migration.
3. From the root, establish the baseline with `php artisan route:list --path=api`, `php artisan test` and `npm run build`. Record pre-existing failures. The default PHP test configuration uses in-memory SQLite. Also verify the new migrations and queries against the database engine used by the pilot institution. [Test configuration](phpunit.xml)
4. Prepare Flutter stable, an Android SDK, a compatible JDK, and an emulator or device. Record the team's tested versions and commit the app lockfile when creating the mobile project. Use `flutter doctor -v` and `flutter devices` to verify each build host. Windows, Linux and macOS can support Android work. Assign iOS compilation, signing and device tests to a Mac with the supported Xcode toolchain. A remote macOS runner can serve a team working elsewhere. [Android build guide](https://docs.flutter.dev/deployment/android) · [iOS build guide](https://docs.flutter.dev/deployment/ios)
5. Start with milestone M0 in section 8. Implement one end-to-end journey before expanding the portal. Use synthetic fixtures and a staging API origin reachable from the emulator or phone. On a physical device, the loopback address refers to that device. Configure the origin by environment and use trusted HTTPS for shared staging.

**Handoff after each milestone.** Record the milestone, Git revision, work completed, migrations and API changes, commands run, test results, device/build IDs and the next unblocked task. Identify any step awaiting a school or store account owner. A machine without store credentials can still complete the contract, local implementation and automated tests.

## 2. Scope and acceptance by user journey

| Journey | Student | Parent | Acceptance for v1 |
|---|---|---|---|
| Institution and sign-in | Enter the school code and school-issued credentials | Sign in with the guardian's own credentials | Users recognize the institution before entering a password and can recover from a wrong code, expired session or lost credential. |
| Home and identity | See own name, class or batch, and today's summary | Select a linked child and see that child's summary | Every child-specific screen identifies the current child. An unlinked account sees a school support contact. |
| Attendance | View today and monthly history | View the same for the selected child | Missing records, holidays, absence and late attendance are distinguishable. A correction appears after refresh. |
| Exams and results | View timetable and published subject marks | View the selected child's timetable and results | The same publication and ownership rules cover dashboard, list, detail and deep links. |
| Fees and receipts | View balances, partial payments, payment history and receipt details | View one child's ledger at a time | School finance signs off on amounts and receipt numbers. v1 provides read-only access to financial records. |
| Notices | Read applicable notices and attachments | Read notices for the applicable guardian audience | List, detail and attachment access enforce the same audience, class, publication and validity rules. |
| Settings and support | Choose Bangla or English, get help, read the privacy policy and sign out | Same options | Signing out or changing accounts on a shared phone clears the previous family's screens, files and session state. |

**Later releases, in order.** First add native push, calendar, authorized PDF export and year sheets. Next add library access, recheck requests and status, and profile/photo editing. Introduce family-to-teacher messaging after assigning responsibility for recipient rules, reporting and moderation. Treat online payments as a separately scoped release with gateway terms, store policy review, verified webhooks, duplicate prevention, reconciliation and refunds. School staff continue to operate the existing web portal.

## 3. Repository evidence and implementation consequences

| Existing behavior | How to use it |
|---|---|
| Laravel 12 serves Inertia 2 and React 19 with Vite. Separate Student and Parent web routes and controllers already exist. The baseline has no tracked Flutter app. | Reuse records, calculations and policies. Build a mobile JSON interface and native screens. [Backend dependencies](composer.json) · [Web dependencies](package.json) · [Web routes](routes/web.php) |
| Existing API routes include ZKTeco sync, PWA subscriptions and an `auth:sanctum` user route. The web login establishes a browser session. Sanctum is absent from the direct production dependency list. | Implement and test the full mobile token lifecycle. Read attendance through scoped portal queries. [API](routes/api.php) · [Auth config](config/auth.php) · [Login](app/Http/Controllers/Auth/LoginController.php) |
| Student controllers resolve the record by `students.user_id`. Web registration assigns a Student role without creating that record in the registration flow. | Pilot with school-provisioned identities. Handle a valid login with no linked record explicitly. [Registration](app/Http/Controllers/Auth/RegisterController.php) · [Student attendance](app/Http/Controllers/Student/StudentAttendanceController.php) |
| Guardian links exist in `students.parent_id`, `student_parents.student_id` and `student_parent_pivot`. The existing parent lookup can create a row on read. | Provide a read-only resolver that preserves all three valid link types and deduplicates children. Audit all three when a link is removed or a student transfers. [Parent portal helper](app/Support/ParentPortal.php) · [Pivot migration](database/migrations/2025_12_15_073508_create_student_parent_pivot_table.php) |
| Bulk guardian provisioning can assign a shared initial password and generate an email address. Web recovery sends email. The reset controller references a reset page absent from the tracked pages at baseline. | Use unique activation credentials with verified delivery. Test the complete reset journey. Provide school-assisted recovery for households without a verified mailbox. [Guardian provisioning](app/Http/Controllers/Student/StudentParentController.php) · [Recovery controller](app/Http/Controllers/Auth/ForgotPasswordController.php) |
| Student fee summaries use paid rows for one total. Parent summaries sum payments on visible rows. Existing scopes cover visibility, outstanding items and remaining balances. Student receipt and marksheet downloads redirect to web views. | Agree on partial-payment and waiver examples with school finance, then extract one authoritative calculation. Serve structured receipt data for v1. Test private delivery and Bangla fonts when PDF export is added. [Student fees](app/Http/Controllers/Student/StudentFeeController.php) · [Parent fees](app/Http/Controllers/Parent/ParentFeeController.php) · [Fee scopes](app/Models/FeeCollection.php) · [Exam controller](app/Http/Controllers/Student/StudentExamController.php) |
| Notice filters differ between roles and between list and detail. Scheduled commands generate fees, update overdue status and publish due results. | Agree on visibility rules with the school. Apply them across all mobile entry points. Verify scheduled jobs on the pilot host with dated test records. [Student notices](app/Http/Controllers/Student/StudentNoticeController.php) · [Parent notices](app/Http/Controllers/Parent/ParentNoticeController.php) · [Schedule](routes/console.php) |
| The deployment guide describes dedicated institution domains and school, coaching and hybrid modes. The PWA uses web push. Android Digital Asset Links mention `app.porua.twa`. | Resolve the institution before login, expose supported modules by mode and investigate the existing Android identity before choosing the production ID. [Institution guide](MULTI_INSTITUTE_AND_SAAS_GUIDE.md) · [Institution settings](app/Http/Middleware/HandleInertiaRequests.php) · [Web push](resources/js/utils/pushManager.ts) · [Android association](public/.well-known/assetlinks.json) |
| The current workflow packages the checkout, deploys to Hostinger and runs migrations on pushes to `main`. | Exclude `mobile/` from the web deployment archive before merging the scaffold. Verify the archive contents. Run signing and store distribution in separate release jobs with release-owner access. [Deployment workflow](.github/workflows/deploy.yml) |

## 4. Institution selection, identity and mobile API

For the pilot, map a school-issued code to an institution ID, trusted HTTPS origin, branding, mode and support contact. Bundle an approved mapping or distribute it as environment configuration. A central HTTPS directory can take over discovery as institutions are added. Keep student records and login credentials on the institution's own backend. The client sends credentials only to the selected trusted origin and rejects cross-origin authentication redirects. Changing institutions clears tokens, selection, navigation and temporary data.

Resolve the active user, institution, portal role and student relationship on the server for every protected request. Upon sign-in, return permitted roles. Where a user holds both roles, scope the session to one selected role and reissue it on a verified role switch. A student can select their own linked record. A guardian can select a child resolved through an authorized relationship. Reject access from inactive accounts, after unlinking, and for unrelated records. Class, name, address or a shared phone number cannot establish guardianship.

### Proposed HTTP contract

Publish a versioned OpenAPI contract in the repository before implementing both ends. Use `/api/v1` as the base. In the table, `{S}` expands to `/students/{studentId}`. IDs come from the authenticated context or scoped lists. The following routes are implementation targets.

| Method and path | Behavior |
|---|---|
| `GET /institute` | Public branding, school timezone, support contact, enabled modules, maintenance state and supported app versions. Allowlist public settings. |
| `POST /auth/login`, `GET /me`, `DELETE /auth/session` | Accept a login identifier and password, throttle attempts, resolve ambiguity safely, issue a device-scoped expiring token, restore identity and revoke the current token on logout. Support role selection for eligible accounts. |
| `POST /auth/activate`, `POST /auth/recovery`, `POST /auth/reset` | Accept one-time expiring activation proof. Return a uniform recovery acknowledgment. Reset using verified proof and revoke existing tokens after completion. Offer school-assisted recovery when required. |
| `GET /me/students` | A minimal collection of authorized students with display name and class/batch. A valid account may receive an empty list. |
| `GET {S}/dashboard`, `GET {S}/attendance?month=YYYY-MM` | Return scoped daily and monthly data, the reporting timezone and distinct missing-record and attendance states. Bound the month range. |
| `GET {S}/exams`, `GET {S}/results`, `GET {S}/results/{resultId}` | Check enrollment, academic session, publication and ownership on every response that contains marks. |
| `GET {S}/fees`, `GET {S}/fees/{feeId}/receipt` | Return authoritative decimal amounts, currency, status and receipt number. Group receipt lines only within the authorized student's records. |
| `GET {S}/notices`, `GET {S}/notices/{noticeId}`, `GET {S}/notices/{noticeId}/attachments/{fileId}` | Apply audience, class and validity rules before returning metadata or privately streaming an allowed file. Bound file sizes and supported content types. |

Install a compatible Sanctum dependency, token migration, user integration and middleware. Define expiry and token pruning. Support device logout, logout-all, web password reset and administrative deactivation across the applicable sessions. Store bearer tokens in OS-protected storage. Require a fresh login on expiry for v1. [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum)

Write explicit JSON resources. Use `data` for returned resources, pagination metadata on lists, decimal strings plus a currency code for money, `YYYY-MM-DD` for a school day and offset-bearing ISO 8601 timestamps. The current default timezone is `Asia/Dhaka`. Include a freshness timestamp. Document nullable values and examples for each role. Map errors to a stable code, localized message and request ID. Use 401 for reauthentication, 403 for lost permission, 404 for an unavailable resource, 422 for validation and 429 with retry guidance for throttling.

**First contract test.** Give a guardian two synthetic children with different attendance on the same school day. Log in, fetch `/me/students`, load the first child's month and then the second child's month. Both responses must identify the requested child and match the seeded records. Remove the second child's link and repeat the request using the original token. The response must contain no student data. Reuse this fixture in the Flutter integration test.

Preserve separate meanings for batch and school attendance. Share fee and publication logic with the web layer where behavior matches approved examples. Deploy backwards-compatible schema changes and the API before a mobile build depends on them. Test migrations on a restored staging backup, and verify older supported clients against the updated API.

## 5. Flutter application and build layout

| Location to create under `mobile/` | Responsibility |
|---|---|
| `pubspec.yaml`, `pubspec.lock`, `android/`, `ios/` | Shared Flutter app, pinned dependencies, Android flavors and matching iOS schemes. Use distinct app names, IDs and origins for dev, staging and production. Resolve production IDs with the release owner. |
| `lib/app/`, `lib/l10n/` | Routing, theming, Bangla and English ARB resources, localized date/currency presentation and accessibility labels. |
| `lib/core/` | Trusted origin selection, HTTP client, protected token storage, error mapping and session cleanup. |
| `lib/features/` | Institution selection, auth, student context, home, attendance, exams, fees, notices and settings. Keep screen state and data access in the owning feature. Riverpod and go_router are proposed defaults if the checkout has no established Flutter conventions. |
| `test/`, `integration_test/` | Unit and widget tests, then device tests for student and guardian journeys using the staging contract. |

**Navigation and language.** Use Home, Attendance, Results and More as the main destinations. Reach fees and important notices directly from Home. Keep the active child's name visible on details as well as lists. Present institution-authored notice text in its original language. Test long Bangla names, large text, touch targets, contrast, TalkBack and VoiceOver. Label statuses with words and icons.

**Shared devices and weak connections.** Key requests and in-memory state by institution, user, role and student. On a child switch, discard the old screen immediately and ignore late responses for it. Clear sensitive state on logout, expiry, unlink or an institution change. In v1, show a timestamped in-memory response for a transient network loss and a recovery screen for a cold offline start. Keep private attachments temporary, exclude sensitive files from backups, and obscure sensitive app previews. For offline logout, clear credentials locally and document the residual server-token lifetime. Provide server-side revocation for a lost device.

**After v1.** Implement native push with FCM and APNs configuration, opt-in permissions, per-installation registration, token rotation, queue retries and cleanup after logout. Use generic lock-screen text. Recheck identity and authorization when opening a notification. Test refusal of permissions, duplicate delivery and a phone passed to another guardian.

### Reproducible checks

Run these from `mobile/` **after** the scaffold, flavors and named staging fixture exist. Replace `DEVICE_ID` with an ID from `flutter devices`. Configure the staging origin using the agreed flavor configuration. The examples assume the shared entry point `lib/main.dart`.

```sh
flutter pub get
flutter analyze
flutter test
flutter run --flavor staging -d DEVICE_ID
flutter test integration_test/portal_journeys_test.dart --flavor staging -d DEVICE_ID
```

The integration file above is a planned deliverable for M2–M4. Build signed artifacts only in the configured release environment. Keep keystores, signing passwords, provisioning credentials and server secrets in the organization's secret store.

## 6. Family data, recovery and support

| Decision | Implementation and evidence | Owner |
|---|---|---|
| Student and guardian data | Inventory each field, purpose, recipient, storage location, retention period and deletion owner. Use private responses and limited staff access. Redact tokens, names, marks and ledger details from diagnostics. Populate tests, store screenshots and reviewer accounts with fictional records. | Backend and school data owner |
| Children and audience | Confirm actual age ranges and distribution countries. Agree with the school on guardian notices, applicable consent or withdrawal, correction requests and incident contacts. Start with an ad-free app without tracking SDKs. Review third-party SDK behavior against the actual audience. [Google Play Families](https://support.google.com/googleplay/android-developer/answer/9893335?hl=en) | Product and privacy owners |
| Access and deletion requests | Provide an in-app support path and a public request page. Verify identity, revoke access, explain what is removed and document the basis and duration of any required retention. The original student migration cascades on user deletion. Inspect the deployed schema before implementing account removal. Exercise sibling relationships, school records and ledger retention on staging fixtures. [Student schema](database/migrations/010_create_students_table.php) | Backend, school and privacy owners |
| Store disclosures | Document the school-provisioned account flow. If the app introduces signup or links users to account creation, reassess in-app and web deletion obligations before release. Reconcile declared data collection with observed network traffic, dependencies and permissions in the release build. [Play deletion requirements](https://support.google.com/googleplay/android-developer/answer/13327111?hl=en) · [Play Data safety](https://support.google.com/googleplay/android-developer/answer/10787469?hl=en) · [Apple review guidelines](https://developer.apple.com/app-store/review/guidelines/) | Release and privacy owners |

Publish one school support contact in the app. School staff verify identity and correct guardian links. Finance investigates discrepancies against the ledger. Engineers use the request ID to trace failures. Help requests should contain the minimum details required. For a reported cross-family disclosure, suspend affected access, preserve audit evidence, notify the responsible school contact and establish the scope before restoring service.

## 7. Test matrix and release criteria

| Test area | Required cases | Evidence of completion |
|---|---|---|
| Identity and isolation | Two families, two siblings, a child with two authorized guardians, all three legacy relationship types, a duplicate link, shared phone numbers, multi-role accounts, unlinked/inactive users and matching numeric IDs on two institutions. Check lists, detail routes and attachments after revocation. | Laravel feature and contract tests show only authorized records. Test login, activation, recovery, logout-all and expiry end to end. |
| School data | Partial/paid/waived/overdue/cancelled fees, duplicate unpaid rows and multi-line receipts. Draft/published/withdrawn results, session changes, holidays, half-days, missing punches, batch-only enrollment and expired notices. | Finance, exam and attendance owners approve expected examples. Dashboard, list and detail agree, including legitimate empty states. |
| Flutter behavior | Parsing, currency formatting, role navigation, localization, stale responses during child switches, expired deep links, offline recovery, app resume and logout followed by Back. | Unit, widget and integration tests pass. A delayed response cannot put one child's data under another child's name. |
| Devices and upgrades | Lowest supported Android/iOS, current OS, a low-memory Android phone, a real iPhone, small screens, large text, poor mobile data, clean install and applicable TWA upgrade. | A student finds attendance and results unaided. A guardian switches children and finds the correct receipt. Record OS, device, build and outcome. |
| CI, data migration and packaging | Run Laravel regression and new API tests, Flutter analysis/tests, a release-mode Android build and an iOS build on macOS. Exercise migrations and restore on staging. Inspect the web deployment archive. | Release record includes commit, API version, build number, artifact checksum, symbols, test reports and responsible reviewers. |
| Peak usage and release decision | Simulate school-day and result-publication load. Record device, network, concurrency and dataset. Initial pilot targets are API p95 at or below 1 second and first meaningful Home content within 3 seconds on the agreed 4G device. | All required journeys pass. Resolve data exposure, wrong fees or marks, blocking login failures and recurring crashes before launch. Record the product decision on any missed performance target. |

## 8. Work sequence, ownership and estimates

The estimate assumes one pilot institution, existing Laravel hosting, one Flutter engineer, one Laravel engineer, part-time QA/UX, a school representative and a release owner. Allow **8–12 weeks to prepare an Android production submission** with overlapping work. Account verification, required testing periods, store review and resubmission can extend the public launch date.

| Milestone | Owner and dependency | Work and acceptance evidence |
|---|---|---|
| M0 · Discovery, week 1 | Product, school and release owners | On day 1 confirm pilot, ages, languages, institution mode and domain, finance/exam owners and support. During days 1–2 investigate TWA ownership, Android package/signing history, Apple team and Mac/iPhone availability. During days 2–3 count orphaned accounts, disputed links, shared identifiers and synthetic emails. During days 3–4 prototype Bangla sign-in, attendance, child switching and receipts on representative devices. By day 5 demonstrate the first journey with fixtures on both platforms, agree on API examples, minimum OS and a revised estimate. |
| M1 · Foundation, weeks 2–3 | Backend and mobile, after M0's contract and institution mapping | Establish environments, mobile scaffold, CI and packaging exclusions. Deliver real staging login, activation and recovery, the read-only relationship resolver, token expiry and revocation. Pass isolation tests before exposing school data. |
| M2 · First live journey, weeks 3–4 | Backend, mobile and QA, after M1 | Implement attendance and the home screen. A student sees their own day and month. A guardian switches between two children on both platforms. Repeat after unlinking one child. |
| M3 · Remaining v1 features, weeks 4–6 | Feature owners, after the M1 contract, parallel with M2 where practical | Deliver exams/results, fees/receipts, notices/attachments, settings, privacy and support. Finish Bangla and English, mode-specific empty states and school-approved data examples. |
| M4 · Release candidate, weeks 6–8 | QA, privacy and release owners, after M2–M3 | Pass the test matrix, rehearse restore and support, produce a signed Android App Bundle and an iOS TestFlight build, complete store disclosures and test reviewer credentials. |
| M5 · Closed pilot, weeks 8–10 | Pilot school, QA and release owner, after M4 | Collect real usability feedback, fix defects, retest, satisfy the actual account's track requirements and document approval to submit. |
| M6 · Android release, reserve weeks 10–12 | Publisher and support lead, after M5 | Submit for review, address feedback and verify a public store install in the launch country. Publish school onboarding instructions. Schedule public iOS distribution with the product owner. |

**Budget.** Estimate Flutter, backend, QA/UX and school support as person-days multiplied by agreed local rates. Add enrollment, test devices, artwork and translation as setup costs. Allow for macOS build capacity, staging, backup, mail, monitoring, support and applicable recurring Apple membership. Verify current fees, taxes and existing organizational accounts when approving the budget.

## 9. Android publication on Google Play

1. **Resolve the existing identity.** Inspect Play Console for `app.porua.twa`, listing ownership, release history, highest version code, Play App Signing certificate and upload access. If continuing the existing listing, retain the application ID and compatible signing identity, use a higher version code, and test an installed TWA-to-Flutter upgrade including login and app links. If a new listing is needed, select an organization-controlled ID and plan installation communications for existing users. The repository association file alone cannot establish store ownership. Match domain associations against the Play app-signing fingerprint. [Android App Links](https://developer.android.com/training/app-links/configure-assetlinks)
2. **Prepare the publisher.** Confirm account type, identity/contact verification, 2FA, recovery access, release permissions and any applicable organization documentation such as D-U-N-S. [Play account requirements](https://support.google.com/googleplay/android-developer/answer/13628312?hl=en)
3. **Build and verify.** Set name, adaptive icon, minimum OS, version name and increasing version code. The December 2026 planning baseline for ordinary phone submissions is Android 16/API 36 or higher. Recheck the live requirement at submission. Verify 16 KB page-size compatibility across bundled native libraries and audit runtime permissions. Enable Play App Signing, protect and back up the upload key, then run `flutter build appbundle --release --flavor prod` from `mobile/`. Install through the internal track and verify the production origin, links, login and upgrades. [Target API](https://support.google.com/googleplay/android-developer/answer/11926878?hl=en) · [16 KB page sizes](https://developer.android.com/guide/practices/page-sizes) · [Flutter Android release](https://docs.flutter.dev/deployment/android)
4. **Complete the listing and declarations.** Select category, countries and price (a free launch is proposed). Prepare Bangla and English descriptions, icon, feature graphic, screenshots with fictional records, release notes, support email and public privacy URL. Complete App access, target audience/age groups, content rating, ads, Data safety and applicable deletion declarations. Give reviewers a working demo school code and Student and Parent accounts with representative data, available throughout review. [Data safety](https://support.google.com/googleplay/android-developer/answer/10787469?hl=en) · [Families](https://support.google.com/googleplay/android-developer/answer/9893335?hl=en)
5. **Run the pilot and apply for access.** Move from internal to closed testing. Review the pre-launch report, accessibility, crashes, application-not-responding events and tester feedback. Personal developer accounts created after 13 November 2023 have a requirement for at least 12 testers continuously opted in for 14 days before applying for production access. Check the publisher's actual Console requirements and record the feedback and fixes. [Testing requirements](https://support.google.com/googleplay/android-developer/answer/14151465?hl=en)
6. **Publish and verify.** The publisher submits the approved build and monitors review. For a new listing, control initial exposure through closed testing and school onboarding. Percentage-based staged rollout is available for updates, including an eligible existing listing. After release, install from Google Play in the target country and verify login, child switching and receipt display against the production API. [Play staged rollouts](https://support.google.com/googleplay/android-developer/answer/6346149?hl=en)

## 10. iOS delivery and App Store publication

| Stage | Work and acceptance |
|---|---|
| Foundation | Reserve macOS/Xcode and a real iPhone during M0. Verify Apple Developer team membership, Account Holder access, 2FA, bundle ID, signing and provisioning. Build the same API-backed journeys throughout development. [Flutter iOS setup and release](https://docs.flutter.dev/deployment/ios) |
| TestFlight pilot | Configure schemes, deployment target, icon, launch screen, Keychain, applicable associated domains and permission descriptions. Build an archive or run `flutter build ipa --release --flavor prod` on the configured Mac. Increment the build number, upload to App Store Connect and arrange internal or external TestFlight review as applicable. Record a successful install on a physical iPhone and both roles' journeys, language switching, resume and logout. [Flutter iOS distribution](https://docs.flutter.dev/deployment/ios) |
| Public App Store | When the owner schedules launch, verify current Xcode/SDK submission requirements. Review applicable privacy manifests, SDK declarations, App Privacy, age rating/Kids Category, export compliance, countries and pricing. Provide screenshots, support and privacy URLs, review notes and working demo access. Submit for review, control release timing and verify a clean App Store install and production login. [Apple submission requirements](https://developer.apple.com/support/upcoming-requirements/) · [App Review Guidelines](https://developer.apple.com/app-store/review/guidelines/) |

## 11. Operations and final sign-off

**First 24 hours.** Monitor Play Android vitals, API failures and latency, login success, empty guardian lists, scheduler freshness and support tickets. Use the institution code, app version and request ID where needed. Keep private academic and financial payloads out of telemetry.

**First week.** Review login, guardian-link, fee and result incidents daily with the school. Before onboarding each additional institution, verify the domain, branding, modules, scheduled jobs, guardian links and data parity. Confirm releases also work for clients on the previous supported app version.

**Incident response.** For cross-family visibility or incorrect financial data, suspend the affected feature or access on the server. Halt a staged update where applicable. Installed builds can remain active, so retain server-side controls. Verify the fix in a test track, then publish a higher build number. Use audit evidence, backup and ledger reconciliation to decide on data recovery.

**Ongoing ownership.** Review dependencies, SDK disclosures, signing access and recovery contacts each release. Review OS/API support and support trends monthly, rehearse a backup restore and publish the policy for minimum supported versions and required updates.

### Definition of done

- [ ] School representatives approve both roles' core journeys, multi-child switching and reference attendance, fee and result examples.
- [ ] Backend owner records successful identity, recovery, three-source guardian resolution, revocation, migration/restore and scheduler checks.
- [ ] QA signs off both release candidates, unauthorized-access cases, Bangla rendering, offline behavior, device coverage and applicable upgrade paths.
- [ ] Privacy owner confirms the audience, SDK inventory, retention/deletion practices and disclosures match the release build.
- [ ] Release owner verifies signing and recovery access, reviewer accounts, pilot evidence, monitoring, incident contacts and hotfix procedure.
- [ ] A user installs the public Android release from Google Play in the launch country. An iOS pilot member installs from TestFlight and completes the same core journeys. Record store/build links, the API version and accountable owners in the release record.
