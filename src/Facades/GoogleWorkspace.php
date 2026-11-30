<?php

namespace Koderia\GoogleWorkspace\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool isReady()
 * @method static \Google\Client getClient()
 * @method static \Koderia\GoogleWorkspace\GoogleWorkspace actingAs(string $email)
 * @method static \Koderia\GoogleWorkspace\Services\DirectoryService directory()
 * @method static \Koderia\GoogleWorkspace\Services\ClassroomService classroom()
 * @method static \Koderia\GoogleWorkspace\Services\CalendarService calendar()
 * @method static \Koderia\GoogleWorkspace\Services\DriveService drive()
 *
 * @see \Koderia\GoogleWorkspace\GoogleWorkspace
 */
class GoogleWorkspace extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'google-workspace';
    }
}
