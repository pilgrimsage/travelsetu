<?php

namespace App\Services\Messaging;

use App\Models\Integration;

/**
 * A channel that only names the files a traveller sends. We have to go and get
 * them, soon, because the links stop working.
 */
interface FetchesFiles
{
    /**
     * Save one file to $target, a path on this server.
     *
     * @param  array{id?: string, url?: string}  $source  as it came in the event
     *
     * @throws SendFailed
     */
    public function fetch(array $source, Integration $integration, string $target): void;
}
