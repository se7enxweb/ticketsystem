<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Mail preferences of a user and the decision per mail: send at once, queue for a digest, or skip.
 * The decision functions are pure; the caller computes the facts (own post, required, involved).
 */
class ticketsystemNotify
{
    const SCOPES = array( 'all', 'involved', 'none' );
    const DELIVERIES = array( 'immediate', 'hourly', 'daily' );
    const ASSIGNMENT = array( 'enabled', 'disabled' );
    const SLA = array( 'all', 'breaches' );
    const DEFAULTS = array( 'scope' => 'all', 'delivery' => 'immediate', 'assignment' => 'enabled', 'sla' => 'all' );

    /** Preference key => column of ticketsystem_notify. */
    const COLUMNS = array( 'scope' => 'post_scope', 'delivery' => 'delivery', 'assignment' => 'assign_notice', 'sla' => 'sla_alerts' );

    /** @var ticketsystemSettings */
    protected $settings;

    public function __construct( ?ticketsystemSettings $settings = null )
    {
        $this->settings = $settings ?: ticketsystemSettings::instance();
    }

    /**
     * Whether users can choose; when not, everybody gets the built-in default.
     *
     * @return bool
     */
    public function enabled()
    {
        return $this->settings->value( 'NotificationSettings', 'Preferences', 'enabled' ) === 'enabled';
    }

    /**
     * The default of a user: the profile of the first of the user's roles listed in RoleProfiles[], else the
     * profile for staff or customers.
     *
     * @param eZUser $user
     * @return array
     */
    public function defaults( eZUser $user )
    {
        $names = array();
        foreach ( $user->roles() as $role )
            $names[] = (string)$role->attribute( 'name' );
        $map = $this->settings->value( 'NotificationSettings', 'RoleProfiles', array() );
        $name = self::roleProfile( is_array( $map ) ? $map : array(), $names, ( new ticketsystemAccess( $user ) )->isStaff(),
                                   (string)$this->settings->value( 'NotificationSettings', 'StaffProfile', 'staff' ),
                                   (string)$this->settings->value( 'NotificationSettings', 'CustomerProfile', 'customer' ) );
        return self::profile( $this->settings, $name );
    }

    /**
     * The preference in force for a user: the stored one (invalid values replaced by the default's), or the default.
     *
     * @param eZUser $user
     * @return array the four keys and custom (true when the user saved a choice)
     */
    public function forUser( eZUser $user )
    {
        if ( !$this->enabled() )
            return self::DEFAULTS + array( 'custom' => false );
        $default = $this->defaults( $user );
        $row = $this->row( $user );
        if ( !$row )
            return $default + array( 'custom' => false );
        $out = array();
        foreach ( self::COLUMNS as $key => $column )
        {
            $value = (string)$row->attribute( $column );
            $out[$key] = in_array( $value, self::allowed( $key ), true ) ? $value : $default[$key];
        }
        return $out + array( 'custom' => true );
    }

