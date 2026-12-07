<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Certificate {{ $code }}</title>
    <style>
        /* A4 landscape is 297mm x 210mm. DomPDF has no flexbox or grid, so every
           block is placed with absolute positions measured from the page edges. */
        @page { margin: 0; }

        body {
            margin: 0;
            font-family: 'DejaVu Sans', sans-serif;
            color: #1f2937;
        }

        .background {
            position: fixed;
            top: 0;
            left: 0;
            width: 297mm;
            height: 210mm;
        }

        .frame {
            position: fixed;
            top: 9mm;
            left: 9mm;
            width: 277mm;
            height: 190mm;
            border: 1.2mm solid #b08d2f;
        }

        .frame-inner {
            position: fixed;
            top: 12.5mm;
            left: 12.5mm;
            width: 271mm;
            height: 184mm;
            border: 0.3mm solid #b08d2f;
        }

        .line {
            position: absolute;
            left: 30mm;
            width: 237mm;
            text-align: center;
        }

        .heading { top: 30mm; font-size: 30pt; font-weight: bold; letter-spacing: 2pt; color: #7a5c12; }
        .intro { top: 54mm; font-size: 12pt; color: #4b5563; }
        .name { top: 61mm; height: 18mm; line-height: 18mm; font-weight: bold; color: #111827; white-space: nowrap; }
        .rule { top: 84mm; left: 88.5mm; width: 120mm; border-top: 0.3mm solid #b08d2f; }
        .reason { top: 90mm; font-size: 12pt; color: #4b5563; }
        .module { top: 99mm; height: 12mm; line-height: 12mm; font-weight: bold; color: #111827; white-space: nowrap; }
        .course { top: 116mm; font-size: 12pt; color: #4b5563; }

        .footer-block {
            position: absolute;
            top: 150mm;
            width: 80mm;
            font-size: 10pt;
            color: #4b5563;
        }

        .footer-block .value {
            font-size: 12pt;
            font-weight: bold;
            color: #111827;
            padding-bottom: 1.5mm;
            margin-bottom: 1.5mm;
            border-bottom: 0.3mm solid #9ca3af;
        }

        .teacher { left: 30mm; }
        .dates { left: 187mm; text-align: right; }

        .qr {
            position: absolute;
            top: 140mm;
            left: 133.5mm;
            width: 30mm;
            text-align: center;
        }

        .qr img { width: 30mm; height: 30mm; }

        .verify {
            position: absolute;
            top: 172mm;
            left: 30mm;
            width: 237mm;
            text-align: center;
            font-size: 8pt;
            color: #6b7280;
        }
    </style>
</head>
<body>
    @if ($background)
        <img class="background" src="{{ $background }}" alt="">
    @else
        <div class="frame"></div>
        <div class="frame-inner"></div>
    @endif

    <div class="line heading">CERTIFICATE OF COMPLETION</div>
    <div class="line intro">This certificate is proudly presented to</div>
    <div class="line name" style="font-size: {{ $nameSize }}pt;">{{ $name }}</div>
    <div class="line rule"></div>
    <div class="line reason">for successfully completing the module</div>
    <div class="line module" style="font-size: {{ $moduleSize }}pt;">{{ $module }}</div>
    <div class="line course">
        {{ $course }}@if ($course !== '' && $level !== '') &middot; @endif{{ $level }}
    </div>

    @if ($teacher !== '')
        <div class="footer-block teacher">
            <div class="value">{{ $teacher }}</div>
            Instructor
        </div>
    @endif

    <div class="qr">
        <img src="{{ $qrCode }}" alt="">
    </div>

    <div class="footer-block dates">
        <div class="value">{{ $completedDate }}</div>
        Date completed
    </div>

    <div class="verify">
        Certificate {{ $code }} &middot; Issued {{ $issuedDate }}<br>
        Scan the code or visit {{ $verifyUrl }} to verify
    </div>
</body>
</html>
