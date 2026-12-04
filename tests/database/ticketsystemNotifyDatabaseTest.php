<?php
/**
 * The tables of the notification preferences, the digest and the unsubscribed CC addresses.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemNotifyDatabaseTest extends ticketsystemDatabaseTestCase
{
    const NEW_TABLES = array( 'ticketsystem_notify', 'ticketsystem_digest', 'ticketsystem_cc_refusal' );

    public function testInstallerCreatesTheNotificationTables()
    {
        $have = ticketsystemSchema::existingTables( eZDB::instance() );
        foreach ( self::NEW_TABLES as $table )
            $this->assertContains( $table, $have );

        $installer = new ticketsystemInstaller( true );
        $installer->tables();
        $text = implode( "\n", $installer->lines );
        foreach ( self::NEW_TABLES as $table )
        {
            $this->assertStringContainsString( "table $table exists", $text );
            $this->assertStringNotContainsString( "create table $table", $text );
        }

        $row = ticketsystemNotifyPref::make( array( 'user_id' => 14, 'post_scope' => 'involved', 'delivery' => 'daily',
                                                    'assign_notice' => 'disabled', 'sla_alerts' => 'breaches', 'modified' => 5 ) );
        $row->store();
        $back = ticketsystemNotifyPref::fetchBy( array( 'user_id' => 14 ) );
        $this->assertCount( 1, $back );
        $this->assertSame( 'daily', $back[0]->attribute( 'delivery' ) );
        $this->assertSame( 'breaches', $back[0]->attribute( 'sla_alerts' ) );

        $threw = false;
        try
        {
            ticketsystemNotifyPref::make( array( 'user_id' => 14, 'post_scope' => 'all' ) )->store();
        }
        catch ( \Throwable $e )
        {
            $threw = true;
        }
        $count = ticketsystemNotifyPref::fetchBy( array( 'user_id' => 14 ) );
        $this->assertTrue( $threw || count( $count ) === 1, 'a second row for one user is refused' );
        $this->assertCount( 1, $count );
    }

    public function testDigestAndRefusalRowsRoundTripAndAreUnique()
    {
        ticketsystemDigest::make( array( 'user_id' => 3, 'ticket_id' => 9, 'kind' => 'post', 'post_id' => 77, 'created' => 10 ) )->store();
        $rows = ticketsystemDigest::fetchBy( array( 'user_id' => 3 ) );
        $this->assertCount( 1, $rows );
        $this->assertSame( 0, (int)$rows[0]->attribute( 'sent' ) );
        $this->assertSame( '', $rows[0]->attribute( 'run_key' ) );
        try
        {
            ticketsystemDigest::make( array( 'user_id' => 3, 'ticket_id' => 9, 'kind' => 'post', 'post_id' => 77, 'created' => 11 ) )->store();
        }
        catch ( \Throwable $e )
        {
        }
        $this->assertCount( 1, ticketsystemDigest::fetchBy( array( 'user_id' => 3 ) ) );

        $hash = hash( 'sha256', 'someone@example.org' );
        ticketsystemCcRefusal::make( array( 'ticket_id' => 9, 'email_hash' => $hash, 'created' => 10 ) )->store();
        try
        {
            ticketsystemCcRefusal::make( array( 'ticket_id' => 9, 'email_hash' => $hash, 'created' => 11 ) )->store();
        }
        catch ( \Throwable $e )
        {
        }
        $this->assertCount( 1, ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => 9 ) ) );
    }

    private function notify( array $values = array() ): ticketsystemNotify
    {
        return new ticketsystemNotify( new ticketsystemSettings( $values + array( 'NotificationSettings' => array(
            'Preferences' => 'enabled', 'StaffProfile' => 'staff', 'CustomerProfile' => 'customer' ) ) ) );
    }

    public function testNothingConfiguredGivesBuiltInDefault()
    {
        $pref = $this->notify()->forUser( $this->customer() );
        $this->assertSame( ticketsystemNotify::DEFAULTS + array( 'custom' => false ), $pref );
    }

    public function testRoleWithItsOwnDefault()
    {
        $n = $this->notify( array(
            'NotificationSettings' => array( 'Preferences' => 'enabled', 'StaffProfile' => 'staff', 'CustomerProfile' => 'customer',
                                             'RoleProfiles' => array( ticketsystemInstaller::STAFF_ROLE => 'lead' ) ),
            'NotificationProfile_lead' => array( 'Scope' => 'involved', 'Delivery' => 'daily' ) ) );
        $staff = $this->staffUser();
        $pref = $n->forUser( $staff );
        $this->assertSame( 'involved', $pref['scope'] );
        $this->assertSame( 'daily', $pref['delivery'] );
        $this->assertSame( 'enabled', $pref['assignment'] );
        $this->assertFalse( $pref['custom'] );
        $this->assertSame( 'all', $n->forUser( $this->customer() )['scope'] );
    }

    public function testSaveAndResetBackToDefault()
    {
        $user = $this->staffUser();
        $n = $this->notify();
        $r = $n->save( $user, array( 'scope' => 'none', 'delivery' => 'daily', 'assignment' => 'disabled', 'sla' => 'breaches' ), true );
        $this->assertTrue( $r['ok'] );
        $pref = $n->forUser( $user );
        $this->assertSame( array( 'none', 'daily', 'disabled', 'breaches', true ),
                           array( $pref['scope'], $pref['delivery'], $pref['assignment'], $pref['sla'], $pref['custom'] ) );
        $n->save( $user, array( 'scope' => 'involved', 'delivery' => 'hourly', 'assignment' => 'enabled', 'sla' => 'all' ), true );
        $this->assertCount( 1, ticketsystemNotifyPref::fetchBy( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) ) );

        $r = $n->reset( $user );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'You get the mails of the default again.', $r['message'] );
        $this->assertFalse( $n->forUser( $user )['custom'] );

        $changed = $this->notify( array( 'NotificationProfile_staff' => array( 'Scope' => 'involved' ) ) );
        $this->assertSame( 'involved', $changed->forUser( $user )['scope'] );
    }

    public function testInvalidValueRefused()
    {
        $user = $this->customer();
        $r = $this->notify()->save( $user, array( 'scope' => 'weekly', 'delivery' => 'immediate' ), false );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'Please choose one of the offered options.', $r['message'] );
        $this->assertCount( 0, ticketsystemNotifyPref::fetchBy( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    public function testInvalidStoredValueFallsBackToDefault()
    {
        $user = $this->customer();
        ticketsystemNotifyPref::make( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ), 'post_scope' => 'weekly',
                                             'delivery' => 'daily', 'assign_notice' => 'enabled', 'sla_alerts' => 'all' ) )->store();
        $pref = $this->notify()->forUser( $user );
        $this->assertSame( 'all', $pref['scope'] );
        $this->assertSame( 'daily', $pref['delivery'] );
        $this->assertTrue( $pref['custom'] );
    }

    public function testCustomerCannotStoreStaffOptions()
    {
        $user = $this->customer();
        $n = $this->notify();
        $r = $n->save( $user, array( 'scope' => 'involved', 'delivery' => 'daily', 'assignment' => 'disabled', 'sla' => 'breaches' ), false );
        $this->assertTrue( $r['ok'] );
        $pref = $n->forUser( $user );
        $this->assertSame( 'involved', $pref['scope'] );
        $this->assertSame( 'enabled', $pref['assignment'] );
        $this->assertSame( 'all', $pref['sla'] );
    }

    public function testInvolvedByOpeningAssignmentAndPosting()
    {
        $opener = $this->customer( 'o' );
        $other = $this->customer( 'x' );
        $helper = $this->staffUser( 'h' );
        $ticket = $this->openTicket( $opener );
        $n = $this->notify();
        $oid = (int)$opener->attribute( 'contentobject_id' );
        $xid = (int)$other->attribute( 'contentobject_id' );
        $hid = (int)$helper->attribute( 'contentobject_id' );

        $this->assertTrue( $n->involved( $ticket, $oid ) );
        $this->assertFalse( $n->involved( $ticket, $xid ) );
        $this->assertFalse( $n->involved( $ticket, $hid ) );

        $ticket->setAttribute( 'assignee_id', $hid );
        $this->assertTrue( $n->involved( $ticket, $hid ) );

        ticketsystemPostIndex::make( array( 'ticket_id' => (int)$ticket->attribute( 'id' ), 'object_id' => 987654, 'author_id' => $xid ) )->store();
        $this->assertTrue( $n->involved( $ticket, $xid ) );
    }

    public function testPreferencesDisabledUsesBuiltIn()
    {
        $user = $this->staffUser();
        $this->notify()->save( $user, array( 'scope' => 'none', 'delivery' => 'daily' ), true );
        $off = $this->notify( array( 'NotificationSettings' => array( 'Preferences' => 'disabled' ),
                                     'NotificationProfile_staff' => array( 'Scope' => 'involved' ) ) );
        $this->assertFalse( $off->enabled() );
        $this->assertSame( ticketsystemNotify::DEFAULTS + array( 'custom' => false ), $off->forUser( $user ) );
    }
}
