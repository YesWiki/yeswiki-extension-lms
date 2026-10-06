<?php

namespace YesWiki\Lms\Commands;

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use YesWiki\Content\Service\EntryManager;
use YesWiki\Lms\Service\ImportManager;
use YesWiki\Lms\Service\LmsConfig;

/** `./yeswicli lms:import-courses <url>`: copy courses, their modules and activities from another YesWiki. */
class ImportCoursesCommand extends Command
{
    private ImportManager $importManager;
    private string $remoteUrl = '';
    private bool $force = false;
    private bool $keepOriginal = false;
    private string $lastChoice = '';

    /** @var array<string, array<string, mixed>> */
    private array $modules = [];
    /** @var array<string, array<string, mixed>> */
    private array $activities = [];

    public function __construct(private readonly ContainerInterface $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('lms:import-courses')
            ->setDescription('Import courses from another YesWiki url.')
            ->setHelp('Imports courses, with their modules and activities, from another YesWiki running the LMS extension.')
            ->addArgument('url', InputArgument::REQUIRED, 'URL of the wiki to copy from')
            ->addArgument('token', InputArgument::OPTIONAL, 'API token of that wiki, not needed for public APIs', 'public')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Update courses, modules and activities that already exist')
            ->addOption('course', 'c', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Which courses to import')
            ->addOption('peertube-url', null, InputOption::VALUE_REQUIRED, 'The PeerTube instance videos without one come from');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->importManager = $this->services->get(ImportManager::class);
        $config = $this->services->get(LmsConfig::class);
        $this->remoteUrl = rtrim((string)$input->getArgument('url'), '/') . '/';
        $this->force = (bool)$input->getOption('force');
        if (!filter_var($this->remoteUrl, FILTER_VALIDATE_URL)) {
            $output->writeln('<error>Error : first parameter URL must be a valid url</>');

            return Command::FAILURE;
        }
        $token = (string)$input->getArgument('token');

        try {
            $output->writeln('<info>Fetching courses</>');
            $courses = $this->importManager->fetchEntries($this->remoteUrl, $token, $config->courseFormId());
            $output->writeln('<info>Fetching modules</>');
            $this->modules = $this->importManager->fetchEntries($this->remoteUrl, $token, $config->moduleFormId());
            $output->writeln('<info>Fetching activities</>');
            $this->activities = $this->importManager->fetchEntries($this->remoteUrl, $token, $config->activityFormId());
        } catch (\Exception $e) {
            $output->writeln('<error>Error: ' . $e->getMessage() . '</>');

            return Command::FAILURE;
        }

        $asked = (array)$input->getOption('course');
        if ($asked === []) {
            $choices = ['all' => 'All the courses (default)'];
            foreach ($courses as $tag => $course) {
                $choices[$tag] = (string)($course['bf_titre'] ?? $course['title'] ?? $tag);
            }
            $question = new ChoiceQuestion('Please select the courses that you would like to import', $choices, 'all');
            $question->setMultiselect(true);
            $asked = (array)$this->questionHelper()->ask($input, $output, $question);
        }
        $selected = in_array('all', $asked, true) ? array_keys($courses) : array_values(array_intersect(array_unique($asked), array_keys($courses)));
        $output->writeln('<info>You have just selected: ' . implode(', ', $selected) . '</>');

        foreach ($selected as $tag) {
            $this->import('course', (string)$tag, $courses[$tag], $input, $output);
        }

        return Command::SUCCESS;
    }

    /** @param array<string, mixed> $data */
    private function import(string $kind, string $tag, array $data, InputInterface $input, OutputInterface $output): void
    {
        $local = $this->services->get(EntryManager::class)->getOne($tag);
        if ($local !== null && !$this->force && !$this->replaceWhenDuplicate($local, $data, $input, $output)) {
            $output->writeln('<comment>' . ucfirst($kind) . " \"$tag\" already exists, not importing</>");

            return;
        }
        $output->writeln($local === null ? "<info>Importing $kind \"$tag\"</>" : '<comment>' . ucfirst($kind) . " \"$tag\" already exists, updating it</>");

        try {
            foreach ($this->importManager->downloadAttachments($this->remoteUrl, $data, $this->force || in_array($this->lastChoice, ['r', 'o'], true)) as $line) {
                $output->writeln('<info>' . $line . '</>');
            }
            foreach ($this->importManager->importVideos($data, (string)$input->getOption('peertube-url')) as $title) {
                $output->writeln("<info>Importing video $title</>");
            }
        } catch (\Exception $e) {
            $output->writeln('<error>' . $e->getMessage() . '</>');
        }

        if ($kind === 'course') {
            foreach ($this->importManager->linkedTags($data, 'modules') as $moduleTag) {
                if (isset($this->modules[$moduleTag])) {
                    $this->import('module', $moduleTag, $this->modules[$moduleTag], $input, $output);
                }
            }
        } elseif ($kind === 'module') {
            foreach ($this->importManager->linkedTags($data, 'activities') as $activityTag) {
                if (isset($this->activities[$activityTag])) {
                    $this->import('activity', $activityTag, $this->activities[$activityTag], $input, $output);
                }
            }
        }

        $this->importManager->saveEntry($tag, $data, $kind, $local !== null);
    }

    /**
     * @param array<string, mixed> $local
     * @param array<string, mixed> $remote
     */
    private function replaceWhenDuplicate(array $local, array $remote, InputInterface $input, OutputInterface $output): bool
    {
        if ($this->keepOriginal) {
            return false;
        }
        $question = new ChoiceQuestion('Would you like to', [
            'l' => 'Keep local entry ' . $local['tag'] . ' last edited at ' . ($local['updated_at'] ?? ''),
            'r' => 'Overwrite with remote entry ' . $this->remoteUrl . '?' . ($remote['tag'] ?? $remote['id_fiche'] ?? '') . ' last edited at ' . ($remote['updated_at'] ?? $remote['date_maj_fiche'] ?? ''),
            'k' => 'Always keep original',
            'o' => 'Always overwrite',
        ], 'l');
        $this->lastChoice = (string)$this->questionHelper()->ask($input, $output, $question);
        if ($this->lastChoice === 'o') {
            $this->force = true;
        }
        if ($this->lastChoice === 'k') {
            $this->keepOriginal = true;
        }

        return in_array($this->lastChoice, ['r', 'o'], true);
    }

    private function questionHelper(): QuestionHelper
    {
        $helper = $this->getHelper('question');

        return $helper instanceof QuestionHelper ? $helper : new QuestionHelper();
    }
}
