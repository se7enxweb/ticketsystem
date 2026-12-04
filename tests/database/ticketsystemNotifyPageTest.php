<?php
/**
 * The notification settings page: what it offers and what a POST stores.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemNotifyPageTest extends ticketsystemDatabaseTestCase
{
    public function testCustomerPageVarsHaveNoStaffOptions()
    {
        $user = $this->customer();
        $vars = ( new ticketsystemNotify() )->pageVars( $user );
        $this->assertFalse( $vars['is_staff'] );
        $this->assertFalse( $vars['custom'] );
        $this->assertSame( array( 'scope', 'delivery' ), array_keys( $vars['options'] ) );
        $this->assertSame( array( 'all', 'involved', 'none' ), array_keys( $vars['options']['scope'] ) );
        $this->assertSame( array( 'immediate', 'hourly', 'daily' ), array_keys( $vars['options']['delivery'] ) );
        $this->assertSame( 'all', $vars['pref']['scope'] );
        $this->assertSame( 'immediate', $vars['defaults']['delivery'] );
    }

    public function testStaffPageVarsHaveStaffOptions()
    {
        $vars = ( new ticketsystemNotify() )->pageVars( $this->staffUser() );
        $this->assertTrue( $vars['is_staff'] );
        $this->assertSame( array( 'scope', 'delivery', 'assignment', 'sla' ), array_keys( $vars['options'] ) );
        $this->assertSame( array( 'enabled', 'disabled' ), array_keys( $vars['options']['assignment'] ) );
        $this->assertSame( array( 'all', 'breaches' ), array_keys( $vars['options']['sla'] ) );
    }

    public function testSaveWithoutTokenStoresNothing()
    {
        $user = $this->staffUser();
        $notify = new ticketsystemNotify();
        $r = $notify->handle( $user, array( 'TicketNotifySave' => '1', 'TicketNotifyScope' => 'none' ), false );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( array( 'The form had expired. Nothing was saved; please send it again.' ), $r['errors'] );
        $this->assertFalse( $notify->forUser( $user )['custom'] );
        $this->assertSame( 'all', $notify->forUser( $user )['scope'] );
    }

    public function testNoButtonIsNeitherSavedNorFailed()
    {
        $r = ( new ticketsystemNotify() )->handle( $this->customer(), array( 'TicketNotifyScope' => 'none' ), true );
        $this->assertNull( $r['ok'] );
    }

    public function testSaveStoresTheChoice()
    {
        $user = $this->staffUser();
        $notify = new ticketsystemNotify();
        $r = $notify->handle( $user, array( 'TicketNotifySave' => '1', 'TicketNotifyScope' => 'involved', 'TicketNotifyDelivery' => 'daily',
                                            'TicketNotifyAssignment' => 'disabled', 'TicketNotifySla' => 'breaches' ), true );
        $this->assertTrue( $r['ok'] );
        $pref = $notify->forUser( $user );
        $this->assertTrue( $pref['custom'] );
        $this->assertSame( array( 'involved', 'daily', 'disabled', 'breaches' ), array( $pref['scope'], $pref['delivery'], $pref['assignment'], $pref['sla'] ) );
    }

    public function testResetButton()
    {
        $user = $this->staffUser();
        $notify = new ticketsystemNotify();
        $notify->handle( $user, array( 'TicketNotifySave' => '1', 'TicketNotifyScope' => 'none' ), true );
        $this->assertTrue( $notify->forUser( $user )['custom'] );
        $r = $notify->handle( $user, array( 'TicketNotifyReset' => '1' ), true );
        $this->assertTrue( $r['ok'] );
        $pref = $notify->forUser( $user );
        $this->assertFalse( $pref['custom'] );
        $this->assertSame( 'all', $pref['scope'] );
    }

    public function testCustomerPostingStaffFieldsChangesNothing()
    {
        $user = $this->customer();
        $notify = new ticketsystemNotify();
        $r = $notify->handle( $user, array( 'TicketNotifySave' => '1', 'TicketNotifyScope' => 'involved',
                                            'TicketNotifyAssignment' => 'disabled', 'TicketNotifySla' => 'breaches' ), true );
        $this->assertTrue( $r['ok'] );
        $pref = $notify->forUser( $user );
        $this->assertSame( 'involved', $pref['scope'] );
        $this->assertSame( 'enabled', $pref['assignment'] );
        $this->assertSame( 'all', $pref['sla'] );
    }
}
