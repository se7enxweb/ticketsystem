<?php
/**
 * Cronjob part "ticketsystem" (settings/cronjob.ini.append.php): sends the notification digests that are due
 * (doc/notifications.md). Hourly digests go out after the hour, daily ones at [NotificationSettings] DigestHour.
 * Run it every 5 minutes, on one host.
 *
 *   php runcronjobs.php -s <siteaccess> ticketsystem
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZCLI $cli */
$r = ( new ticketsystemDigestRun() )->run( null, false );
if ( !$isQuiet )
{
    if ( $r['locked'] )
        $cli->output( 'ticketsystem: digest skipped, another run is busy' );
    else
        $cli->output( sprintf( 'ticketsystem: digest sent %d mail(s) with %d item(s) to %d user(s); %d dropped, %d failed',
                               $r['digests'], $r['items'], $r['users'], $r['dropped'], $r['failed'] ) );
}
