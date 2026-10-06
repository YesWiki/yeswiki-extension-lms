<?php

namespace YesWiki\Lms\Service;

use YesWiki\Content\Entity\FieldRole;
use YesWiki\Content\Field\BazarField;
use YesWiki\Content\Field\CheckboxEntryField;
use YesWiki\Content\Service\FieldRoleResolver;
use YesWiki\Content\Service\FormManager;

/** Which field of the course, module and activity forms holds what: by role or field type, by the shipped name only when nothing else tells. */
class CourseFields
{
    public const MODULE_ENABLED = 'bf_actif';
    public const ACTIVITIES_SCRIPTED = 'bf_scenarisation_activites';
    public const MODULES_SCRIPTED = 'bf_scenarisation_modules';
    public const DURATION = 'bf_duree';
    public const DISPLAYED_TITLE = 'bf_titre_affiche';

    public function __construct(
        private readonly FormManager $formManager,
        private readonly FieldRoleResolver $roles,
        private readonly LmsConfig $config,
    ) {
    }

    public function modulesProperty(): string
    {
        return $this->linkedEntriesProperty($this->config->courseFormId(), $this->config->moduleFormId()) ?? 'bf_modules';
    }

    public function activitiesProperty(): string
    {
        return $this->linkedEntriesProperty($this->config->moduleFormId(), $this->config->activityFormId()) ?? 'bf_activites';
    }

    public function moduleEnabledProperty(): string
    {
        return $this->propertyNamed($this->config->moduleFormId(), self::MODULE_ENABLED);
    }

    public function activitiesScriptedProperty(): string
    {
        return $this->propertyNamed($this->config->courseFormId(), self::ACTIVITIES_SCRIPTED);
    }

    public function modulesScriptedProperty(): string
    {
        return $this->propertyNamed($this->config->courseFormId(), self::MODULES_SCRIPTED);
    }

    public function durationProperty(): string
    {
        return $this->propertyNamed($this->config->activityFormId(), self::DURATION);
    }

    public function displayedTitleProperty(): string
    {
        return $this->propertyNamed($this->config->activityFormId(), self::DISPLAYED_TITLE);
    }

    public function openingDateProperty(): ?string
    {
        return $this->roles->propertyName($this->formManager->getOne($this->config->moduleFormId()), FieldRole::START_DATE);
    }

    public function descriptionProperty(string $formId): ?string
    {
        return $this->roles->propertyName($this->formManager->getOne($formId), FieldRole::DESCRIPTION);
    }

    /**
     * The first field of the form that is an instance of $class.
     *
     * @param class-string $class
     */
    public function fieldOfClass(string $formId, string $class): ?BazarField
    {
        foreach ($this->formManager->getOne($formId)['prepared'] ?? [] as $field) {
            if ($field instanceof $class && $field instanceof BazarField) {
                return $field;
            }
        }

        return null;
    }

    /** @param class-string $class */
    public function propertyOfClass(string $formId, string $class): ?string
    {
        $property = $this->fieldOfClass($formId, $class)?->getPropertyName();

        return $property === null || $property === '' ? null : $property;
    }

    private function linkedEntriesProperty(string $formId, string $linkedFormId): ?string
    {
        $fallback = null;
        foreach ($this->formManager->getOne($formId)['prepared'] ?? [] as $field) {
            if (!$field instanceof CheckboxEntryField) {
                continue;
            }
            if ((string)$field->getLinkedObjectName() === $linkedFormId) {
                return (string)$field->getPropertyName();
            }
            $fallback ??= (string)$field->getPropertyName();
        }

        return $fallback;
    }

    /** The field whose name ends with $name, so a Doryphore `listeListeOuinonLmsbf_actif` answers like a fresh `bf_actif`. */
    private function propertyNamed(string $formId, string $name): string
    {
        foreach ($this->formManager->getOne($formId)['prepared'] ?? [] as $field) {
            if (!$field instanceof BazarField) {
                continue;
            }
            $property = (string)$field->getPropertyName();
            if (str_ends_with($property, $name)) {
                return $property;
            }
        }

        return $name;
    }
}
