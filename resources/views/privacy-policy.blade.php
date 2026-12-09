<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Policy & Support — {{ $schoolName }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f3f6fc;
            color: #0b1d42;
            margin: 0;
            padding: 32px 16px;
            line-height: 1.6;
        }
        .card {
            max-width: 780px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 32px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 16px;
        }
        .brand img { height: 36px; }
        h1 { font-size: 24px; margin: 0 0 8px; }
        h2 { font-size: 18px; margin: 24px 0 8px; color: #1239d6; }
        p, li { color: #334155; font-size: 15px; }
        .contact-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
            margin-top: 16px;
        }
    </style>
</head>
<body>
<div class="card">
    <div class="brand">
        <img src="/logo.png" alt="Porua Logo">
        <div>
            <strong>{{ $schoolName }}</strong><br>
            <small>Student &amp; Family Mobile Portal</small>
        </div>
    </div>

    <h1>Privacy Policy &amp; Family Support</h1>
    <p>Effective date: December 9, 2026</p>

    <h2>1. School-Provisioned Access</h2>
    <p>
        The Porua mobile application provides authorized students and guardians of
        <strong>{{ $schoolName }}</strong> with read-only access to attendance records,
        exam timetables, published results, fee ledgers, receipts, and school notices.
        Accounts are provisioned and managed by the institution; public self-registration
        is not enabled in the mobile app.
    </p>

    <h2>2. Data Used &amp; Stored</h2>
    <ul>
        <li><strong>Identity &amp; Academic Records:</strong> Student name, Student ID, class, section, roll number, attendance logs, published marks, and fee receipts stored on the institution's server.</li>
        <li><strong>Authentication Tokens:</strong> Encrypted bearer tokens stored in OS-protected storage on your device so you remain signed in until you sign out.</li>
        <li><strong>Zero Advertising or Tracking SDKs:</strong> The app contains no advertisements and uses no third-party analytics or ad-tracking SDKs.</li>
    </ul>

    <h2>3. Data Sharing &amp; Security</h2>
    <p>
        All requests are transmitted over HTTPS directly to your selected institution's server.
        Student records are never sold or shared with third-party advertisers. Signing out
        immediately revokes the device session token and clears local credentials.
    </p>

    <h2>4. Corrections, Access &amp; Account Deletion</h2>
    <p>
        To request a correction to student or guardian records, revoke device access, or
        request account/data removal (subject to statutory school ledger retention), please
        contact the school administration office:
    </p>

    <div class="contact-box">
        @if(!empty($schoolPhone))
            <div><strong>Phone:</strong> {{ $schoolPhone }}</div>
        @endif
        @if(!empty($schoolEmail))
            <div><strong>Email:</strong> {{ $schoolEmail }}</div>
        @endif
        @if(!empty($schoolAddress))
            <div><strong>Address:</strong> {{ $schoolAddress }}</div>
        @endif
    </div>
</div>
</body>
</html>
