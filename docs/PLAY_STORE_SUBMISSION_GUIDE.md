# Google Play Store Submission Guide — Porua (`app.porua.porua_mobile`)

## 1. Create Upload Keystore & `key.properties` (One-Time Setup on Your PC)

Run this in PowerShell inside `mobile/android/`:
```powershell
keytool -genkey -v -keystore upload-keystore.jks -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```
Back up `upload-keystore.jks` and your passwords in a secure password manager.

Create `mobile/android/key.properties` (already ignored by `.gitignore`):
```properties
storePassword=YOUR_STORE_PASSWORD
keyPassword=YOUR_KEY_PASSWORD
keyAlias=upload
storeFile=../upload-keystore.jks
```

## 2. Build Signed Release App Bundle (`.aab`)

```powershell
cd mobile
flutter build appbundle --release --flavor prod
```
Output file to upload to Google Play Console:
`mobile/build/app/outputs/bundle/prodRelease/app-prod-release.aab`

---

## 3. Play Console Store Listing Copy

- **App Name (EN):** `Porua — Student & Family Portal`
- **App Name (BN):** `পড়ুয়া — শিক্ষার্থী ও অভিভাবক পোর্টাল`
- **Short Description (EN, <= 80 chars):**
  `View student attendance, exam results, fee receipts, and school notices.`
- **Short Description (BN, <= 80 chars):**
  `শিক্ষার্থীর উপস্থিতি, পরীক্ষার ফলাফল, ফি রসিদ এবং স্কুল নোটিশ দেখুন।`
- **Full Description (EN):**
  `Porua connects students and families directly with their school. Sign in with your school code and Student ID to view daily and monthly attendance with check-in/out times, exam timetables and published subject marks, fee ledgers and official digital receipts, school notices, academic calendar holidays, and library books — in both English and Bangla.`
- **Full Description (BN):**
  `পড়ুয়া অ্যাপের মাধ্যমে শিক্ষার্থী ও অভিভাবকরা সরাসরি স্কুলের সাথে যুক্ত থাকতে পারবেন। স্কুল কোড ও স্টুডেন্ট আইডি দিয়ে লগইন করেই দৈনিক ও মাসিক উপস্থিতি, পরীক্ষার সময়সূচী ও প্রকাশিত ফলাফল, ফি লেজার ও ডিজিটাল রসিদ, স্কুল নোটিশ, ছুটির তালিকা এবং লাইব্রেরি বইয়ের তথ্য বাংলা ও ইংরেজিতে দেখতে পারবেন।`
- **Category:** `Education`
- **Price:** `Free`
- **Privacy Policy URL:** `https://mbnbd.com/privacy-policy`
- **Support Email:** `mubn2020@gmail.com`

---

## 4. Graphics Ready in Repository
- **App Icon (`512x512`):** `docs/play-store/app-icon-512.png`
- **Feature Graphic (`1024x500`):** `docs/play-store/feature-graphic-1024x500.png`
- **Phone Screenshots:** Capture 3–4 screenshots from the app using a **demo/fictional student account** (Home, Attendance Calendar, Results, Official Receipt).

---

## 5. Play Console Declarations Checklist
- **Ads:** `No, my app does not contain ads`
- **App Access (Restricted / Login Required):** Provide Google reviewers:
  - School Code: `MBNBD`
  - Demo Student ID & Password (keep active during review)
- **Data Safety:**
  - Collects/transmits over HTTPS: `Name`, `User ID / Student ID`, `App interactions` (strictly for **App functionality** & **Account management**).
  - Data encrypted in transit: **Yes (HTTPS)**.
  - Shared with third parties for ads/marketing: **No**.
  - Account/Data Deletion URL: `https://mbnbd.com/privacy-policy`
- **Testing Track:**
  - Start with **Internal testing** -> verify on a real Android phone -> promote to **Closed testing** (if personal account created after 13 Nov 2023, keep 12+ testers opted in for 14 days) -> apply for **Production**.
