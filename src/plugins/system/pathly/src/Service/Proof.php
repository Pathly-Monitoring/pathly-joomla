<?php

/**
 * @package     Pathly
 * @subpackage  plg_system_pathly
 * @copyright   (C) 2026 Pathly
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

namespace Pathly\Plugin\System\Pathly\Service;

use Pathly\Plugin\System\Pathly\Api\ApiException;
use Pathly\Plugin\System\Pathly\Api\Client;

\defined('_JEXEC') or die;

/**
 * Proof of ownership in one click: a meta tag in the head of the pages.
 *
 * When the administrator saves the key, Pathly gives a verification tag. The
 * plugin prints it in the head: no file to upload, no DNS record to change.
 */
final class Proof
{
    /** Name of the tag when Pathly does not give one. */
    public const DEFAULT_NAME = 'pathly-verification';

    /** Retry a missing tag at most once an hour. */
    public const RETRY_SEC = 3600;

    /** @var Platform */
    private $platform;

    /** @var Client */
    private $client;

    public function __construct(Platform $platform, Client $client)
    {
        $this->platform = $platform;
        $this->client   = $client;
    }

    /**
     * Keeps only a harmless tag: letters, digits, dash and underscore.
     *
     * @param mixed $answer Answer of `GET /v1/sites/{site}/ownership-proof`.
     *
     * @return array{name: string, content: string}|null
     */
    public static function sanitize($answer): ?array
    {
        if (!\is_array($answer)) {
            return null;
        }
        // Real answer of the API: `metaValue` (the token) and `metaTag` (the whole tag). `content` and `name` are old shapes.
        $content = $answer['metaValue'] ?? ($answer['content'] ?? null);
        if (!\is_string($content)) {
            return null;
        }
        $name = self::DEFAULT_NAME;
        if (isset($answer['metaTag']) && \is_string($answer['metaTag']) && preg_match('/name="([^"]*)"/', $answer['metaTag'], $found) === 1) {
            $name = $found[1];
        } elseif (isset($answer['name']) && \is_string($answer['name'])) {
            $name = $answer['name'];
        }
        if (
            preg_match('/^[A-Za-z0-9_\-]{16,128}$/', $content) !== 1
            || preg_match('/^[a-z0-9\-]{3,64}$/', $name) !== 1
        ) {
            return null;
        }

        return ['name' => $name, 'content' => $content];
    }

    /** Asks Pathly for the tag and keeps it. A route not deployed yet (404) leaves no tag. */
    public function sync(): bool
    {
        $tag  = null;
        $host = $this->platform->siteHost();
        if ($host !== '') {
            try {
                $tag = self::sanitize($this->client->ownershipProof($host));
            } catch (ApiException $e) {
                $tag = null;
            }
        }
        $state                   = $this->platform->state();
        $state['proof']          = $tag;
        $state['proof_attempt']  = $this->platform->now();
        $this->platform->saveState($state);

        return $tag !== null;
    }

    /** The tag kept, only on a connected site. */
    public function tag(): ?array
    {
        if ($this->platform->settings()['api_key'] === '') {
            return null;
        }

        return self::sanitize($this->platform->state()['proof'] ?? null);
    }

    /** Prints the tag in the head of a page of the public site. */
    public function apply(): bool
    {
        if (!$this->platform->isSite()) {
            return false;
        }
        $tag = $this->tag();
        if ($tag === null) {
            return false;
        }
        $this->platform->addHeadMeta($tag['name'], $tag['content']);

        return true;
    }
}
