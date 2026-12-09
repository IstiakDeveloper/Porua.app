# Porua Mobile App — Implementation & Release Handoff

**Branch:** `mobile` (from baseline `367c0a6`)  
**API Contract:** [docs/openapi/mobile-v1.yaml](openapi/mobile-v1.yaml)  
**Mobile App:** `mobile/` (`porua_mobile`)

## Completed Technical Deliverables
1. **Laravel Sanctum & Mobile API v1 (`/api/v1`)**
   - `GET /api/v1/institute` (public branding, timezone `Asia/Dhaka`, support contact, mode, supported versions)
   - `POST /api/v1/auth/login`, `POST /api/v1/auth/role`, `GET /api/v1/me`, `DELETE /api/v1/auth/session`, `DELETE /api/v1/auth/sessions`
   - `POST /api/v1/auth/activate`, `POST /api/v1/auth/recovery`, `POST /api/v1/auth/reset`
   - `GET /api/v1/me/students` (read-only 3-source guardian resolver without creating `StudentParent` rows on read)
   - Scoped endpoints under `/api/v1/students/{studentId}/...` for `dashboard`, `attendance`, `exams`, `results`, `results/{resultId}`, `fees`, `fees/{feeId}/receipt`, `notices`, `notices/{noticeId}`, `notices/{noticeId}/attachments/{fileId}`
   - Token revocation on password reset, logout-all, and account deactivation
2. **Flutter Application (`mobile/`)**
   - Flavors configured in `mobile/android/app/build.gradle.kts` (`dev`, `staging`, `prod`) with `compileSdk = 36`, `targetSdk = 36`, `minSdk = 24`, and `android:allowBackup="false"`
   - Bangla (`bn`) and English (`en`) ARB localizations (`mobile/lib/l10n/`)
   - Secure bearer token storage (`flutter_secure_storage`), cross-origin redirect rejection, child-switch race protection (`studentGeneration`), and 4-tab navigation (`Home`, `Attendance`, `Results`, `More`)
   - Automated unit, widget, and integration tests (`mobile/test/`, `mobile/integration_test/`)
3. **Deployment & CI**
   - `.github/workflows/deploy.yml` excludes `mobile/` and `docs/` from the Hostinger web deployment archive
   - `.github/workflows/mobile-ci.yml` runs `MobileApiV1Test` and `flutter analyze` / `flutter test`

## Owner Actions Required Before Public Store Release
- **School / Product / Finance Owners:** Approve reference attendance, partial/waived fee, and published result examples; confirm pilot school code, domain, and support contact.
- **Google Play Release Owner:** Verify Play Console ownership and signing certificate for `app.porua.twa`, upload signed App Bundle (`flutter build appbundle --release --flavor prod`), complete Data safety & Families declarations, and run the closed testing track.
- **Apple / iOS Release Owner:** On a macOS host with Xcode and Apple Developer Account Holder access, configure iOS schemes, Keychain, signing/provisioning, and upload TestFlight / App Store builds (`flutter build ipa --release --flavor prod`).
