<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller\Admin;

/**
 * The Sulu permission for the X-Commerce settings (Settings › User roles › X-Commerce).
 *
 * View opens the settings, Add runs the connection test, Edit saves and Delete disconnects.
 */
final class SecurityContext
{
    public const CONTEXT = 'sulu.settings.x_commerce';
}
