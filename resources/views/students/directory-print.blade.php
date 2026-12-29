<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Directory — {{ $academicYearName }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 12mm 14mm 12mm;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: "Times New Roman", Times, Georgia, "Noto Sans Bengali", serif;
            font-size: 11px;
            line-height: 1.35;
            color: #000000;
            background: #e5e7eb;
            margin: 0;
            padding: 0;
        }

        /* Screen-only toolbar */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #111827;
            color: #ffffff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 13px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
        }

        .btn {
            border: 1px solid #4b5563;
            background: #1f2937;
            color: #ffffff;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-primary {
            background: #ffffff;
            color: #000000;
            border-color: #ffffff;
        }

        .btn:hover {
            opacity: 0.9;
        }

        /* Word-like Page Container */
        .page {
            width: 210mm;
            min-height: 297mm;
            margin: 16px auto;
            background: #ffffff;
            padding: 14mm 14mm 16mm 14mm;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        }

        /* Institute Header */
        .doc-header {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            border-bottom: 3px double #000000;
            padding-bottom: 10px;
            margin-bottom: 10px;
            position: relative;
        }

        .doc-logo {
            width: 58px;
            height: 58px;
            object-fit: contain;
            filter: grayscale(100%) contrast(1.1);
            flex-shrink: 0;
        }

        .doc-institute {
            text-align: center;
        }

        .doc-institute h1 {
            font-size: 20px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin: 0 0 3px 0;
            color: #000000;
        }

        .doc-institute p {
            font-size: 10.5px;
            margin: 1px 0;
            color: #111111;
        }

        /* Report Title & Metadata */
        .doc-title-wrap {
            text-align: center;
            margin: 10px 0 8px 0;
        }

        .doc-title {
            display: inline-block;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            border: 1.5px solid #000000;
            padding: 3px 18px;
            background: #f5f5f5;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 10.5px;
        }

        .meta-table td {
            border: 1px solid #000000;
            padding: 4px 8px;
        }

        .meta-label {
            font-weight: 700;
            background: #f5f5f5;
            width: 15%;
        }

        .meta-val {
            width: 35%;
        }

        /* Class & Section Group */
        .group-block {
            margin-bottom: 14px;
        }

        .group-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #000000;
            border-bottom: none;
            background: #ececec;
            padding: 5px 8px;
            font-weight: 700;
            font-size: 11px;
            page-break-after: avoid;
            break-after: avoid;
        }

        table.student-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }

        table.student-table thead {
            display: table-header-group;
        }

        table.student-table th,
        table.student-table td {
            border: 1px solid #000000;
            padding: 4px 6px;
            vertical-align: middle;
        }

        table.student-table th {
            background: #f5f5f5;
            font-weight: 700;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }

        table.student-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .text-center {
            text-align: center !important;
        }

        .empty-state {
            border: 1px solid #000000;
            padding: 24px;
            text-align: center;
            font-style: italic;
        }

        /* Signatures Footer */
        .signature-row {
            margin-top: 28px;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-box {
            width: 28%;
            text-align: center;
            border-top: 1px solid #000000;
            padding-top: 4px;
            font-size: 10.5px;
            font-weight: 700;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }

            .page {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div>
            <strong>Student Directory</strong> — {{ $academicYearName }} ({{ $totalCount }} Students)
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn" onclick="window.close()">Close</button>
        </div>
    </div>

    <div class="page">
        <div class="doc-header">
            @if (! empty($schoolLogo))
                <img src="{{ $schoolLogo }}" alt="Institute Logo" class="doc-logo">
            @endif
            <div class="doc-institute">
                <h1>{{ $schoolName }}</h1>
                @if (! empty($schoolAddress))
                    <p>{{ $schoolAddress }}</p>
                @endif
                @php
                    $contacts = array_filter([
                        ! empty($schoolPhone) ? 'Phone: ' . $schoolPhone : null,
                        ! empty($schoolEmail) ? 'Email: ' . $schoolEmail : null,
                        ! empty($schoolCode) ? 'Code: ' . $schoolCode : null,
                    ]);
                @endphp
                @if (! empty($contacts))
                    <p>{{ implode('  |  ', $contacts) }}</p>
                @endif
            </div>
        </div>

        <div class="doc-title-wrap">
            <div class="doc-title">Student Directory</div>
        </div>

        <table class="meta-table">
            <tr>
                <td class="meta-label">Academic Year</td>
                <td class="meta-val">{{ $academicYearName }}</td>
                <td class="meta-label">Total Students</td>
                <td class="meta-val">{{ $totalCount }}</td>
            </tr>
            <tr>
                <td class="meta-label">Class Filter</td>
                <td class="meta-val">{{ $selectedClassName ?: 'All Classes' }}</td>
                <td class="meta-label">Status / Date</td>
                <td class="meta-val">{{ $statusFilter }} &nbsp;|&nbsp; {{ $generatedAt }}</td>
            </tr>
        </table>

        @forelse ($groups as $group)
            <div class="group-block">
                <div class="group-header">
                    <span>Class: {{ $group['class_name'] }} &nbsp;|&nbsp; Section: {{ $group['section_name'] }}</span>
                    <span>Total: {{ $group['students']->count() }} {{ $group['students']->count() === 1 ? 'Student' : 'Students' }}</span>
                </div>
                <table class="student-table">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 5%;">Sl.</th>
                            <th style="width: 13%;">Adm. No</th>
                            <th class="text-center" style="width: 7%;">Roll</th>
                            <th style="width: 24%;">Student Name</th>
                            <th class="text-center" style="width: 9%;">Gender</th>
                            <th style="width: 20%;">Father's Name</th>
                            <th style="width: 13%;">Phone</th>
                            <th class="text-center" style="width: 9%;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['students'] as $index => $student)
                            @php
                                $fullName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? '')) ?: ($student->user->name ?? 'N/A');
                                $fatherName = $student->father_name ?: ($student->father_name_en ?? '—');
                                $phone = $student->phone ?: ($student->guardian_phone ?: ($student->father_phone ?? '—'));
                            @endphp
                            <tr>
                                <td class="text-center">{{ $index + 1 }}</td>
                                <td>{{ $student->admission_number ?? '—' }}</td>
                                <td class="text-center">{{ $student->roll_number ?? '—' }}</td>
                                <td><strong>{{ $fullName }}</strong></td>
                                <td class="text-center">{{ $student->gender ? ucfirst($student->gender) : '—' }}</td>
                                <td>{{ $fatherName }}</td>
                                <td>{{ $phone }}</td>
                                <td class="text-center">{{ ucfirst($student->status ?? '') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="empty-state">
                No students found matching the selected filters.
            </div>
        @endforelse

        <div class="signature-row">
            <div class="signature-box">Prepared By</div>
            <div class="signature-box">Verified By</div>
            <div class="signature-box">Principal / Head of Institute</div>
        </div>
    </div>
</body>
</html>
