<?php

use Illuminate\Support\Str;

return [
    /** App Setting */

    'authorize-login' => 'អនុញ្ញាតការចូល',
    'single-device-login' => 'គណនីមួយ ទូរស័ព្ទមួយ (ត្រូវ logout ជាមុនទើបប្រើទូរស័ព្ទផ្សេងបាន)',
    'override-bssid' => 'បដិសេធ BSSID',
    '24-hour-format' => 'ទម្រង់ 24 ម៉ោង',
    'bs' => 'កាលបរិច្ឆេទ BS',
    'attendance_note' => 'កំណត់ចំណាំវត្តមាន',
    'attendance_selfie' => 'រូបថត Selfie វត្តមាន',
    'reset-leave-count' => 'កំណត់ចំនួនឈប់សម្រាកឡើងវិញនៅថ្ងៃទី 1 ខែ Shrawan',
    'enable-employee-location' => 'បើកទីតាំងបុគ្គលិក',
    'allow-multiple-leave-request' => 'អនុញ្ញាតសំណើឈប់សម្រាកច្រើន',
    'android-apk' => 'ឯកសារ APK សម្រាប់ Android',
    'dark-theme' => 'រូបរាងងងឹត',
    'rtl' => 'ប្លង់ពីស្តាំទៅឆ្វេង',
    'home-banner-slideshow' => 'ការបង្ហាញផ្ទាំងបដាបន្តបន្ទាប់លើទំព័រដើម',
    'mobile-quote-playback' => 'ការចាក់ពាក្យសម្រង់ក្នុងកម្មវិធីទូរស័ព្ទ',
    'mobile-quotes' => 'ពាក្យសម្រង់ក្នុងកម្មវិធីទូរស័ព្ទ',

    /** General Setting */

    'firebase_key'=> 'កូនសោ Firebase',
    'firebase_key_description' => 'ត្រូវការកូនសោ Firebase ដើម្បីផ្ញើការជូនដំណឹងទៅទូរស័ព្ទ។',
    'mobile_chat_scope' => 'វិសាលភាពជជែកតាមទូរស័ព្ទ',
    'mobile_chat_scope_description' => 'ជ្រើសរើសថាកម្មវិធីទូរស័ព្ទអាចជជែកតែជាមួយអ្នកគ្រប់គ្រង ឬជាមួយបុគ្គលិកទាំងអស់។',
    'attendance_notify' => 'កំណត់ចំនួនថ្ងៃសម្រាប់ការជូនដំណឹងក្នុងម៉ាស៊ីន',
    'attendance_notify_description' => 'ការកំណត់ចំនួនថ្ងៃនឹងផ្ញើទិន្នន័យថ្ងៃទាំងនោះទៅកម្មវិធីទូរស័ព្ទដោយស្វ័យប្រវត្តិ ដើម្បីអនុញ្ញាតឱ្យកម្មវិធីកំណត់ការជូនដំណឹងរំលឹកឱ្យបុគ្គលិកចូល និងចេញម៉ោង។',
    'advance_salary_limit' => 'ដែនកំណត់ប្រាក់ខែបុរេប្រទាន (%)',
    'advance_salary_limit_description' => 'កំណត់ភាគរយអតិបរមាដែលបុគ្គលិកអាចស្នើប្រាក់បុរេប្រទានផ្អែកលើប្រាក់ខែសរុប។',
    'employee_code_prefix' => 'បុព្វបទលេខកូដបុគ្គលិក',
    'employee_code_prefix_description' => 'បុព្វបទនេះនឹងត្រូវប្រើដើម្បីបង្កើតលេខកូដបុគ្គលិក។',
    'attendance_limit' => 'ដែនកំណត់វត្តមាន',
    'attendance_limit_description' => 'ដែនកំណត់វត្តមានសម្រាប់ចូល និងចេញម៉ោង។',
    'attendance_selfie_description' => 'អនុញ្ញាតឱ្យថតរូប Selfie ពេលចូល និងចេញម៉ោង។',
    'attendance_location_radius' => 'រង្វង់ទីតាំងវត្តមាន (ម៉ែត្រ)',
    'attendance_location_radius_description' => 'ចម្ងាយអនុញ្ញាតពីទីតាំងសាខាសម្រាប់ការចុះវត្តមាន។',
    'award_display_limit' => 'ដែនកំណត់បង្ហាញរង្វាន់',
    'award_display_limit_description' => 'ដែនកំណត់បង្ហាញរង្វាន់ក្នុងកម្មវិធីទូរស័ព្ទ។',
    'theme_color'=>'ពណ៌រចនាប័ទ្ម',
    'records_per_page'=>'ចំនួនកំណត់ត្រាក្នុងមួយទំព័រ',
    'records_per_page_description'=>'បង្ហាញចំនួនកំណត់ត្រានៅទំព័របញ្ជី។',
    'bonus_applied_after'=>'ប្រាក់រង្វាន់អនុវត្តបន្ទាប់ពី (ខែ)',
    'bonus_applied_after_description'=>'ចំនួនខែប៉ុន្មានបន្ទាប់ពីប្រាក់រង្វាន់អាចអនុវត្តសម្រាប់បុគ្គលិក។',
    'attendance_method_description'=>'ចំណាំ៖ សម្រាប់ WiFi ការកំណត់នេះមិនប៉ះពាល់ដល់អ្នកប្រើប្រភេទវាលទេ។ អ្នកប្រើប្រភេទនោះនៅតែអាចចូល និងចេញម៉ោងតាមកម្មវិធីទូរស័ព្ទ។',
    'attendance_method'=>'វិធីសាស្ត្រវត្តមាន',

];
