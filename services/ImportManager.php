<?php

namespace YesWiki\Lms\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use YesWiki\Content\Field\CheckboxEntryField;
use YesWiki\Content\Field\TextareaField;
use YesWiki\Content\Service\EntryManager;
use YesWiki\Content\Service\FormManager;
use YesWiki\Files\Service\AttachedFilePaths;
use YesWiki\Files\Service\Storage;
use YesWiki\Kernel\Service\PageContext;
use YesWiki\Kernel\Service\UrlFormatter;

/** Copies courses, modules and activities from another YesWiki running the LMS, with their attachments. */
class ImportManager
{
    private const SYSTEM_KEYS = [
        'id_fiche', 'id_typeannonce', 'date_creation_fiche', 'date_maj_fiche', 'statut_fiche', 'html_output', 'html_data', 'url',
        'tag', 'form_id', 'title', 'created_at', 'updated_at', 'status', 'owner', 'user', 'semantic',
    ];

    private ?string $peertubeToken = null;

    public function __construct(
        private readonly EntryManager $entryManager,
        private readonly FormManager $formManager,
        private readonly CourseFields $courseFields,
        private readonly LmsConfig $config,
        private readonly Storage $storage,
        private readonly AttachedFilePaths $attachedFilePaths,
        private readonly PageContext $pageContext,
        private readonly UrlFormatter $urlFormatter,
        private readonly ParameterBagInterface $params,
    ) {
    }

    /**
     * The remote form's entries, keyed by tag, as Doryphore (`id_fiche`) or Ectoplasme (`tag`) gives them.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fetchEntries(string $remoteUrl, string $remoteToken, string $formId): array
    {
        $context = stream_context_create(['http' => ['method' => 'GET', 'header' => 'Authorization: Bearer ' . $remoteToken . "\r\n"]]);
        $raw = @file_get_contents(rtrim($remoteUrl, '/') . '/?api/forms/' . rawurlencode($formId) . '/entries/html', false, $context);
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            throw new \Exception(_t('LMS_ERROR_PARSING_DATA') . "\n" . $raw);
        }
        $entries = [];
        foreach ($decoded as $entry) {
            if (is_array($entry) && ($tag = (string)($entry['tag'] ?? $entry['id_fiche'] ?? '')) !== '') {
                $entries[$tag] = $entry;
            }
        }
        if ($entries === []) {
            throw new \Exception(_t('LMS_ERROR_NO_DATA'));
        }

        return $entries;
    }

    /**
     * The tags a remote module or course lists, whatever the remote field is called.
     *
     * @param array<string, mixed> $remoteEntry
     *
     * @return list<string>
     */
    public function linkedTags(array $remoteEntry, string $kind): array
    {
        $suffix = $kind === 'modules' ? 'bf_modules' : 'bf_activites';
        foreach ($remoteEntry as $key => $value) {
            if (str_ends_with($key, $suffix) && !str_ends_with($key, '_raw')) {
                return array_values(array_filter(array_map('trim', is_array($value) ? array_map('strval', $value) : explode(',', (string)$value))));
            }
        }

        return [];
    }

    /**
     * Create or replace the local entry for a remote one.
     *
     * @param array<string, mixed> $remoteEntry
     */
    public function saveEntry(string $tag, array $remoteEntry, string $kind, bool $exists): void
    {
        $formId = match ($kind) {
            'course' => $this->config->courseFormId(),
            'module' => $this->config->moduleFormId(),
            default => $this->config->activityFormId(),
        };
        $data = $this->localValues($remoteEntry, $formId, $kind);
        if ($exists) {
            $this->entryManager->update($tag, $data + ['antispam' => 1], false, true);
        } else {
            $this->entryManager->create($formId, $data + ['tag' => $tag, 'antispam' => 1]);
        }
    }

