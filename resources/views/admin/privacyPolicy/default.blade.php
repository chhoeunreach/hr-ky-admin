<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy – {{ $appName }}</title>
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1f2937; background: #f8fafc; line-height: 1.6; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; background: #fff; }
        h1 { font-size: 1.8rem; margin: 0 0 4px; }
        h2 { font-size: 1.15rem; margin-top: 32px; }
        .muted { color: #6b7280; font-size: .95rem; }
        li { margin-bottom: 6px; }
    </style>
</head>
<body>
<main>
    <h1>Privacy Policy</h1>
    <p class="muted">{{ $appName }} · {{ $companyName }} · Last updated {{ $updated }}</p>

    <p>
        {{ $appName }} is a workplace HR app for employees of organisations that use {{ $companyName }}.
        Your employer creates your account and decides which features are turned on.
        This policy explains what the app collects, why, and the choices you have.
    </p>

    <h2>Information we collect</h2>
    <ul>
        <li><strong>Account and employee profile:</strong> name, username, email, phone number, employee ID, department, position, profile photo and the HR records your employer keeps, such as leave, payslips, salary advances and loans.</li>
        <li><strong>Precise and approximate location:</strong> when you check in or out, to confirm you are at an allowed workplace.
            If your employer enables it and you agree, the app also records your location during your assigned shift (work-hours presence),
            and during an active delivery or branch route, <strong>including when the app is closed or not in use</strong>.
            A notification is shown while background tracking is active, and tracking stops when the shift, delivery or route ends.</li>
        <li><strong>Photos, videos and files:</strong> attendance selfies, images and documents you attach to requests, posts, stories and chat messages.</li>
        <li><strong>Face images:</strong> where your employer uses face check-in, a face photo is used to verify that the right employee is checking in.</li>
        <li><strong>Audio:</strong> voice messages you record in chat. The microphone is used only while you record.</li>
        <li><strong>Messages and posts:</strong> chat messages, company feed posts, comments and reactions.</li>
        <li><strong>Device information:</strong> device model, operating system, app version, a device identifier and a push notification token, used for security and to deliver notifications.</li>
        <li><strong>Wi-Fi and NFC:</strong> the office Wi-Fi network identifier or an NFC tag, when your employer uses them to confirm attendance.</li>
    </ul>
    <p>Fingerprint and Face ID checks happen on your device. The app only receives a pass or fail result, never your biometric data.</p>

    <h2>How we use information</h2>
    <ul>
        <li>To record attendance and run the HR services your employer provides.</li>
        <li>To let authorised managers and HR staff review attendance, presence, deliveries and routes.</li>
        <li>To send notifications about HR requests, messages and company updates.</li>
        <li>To keep accounts secure and prevent fraud, such as fake GPS or modified apps.</li>
    </ul>
    <p>We do not sell personal information, show advertising or use your data for advertising.</p>

    <h2>Sharing</h2>
    <p>
        Information is shared with your employer and the colleagues or managers who are allowed to see it inside the app.
        We use service providers that process data on our behalf: Google Firebase (push notifications and chat),
        Pusher (real-time updates) and our hosting provider. We disclose information when the law requires it.
    </p>

    <h2>Security and retention</h2>
    <p>
        Data is sent over encrypted HTTPS connections. We keep information for as long as your employer needs it
        for employment, payroll and legal record-keeping, and then delete or anonymise it.
    </p>

    <h2>Your choices</h2>
    <ul>
        <li>You can turn off location, camera, microphone, photos and notifications in your phone settings. Some features will then stop working.</li>
        <li>You can block other users and report posts in the company feed.</li>
        <li>To access, correct or delete your data, or to close your account, contact your employer's HR team or email us below.</li>
    </ul>

    <h2>Children</h2>
    <p>The app is for employees and is not intended for anyone under 18.</p>

    <h2>Changes</h2>
    <p>We will update this page when our practices change and show the new date above.</p>

    <h2>Contact</h2>
    <p>{{ $companyName }}@if($contactEmail) · <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif</p>
</main>
</body>
</html>
