<?php

namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use Symfony\Component\String\Slugger\AsciiSlugger;
use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\ExtraActivityLog;
use YesWiki\Lms\Entity\ExtraActivityLogs;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;

/** Extra activities, one `lms-extra-activity` triple per registered learner, all carrying the same JSON. */
class ExtraActivityManager
{
    public const EXTRA_ACTIVITY_PROPERTY = 'https://yeswiki.net/vocabulary/lms-extra-activity';

    public function __construct(
        private readonly TripleStore $tripleStore,
        private readonly CourseManager $courseManager,
        private readonly DateManager $dateManager,
    ) {
    }

    /**
     * Create or replace an extra activity from `title`, `start`, `end`, `course`, `module`, `relatedLink`, `tag` and `registeredLearnerNames`.
     *
     * @param array<string, mixed> $data
     */
    public function saveExtraActivity(array $data): string
    {
        $learners = $this->learnerNames($data['registeredLearnerNames'] ?? []);
        $missing = array_keys(array_filter([
            'title' => empty($data['title']),
            'start' => empty($data['start']),
            'end' => empty($data['end']),
            'course' => empty($data['course']),
            'registeredLearnerNames' => $learners === [],
        ]));
        if ($missing !== []) {
            throw new \Exception('Missing in extra activity: ' . implode(', ', $missing));
        }

        $course = $this->courseManager->getCourse((string)$data['course']);
        if ($course === null) {
            throw new \Exception("'{$data['course']}' is not a course");
        }
        $module = !empty($data['module']) ? $this->courseManager->getModule((string)$data['module']) : null;

        $tag = trim((string)($data['tag'] ?? ''));
        if ($tag !== '') {
            if ($this->getExtraActivityLog($tag) === null) {
                throw new \Exception("The extra activity '$tag' does not exist");
            }
            $this->deleteExtraActivity($tag);
        } else {
            $tag = $this->freeTag((string)$data['title']);
        }

        $start = new Carbon((string)$data['start']);
        $end = new Carbon((string)$data['end']);
        $elapsedTime = $start->diffAsCarbonInterval($end, false);
        $elapsedTime->invert = 0;
        $log = new ExtraActivityLog($this->dateManager, $tag, (string)$data['title'], (string)($data['relatedLink'] ?? ''), $start, $elapsedTime, $course, $module);

        foreach ($learners as $learnerName) {
            if ($this->tripleStore->create($learnerName, self::EXTRA_ACTIVITY_PROPERTY, (string)json_encode($log), '', '') === 1) {
                throw new \Exception("Could not register $learnerName to $tag");
            }
        }

        return $tag;
    }

    public function getExtraActivityLogs(Course $course, ?Module $module = null, ?Learner $learner = null): ExtraActivityLogs
    {
        $logs = $this->logsMatching('%"course":' . json_encode($course->getTag()) . '%', $learner?->getUsername());
        $selected = new ExtraActivityLogs();
        foreach ($logs as $log) {
            if ($log->getCourse()->getTag() === $course->getTag()
                && ($module === null ? $log->getModule() === null : $log->getModule()?->getTag() === $module->getTag())) {
                $selected->set($log);
            }
        }

        return $selected;
    }

    public function getExtraActivityLog(string $tag): ?ExtraActivityLog
    {
        return $tag === '' ? null : $this->logsMatching('%"tag":' . json_encode($tag) . '%')->get($tag);
    }

    /** Remove an extra activity, for one learner or for all of them; throws when there is nothing to remove. */
    public function deleteExtraActivity(string $tag, string $learnerName = ''): bool
    {
        $triples = $this->triplesOf($tag, $learnerName === '' ? null : $learnerName);
        if ($triples === []) {
            throw new \Exception("Not possible to delete '$tag': it does not exist");
        }
        foreach ($triples as $triple) {
            $this->tripleStore->delete((string)$triple['resource'], self::EXTRA_ACTIVITY_PROPERTY, (string)$triple['value'], '', '');
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function learnerNames(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $names = array_is_list($value) ? $value : array_keys(array_filter($value, fn ($checked) => in_array($checked, [1, '1', true, 'true'], true)));

        return array_values(array_unique(array_filter(array_map(fn ($name) => is_scalar($name) ? trim((string)$name) : '', $names))));
    }

    private function freeTag(string $title): string
    {
        $base = (new AsciiSlugger())->slug($title)->lower()->toString() ?: 'extra-activity';
        $existing = $this->logsMatching('%');
        $tag = $base;
        for ($i = 2; $existing->has($tag); $i++) {
            $tag = "$base-$i";
        }

        return $tag;
    }

    private function logsMatching(string $like, ?string $learnerName = null): ExtraActivityLogs
    {
        $logs = new ExtraActivityLogs();
        foreach ($this->tripleStore->getMatching($learnerName, self::EXTRA_ACTIVITY_PROPERTY, $like, '=', '=', 'LIKE') as $triple) {
            $log = ExtraActivityLog::createFromJSON((string)$triple['value'], $this->courseManager, $this->dateManager);
            if ($log === null) {
                continue;
            }
            if (!$logs->add($log)) {
                $log = $logs->get($log->getTag()) ?? $log;
            }
            $log->addLearnerName((string)$triple['resource']);
        }

        return $logs;
    }

    /** @return list<array<string, mixed>> */
    private function triplesOf(string $tag, ?string $learnerName): array
    {
        return array_values(array_filter(
            $this->tripleStore->getMatching($learnerName, self::EXTRA_ACTIVITY_PROPERTY, '%"tag":' . json_encode($tag) . '%', '=', '=', 'LIKE'),
            fn (array $triple) => (json_decode((string)$triple['value'], true)['tag'] ?? null) === $tag
        ));
    }
}
