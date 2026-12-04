<?php
/**
 * Base of the tests that need a database: every test class runs on a throwaway database (ezpDatabaseTestCase). The
 * installer of the package creates its tables, classes and roles once per database, and a folder for the tickets is
 * published once per database. Nothing here touches the database of a site.
 *
 * Run (from the root of an Exponential installation, with an account that may create and drop `exp\_test\_%`):
 *   EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... vendor/bin/phpunit --no-coverage --group database extension/ticketsystem/tests/database/
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

abstract class ticketsystemDatabaseTestCase extends ezpDatabaseTestCase
{
    const ADMIN_ID = 14;

    /** @var int the folder the tickets go below (Placement=node) */
    protected $ticketNodeId = 0;

    /** @var bool[] databases the installer ran on, by database name */
    private static $installed = array();
    /** @var int[] node id of the ticket folder, by database name */
    private static $folders = array();
    /** @var array old INI values, "block\0name" => array( had, value ) */
    private $savedIni = array();
    /** @var bool whether this test loaded the extension */
    private $loadedExtension = false;
    /** @var eZUser|null the user before the test */
    private $previousUser;
    /** @var int */
    private static $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if ( !class_exists( 'ticketsystemInstaller' ) )
            self::fail( 'ticketsystemInstaller is not autoloadable: run php bin/php/ezpgenerateautoloads.php -e' );
        $this->loadedExtension = ezpExtensionHelper::load( 'ticketsystem' );
        $this->previousUser = eZUser::currentUser();
        $this->actAs( $this->admin() );

        $name = eZDB::instance()->DB;
        if ( empty( self::$installed[$name] ) )
        {
            $installer = new ticketsystemInstaller( false );
            $installer->tables();
            $installer->classes();
            $installer->roles( array(), '', '' );
            $this->assertTrue( $installer->ok, "installer failed:\n" . implode( "\n", $installer->lines ) );
            self::$installed[$name] = true;
        }
        if ( empty( self::$folders[$name] ) )
        {
            $folder = new ezpObject( 'folder', 2, self::ADMIN_ID );
            $folder->name = 'Tickets';
            $folder->publish();
            self::$folders[$name] = (int)$folder->mainNode->node_id;
        }
        $this->ticketNodeId = self::$folders[$name];

        $this->setIni( 'TicketSettings', 'Placement', 'node' );
        $this->setIni( 'TicketSettings', 'TicketNodeID', (string)$this->ticketNodeId );
        $this->setIni( 'SLASettings', 'Enabled', 'disabled' );
        $this->setIni( 'AssignmentSettings', 'StaffGroup', 'Administrator users' );
        ticketsystemSettings::setInstance( null );
        ticketsystemMailer::$capture = array();
    }

    protected function tearDown(): void
    {
        $ini = eZINI::instance( 'ticketsystem.ini' );
        foreach ( $this->savedIni as $key => $old )
        {
            list( $block, $name ) = explode( "\0", $key );
            $ini->setVariable( $block, $name, $old[0] ? $old[1] : '' );
        }
        $this->savedIni = array();
        if ( $this->loadedExtension )
            ezpExtensionHelper::unload( 'ticketsystem' );
        $this->loadedExtension = false;
        ticketsystemSettings::setInstance( null );
        if ( class_exists( 'ticketsystemField' ) )
            ticketsystemField::forget();
        ticketsystemMailer::$capture = null;
        if ( $this->previousUser instanceof eZUser )
            $this->actAs( $this->previousUser );
        parent::tearDown();
    }

    protected function admin(): eZUser
    {
        return eZUser::fetch( self::ADMIN_ID );
    }

    protected function actAs( eZUser $user ): void
    {
        eZContentObject::clearCache();
        eZUser::setCurrentlyLoggedInUser( $user, (int)$user->attribute( 'contentobject_id' ) );
    }

    /** A user with the role of the installer's customers. */
    protected function customer( string $label = 'c' ): eZUser
    {
        return $this->userWithRole( $label, ticketsystemInstaller::CUSTOMER_ROLE );
    }

    /** A user with the role of the installer's support staff (all tickets, manage). */
    protected function staffUser( string $label = 's' ): eZUser
    {
        return $this->userWithRole( $label, ticketsystemInstaller::STAFF_ROLE );
    }

    private function userWithRole( string $label, string $roleName ): eZUser
    {
        $login = 'ts-' . $label . '-' . bin2hex( random_bytes( 4 ) );
        $class = eZContentClass::fetchByIdentifier( 'user' );
        $object = $class->instantiate( self::ADMIN_ID );
        $id = (int)$object->attribute( 'id' );
        $user = eZUser::create( $id );
        $user->setAttribute( 'login', $login );
        $user->setAttribute( 'email', $login . '@example.invalid' );
        $user->setAttribute( 'password_hash', eZUser::createHash( $login, 'Pass-' . $login, eZUser::site(), eZUser::hashType() ) );
        $user->setAttribute( 'password_hash_type', eZUser::hashType() );
        $user->store();
        $role = eZRole::fetchByName( $roleName );
        $this->assertNotNull( $role, "role $roleName is missing" );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        return $user;
    }

    /** Opens a ticket as $as with defaults for what $in leaves out; fails the test when the service refuses. */
    protected function openTicket( eZUser $as, array $in = array() ): ticketsystemTicket
    {
        $r = ( new ticketsystemService( new ticketsystemAccess( $as ) ) )->open( $in + array(
            'subject' => 'Subject ' . ++self::$counter, 'body' => 'Body', 'category' => 'general', 'priority' => 'medium' ) );
        $this->assertTrue( !empty( $r['ok'] ), 'the ticket was not opened: ' . ( isset( $r['message'] ) ? $r['message'] : '' ) . ' ' . json_encode( isset( $r['errors'] ) ? $r['errors'] : array() ) );
        return $r['ticket'];
    }

    /** Stores a custom field definition with defaults for what $in leaves out and drops the request cache. */
    protected function makeField( array $in ): ticketsystemField
    {
        $in += array( 'field_type' => 'text', 'categories' => '', 'options' => '{}', 'required' => 0, 'staff_only' => 0,
                      'searchable' => 0, 'retired' => 0, 'position' => 0, 'description' => '', 'created' => time(), 'modified' => time() );
        if ( !isset( $in['name'] ) )
            $in['name'] = $in['identifier'];
        if ( is_array( $in['options'] ) )
            $in['options'] = json_encode( $in['options'] );
        $field = ticketsystemField::make( $in );
        $field->store();
        ticketsystemField::forget();
        return $field;
    }

    /** Stores a custom field value as the administrator; fails the test when it is refused. */
    protected function fieldValue( ticketsystemTicket $t, ticketsystemField $field, $value ): void
    {
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$field->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), 'the value was not stored: ' . ( isset( $r['message'] ) ? $r['message'] : '' ) );
    }

    /** Sets a ticketsystem.ini value for this test; the first old value is restored in tearDown(). */
    protected function setIni( string $block, string $name, $value ): void
    {
        $ini = eZINI::instance( 'ticketsystem.ini' );
        $key = $block . "\0" . $name;
        if ( !isset( $this->savedIni[$key] ) )
            $this->savedIni[$key] = array( $ini->hasVariable( $block, $name ), $ini->hasVariable( $block, $name ) ? $ini->variable( $block, $name ) : null );
        $ini->setVariable( $block, $name, $value );
        ticketsystemSettings::setInstance( null );
    }
}