    /**
     * Download what the remote entry links to under `files/`, its image fields, and its `/download` attachments, and point its text at the local copies.
     *
     * @param array<string, mixed> $entry
     *
     * @return list<string>
     */
    public function downloadAttachments(string $remoteUrl, array &$entry, bool $overwrite): array
    {
        $remoteUrl = rtrim($remoteUrl, '/') . '/';
        $log = [];
        $html = (string)($entry['html_output'] ?? '');
        $direct = '#="' . preg_quote($remoteUrl, '#') . 'files/(?P<filename>[^"]+)"#Ui';
        preg_match_all($direct, $html, $inline);
        $images = array_filter($entry, fn ($value, $key) => str_starts_with($key, 'image') && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH);
        foreach (array_unique(array_merge($inline['filename'], array_values($images))) as $filename) {
            $log[] = $this->download($remoteUrl . 'files/' . $filename, rtrim($this->uploadRoot(), '/') . '/' . $filename, $overwrite);
        }

        $hidden = '#="' . preg_quote($remoteUrl, '#') . '(?P<trail>\?[^"]+/download&(?:amp;)?file=(?P<filename>[^"]*))"#Ui';
        $tag = (string)($entry['tag'] ?? $entry['id_fiche'] ?? '');
        $files = [];
        foreach ($this->textFields($entry) as $key) {
            preg_match_all($hidden, (string)$entry[$key], $matches);
            $files = array_merge($files, $matches['filename']);
            $entry[$key] = preg_replace($direct, '="' . $this->urlFormatter->getBaseUrl() . '/files/${filename}"', (string)$entry[$key]);
            $entry[$key] = preg_replace($hidden, '="' . $this->urlFormatter->getBaseUrl() . '/${trail}"', (string)$entry[$key]);
        }
        foreach (array_unique($files) as $filename) {
            $log[] = $this->downloadAttached($remoteUrl . '?' . $tag . '/download&file=' . $filename, $tag, (string)($entry['date_maj_fiche'] ?? $entry['updated_at'] ?? ''), $filename, $overwrite);
        }

        return array_values(array_filter($log));
    }

    /**
     * Send the videos the entry embeds to the configured PeerTube channel, when one is configured.
     *
     * @param array<string, mixed> $entry
     *
     * @return list<string>
     */
    public function importVideos(array $entry, string $peertubeSource = ''): array
    {
        $peertube = $this->peertubeConfig();
        if ($peertube === null) {
            return [];
        }
        $imported = [];
        foreach ($this->textFields($entry) as $key) {
            preg_match_all('#{{video(?:\s*(?:id="(?<id>\S+)"|serveur="(?<serveur>peertube|vimeo|youtube)"|peertubeinstance="(?<instance>\S+)"|[a-z]+="[^"]*"))+\s*}}#i', (string)$entry[$key], $matches);
            foreach ($matches['id'] as $index => $id) {
                $url = $this->videoUrl($id, $matches['serveur'][$index] ?? '', $matches['instance'][$index] ?? '', $peertubeSource);
                $title = $this->videoTitle($url);
                $this->importToPeertube($peertube, $url, $title);
                $imported[] = $title;
            }
        }

        return $imported;
    }

