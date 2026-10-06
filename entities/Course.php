<?php

namespace YesWiki\Lms\Entity;

use Carbon\CarbonInterval;

/** One course entry: an ordered list of modules, optionally scripted. */
class Course extends CourseStructure
{
    /** @var list<Module>|null */
    private ?array $modules = null;
    private ?CarbonInterval $duration = null;
    private bool $durationLoaded = false;

    /** @return list<Module> */
    public function getModules(): array
    {
        if ($this->modules === null) {
            $this->modules = array_map(
                fn (string $tag) => new Module($this->courseFields, $this->entryManager, $this->dateManager, $tag),
                $this->linkedTags($this->courseFields->modulesProperty())
            );
        }

        return $this->modules;
    }

    public function hasModule(string $moduleTag): bool
    {
        return $this->getModule($moduleTag) !== null;
    }

    public function getModule(string $moduleTag): ?Module
    {
        foreach ($this->getModules() as $module) {
            if ($module->getTag() === $moduleTag) {
                return $module;
            }
        }

        return null;
    }

    public function getPreviousModule(string $moduleTag): ?Module
    {
        $index = $this->indexOf($moduleTag);

        return $index === null ? null : ($this->getModules()[$index - 1] ?? null);
    }

    public function getNextModule(string $moduleTag): ?Module
    {
        $index = $this->indexOf($moduleTag);

        return $index === null ? null : ($this->getModules()[$index + 1] ?? null);
    }

    public function getFirstModuleTag(): ?string
    {
        return ($this->getModules()[0] ?? null)?->getTag();
    }

    public function getLastModuleTag(): ?string
    {
        $modules = $this->getModules();

        return $modules === [] ? null : $modules[count($modules) - 1]->getTag();
    }

    /**
     * The modules from $fromModuleTag to $toModuleTag included, up to the last one when $toModuleTag is not found.
     *
     * @return list<Module>
     */
    public function getModulesBetween(string $fromModuleTag, string $toModuleTag): array
    {
        $subset = [];
        foreach ($this->getModules() as $module) {
            if ($module->getTag() === $fromModuleTag || $subset !== []) {
                $subset[] = $module;
            }
            if ($module->getTag() === $toModuleTag) {
                return $subset;
            }
        }

        return $subset;
    }

    public function getDuration(): ?CarbonInterval
    {
        if (!$this->durationLoaded) {
            $count = CarbonInterval::minutes(0);
            foreach ($this->getModules() as $module) {
                if ($module->getDuration()) {
                    $count = $count->add($module->getDuration());
                }
            }
            $this->duration = $count->totalMinutes != 0 ? $count->cascade() : null;
            $this->durationLoaded = true;
        }

        return $this->duration;
    }

    public function getDescription(): ?string
    {
        return $this->stringField($this->courseFields->descriptionProperty($this->getFormId()));
    }

    public function isModuleScripted(): bool
    {
        return $this->stringField($this->courseFields->modulesScriptedProperty()) === 'oui';
    }

    public function isActivityScripted(): bool
    {
        return $this->stringField($this->courseFields->activitiesScriptedProperty()) === 'oui';
    }

    private function indexOf(string $moduleTag): ?int
    {
        foreach ($this->getModules() as $index => $module) {
            if ($module->getTag() === $moduleTag) {
                return $index;
            }
        }

        return null;
    }
}
