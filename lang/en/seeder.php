<?php

use Illuminate\Support\Str;

return [
    /** App Setting */

    'authorize-login' => 'Authorize Login',
    'single-device-login' => 'One phone per account (log out first to use another phone)',
    'override-bssid' => 'Override BSSID',
    '24-hour-format' => '24-Hour Format',
    'bs' => 'Date In BS',
    'attendance_note' => 'Attendance Note',
    'attendance_selfie' => 'Attendance Selfie',
    'reset-leave-count' => 'Reset Leave Count on 1st Shrawan',
    'enable-employee-location' => 'Enable Employee Location',
    'allow-multiple-leave-request' => 'Allow Multiple Leave Requests',
    'android-apk' => 'Android APK',
    'dark-theme' => 'Dark Theme',
    'rtl' => 'Right-to-Left Layout',
    'home-banner-slideshow' => 'Home Banner Slideshow',
    'mobile-quote-playback' => 'Mobile Quote Playback',
    'mobile-quotes' => 'Mobile Quotes',

    /** General Setting */

    'firebase_key'=> 'Firebase Key',
    'firebase_key_description' => 'Firebase key is needed to send notification in mobile.',
    'mobile_chat_scope' => 'Mobile Chat Scope',
    'mobile_chat_scope_description' => 'Choose whether the mobile app can chat only with admin or with each employee.',
    'attendance_notify' => 'Set Number Of Days for local Push Notification',
    'attendance_notify_description' => 'Setting no of days will automatically send the data of those days to the mobile application.Receiving this data on the mobile end will allow the mobile application to set local push notification for those dates. The local push notification will help employees remember to check in on time as well as to check out when the shift is about to end.',
    'advance_salary_limit' => 'Advance Salary Limit(%)',
    'advance_salary_limit_description' => 'Set the maximum amount in percent a employee can request in advance based on gross salary.',
    'employee_code_prefix' => 'Employee Code Prefix',
    'employee_code_prefix_description' => 'This prefix will be used to make employee code.',
    'attendance_limit' => 'Attendance Limit',
    'attendance_limit_description' => 'attendance limit for checkin and checkout.',
    'attendance_selfie_description' => 'Allow attendance check-in and check-out selfies.',
    'attendance_location_radius' => 'Attendance Location Radius (meters)',
    'attendance_location_radius_description' => 'Allowed distance from the branch location for attendance.',
    'award_display_limit' => 'Award Display Limit',
    'award_display_limit_description' => 'award display limit in mobile app.',
    'theme_color'=>'Theme Color',
    'records_per_page'=>'Records per Page',
    'records_per_page_description'=>'Display the number of records in list page.',
    'bonus_applied_after'=>'Bonus Applicable After (months)',
    'bonus_applied_after_description'=>'After how many months bonus is applicable to employees.',
    'attendance_method_description'=>'Note: for wifi=> This setting will not affect field type users. Those type of users will still be able to perform check in checkout via mobile app.',
    'attendance_method'=>'Attendance Method',

];
