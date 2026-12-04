<?php
/**
 * Opening a saved view on ticketsystem/list: the staff desk with the view's columns, the chooser and "Save as view",
 * a customer's view as a tab, the notes of a view that no longer fits, and what happens without the feature or the
 * right to read.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryListTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without views and custom fields. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_query' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        ticketsystemQuery::forget();
    }

    protected function tearDown(): void
    {
        ticketsystemQuery::forget();
        parent::tearDown();
    }

    /** A user with the customer role and one more role with the given policies (module ticketsystem). */
    private function userWithPolicies( string $label, array $policies ): eZUser
    {
        $user = $this->customer( $label );
        $id = (int)$user->attribute( 'contentobject_id' );
        $role = eZRole::create( 'Ticket list views ' . $label . ' ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        foreach ( $policies as $function => $limitation )
            $role->appendPolicy( 'ticketsystem', $function, $limitation );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        ticketsystemQuery::forget();
        return eZUser::fetch( $id );
    }

    /** Stores a view row as it is, without the checks of save() (a stored definition may no longer fit). */
    private function view( eZUser $owner, string $name, array $definition, string $visibility = 'private' ): int
    {
        $q = ticketsystemSavedQuery::make( array( 'owner_id' => (int)$owner->attribute( 'contentobject_id' ), 'name' => $name, 'visibility' => $visibility,
                                                  'group_id' => 0, 'in_menu' => 0, 'definition' => json_encode( $definition ), 'created' => time(),
                                                  'modified' => time(), 'modified_by' => (int)$owner->attribute( 'contentobject_id' ) ) );
        $q->store();
        return (int)$q->attribute( 'id' );
    }

    private function ticketWith( eZUser $as, array $set = array(), array $in = array() ): ticketsystemTicket
    {
        $this->actAs( $as );
        $t = $this->openTicket( $as, $in );
        foreach ( $set as $k => $v )
            $t->setAttribute( $k, $v );
        $t->store();
        return $t;
    }

    /** Runs ticketsystem/list as the current user with the given view parameters: array( module, result ). */
    private function runList( array $userParameters = array() ): array
    {
        $module = eZModule::exists( 'ticketsystem', array( dirname( __DIR__, 2 ) . '/modules' ) );
        $this->assertInstanceOf( 'eZModule', $module );
        $started = new ReflectionProperty( 'eZSession', 'hasStarted' );
        $wasStarted = $started->getValue();
        $hadSession = isset( $_SESSION );
        $started->setValue( null, true );
        if ( !$hadSession )
            $_SESSION = array();
        // what a web request has and the kernel's error page reads (not found, access denied)
        $globals = array( 'eZRequestedURI' => $GLOBALS['eZRequestedURI'] ?? null, 'eZSiteBasics' => $GLOBALS['eZSiteBasics'] ?? null );
        $requestUri = $_SERVER['REQUEST_URI'] ?? null;
        $GLOBALS['eZRequestedURI'] = eZURI::instance( '/ticketsystem/list' );
        $GLOBALS['eZSiteBasics'] = ( is_array( $globals['eZSiteBasics'] ) ? $globals['eZSiteBasics'] : array() ) + array( 'user-object-required' => true );
        $_SERVER['REQUEST_URI'] = '/ticketsystem/list';
        try
        {
            $result = $module->run( 'list', array(), false, $userParameters );
        }
        finally
        {
            $started->setValue( null, $wasStarted );
            if ( !$hadSession )
                unset( $_SESSION );
            foreach ( $globals as $k => $v )
                if ( $v === null )
                    unset( $GLOBALS[$k] );
                else
                    $GLOBALS[$k] = $v;
            if ( $requestUri === null )
                unset( $_SERVER['REQUEST_URI'] );
            else
                $_SERVER['REQUEST_URI'] = $requestUri;
        }
        return array( $module, $result );
    }

    private function content( $result ): string
    {
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'content', $result );
        return (string)$result['content'];
    }

    private function menuUri( $result ): string
    {
        return (string)( $result['content_info']['persistent_variable']['ticketsystem_menu_uri'] ?? '' );
    }

    /** The header cells of the view's table, in order. */
    private function headers( string $html ): array
    {
        $this->assertSame( 1, preg_match( '/<table[^>]*id="ts-query-table".*?<\/thead>/s', $html, $m ), 'the table of the view' );
        preg_match_all( '/<th[^>]*>(.*?)<\/th>/s', $m[0], $th );
        return array_map( function ( $h ) { return trim( html_entity_decode( strip_tags( preg_replace( '/<span aria-hidden="true">.*?<\/span>/s', '', $h ) ) ) ); }, $th[1] );
    }

    public function testStaffOpenViewShowsItsColumns()
    {
        $this->setIni( 'SavedQuerySettings', 'PageSizes', array( '2', '50' ) );
        $this->makeField( array( 'identifier' => 'contract', 'name' => 'Contract', 'field_type' => 'text' ) );
        $staff = $this->staffUser( 'cols' );
        $a = $this->ticketWith( $staff, array( 'priority' => 'urgent', 'last_post' => 1000 ) );
        $b = $this->ticketWith( $staff, array( 'priority' => 'urgent', 'last_post' => 2000 ) );
        $c = $this->ticketWith( $staff, array( 'priority' => 'urgent', 'last_post' => 3000 ) );
        $other = $this->ticketWith( $staff, array( 'priority' => 'low', 'last_post' => 4000 ) );
        $definition = array( 'filter' => array( 'priority' => 'urgent' ), 'columns' => array( 'subject', 'number', 'assignee', 'due', 'cf_contract' ),
                             'sort' => 'last_post', 'order' => 'asc', 'limit' => 50 );
        $id = $this->view( $staff, 'Urgent <b>first</b>', $definition );
        $this->actAs( $staff );

        list( $module, $result ) = $this->runList( array( 'query' => (string)$id ) );
        $this->assertSame( 0, (int)$module->errorCode() );
        $html = $this->content( $result );
        $this->assertSame( array( 'Number', 'Subject', 'Assigned to', 'Due', 'Contract' ), $this->headers( $html ), 'the view\'s columns in the list\'s order' );
        foreach ( array( $a, $b, $c ) as $t )
            $this->assertStringContainsString( 'data-ts-number="' . $t->attribute( 'number' ) . '"', $html );
        $this->assertStringNotContainsString( 'data-ts-number="' . $other->attribute( 'number' ) . '"', $html );
        $this->assertLessThan( strpos( $html, 'data-ts-number="' . $b->attribute( 'number' ) . '"' ), strpos( $html, 'data-ts-number="' . $a->attribute( 'number' ) . '"' ), 'oldest last post first' );
        // a sortable column links to the view with its sort, the custom field column is no link
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . $id . '/(sort)/number/(order)/desc"', $html );
        $this->assertDoesNotMatchRegularExpression( '/<a[^>]*>Contract/', $html );
        $this->assertStringContainsString( 'Urgent &lt;b&gt;first&lt;/b&gt;', $html );
        $this->assertStringNotContainsString( '<b>first', $html );
        $this->assertSame( 'ticketsystem/list/(query)/' . $id, $this->menuUri( $result ) );

        // a sort for this request only; the stored view keeps its own
        $html = $this->content( $this->runList( array( 'query' => (string)$id, 'sort' => 'last_post', 'order' => 'desc' ) )[1] );
        $this->assertLessThan( strpos( $html, 'data-ts-number="' . $a->attribute( 'number' ) . '"' ), strpos( $html, 'data-ts-number="' . $c->attribute( 'number' ) . '"' ) );
        $this->assertSame( 'asc', ticketsystemSavedQuery::fetchByID( $id )->decoded()['order'] );

        // the page size of the view: two rows, a link to the next page of the view
        $definition['limit'] = 2;
        $small = $this->view( $staff, 'Two a page', $definition );
        $html = $this->content( $this->runList( array( 'query' => (string)$small ) )[1] );
        $this->assertSame( 2, substr_count( $html, 'data-ts-number=' ) );
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . $small . '/(offset)/2"', $html );
        $html = $this->content( $this->runList( array( 'query' => (string)$small, 'offset' => '2' ) )[1] );
        $this->assertSame( 1, substr_count( $html, 'data-ts-number=' ) );
        $this->assertStringContainsString( 'data-ts-number="' . $c->attribute( 'number' ) . '"', $html );

        // the desk offers the views and "Save as view" with its current filter
        $html = $this->content( $this->runList( array( 'priority' => 'urgent', 'sort' => 'created', 'order' => 'asc' ) )[1] );
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . $id . '"', $html );
        $this->assertStringContainsString( 'ticketsystem/queries/(edit)/new/(priority)/urgent/(sort)/created/(order)/asc"', $html );
        $this->assertStringContainsString( 'id="ts-views"', $html );
        $this->assertStringNotContainsString( 'id="ts-query-table"', $html );
    }

    public function testViewNotVisibleIsNotFound()
    {
        $owner = $this->staffUser( 'own' );
        $other = $this->staffUser( 'other' );
        $id = $this->view( $owner, 'Private', array( 'columns' => array( 'number' ) ) );
        $this->actAs( $other );
        foreach ( array( (string)$id, '999999', 'abc', '0' ) as $param )
        {
            list( $module, $result ) = $this->runList( array( 'query' => $param ) );
            $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode(), $param );
        }
        // a customer without the right to keep views does not see their own old view either
        $customer = $this->customer( 'noright' );
        $mine = $this->view( $customer, 'Mine', array( 'columns' => array( 'number' ) ) );
        $this->actAs( $customer );
        list( $module, ) = $this->runList( array( 'query' => (string)$mine ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
    }

    public function testCustomerSeesOwnViewAsTab()
    {
        $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal rating', 'field_type' => 'text', 'staff_only' => 1 ) );
        $customer = $this->userWithPolicies( 'cust', array( 'query' => array() ) );
        $mine = $this->ticketWith( $customer, array(), array( 'subject' => 'Printer jams' ) );
        $foreign = $this->ticketWith( $this->customer( 'foreign' ), array(), array( 'subject' => 'Printer of another' ) );
        $field = ticketsystemField::fetchByIdentifier( 'internal' );
        $this->fieldValue( $mine, $field, 'secret-staff-value' );
        $id = $this->view( $customer, 'My open printer tickets', array( 'filter' => array( 'status' => 'active' ),
                                                                       'columns' => array( 'number', 'subject', 'cf_internal', 'assignee' ) ) );
        $this->actAs( $customer );

        list( $module, $result ) = $this->runList( array( 'query' => (string)$id ) );
        $this->assertSame( 0, (int)$module->errorCode() );
        $html = $this->content( $result );
        foreach ( array( 'Open', 'Solved and closed', 'All', 'My open printer tickets' ) as $tab )
            $this->assertMatchesRegularExpression( '/class="ktl-tab[^"]*"[^>]*>' . preg_quote( $tab, '/' ) . '/', $html, $tab );
        $this->assertMatchesRegularExpression( '/class="ktl-tab ts-tab is-current"[^>]*aria-current="page">My open printer tickets/', $html );
        $this->assertStringContainsString( 'data-ts-number="' . $mine->attribute( 'number' ) . '"', $html );
        $this->assertStringNotContainsString( 'data-ts-number="' . $foreign->attribute( 'number' ) . '"', $html );
        // staff-only parts are left out, never shown to the customer
        $this->assertSame( array( 'Number', 'Subject' ), $this->headers( $html ) );
        $this->assertStringNotContainsString( 'secret-staff-value', $html );
        $this->assertStringNotContainsString( 'Internal rating', $html );
        $this->assertStringContainsString( 'id="ts-query-notes"', $html );
        $this->assertSame( 'ticketsystem/list/(query)/' . $id, $this->menuUri( $result ) );

        // the plain list offers the view as a tab, too
        $html = $this->content( $this->runList()[1] );
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . $id . '"', $html );
    }

    public function testDisabledFeatureIgnoresTheParameter()
    {
        $staff = $this->staffUser( 'off' );
        $t = $this->ticketWith( $staff, array( 'priority' => 'low' ) );
        $id = $this->view( $staff, 'Only urgent', array( 'filter' => array( 'priority' => 'urgent' ), 'columns' => array( 'number' ) ) );
        $this->setIni( 'SavedQuerySettings', 'Enabled', 'disabled' );
        $this->actAs( $staff );
        list( $module, $result ) = $this->runList( array( 'query' => (string)$id ) );
        $this->assertSame( 0, (int)$module->errorCode() );
        $html = $this->content( $result );
        $this->assertStringContainsString( 'data-ts-number="' . $t->attribute( 'number' ) . '"', $html, 'the desk without the view' );
        foreach ( array( 'id="ts-query-table"', 'id="ts-views"', 'ticketsystem/queries', 'Only urgent', '(query)' ) as $needle )
            $this->assertStringNotContainsString( $needle, $html, $needle );
        $this->assertStringNotContainsString( '(query)', $this->menuUri( $result ) );

        $customer = $this->userWithPolicies( 'coff', array( 'query' => array() ) );
        $view = $this->view( $customer, 'Customer view', array( 'columns' => array( 'number' ) ) );
        $this->actAs( $customer );
        list( $module, $result ) = $this->runList( array( 'query' => (string)$view ) );
        $this->assertSame( 0, (int)$module->errorCode() );
        $html = $this->content( $result );
        $this->assertStringNotContainsString( 'Customer view', $html );
        $this->assertStringNotContainsString( 'ticketsystem/queries', $html );
    }

    public function testReaderWithoutReadIsDenied()
    {
        $customer = $this->userWithPolicies( 'gone', array( 'query' => array() ) );
        $t = $this->ticketWith( $customer );
        $id = $this->view( $customer, 'Earlier view', array( 'columns' => array( 'number' ) ) );
        $uid = (int)$customer->attribute( 'contentobject_id' );
        eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE )->removeUserAssignment( $uid );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $uid );
        ticketsystemQuery::forget();
        $customer = eZUser::fetch( $uid );
        $this->actAs( $customer );
        $this->assertNotNull( ( new ticketsystemQuery( new ticketsystemAccess( $customer ) ) )->fetchVisible( $id ), 'the view itself is still theirs' );

        list( $module, $result ) = $this->runList( array( 'query' => (string)$id ) );
        $this->assertSame( eZError::KERNEL_ACCESS_DENIED, (int)$module->errorCode() );
        $this->assertStringNotContainsString( (string)$t->attribute( 'number' ), is_array( $result ) ? (string)( $result['content'] ?? '' ) : '' );
    }

    public function testLeftOutAndIncompleteNotesAreShown()
    {
        $staff = $this->staffUser( 'notes' );
        $this->ticketWith( $staff );
        $id = $this->view( $staff, 'Old view', array( 'filter' => array( 'category' => 'gone_queue' ), 'columns' => array( 'number', 'body' ) ) );
        $this->actAs( $staff );
        $html = $this->content( $this->runList( array( 'query' => (string)$id ) )[1] );
        $this->assertStringContainsString( 'id="ts-query-notes"', $html );
        $this->assertStringContainsString( 'The queue gone_queue no longer exists; this filter was left out.', $html );
        $this->assertStringContainsString( 'The column body is no longer available; it was left out.', $html );
        $this->assertStringNotContainsString( 'id="ts-query-incomplete"', $html );

        // a narrow scope with more tickets than MaxCandidates: the view says that more match than are shown
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '1' );
        $word = 'zq' . bin2hex( random_bytes( 4 ) );
        $customer = $this->userWithPolicies( 'many', array( 'query' => array() ) );
        $this->ticketWith( $customer, array( 'last_post' => 1000 ), array( 'body' => 'About ' . $word ) );
        $this->ticketWith( $customer, array( 'last_post' => 2000 ), array( 'body' => 'Again ' . $word ) );
        $words = $this->view( $customer, 'Words', array( 'filter' => array( 'q' => $word ), 'columns' => array( 'number' ) ) );
        $this->actAs( $customer );
        $html = $this->content( $this->runList( array( 'query' => (string)$words ) )[1] );
        $this->assertStringContainsString( 'id="ts-query-incomplete"', $html );
        $this->assertStringContainsString( 'More tickets match than are shown; narrow the view.', $html );
    }

    /** The administration draws the view's table, the chooser and the notes with its own components, every name washed. */
    public function testAdminDesignRendersTheView()
    {
        $columns = array( 'number' => array( 'label' => 'Number', 'url' => 'ticketsystem/list/(query)/3/(sort)/number/(order)/desc', 'sort' => 'number', 'field' => false, 'identifier' => '' ),
                          'cf_contract' => array( 'label' => 'Contract <i>', 'url' => '', 'sort' => '', 'field' => true, 'identifier' => 'contract' ) );
        $row = array( 'id' => 1, 'number' => '7X-1', 'subject' => 'Subject <u>', 'account_label' => '', 'status_label' => 'New', 'status_tone' => 'info',
                      'done' => false, 'category_label' => 'General', 'priority_label' => 'Low', 'priority_high' => false, 'assignee_id' => 0, 'assignee' => '',
                      'escalation' => 0, 'sla_due' => null, 'post_count' => 1, 'created' => 1, 'modified' => 1, 'last_post' => 1, 'last_post_staff' => false,
                      'waiting' => '1 h', 'note_count' => 0, 'attachment_count' => 0, 'project_key' => '', 'resolve_due' => 0, 'source' => 'web',
                      'cf' => array( 'contract' => 'Gold <script>' ), 'in_notes' => false );
        $query = array( 'id' => 3, 'name' => '<img src=x onerror=alert(1)>', 'may_edit' => true, 'edit_url' => 'ticketsystem/queries/(edit)/3',
                        'left_out' => array( 'The column <body> is no longer available; it was left out.' ), 'incomplete' => true );
        $views = array( array( 'id' => 3, 'name' => '<img src=x onerror=alert(1)>', 'url' => 'ticketsystem/list/(query)/3', 'current' => true ) );
        foreach ( array( 'staff', 'customer' ) as $who )
        {
            $tpl = eZTemplate::factory();
            $vars = array( 'ts_token' => 'tok', 'ts_token_field' => 'TsToken', 'ts_messages' => array(), 'ts_errors' => array(), 'ts_view' => 'tickets', 'ts_chrome' => 'standard',
                           'ts_admin' => array( 'may_create' => false, 'is_staff' => $who === 'staff', 'may_report' => false, 'may_rules' => false, 'import' => false ),
                           'desk' => $who === 'staff', 'is_staff' => $who === 'staff', 'tab' => 'query', 'query' => $query, 'columns' => $columns, 'views' => $views,
                           'save_url' => '', 'may_query' => true, 'tickets' => array( $row ), 'total' => 30, 'offset' => 0, 'limit' => 25, 'sort' => 'number', 'order' => 'asc',
                           'filter' => array(), 'counts' => array( 'open' => 1, 'done' => 0, 'all' => 1 ), 'may_create' => false, 'scope' => 'all',
                           'figures' => array( 'active' => 1, 'done' => 0, 'all' => 1, 'urls' => array(), 'statuses' => array(
                               array( 'id' => 'new', 'label' => 'New', 'tone' => 'info', 'badge' => 'is-info', 'done' => false, 'count' => 1, 'url' => '' ) ) ),
                           'pager_prev' => '', 'pager_next' => 'ticketsystem/list/(query)/3/(offset)/25' );
            foreach ( $vars as $k => $v )
                $tpl->setVariable( $k, $v );
            $html = $tpl->fetch( 'extension/ticketsystem/design/admin4/templates/ticketsystem/list.tpl' );
            $this->assertStringContainsString( 'id="ts-views"', $html, $who );
            $this->assertStringContainsString( 'id="ts-query-notes"', $html, $who );
            $this->assertStringContainsString( 'id="ts-query-incomplete"', $html, $who );
            $this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html, $who );
            $this->assertStringContainsString( 'ticketsystem/list/(query)/3/(offset)/25"', $html, $who );
            foreach ( array( '<img src', '<script>', '<u>', '<i>', '<body>', 'onclick', 'Undefined' ) as $bad )
                $this->assertStringNotContainsString( $bad, $html, "$who: $bad" );
            $this->assertStringNotContainsString( 'id="ts-a4-filter"', $html, "$who: no filter bar on a view" );
        }
        // the table part of each design on its own: the cells of the columns, custom field values washed
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $tpl = eZTemplate::factory();
            foreach ( array( 'columns' => $columns, 'tickets' => array( $row ), 'sort' => 'number', 'order' => 'asc', 'is_staff' => true ) as $k => $v )
                $tpl->setVariable( $k, $v );
            $html = $tpl->fetch( 'extension/ticketsystem/design/' . $design . '/templates/ticketsystem/parts/query_table.tpl' );
            $this->assertStringContainsString( 'id="ts-query-table"', $html, $design );
            $this->assertStringContainsString( 'Gold &lt;script&gt;', $html, $design );
            $this->assertStringContainsString( 'Contract &lt;i&gt;', $html, $design );
            $this->assertStringContainsString( 'data-ts-number="7X-1"', $html, $design );
            $this->assertStringContainsString( $design === 'admin4' ? 'a4-table' : 'ktl-table', $html, $design );
            $this->assertStringNotContainsString( '<script>', $html, $design );
        }
    }
}
