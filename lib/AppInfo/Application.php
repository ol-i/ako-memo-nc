<?php

declare(strict_types=1);

namespace OCA\Akomemo\AppInfo;

use OCP\AppFramework\App;

/**
 * Ako Memo Nextcloud-App.
 *
 * OCC commands are registered via appinfo/info.xml.
 * No IBootstrap implementation is needed since there are no
 * boot logic or service registration is required.
 */
class Application extends App
{

    public const APP_ID = 'akomemo';

    public function __construct(array $urlParams = [])
    {
        parent::__construct(self::APP_ID, $urlParams);
    }
}
