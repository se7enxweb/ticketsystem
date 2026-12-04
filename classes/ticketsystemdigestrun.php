<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Digest runs: sends the queued digest items of every user whose delivery time has come.
 *
 * One run at a time (a lock file). Items are claimed before the mail goes out, marked sent afterwards and never sent
 * again; a run that died between the send and the mark is repeated once the claim has timed out (at least once).
 * A failed send is retried up to DigestAttempts times, then the items are given up (result "failed").
 */
class ticketsystemDigestRun
{
    /** @var ticketsystemSettings */
    protected $settings;
    /** @var ticketsystemMailer */
    protected $mailer;

    public function __construct( ?ticketsystemSettings $settings = null, ?ticketsystemMailer $mailer = null )
    {
        $this->settings = $settings ?: ticketsystemSettings::instance();
        $this->mailer = $mailer ?: new ticketsystemMailer( $this->settings );
    }

    /**
     * @param int|null $now unix time, default the current time
     * @param bool $dryRun change nothing (no lock, claim, mail, drop or purge); fills "due"
     * @return array locked, users (users mailed), digests (mails), items (items mailed), dropped, failed (failed
     *               mails), purged, due (dry run: user id => number of items that would be mailed)
     */
    public function run( $now = null, $dryRun = false )
    {
        $out = array( 'locked' => false, 'users' => 0, 'digests' => 0, 'items' => 0, 'dropped' => 0, 'failed' => 0, 'purged' => 0, 'due' => array() );
        $lock = $dryRun ? true : static::lock();
        if ( $lock === false || $lock === null )
        {
            // busy, or no lock file could be opened: either way nothing runs unlocked
            if ( $lock === null )
                eZLog::write( 'digest run skipped: the lock file cannot be opened', 'ticketsystem.log' );
            $out['locked'] = true;
            return $out;
        }
        try
        {
            $now = $now === null ? time() : (int)$now;
            $s = $this->settings;
            $timeout = (int)$s->value( 'NotificationSettings', 'DigestClaimTimeout', 3600 );
            $attempts = max( 1, (int)$s->value( 'NotificationSettings', 'DigestAttempts', 3 ) );
            $max = max( 1, (int)$s->value( 'NotificationSettings', 'DigestMaxItems', 200 ) );
            $hour = (int)$s->value( 'NotificationSettings', 'DigestHour', 7 );
            $tz = $this->timezone();
            $notify = new ticketsystemNotify( $s );

            $byUser = array();
            $exhausted = array();
            foreach ( ticketsystemDigest::fetchBy( array( 'sent' => 0, 'result' => '' ), array( 'created' => 'asc', 'id' => 'asc' ) ) as $item )
            {
                if ( (int)$item->attribute( 'attempts' ) >= $attempts )
                {
                    // the limit was lowered after the item had tried: it must not wait for ever
                    $exhausted[] = $item;
                    continue;
                }
                $claimed = (int)$item->attribute( 'claimed' );
                if ( ( $claimed === 0 || $claimed < $now - $timeout ) && (int)$item->attribute( 'attempts' ) < $attempts )
                    $byUser[(int)$item->attribute( 'user_id' )][] = $item;
            }

            if ( !$dryRun )
                foreach ( $exhausted as $item )
                {
                    $item->setAttribute( 'sent', $now );
                    $item->setAttribute( 'result', 'failed' );
                    $item->store();
                }

            foreach ( $byUser as $userId => $items )
            {
                $user = eZUser::fetch( $userId );
                $pref = $user instanceof eZUser && $user->isEnabled() ? $notify->forUser( $user ) : null;
                if ( $pref === null || $pref['scope'] === 'none' )
                {
                    $out['dropped'] += $this->drop( $items, $now, $dryRun );
                    continue;
                }
                $cutoff = self::cutoff( $pref['delivery'], $now, $hour, $tz );
                $due = array();
                foreach ( $items as $item )
                    if ( (int)$item->attribute( 'created' ) < $cutoff && count( $due ) < $max )
                        $due[] = $item;
                if ( !$due )
                    continue;

                $access = new ticketsystemAccess( $user );
                $keep = array();
                $gone = array();
                foreach ( $due as $item )
                    if ( $this->stillValid( $item, $access ) )
                        $keep[] = $item;
                    else
                        $gone[] = $item;
                $out['dropped'] += $this->drop( $gone, $now, $dryRun );
                if ( !$keep )
                    continue;
                if ( $dryRun )
                {
                    $out['due'][$userId] = count( $keep );
                    continue;
                }

                $key = bin2hex( random_bytes( 8 ) );
                foreach ( $keep as $item )
                {
                    // the attempt counts at the claim, so a run that dies before it records a result still uses one up
                    $item->setAttribute( 'claimed', $now );
                    $item->setAttribute( 'run_key', $key );
                    $item->setAttribute( 'attempts', (int)$item->attribute( 'attempts' ) + 1 );
                    $item->store();
                }
                try
                {
                    $r = $this->mailer->sendDigest( $user, $this->tickets( $keep, $tz ) );
                    $ok = (int)$r['sent'] + (int)$r['captured'] > 0 && (int)$r['failed'] === 0;
                }
                catch ( \Throwable $e )
                {
                    $ok = false;
                }
                foreach ( $keep as $item )
                {
                    if ( $ok )
                    {
                        $item->setAttribute( 'sent', $now );
                        $item->setAttribute( 'result', 'sent' );
                    }
                    else
                    {
                        $item->setAttribute( 'claimed', 0 );
                        if ( (int)$item->attribute( 'attempts' ) >= $attempts )
                        {
                            $item->setAttribute( 'sent', $now );
                            $item->setAttribute( 'result', 'failed' );
                        }
                    }
                    $item->store();
                }
                if ( $ok )
                {
                    $out['users']++;
                    $out['digests']++;
                    $out['items'] += count( $keep );
                }
                else
                    $out['failed']++;
            }

            if ( !$dryRun )
            {
                $days = max( 0, (int)$s->value( 'NotificationSettings', 'DigestKeepDays', 14 ) );
                $limit = $now - $days * 86400 - 1;
                if ( $limit >= 1 )
                    foreach ( ticketsystemDigest::fetchBy( array( 'sent' => array( 'range', array( 1, $limit ) ) ) ) as $row )
                    {
                        $row->remove();
                        $out['purged']++;
                    }
                // counts only: an address never goes to the log
                eZLog::write( sprintf( 'digest run: users %d, digests %d, items %d, dropped %d, failed %d, purged %d',
                    $out['users'], $out['digests'], $out['items'], $out['dropped'], $out['failed'], $out['purged'] ), 'ticketsystem.log' );
            }
        }
        finally
        {
            if ( is_resource( $lock ) )
            {
                flock( $lock, LOCK_UN );
                fclose( $lock );
            }
        }
        return $out;
    }