    /**
     * Stores the choice of a user. A missing key keeps the default's value; the options for assignment notices and
     * SLA alerts are only for staff and are ignored for everybody else.
     *
     * @param eZUser $user
     * @param array $input scope, delivery, assignment, sla
     * @param bool $isStaff
     * @return array ok, message, errors
     */
    public function save( eZUser $user, array $input, $isStaff )
    {
        $default = $this->defaults( $user );
        $new = array();
        foreach ( self::COLUMNS as $key => $column )
        {
            if ( !$isStaff && ( $key === 'assignment' || $key === 'sla' ) )
                $new[$key] = $default[$key];
            elseif ( !isset( $input[$key] ) || $input[$key] === '' )
                $new[$key] = $default[$key];
            elseif ( is_string( $input[$key] ) && in_array( $input[$key], self::allowed( $key ), true ) )
                $new[$key] = $input[$key];
            else
                return array( 'ok' => false, 'message' => 'Please choose one of the offered options.', 'errors' => array( 'Please choose one of the offered options.' ) );
        }
        $row = $this->row( $user ) ?: ticketsystemNotifyPref::make( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) );
        foreach ( self::COLUMNS as $key => $column )
            $row->setAttribute( $column, $new[$key] );
        $row->setAttribute( 'modified', time() );
        $row->store();
        return array( 'ok' => true, 'message' => 'Your notification settings are saved.', 'errors' => array() );
    }

    /**
     * Removes the stored choice: the user gets the default of the role again.
     *
     * @param eZUser $user
     * @return array ok, message, errors
     */
    public function reset( eZUser $user )
    {
        foreach ( ticketsystemNotifyPref::fetchBy( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) ) as $row )
            $row->remove();
        return array( 'ok' => true, 'message' => 'You get the mails of the default again.', 'errors' => array() );
    }

    /**
     * Handles the POST of the settings page: save or reset, only with a valid form token.
     *
     * @param eZUser $user
     * @param array $post the POST variables
     * @param bool $tokenValid whether the form token was valid
     * @return array ok (null when no button was posted), message, errors
     */
    public function handle( eZUser $user, array $post, $tokenValid )
    {
        $save = isset( $post['TicketNotifySave'] );
        $reset = isset( $post['TicketNotifyReset'] );
        if ( !$save && !$reset )
            return array( 'ok' => null, 'message' => '', 'errors' => array() );
        if ( !$tokenValid )
        {
            $m = 'The form had expired. Nothing was saved; please send it again.';
            return array( 'ok' => false, 'message' => $m, 'errors' => array( $m ) );
        }
        if ( $reset )
            return $this->reset( $user );
        $input = array();
        foreach ( array( 'scope' => 'TicketNotifyScope', 'delivery' => 'TicketNotifyDelivery', 'assignment' => 'TicketNotifyAssignment', 'sla' => 'TicketNotifySla' ) as $key => $field )
            if ( isset( $post[$field] ) )
                $input[$key] = $post[$field];
        return $this->save( $user, $input, ( new ticketsystemAccess( $user ) )->isStaff() );
    }

    /**
     * What the settings page shows.
     *
     * @param eZUser $user
     * @return array pref (four keys), custom, is_staff, options (key => value => label), defaults
     */
    public function pageVars( eZUser $user )
    {
        $pref = $this->forUser( $user );
        $isStaff = ( new ticketsystemAccess( $user ) )->isStaff();
        $options = array(
            'scope' => array( 'all' => 'All tickets I follow', 'involved' => 'Only tickets I am involved in', 'none' => 'No ticket mails' ),
            'delivery' => array( 'immediate' => 'Each mail at once', 'hourly' => 'A digest every hour', 'daily' => 'A digest once a day' ) );
        if ( $isStaff )
        {
            $options['assignment'] = array( 'enabled' => 'Tell me when a ticket is assigned to me', 'disabled' => 'Do not tell me' );
            $options['sla'] = array( 'all' => 'All SLA alerts', 'breaches' => 'Breaches only' );
        }
        $custom = $pref['custom'];
        unset( $pref['custom'] );
        return array( 'pref' => $pref, 'custom' => $custom, 'is_staff' => $isStaff, 'options' => $options, 'defaults' => $this->defaults( $user ) );
    }

    /**
     * Whether a user has to do with a ticket: opened it, is assigned to it or wrote a post in it.
     *
     * @param ticketsystemTicket $t
     * @param int $userId
     * @return bool
     */
    public function involved( ticketsystemTicket $t, $userId )
    {
        $userId = (int)$userId;
        if ( $userId <= 0 )
            return false;
        if ( (int)$t->attribute( 'opener_id' ) === $userId || (int)$t->attribute( 'assignee_id' ) === $userId )
            return true;
        return ticketsystemPostIndex::countBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'author_id' => $userId ) ) > 0;
    }

    /**
     * Puts a mail item into the digest of a user.
     *
     * @param int $userId
     * @param ticketsystemTicket $t
     * @param string $kind post or assignment
     * @param int $postId content object id of the post, 0 for none
     * @return bool true when a new item was stored, false when it exists already
     */
    public function queue( $userId, ticketsystemTicket $t, $kind, $postId )
    {
        $key = array( 'user_id' => (int)$userId, 'kind' => (string)$kind, 'ticket_id' => (int)$t->attribute( 'id' ), 'post_id' => (int)$postId );
        $old = ticketsystemDigest::fetchBy( $key, null, 0, 1 );
        if ( $old && (int)$old[0]->attribute( 'sent' ) === 0 )
            return false;
        try
        {
            if ( $old )
            {
                // the item was mailed (or given up) before: the same event again is a new item, so the row is reused
                // (one row per user, kind, ticket and post)
                $row = $old[0];
                foreach ( array( 'claimed' => 0, 'run_key' => '', 'attempts' => 0, 'sent' => 0, 'result' => '' ) as $k => $v )
                    $row->setAttribute( $k, $v );
                $row->setAttribute( 'created', time() );
                $row->store();
                return true;
            }
            ticketsystemDigest::make( $key + array( 'created' => time(), 'claimed' => 0, 'run_key' => '', 'attempts' => 0, 'sent' => 0, 'result' => '' ) )->store();
        }
        catch ( \Throwable $e )
        {
            // a concurrent run stored the same item first
            eZLog::write( sprintf( 'digest item of ticket %s (%s) not stored: %s', (string)$t->attribute( 'number' ), (string)$kind, get_class( $e ) ), 'ticketsystem.log' );
            return false;
        }
        return true;
    }

    /** @return ticketsystemNotifyPref|null */
    protected function row( eZUser $user )
    {
        $rows = ticketsystemNotifyPref::fetchBy( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) );
        return $rows ? $rows[0] : null;
    }

    protected static function allowed( $key )
    {
        $lists = array( 'scope' => self::SCOPES, 'delivery' => self::DELIVERIES, 'assignment' => self::ASSIGNMENT, 'sla' => self::SLA );
        return $lists[$key];
    }

    /**
     * The four keys, each missing or invalid value replaced by its default.
     *
     * @param array $pref
     * @return array
     */
    public static function clean( array $pref )
    {
        $lists = array( 'scope' => self::SCOPES, 'delivery' => self::DELIVERIES, 'assignment' => self::ASSIGNMENT, 'sla' => self::SLA );
        $out = array();
        foreach ( $lists as $key => $allowed )
            $out[$key] = isset( $pref[$key] ) && is_string( $pref[$key] ) && in_array( $pref[$key], $allowed, true ) ? $pref[$key] : self::DEFAULTS[$key];
        return $out;
    }

    /**
     * The preference of the settings block [NotificationProfile_<name>]; a missing block gives the defaults.
     *
     * @param ticketsystemSettings $s
     * @param string $name
     * @return array
     */
    public static function profile( ticketsystemSettings $s, $name )
    {
        $block = 'NotificationProfile_' . $name;
        return self::clean( array( 'scope' => $s->value( $block, 'Scope' ), 'delivery' => $s->value( $block, 'Delivery' ),
                                   'assignment' => $s->value( $block, 'Assignment' ), 'sla' => $s->value( $block, 'SLA' ) ) );
    }

    /**
     * The profile name of a user: the first role of the map (in its order) the user has, else by staff or customer.
     *
     * @param array $roleProfiles role name => profile name
     * @param array $roleNames roles of the user
     * @param bool $isStaff
     * @param string $staffProfile
     * @param string $customerProfile
     * @return string
     */
    public static function roleProfile( array $roleProfiles, array $roleNames, $isStaff, $staffProfile, $customerProfile )
    {
        foreach ( $roleProfiles as $role => $profile )
            if ( in_array( (string) $role, $roleNames, true ) )
                return (string) $profile;
        return $isStaff ? $staffProfile : $customerProfile;
    }

    /**
     * What to do with a post for one recipient.
     *
     * @param array $pref clean preference
     * @param array $facts own (recipient wrote the post), required (never filtered), involved
     * @return string send, digest or skip
     */
    public static function decidePost( array $pref, array $facts )
    {
        $pref = self::clean( $pref );
        if ( !empty( $facts['required'] ) )
            return 'send';
        if ( $pref['scope'] === 'none' )
            return 'skip';
        if ( $pref['scope'] === 'involved' && empty( $facts['involved'] ) )
            return 'skip';
        if ( !empty( $facts['own'] ) )
            return $pref['delivery'] === 'immediate' ? 'send' : 'skip';
        return $pref['delivery'] === 'immediate' ? 'send' : 'digest';
    }

    /**
     * What to do with an assignment notice or an SLA alert for one staff recipient; an alert is never queued.
     *
     * @param array $pref clean preference
     * @param string $event assignment or sla
     * @param int $level SLA level reached (ticketsystemSla::WARNED, BREACHED)
     * @param bool $manual escalation raised by hand
     * @return string send, digest or skip
     */
    public static function decideStaff( array $pref, $event, $level = 0, $manual = false )
    {
        $pref = self::clean( $pref );
        if ( $event === 'assignment' )
        {
            if ( $pref['assignment'] === 'disabled' )
                return 'skip';
            return $pref['delivery'] === 'immediate' ? 'send' : 'digest';
        }
        if ( $manual || $level >= ticketsystemSla::BREACHED )
            return 'send';
        return $pref['sla'] === 'breaches' ? 'skip' : 'send';
    }

    /**
     * The staff user ids that get an alert: each one's preference decides (see decideStaff()). Unknown users stay, so
     * a missing account is left to the mailer.
     *
     * @param int[] $userIds
     * @param string $event assignment or sla
     * @param int $level SLA level reached
     * @param bool $manual escalation raised by hand
     * @return int[]
     */
    public static function filterStaff( array $userIds, $event, $level = 0, $manual = false )
    {
        if ( $manual || $level >= ticketsystemSla::BREACHED )
            return array_values( $userIds );
        $notify = new self();
        $out = array();
        foreach ( $userIds as $id )
        {
            $user = eZUser::fetch( (int)$id );
            if ( !$user instanceof eZUser || self::decideStaff( $notify->forUser( $user ), $event, $level, $manual ) === 'send' )
                $out[] = $id;
        }
        return $out;
    }
}
