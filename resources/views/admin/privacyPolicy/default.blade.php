@extends('admin.privacyPolicy.layout')

@section('title', 'Privacy Policy – ' . $appName)
@section('page_title', 'Privacy Policy')

@section('header_actions')
    <button type="button" class="btn-pill active" id="btn-lang-en" onclick="setPrivacyLang('en')">English</button>
    <button type="button" class="btn-pill" id="btn-lang-km" onclick="setPrivacyLang('km')">ភាសាខ្មែរ</button>
@endsection

@section('content')
    <div id="policy-en">
        <p>
            <strong>{{ $appName }}</strong> is a workplace human-resources and attendance application operated for employees of organizations using
            <strong>{{ $companyName }}</strong>. Your employer provisions your account, manages employment records, and controls which workplace modules are enabled.
            This Privacy Policy explains what information the app collects, why it is processed, how it is protected, and how you can exercise your privacy choices.
        </p>

        <div class="summary-grid">
            <div class="summary-item">
                <strong>No Ads or Data Selling</strong>
                <span>We never sell your personal data, display third-party ads, or share data for advertising.</span>
            </div>
            <div class="summary-item">
                <strong>Encrypted &amp; Verified</strong>
                <span>All traffic uses HTTPS encryption, release certificate pinning, and device key verification.</span>
            </div>
            <div class="summary-item">
                <strong>On-Device Biometrics</strong>
                <span>Fingerprint and Face ID checks stay on your phone; we never receive raw biometric templates.</span>
            </div>
            <div class="summary-item">
                <strong>Access &amp; Deletion</strong>
                <span>Contact HR or our privacy email anytime to access, correct, or request account deletion.</span>
            </div>
        </div>

        <nav class="toc no-print" aria-label="Table of contents">
            <a href="#en-collect">1. Information we collect</a>
            <a href="#en-use">2. How we use information</a>
            <a href="#en-sharing">3. Sharing &amp; processors</a>
            <a href="#en-security">4. Security &amp; retention</a>
            <a href="#en-choices">5. Your choices &amp; deletion</a>
            <a href="#en-children">6. Children</a>
            <a href="#en-changes">7. Changes</a>
            <a href="#en-contact">8. Contact</a>
        </nav>

        <h2 id="en-collect">1. Information we collect</h2>
        <p>Depending on the features enabled by your employer, {{ $appName }} may collect and process the following categories of information:</p>
        <ul>
            <li><strong>Account and employee profile:</strong> name, username, email, phone number, employee ID, department, branch, position, profile photo, employment contracts, and HR records your employer maintains (such as leave, attendance, payslips, salary advances, loans, and performance evaluations).</li>
            <li><strong>Precise and approximate location:</strong> collected when you check in or check out to verify workplace attendance.
                If your employer enables it and you grant permission, the app also records location during your assigned shift (work-hours presence)
                and during an active delivery or branch route, <strong>including when the app is closed or not in use</strong>.
                A persistent system notification is shown whenever background tracking is active, and tracking stops automatically when your shift, delivery, or route ends.</li>
            <li><strong>Photos, videos, and files:</strong> attendance selfies, receipts, and documents or media you attach to leave/HR requests, posts, stories, field/repair reports, and chat messages.</li>
            <li><strong>Face verification photos:</strong> where your employer enables face check-in, a camera photo is used to verify that the authorized employee is checking in.</li>
            <li><strong>Audio:</strong> voice messages you choose to record in chat. The microphone is accessed only while you actively record.</li>
            <li><strong>Messages, posts, and safety actions:</strong> internal chat messages, company feed posts, comments, reactions, user blocks, and content abuse reports.</li>
            <li><strong>Device, network, and app integrity information:</strong> device model, operating system version, app version, a per-install device identifier, hardware-backed cryptographic public key &amp; signing certificate verification (to bind authorized devices and block tampered apps or mock locations), push notification token, and security review signals.</li>
            <li><strong>Wi-Fi and NFC:</strong> the office Wi-Fi network identifier or an NFC tag ID when your employer configures them for attendance verification.</li>
        </ul>

        <div class="callout">
            <strong>Biometric Privacy:</strong> Fingerprint and Face ID authentication happens exclusively inside your device's operating system. The app only receives a pass/fail confirmation and never accesses, collects, or stores your biometric data.
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Data / Permission</th>
                        <th>Purpose</th>
                        <th>When Collected</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Location (Foreground &amp; Background)</td>
                        <td>Verify check-in/out radius, shift presence, and active delivery/branch routes</td>
                        <td>During check-in/out, active shift, or active route</td>
                    </tr>
                    <tr>
                        <td>Camera &amp; Photos</td>
                        <td>Attendance selfies, face verification, QR/asset scanning, feed &amp; request attachments</td>
                        <td>Only when you take a photo or attach media</td>
                    </tr>
                    <tr>
                        <td>Microphone</td>
                        <td>Voice messages in team chat</td>
                        <td>Only while holding/recording a voice message</td>
                    </tr>
                    <tr>
                        <td>Device &amp; Keystore Identity</td>
                        <td>Prevent unauthorized devices, APK tampering, fake GPS, and deliver push alerts</td>
                        <td>At sign-in, security heartbeat, and session refresh</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 id="en-use">2. How we use information</h2>
        <ul>
            <li>To record attendance, manage leave, process payroll/HR workflows, and provide employee self-service tools (including contract renewal notices and payday queues).</li>
            <li>To allow authorized HR staff and managers to review attendance, shift presence, requests, deliveries, and field routes.</li>
            <li>To deliver real-time push notifications and alerts about HR requests, approvals, contracts, chat messages, and company updates.</li>
            <li>To protect employee accounts and workplace integrity by detecting tampered apps, mock GPS, or unauthorized device access.</li>
            <li>To comply with applicable labor, payroll, and tax record-keeping obligations.</li>
        </ul>
        <p><strong>We do not sell personal information, show advertising, or use your data for advertising.</strong></p>

        <h2 id="en-sharing">3. Sharing and third-party processors</h2>
        <p>
            Your workplace information is shared with your employer (authorized HR administrators and line managers) and, for social/chat features, with colleagues permitted under your organization's role permissions and your block preferences.
        </p>
        <p>We use trusted infrastructure and service providers that process data solely to operate the service on our behalf:</p>
        <ul>
            <li><strong>Google Firebase (FCM):</strong> delivery of push notifications and real-time messaging alerts.</li>
            <li><strong>Pusher:</strong> real-time in-app updates (such as chat, queues, and notifications).</li>
            <li><strong>Hosting &amp; cloud storage providers:</strong> secure hosting of application servers, databases, and uploaded files.</li>
        </ul>
        <p>We may also disclose information when strictly required by law, court order, or valid legal process.</p>

        <h2 id="en-security">4. Security and retention</h2>
        <p>
            All communications between the mobile app and server are protected using encrypted HTTPS (TLS) connections, with certificate pinning and device key binding enabled on supported release builds. Access inside the admin portal is restricted by role-based permissions and audit logging.
        </p>
        <p>
            We retain employment, attendance, and payroll information for as long as your employer requires it for active employment, payroll, contract administration, and statutory labor or tax compliance, after which records are securely deleted or anonymized.
        </p>

        <h2 id="en-choices">5. Your choices, rights, and account deletion</h2>
        <ul>
            <li><strong>Device permissions:</strong> You can enable or revoke Location, Camera, Microphone, Photos, and Notification permissions at any time in your phone's Settings. Disabling a permission stops collection for that feature (some workplace features may stop working).</li>
            <li><strong>Community safety:</strong> You can block other users and report inappropriate posts or messages directly in the company feed and chat.</li>
            <li><strong>Access, correction, and deletion:</strong> Because {{ $appName }} is an employer-managed workplace system, accounts are provisioned by your employer. To access, correct, export, or request deletion of your personal data or closure of your account:
                <ol>
                    <li>Contact your organization's HR Department or send an email to @if(!empty($contactEmail)) <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a> @else our HR/support contact below @endif with your full name, employee ID, and request details.</li>
                    <li>Upon verification with your employer, active app credentials, push notification tokens, and bound device keys are revoked and deleted, and non-statutory personal profile data is erased or anonymized (while legally mandated payroll/labor records may be retained by your employer as required by law).</li>
                </ol>
            </li>
        </ul>

        <h2 id="en-children">6. Children</h2>
        <p>This application is strictly intended for adult employees and workplace use, and is not directed to or intended for anyone under the age of 18.</p>

        <h2 id="en-changes">7. Changes to this policy</h2>
        <p>We may update this Privacy Policy from time to time to reflect operational, legal, or security updates. When we do, we will post the revised version on this page and update the "Last updated" date above.</p>

        <h2 id="en-contact">8. Contact us</h2>
        <p>
            If you have questions about this Privacy Policy or how your workplace data is handled, please contact:<br>
            <strong>{{ $companyName }}</strong>@if(!empty($contactEmail)) · <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif
        </p>
    </div>

    <div id="policy-km" class="is-hidden">
        <p>
            <strong>{{ $appName }}</strong> គឺជាកម្មវិធីគ្រប់គ្រងធនធានមនុស្ស និងវត្តមានការងារសម្រាប់បុគ្គលិករបស់ស្ថាប័ន ឬក្រុមហ៊ុនដែលប្រើប្រាស់ប្រព័ន្ធ <strong>{{ $companyName }}</strong>។
            និយោជករបស់អ្នកជាអ្នកបង្កើតគណនី គ្រប់គ្រងឯកសារការងារ និងកំណត់មុខងារដែលអនុញ្ញាតឱ្យប្រើប្រាស់។ គោលការណ៍ឯកជនភាពនេះបកស្រាយអំពីទិន្នន័យដែលកម្មវិធីប្រមូល មូលហេតុនៃការប្រើប្រាស់ វិធានការការពារសុវត្ថិភាព និងជម្រើសរបស់អ្នក។
        </p>

        <div class="summary-grid">
            <div class="summary-item">
                <strong>គ្មានការលក់ទិន្នន័យ ឬផ្សាយពាណិជ្ជកម្ម</strong>
                <span>យើងមិនលក់ទិន្នន័យផ្ទាល់ខ្លួន និងមិនប្រើទិន្នន័យសម្រាប់ការផ្សាយពាណិជ្ជកម្មឡើយ។</span>
            </div>
            <div class="summary-item">
                <strong>សុវត្ថិភាព និងការអ៊ិនគ្រីប HTTPS</strong>
                <span>ទិន្នន័យទាំងអស់ត្រូវបានផ្ញើតាម HTTPS រួមជាមួយការផ្ទៀងផ្ទាត់សុវត្ថិភាពឧបករណ៍។</span>
            </div>
            <div class="summary-item">
                <strong>ស្កេនម្រាមដៃ / Face ID នៅលើឧបករណ៍</strong>
                <span>ទិន្នន័យជីវមាត្រមិនត្រូវបានផ្ញើ ឬរក្សាទុកលើ Server ទេ កម្មវិធីទទួលតែលទ្ធផលបញ្ជាក់ប៉ុណ្ណោះ។</span>
            </div>
            <div class="summary-item">
                <strong>សិទ្ធិស្នើសុំកែប្រែ ឬលុបគណនី</strong>
                <span>អ្នកអាចទាក់ទងផ្នែក HR ឬអ៊ីមែលខាងក្រោមដើម្បីស្នើសុំមើល កែតម្រូវ ឬលុបទិន្នន័យ។</span>
            </div>
        </div>

        <nav class="toc no-print" aria-label="មាតិកា">
            <a href="#km-collect">១. ទិន្នន័យដែលយើងប្រមូល</a>
            <a href="#km-use">២. ការប្រើប្រាស់ទិន្នន័យ</a>
            <a href="#km-sharing">៣. ការចែករំលែកទិន្នន័យ</a>
            <a href="#km-security">៤. សុវត្ថិភាព និងការរក្សាទុក</a>
            <a href="#km-choices">៥. សិទ្ធិ និងការស្នើលុបគណនី</a>
            <a href="#km-children">៦. អនីតិជន</a>
            <a href="#km-changes">៧. ការផ្លាស់ប្តូរគោលការណ៍</a>
            <a href="#km-contact">៨. ទំនាក់ទំនង</a>
        </nav>

        <h2 id="km-collect">១. ទិន្នន័យដែលយើងប្រមូល</h2>
        <p>អាស្រ័យលើមុខងារដែលក្រុមហ៊ុនរបស់អ្នកបើកដំណើរការ កម្មវិធីអាចប្រមូលទិន្នន័យដូចខាងក្រោម៖</p>
        <ul>
            <li><strong>ព័ត៌មានគណនី និងប្រវត្តិរូបបុគ្គលិក៖</strong> ឈ្មោះ ឈ្មោះអ្នកប្រើ អ៊ីមែល លេខទូរស័ព្ទ អត្តលេខបុគ្គលិក នាយកដ្ឋាន សាខា តួនាទី រូបភាពប្រវត្តិរូប កិច្ចសន្យាការងារ និងកំណត់ត្រា HR (ការសុំច្បាប់ វត្តមាន ប័ណ្ណបើកប្រាក់ខែ ប្រាក់បុរេប្រទាន និងការវាយតម្លៃការងារ)។</li>
            <li><strong>ទីតាំងភូមិសាស្ត្រ (Precise &amp; Approximate Location)៖</strong> ប្រមូលនៅពេលអ្នកស្កេនចូល-ចេញធ្វើការ ដើម្បីផ្ទៀងផ្ទាត់ទីតាំងការងារ។
                ប្រសិនបើក្រុមហ៊ុនបើកមុខងារនេះ ហើយអ្នកយល់ព្រម កម្មវិធីក៏អាចកត់ត្រាទីតាំងក្នុងម៉ោងការងារ (វត្តមានក្នុងម៉ោងធ្វើការ) និងអំឡុងពេលដឹកជញ្ជូន ឬបេសកកម្មតាមសាខា <strong>រួមទាំងពេលកម្មវិធីត្រូវបានបិទ ឬមិនកំពុងបើកប្រើផ្ទាល់</strong>។
                កម្មវិធីនឹងបង្ហាញ Notification ជាប់ជានិច្ចពេលកំពុងតាមដានទីតាំងនៅផ្ទៃខាងក្រោយ ហើយនឹងឈប់ដោយស្វ័យប្រវត្តិពេលចប់វេនការងារ ឬចប់បេសកកម្ម។</li>
            <li><strong>រូបភាព វីដេអូ និងឯកសារ៖</strong> រូប Selfie ពេលស្កេនវត្តមាន វិក្កយបត្រ ឬឯកសារដែលអ្នកភ្ជាប់ក្នុងសំណើច្បាប់ ការប្រកាស Story និងសារជជែក។</li>
            <li><strong>រូបភាពផ្ទៀងផ្ទាត់មុខ៖</strong> ប្រសិនបើក្រុមហ៊ុនប្រើមុខងារស្កេនមុខ រូបភាពត្រូវបានប្រើដើម្បីបញ្ជាក់អត្តសញ្ញាណបុគ្គលិកពេលស្កេនវត្តមាន។</li>
            <li><strong>សំឡេង (Microphone)៖</strong> សារសំឡេងដែលអ្នកថតផ្ញើក្នុងប្រព័ន្ធ Chat (ប្រើមីក្រូហ្វូនតែក្នុងពេលអ្នកកំពុងចុចថតប៉ុណ្ណោះ)។</li>
            <li><strong>សារ ការបង្ហោះ និងសុវត្ថិភាពសហគមន៍៖</strong> សារជជែកផ្ទៃក្នុង ការបង្ហោះក្នុងក្រុមហ៊ុន មតិយោបល់ Reaction ការ Block អ្នកប្រើ និងការរាយការណ៍មាតិកាមិនសមរម្យ។</li>
            <li><strong>ព័ត៌មានឧបករណ៍ បណ្តាញ និងសុវត្ថិភាពកម្មវិធី៖</strong> ម៉ូដែលទូរស័ព្ទ កំណែ OS កំណែកម្មវិធី លេខសម្គាល់ការដំឡើង Key សុវត្ថិភាព Android Keystore / ហត្ថលេខាកម្មវិធី (ដើម្បីការពារការក្លែងបន្លំ App ឬ GPS ក្លែងក្លាយ) និង Push Notification Token។</li>
            <li><strong>Wi-Fi និង NFC៖</strong> ឈ្មោះបណ្តាញ Wi-Fi ការិយាល័យ ឬ NFC Tag នៅពេលក្រុមហ៊ុនប្រើសម្រាប់ផ្ទៀងផ្ទាត់វត្តមាន។</li>
        </ul>

        <div class="callout">
            <strong>ឯកជនភាពជីវមាត្រ៖</strong> ការស្កេនម្រាមដៃ និង Face ID ដំណើរការតែនៅក្នុងប្រព័ន្ធសុវត្ថិភាពរបស់ទូរស័ព្ទអ្នកប៉ុណ្ណោះ។ កម្មវិធីទទួលបានតែលទ្ធផល "ជោគជ័យ ឬបរាជ័យ" ហើយមិនដែលទាញយក ឬរក្សាទុកទិន្នន័យម្រាមដៃ ឬមុខជីវមាត្ររបស់អ្នកទេ។
        </div>

        <h2 id="km-use">២. របៀបដែលយើងប្រើប្រាស់ទិន្នន័យ</h2>
        <ul>
            <li>ដើម្បីកត់ត្រាវត្តមាន គ្រប់គ្រងការសុំច្បាប់ ដំណើរការបើកប្រាក់បៀវត្ស និងសេវាកម្មបុគ្គលិក (ដូចជាការបន្តកិច្ចសន្យា និងតម្រង់ជួរបើកប្រាក់ខែ)។</li>
            <li>ដើម្បីឱ្យផ្នែក HR និងប្រធានគ្រប់គ្រងដែលមានសិទ្ធិ អាចពិនិត្យវត្តមាន សំណើ និងការចុះបេសកកម្ម ឬដឹកជញ្ជូន។</li>
            <li>ដើម្បីផ្ញើការជូនដំណឹង (Notifications) អំពីសំណើ HR ការអនុម័ត សារ Chat និងព័ត៌មានក្រុមហ៊ុន។</li>
            <li>ដើម្បីការពារសុវត្ថិភាពគណនី និងបង្ការការបន្លំទីតាំង GPS ឬការកែប្រែកម្មវិធីដោយគ្មានការអនុញ្ញាត។</li>
        </ul>
        <p><strong>យើងមិនលក់ព័ត៌មានផ្ទាល់ខ្លួន មិនបង្ហាញការផ្សាយពាណិជ្ជកម្ម និងមិនប្រើទិន្នន័យរបស់អ្នកសម្រាប់ពាណិជ្ជកម្មឡើយ។</strong></p>

        <h2 id="km-sharing">៣. ការចែករំលែកទិន្នន័យ និងដៃគូបច្ចេកទេស</h2>
        <p>
            ទិន្នន័យការងារត្រូវបានចែករំលែកជាមួយនិយោជករបស់អ្នក (HR និងប្រធានគ្រប់គ្រងដែលមានសិទ្ធិ) និងមិត្តរួមការងារក្នុងមុខងារ Chat/Feed តាមសិទ្ធិ Role និងការកំណត់ Block របស់អ្នក។
            យើងប្រើប្រាស់សេវាកម្មបច្ចេកទេសមួយចំនួនដូចជា <strong>Google Firebase (Push Notifications)</strong>, <strong>Pusher (Real-time updates)</strong> និង <strong>Cloud/Hosting Providers</strong> សម្រាប់ដំណើរការប្រព័ន្ធប៉ុណ្ណោះ ហើយអាចបង្ហាញទិន្នន័យនៅពេលមានតម្រូវការផ្លូវច្បាប់ជាធរមាន។
        </p>

        <h2 id="km-security">៤. សុវត្ថិភាព និងរយៈពេលរក្សាទុក</h2>
        <p>
            រាល់ការភ្ជាប់ទំនាក់ទំនងរវាងកម្មវិធី និង Server ត្រូវបានការពារដោយ HTTPS (TLS Encryption) រួមជាមួយ Certificate Pinning និងការចងសោឧបករណ៍។ ទិន្នន័យត្រូវបានរក្សាទុកតាមរយៈពេលដែលនិយោជកត្រូវការសម្រាប់ការងារ បើកប្រាក់ខែ និងកាតព្វកិច្ចច្បាប់ការងារ រួចទើបលុបចោល ឬបំបាត់អត្តសញ្ញាណ។
        </p>

        <h2 id="km-choices">៥. សិទ្ធិ ជម្រើស និងការស្នើលុបគណនី</h2>
        <ul>
            <li>អ្នកអាចបិទ ឬបើកសិទ្ធិ Location, Camera, Microphone, Photos និង Notifications នៅក្នុង Settings នៃទូរស័ព្ទបានគ្រប់ពេល។</li>
            <li>អ្នកអាច Block អ្នកប្រើផ្សេងទៀត និងរាយការណ៍ការបង្ហោះមិនសមរម្យនៅក្នុង Feed និង Chat។</li>
            <li><strong>ការស្នើសុំមើល កែតម្រូវ ឬលុបគណនី៖</strong> សូមទាក់ទងផ្នែកធនធានមនុស្ស (HR) របស់ក្រុមហ៊ុនអ្នក ឬផ្ញើអ៊ីមែលមក @if(!empty($contactEmail)) <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a> @else អ៊ីមែលទំនាក់ទំនងខាងក្រោម @endif ដោយភ្ជាប់ឈ្មោះពេញ និងអត្តលេខបុគ្គលិក។ ក្រោយពីផ្ទៀងផ្ទាត់ជាមួយក្រុមហ៊ុន គណនីចូលប្រើ Token និងសោឧបករណ៍នឹងត្រូវលុបចោល (លើកលែងតែឯកសារបើកប្រាក់ខែ/ការងារដែលច្បាប់តម្រូវឱ្យនិយោជករក្សាទុក)។</li>
        </ul>

        <h2 id="km-children">៦. អនីតិជន</h2>
        <p>កម្មវិធីនេះបង្កើតឡើងសម្រាប់តែបុគ្គលិកពេញវ័យក្នុងស្ថាប័នការងារប៉ុណ្ណោះ និងមិនសម្រាប់កុមារ ឬអ្នកអាយុក្រោម ១៨ ឆ្នាំឡើយ។</p>

        <h2 id="km-changes">៧. ការផ្លាស់ប្តូរគោលការណ៍</h2>
        <p>យើងអាចធ្វើបច្ចុប្បន្នភាពគោលការណ៍នេះនៅពេលចាំបាច់ ដោយបង្ហាញកាលបរិច្ឆេទកែប្រែចុងក្រោយនៅផ្នែកខាងលើនៃទំព័រនេះ។</p>

        <h2 id="km-contact">៨. ទំនាក់ទំនង</h2>
        <p>
            ប្រសិនបើមានសំណួរអំពីគោលការណ៍ឯកជនភាពនេះ សូមទាក់ទង៖<br>
            <strong>{{ $companyName }}</strong>@if(!empty($contactEmail)) · <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif
        </p>
    </div>
@endsection

@push('scripts')
<script>
    function setPrivacyLang(lang) {
        var isKm = lang === 'km';
        var enBlock = document.getElementById('policy-en');
        var kmBlock = document.getElementById('policy-km');
        var btnEn = document.getElementById('btn-lang-en');
        var btnKm = document.getElementById('btn-lang-km');

        if (!enBlock || !kmBlock) return;
        enBlock.classList.toggle('is-hidden', isKm);
        kmBlock.classList.toggle('is-hidden', !isKm);
        if (btnEn) btnEn.classList.toggle('active', !isKm);
        if (btnKm) btnKm.classList.toggle('active', isKm);
        document.documentElement.lang = isKm ? 'km' : 'en';
    }

    (function () {
        var params = new URLSearchParams(window.location.search);
        if (params.get('lang') === 'km') {
            setPrivacyLang('km');
        }
    })();
</script>
@endpush