    /** One run at a time (a lock file in the cache directory); a handle, false when another run holds it, null when the file cannot be opened. */
    protected static function lock()
    {
        $dir = class_exists( 'eZSys' ) ? eZSys::cacheDirectory() : sys_get_temp_dir();
        if ( !is_dir( $dir ) )
            $dir = sys_get_temp_dir();
        $h = @fopen( rtrim( $dir, '/' ) . '/ticketsystem-digest.lock', 'c' );
        if ( !$h )
            return null;
        if ( !flock( $h, LOCK_EX | LOCK_NB ) )
        {
            fclose( $h );
            return false;
        }
        return $h;
    }

    /** The time zone of the daily hour and of the times in the mail: DigestTimezone, else the site's, else UTC. */
    protected function timezone()
    {
        foreach ( array( (string)$this->settings->value( 'NotificationSettings', 'DigestTimezone', '' ), date_default_timezone_get() ) as $name )
        {
            try
            {
                if ( $name !== '' )
                    return new DateTimeZone( $name );
            }
            catch ( \Exception $e )
            {
            }
        }
        return new DateTimeZone( 'UTC' );
    }

    /** Marks items as dropped (they stay until purged); nothing in a dry run. @return int number of items */
    protected function drop( array $items, $now, $dryRun )
    {
        if ( !$dryRun )
            foreach ( $items as $item )
            {
                $item->setAttribute( 'sent', $now );
                $item->setAttribute( 'result', 'dropped' );
                $item->store();
            }
        return count( $items );
    }

