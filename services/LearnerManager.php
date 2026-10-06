<?php

namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use Carbon\CarbonInterval;
use Psr\Container\ContainerInterface;
use YesWiki\Content\Service\EntryManager;
use YesWiki\Content\Service\FormManager;
use YesWiki\Identity\Service\AclService;
use YesWiki\Identity\Service\AuthenticationService;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Entity\Progresses;

/** Learners and their progress, kept as one `progress` triple per opened module or activity. */
class LearnerManager
{
    public const PROGRESS_PROPERTY = 'https://yeswiki.net/vocabulary/progress';

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly AuthenticationService $authenticationService,
        private readonly AclService $aclService,
        private readonly UserManager $userManager,
        private readonly TripleStore $tripleStore,
        private readonly EntryManager $entryManager,
        private readonly FormManager $formManager,
        private readonly DateManager $dateManager,
        private readonly LmsConfig $config,
    ) {
    }

    /** The learner named $username, or the signed-in one when none is named (null when nobody is signed in). */
    public function getLearner(?string $username = null): ?Learner
    {
        if ($username === null || $username === '') {
            $user = $this->authenticationService->getLoggedUser();
            $username = is_array($user) ? (string)($user['name'] ?? '') : '';
            if ($username === '') {
                return null;
            }
        }

        return new Learner($username, $this);
    }

    public function conditionsChecker(): ConditionsChecker
    {
        return $this->container->get(ConditionsChecker::class);
    }

    public function isAdmin(string $username): bool
    {
        return $this->aclService->isAdmin($username);
    }

    /** @return array<string, mixed>|null */
    public function findUserEntry(string $username): ?array
    {
        $formId = $this->config->learnerFormId();
        if ($formId === '' || $this->formManager->getOne($formId) === null) {
            return null;
        }
        $entries = $this->entryManager->search(['formsIds' => [$formId], 'user' => $username]);
        $entry = reset($entries);

        return is_array($entry) ? $entry : null;
    }

    public function emailOf(Learner $learner): ?string
    {
        $user = $this->userManager->getOneByName($learner->getUsername());
        if ($user !== null && $user->getEmail() !== '') {
            return $user->getEmail();
        }
        $email = $learner->getUserEntry()[$this->config->learnerMailField()] ?? null;

        return is_string($email) && $email !== '' ? $email : null;
    }

    /** Record that the signed-in learner opened $activity, and its module along with it. */
    public function saveActivityProgress(Course $course, Module $module, Activity $activity): bool
    {
        if (!$module->hasActivity($activity->getTag()) || !$course->hasModule($module->getTag())) {
            return false;
        }
        if (!$this->saveActivityOrModuleProgress($course, $module, $activity)) {
            return false;
        }

        return $this->saveActivityOrModuleProgress($course, $module, null);
    }

    public function saveModuleProgress(Course $course, Module $module): bool
    {
        if (!$course->hasModule($module->getTag())) {
            return false;
        }

        return $this->saveActivityOrModuleProgress($course, $module, null);
    }

    /** @return array<string, mixed>|null */
    public function getOneProgressForLearner(Learner $learner, Course $course, Module $module, ?Activity $activity): ?array
    {
        $triple = $this->findProgressTriple($learner, $course, $module, $activity);
        if ($triple === null) {
            return null;
        }

        return $this->decodeProgress($triple) + ['username' => $learner->getUsername()];
    }

    public function getProgressesForAllLearners(Course $course): Progresses
    {
        $triples = $this->tripleStore->getMatching(null, self::PROGRESS_PROPERTY, '%"course":' . json_encode($course->getTag()) . '%', 'LIKE', '=', 'LIKE');
        $progresses = [];
        foreach ($triples as $triple) {
            $progress = $this->decodeProgress($triple);
            if (($progress['course'] ?? null) === $course->getTag()) {
                $progresses[] = ['username' => (string)$triple['resource']] + $progress;
            }
        }

        return new Progresses($progresses);
    }

    public function getAllProgressesForLearner(Learner $learner): Progresses
    {
        return new Progresses(array_map(
            fn (array $triple) => ['username' => $learner->getUsername()] + $this->decodeProgress($triple),
            $this->tripleStore->getAll($learner->getUsername(), self::PROGRESS_PROPERTY, '', '')
        ));
    }

    /** Set the time a learner says they spent on a module or an activity; null removes it. */
    public function saveElapsedTimeForLearner(Learner $learner, Course $course, Module $module, ?Activity $activity, ?CarbonInterval $time): bool
    {
        $triple = $this->findProgressTriple($learner, $course, $module, $activity);
        if ($triple === null) {
            return false;
        }
        $oldValue = (string)$triple['value'];
        $progress = $this->decodeProgress($triple);
        if ($time === null) {
            unset($progress['elapsed_time']);
        } else {
            $progress['elapsed_time'] = $this->dateManager->formatTimeWithColons($time);
        }
        $result = $this->tripleStore->update($learner->getUsername(), self::PROGRESS_PROPERTY, $oldValue, (string)json_encode($progress), '', '');

        return $result === 0 || $result === 3;
    }

    public function resetElapsedTimeForLearner(Learner $learner, Course $course, Module $module, ?Activity $activity): bool
    {
        return $this->saveElapsedTimeForLearner($learner, $course, $module, $activity, null);
    }

    /** Remove every progress of a learner: for tests and account cleanups. */
    public function deleteAllProgressesForLearner(string $username): bool
    {
        return $this->tripleStore->delete($username, self::PROGRESS_PROPERTY, null, '', '');
    }

    private function saveActivityOrModuleProgress(Course $course, Module $module, ?Activity $activity): bool
    {
        $learner = $this->getLearner();
        if ($learner === null || ($learner->isAdmin() && !$this->config->saveProgressForAdmins())) {
            return false;
        }
        if ($this->findProgressTriple($learner, $course, $module, $activity) !== null) {
            return true;
        }
        $progress = ['course' => $course->getTag(), 'module' => $module->getTag()]
            + ($activity ? ['activity' => $activity->getTag()] : [])
            + ['log_time' => $this->dateManager->formatDatetime(Carbon::now())];

        return $this->tripleStore->create($learner->getUsername(), self::PROGRESS_PROPERTY, (string)json_encode($progress), '', '') === 0;
    }

    /** @return array<string, mixed>|null */
    private function findProgressTriple(Learner $learner, Course $course, Module $module, ?Activity $activity): ?array
    {
        foreach ($this->tripleStore->getAll($learner->getUsername(), self::PROGRESS_PROPERTY, '', '') as $triple) {
            $progress = $this->decodeProgress($triple);
            if (($progress['course'] ?? null) === $course->getTag()
                && ($progress['module'] ?? null) === $module->getTag()
                && ($activity === null ? !isset($progress['activity']) : ($progress['activity'] ?? null) === $activity->getTag())
            ) {
                return $triple;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $triple
     *
     * @return array<string, mixed>
     */
    private function decodeProgress(array $triple): array
    {
        $progress = json_decode((string)($triple['value'] ?? ''), true);

        return is_array($progress) ? $progress : [];
    }
}
