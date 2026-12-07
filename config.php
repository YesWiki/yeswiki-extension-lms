<?php

return [
    'lms_config' => [
        'activity_form_id' => 1201,
        'module_form_id' => 1202,
        'course_form_id' => 1203,
        'attendance_sheet_form_id' => 1204,
        'extra_activity_enabled' => false,
        'activity_navigation_conditions_enabled' => false,
        'save_progress_for_admins' => false,
        'module_image_size_in_course' => 400,
        'display_activity_title' => true,
        'tabs_enabled' => false,
        'use_only_custom_elapsed_time' => false,
        'display_activity_elapsed_time' => true,
        'show_activities_without_context_or_learner' => true,
        'learner_form_id' => 1000,
        'learner_mail_field' => 'bf_mail',
        'progress_dashboard_filters' => '',
    ],
    'lms_editable_config_params' => [
        [
            'lms_config' => [
                'activity_form_id',
                'module_form_id',
                'course_form_id',
                'extra_activity_enabled',
                'attendance_sheet_form_id',
                'save_progress_for_admins',
                'activity_navigation_conditions_enabled',
                'display_activity_title',
                'module_image_size_in_course',
                'tabs_enabled',
                'use_only_custom_elapsed_time',
                'display_activity_elapsed_time',
                'show_activities_without_context_or_learner',
                'learner_form_id',
                'learner_mail_field',
                'progress_dashboard_filters',
            ],
        ],
    ],
];