    /** Whether the ticket and (for a post) the post exist and the user may still read the ticket. */
    protected function stillValid( ticketsystemDigest $item, ticketsystemAccess $access )
    {
        $t = ticketsystemTicket::fetch( (int)$item->attribute( 'ticket_id' ) );
        if ( !$t || !$access->canRead( $t ) )
            return false;
        if ( $item->attribute( 'kind' ) === 'post' )
        {
            $posts = ticketsystemPostIndex::fetchBy( array( 'object_id' => (int)$item->attribute( 'post_id' ), 'ticket_id' => (int)$item->attribute( 'ticket_id' ) ) );
            return count( $posts ) > 0;
        }
        return true;
    }

    /**
     * The tickets of a digest for ticketsystemMailer::sendDigest(): ordered by the latest item, items oldest first.
     *
     * @param ticketsystemDigest[] $items oldest first
     * @return array[]
     */
    protected function tickets( array $items, DateTimeZone $tz )
    {
        $byTicket = array();
        $latest = array();
        foreach ( $items as $item )
        {
            $id = (int)$item->attribute( 'ticket_id' );
            $created = (int)$item->attribute( 'created' );
            $latest[$id] = max( isset( $latest[$id] ) ? $latest[$id] : 0, $created );
            $text = '';
            $author = '';
            if ( $item->attribute( 'kind' ) === 'post' )
            {
                $posts = ticketsystemPostIndex::fetchBy( array( 'object_id' => (int)$item->attribute( 'post_id' ) ) );
                if ( $posts )
                {
                    $text = (string)$posts[0]->attribute( 'body' );
                    $a = eZContentObject::fetch( (int)$posts[0]->attribute( 'author_id' ) );
                    $author = $a ? (string)$a->attribute( 'name' ) : 'Someone';
                }
            }
            $byTicket[$id][] = array( 'kind' => (string)$item->attribute( 'kind' ), 'author' => $author, 'text' => $text,
                'created' => ( new DateTimeImmutable( '@' . $created ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );
        }
        arsort( $latest );
        $set = $this->settings->statusSet();
        $out = array();
        foreach ( array_keys( $latest ) as $id )
        {
            $t = ticketsystemTicket::fetch( $id );
            $out[] = array( 'number' => (string)$t->attribute( 'number' ), 'subject' => (string)$t->attribute( 'subject' ),
                            'status' => $set->label( (string)$t->attribute( 'status' ) ), 'url' => $this->mailer->ticketUrl( $t ), 'items' => $byTicket[$id] );
        }
        return $out;
    }

    /**
     * Items created before the returned timestamp are due for a user with this delivery.
     * Computed on the wall clock of $tz so that the daily hour survives daylight-saving changes.
     *
     * @param string $delivery immediate, hourly or daily; anything else is treated as immediate
     * @param int $now unix time
     * @param int $hour hour of the day (0-23) of the daily digest
     * @return int unix time
     */
    public static function cutoff( $delivery, $now, $hour, DateTimeZone $tz )
    {
        $now = (int) $now;
        if ( $delivery !== 'hourly' && $delivery !== 'daily' )
            return $now + 1;

        $local = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
        if ( $delivery === 'hourly' )
            return $local->setTime( (int) $local->format( 'G' ), 0, 0 )->getTimestamp();

        $hour = max( 0, min( 23, (int) $hour ) );
        $cut = $local->setTime( $hour, 0, 0 );
        if ( $cut->getTimestamp() > $now )
            $cut = $local->modify( '-1 day' )->setTime( $hour, 0, 0 );
        return $cut->getTimestamp();
    }
}
