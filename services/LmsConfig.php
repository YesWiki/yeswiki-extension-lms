<?php

namespace YesWiki\Lms\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/** The `lms_config` parameters, typed, each with the default config.yaml gives it. */
class LmsConfig
{
    private const DEFAULTS = [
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
    ];

    public function __construct(private readonly ParameterBagInterface $params)
    {
    }

    public function activityFormId(): string
    {
        return $this->string('activity_form_id');
    }

    public function moduleFormId(): string
    {
        return $this->string('module_form_id');
    }

    public function courseFormId(): string
    {
        return $this->string('course_form_id');
    }

    public function attendanceSheetFormId(): string
    {
        return $this->string('attendance_sheet_form_id');
    }

    public function learnerFormId(): string
    {
        return $this->string('learner_form_id');
    }

    public function learnerMailField(): string
    {
        return $this->string('learner_mail_field');
    }

    public function extraActivityEnabled(): bool
    {
        return $this->bool('extra_activity_enabled');
    }

    public function navigationConditionsEnabled(): bool
    {
        return $this->bool('activity_navigation_conditions_enabled');
    }

    public function saveProgressForAdmins(): bool
    {
        return $this->bool('save_progress_for_admins');
    }

    public function displayActivityTitle(): bool
    {
        return $this->bool('display_activity_title');
    }

    public function tabsEnabled(): bool
    {
        return $this->bool('tabs_enabled');
    }

    public function useOnlyCustomElapsedTime(): bool
    {
        return $this->bool('use_only_custom_elapsed_time');
    }

    public function displayActivityElapsedTime(): bool
    {
        return $this->bool('display_activity_elapsed_time');
    }

    public function showActivitiesWithoutContext(): bool
    {
        return $this->bool('show_activities_without_context_or_learner');
    }

    public function moduleImageSize(): int
    {
        $size = (int)$this->value('module_image_size_in_course');

        return $size > 0 ? $size : 400;
    }

    /** @return list<string> */
    public function progressDashboardFilters(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->string('progress_dashboard_filters')))));
    }

    private function value(string $key): mixed
    {
        $config = $this->params->has('lms_config') ? $this->params->get('lms_config') : [];

        return is_array($config) && array_key_exists($key, $config) && $config[$key] !== null ? $config[$key] : self::DEFAULTS[$key];
    }

    private function string(string $key): string
    {
        $value = $this->value($key);

        return is_scalar($value) ? trim((string)$value) : '';
    }

    private function bool(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_BOOL);
    }
}
