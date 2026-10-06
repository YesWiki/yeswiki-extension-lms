<?php

namespace YesWiki\Lms\Entity;

/** The answer to "may this learner go on to the next activity?", with the reasons when not. */
class ConditionsState implements \JsonSerializable
{
    private bool $conditionsMet = true;
    private bool $errorStatus = false;
    private bool $reactionsNeeded = false;
    /** @var list<string> */
    private array $messages = [];
    private ?string $url = null;

    public function getConditionsMet(): bool
    {
        return $this->conditionsMet;
    }

    public function getErrorStatus(): bool
    {
        return $this->errorStatus;
    }

    public function getReactionsNeeded(): bool
    {
        return $this->reactionsNeeded;
    }

    public function setError(): void
    {
        $this->errorStatus = true;
        $this->conditionsMet = false;
    }

    public function setReactionsNeeded(): void
    {
        $this->reactionsNeeded = true;
    }

    public function setNotOk(): void
    {
        $this->conditionsMet = false;
    }

    public function setURL(string $url): void
    {
        $this->url = $url;
    }

    public function addMessage(string $message): void
    {
        $this->messages[] = $message;
    }

    /** @return list<string> */
    public function getMessages(): array
    {
        return $this->messages;
    }

    public function getURL(): ?string
    {
        return $this->url;
    }

    public function getFormattedMessages(): string
    {
        if ($this->messages === []) {
            return '';
        }

        return "<ul>\n" . implode('', array_map(fn ($message) => '  <li>' . $message . "</li>\n", $this->messages)) . '</ul>';
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'conditionsMet' => $this->conditionsMet,
            'errorStatus' => $this->errorStatus,
            'reactionsNeeded' => $this->reactionsNeeded,
        ]
            + ($this->url !== null ? ['url' => $this->url] : [])
            + [
                'messages' => $this->messages,
                'formattedMessages' => $this->getFormattedMessages(),
            ];
    }
}