    /**
     * @param array<string, mixed> $remoteEntry
     *
     * @return array<string, mixed>
     */
    private function localValues(array $remoteEntry, string $formId, string $kind): array
    {
        $data = array_diff_key($remoteEntry, array_flip(self::SYSTEM_KEYS));
        if ($kind !== 'activity') {
            $linkedProperty = $kind === 'course' ? $this->courseFields->modulesProperty() : $this->courseFields->activitiesProperty();
            foreach (array_keys($data) as $key) {
                if (str_starts_with($key, 'checkboxfiche')) {
                    unset($data[$key]);
                }
            }
            $data[$linkedProperty] = implode(',', $this->linkedTags($remoteEntry, $kind === 'course' ? 'modules' : 'activities'));
        }
        foreach ($this->formManager->getOne($formId)['prepared'] ?? [] as $field) {
            $property = (string)$field->getPropertyName();
            if ($property === '' || array_key_exists($property, $data) || $field instanceof CheckboxEntryField) {
                continue;
            }
            foreach ($remoteEntry as $key => $value) {
                if ($key !== $property && str_ends_with($key, $property)) {
                    $data[$property] = $value;
                    break;
                }
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return list<string>
     */
    private function textFields(array $entry): array
    {
        $formId = (string)($entry['form_id'] ?? $entry['id_typeannonce'] ?? '');
        $keys = [];
        foreach ($this->formManager->getOne($formId)['prepared'] ?? [] as $field) {
            if ($field instanceof TextareaField && isset($entry[(string)$field->getPropertyName()])) {
                $keys[] = (string)$field->getPropertyName();
            }
        }
        if ($keys === []) {
            foreach (['bf_contenu', 'bf_description'] as $key) {
                if (isset($entry[$key])) {
                    $keys[] = $key;
                }
            }
        }

        return $keys;
    }

    private function uploadRoot(): string
    {
        $config = $this->attachedFilePaths->config();

        return (string)($config['upload_path'] ?? 'files');
    }

    private function download(string $from, string $to, bool $overwrite): string
    {
        if ($this->storage->exists($to) && !$overwrite) {
            return _t('LMS_FILE') . ' ' . $to . ' ' . _t('LMS_FILE_NO_OVERWRITE') . '.';
        }
        $contents = @file_get_contents($from);
        if ($contents === false) {
            throw new \Exception(_t('LMS_ERROR_DOWNLOADING') . ' ' . $from);
        }
        $this->storage->write($to, $contents);

        return $to;
    }

    private function downloadAttached(string $from, string $tag, string $updatedAt, string $filename, bool $overwrite): string
    {
        $previousTag = $this->pageContext->getTag();
        $previousPage = $this->pageContext->getPage();
        $this->pageContext->setTag($tag);
        $this->pageContext->setPage(['tag' => $tag, 'time' => $updatedAt ?: date('Y-m-d H:i:s')]);
        try {
            $to = $this->attachedFilePaths->fullFilename($filename, true);
        } finally {
            $this->pageContext->setTag($previousTag);
            $this->pageContext->setPage($previousPage);
        }

        return $to === '' ? '' : $this->download($from, $to, $overwrite);
    }

    /** @return array{url: string, user: string, password: string, channel: string}|null */
    private function peertubeConfig(): ?array
    {
        $values = [];
        foreach (['url', 'user', 'password', 'channel'] as $key) {
            $value = $this->params->has('peertube_' . $key) ? $this->params->get('peertube_' . $key) : '';
            if (!is_string($value) || $value === '') {
                return null;
            }
            $values[$key] = $value;
        }

        return $values;
    }

    private function videoUrl(string $id, string $server, string $instance, string $peertubeSource): string
    {
        $server = $server !== '' ? $server : (strlen($id) === 11 ? 'youtube' : (ctype_digit($id) ? 'vimeo' : 'peertube'));
        if ($server === 'youtube') {
            return 'https://youtu.be/' . $id;
        }
        if ($server === 'vimeo') {
            return 'https://vimeo.com/' . $id;
        }
        $config = $this->params->has('attach-video-config') ? $this->params->get('attach-video-config') : [];
        $base = $instance !== '' ? $instance : ($peertubeSource !== '' ? $peertubeSource : (string)(is_array($config) ? ($config['default_peertube_instance'] ?? '') : ''));

        return rtrim($base, '/') . '/videos/watch/' . $id;
    }

    private function videoTitle(string $url): string
    {
        $isPeertube = str_contains($url, '/videos/watch/');
        $data = json_decode((string)@file_get_contents($isPeertube ? str_replace('videos/watch', 'api/v1/videos', $url) : 'https://noembed.com/embed?url=' . rawurlencode($url)), true);

        return (string)(is_array($data) ? ($data[$isPeertube ? 'name' : 'title'] ?? $url) : $url);
    }

    /** @param array{url: string, user: string, password: string, channel: string} $peertube */
    private function importToPeertube(array $peertube, string $url, string $title): void
    {
        if ($this->peertubeToken === null) {
            $client = json_decode((string)@file_get_contents($peertube['url'] . '/api/v1/oauth-clients/local'), true);
            if (!is_array($client) || empty($client['client_id']) || empty($client['client_secret'])) {
                throw new \Exception(_t('LMS_ERROR_NO_CREDENTIALS') . ': ' . $peertube['url']);
            }
            $token = json_decode((string)@file_get_contents($peertube['url'] . '/api/v1/users/token', false, $this->postContext([
                'client_id' => $client['client_id'],
                'client_secret' => $client['client_secret'],
                'grant_type' => 'password',
                'response_type' => 'code',
                'username' => $peertube['user'],
                'password' => $peertube['password'],
            ])), true);
            if (!is_array($token) || empty($token['access_token'])) {
                throw new \Exception(_t('LMS_ERROR_NO_PEERTUBE_TOKEN'));
            }
            $this->peertubeToken = (string)$token['access_token'];
        }
        $channel = json_decode((string)@file_get_contents($peertube['url'] . '/api/v1/video-channels/' . rawurlencode($peertube['channel'])), true);
        @file_get_contents($peertube['url'] . '/api/v1/videos/imports', false, $this->postContext(
            ['channelId' => is_array($channel) ? ($channel['id'] ?? '') : '', 'name' => $title, 'targetUrl' => $url],
            'Authorization: Bearer ' . $this->peertubeToken . "\r\n"
        ));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return resource
     */
    private function postContext(array $data, string $extraHeaders = '')
    {
        return stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-type: application/x-www-form-urlencoded\r\n" . $extraHeaders,
            'content' => http_build_query($data),
        ]]);
    }
}
