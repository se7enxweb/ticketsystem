#!/usr/bin/env php
<?php
/**
 * Sends the notification digests that are due, or with --dry-run reports how many items are due per user
 * (doc/notifications.md). The cronjob part "ticketsystem" does this on its own; this is for a manual run.
 *
 *   php extension/ticketsystem/bin/php/digest.php -s <siteaccess> --dry-run
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

require 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'ticketsystem: send the notification digests that are due',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dry-run]', '',
    array( 'dry-run' => 'Report the items that are due per user id, send nothing and change no queue' ) );
$script->initialize();

$cli->output( 'ticketsystem digest on siteaccess ' . $script->usedSiteAccess() );
$dryRun = (bool)$options['dry-run'];
$r = ( new ticketsystemDigestRun() )->run( null, $dryRun );
if ( $r['locked'] )
{
    $cli->output( 'digest skipped, another run is busy' );
    $script->shutdown( 0 );
}
if ( $dryRun )
{
    $cli->output( sprintf( 'dry run: %d user(s) with items due', count( $r['due'] ) ) );
    foreach ( $r['due'] as $userId => $count )
        $cli->output( sprintf( 'user %d: %d item(s)', $userId, $count ) );
}
else
    $cli->output( sprintf( 'sent %d mail(s) with %d item(s) to %d user(s); %d dropped, %d failed',
                           $r['digests'], $r['items'], $r['users'], $r['dropped'], $r['failed'] ) );
$script->shutdown( 0 );
