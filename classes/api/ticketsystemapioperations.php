<?php
/**
 * The feature set tickets (doc/tickets-api.md) of the Exponential API contract: the help desk for front ends, apps
 * and agents. Customers open, list, read and answer their own tickets (or the ones their account shares); staff
 * (ticketsystem/manage) also assign and set any status.
 *
 *   GET  /api/content/v1/tickets/categories                 ticketsCategories  queues, priorities and statuses
 *   GET  /api/content/v1/tickets/tickets                    ticketsList        the tickets the requester may read
 *   GET  /api/content/v1/tickets/tickets/{number}           ticketsGet         one ticket with its posts
 *   POST /api/content/v1/tickets/tickets                    ticketsCreate      open a ticket
 *   POST /api/content/v1/tickets/tickets/{number}/replies   ticketsReply       add a reply
 *   POST /api/content/v1/tickets/tickets/{number}/close     ticketsClose       mark it solved
 *   POST /api/content/v1/tickets/tickets/{number}/reopen    ticketsReopen      open a solved ticket again
 *   POST /api/content/v1/tickets/tickets/{number}/rating    ticketsRate        the satisfaction rating (CSAT)
 *   POST /api/content/v1/tickets/tickets/{number}/assign    ticketsAssign      staff: assign, claim or unassign
 *   POST /api/content/v1/tickets/tickets/{number}/status    ticketsStatus      staff: set a status
 *
 * Every operation goes through ticketsystemService, so the web views and the API apply the same scope (Own, Account,
 * All, Project), rules, transition tables, rate limit and mails. A ticket out of reach answers 404, like an unknown
 * number. Internal notes, custom fields, the account key, the opener's and the assignee's user ids (except to staff)
 * and the SLA internals are never answered. For signed-in users, never a public request.
 *
 * Only on an Exponential kernel with the operation catalogue (the interface expApiOperationProvider); elsewhere this
 * file defines nothing. Off until a siteaccess sets rest.ini [ApiOperationSettings] EnabledSetList[]=tickets.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

if ( interface_exists( 'expApiOperationProvider' ) )
{

class ticketsystemApiOperations implements expApiOperationProvider
{
    const NUMBER_PATTERN = '^[A-Za-z0-9][A-Za-z0-9-]{2,31}$';

    public function set()
    {
        return 'tickets';
    }

    public function description()
    {
        return 'The help desk: customers open, read and answer their tickets; staff assign them and set their status.';
    }

    public function version()
    {
        return '1';
    }

    public function isAvailable()
    {
        return class_exists( 'ticketsystemService' ) && class_exists( 'ticketsystemTicket' );
    }

    public function schemas()
    {
        $string = array( 'type' => 'string' );
        $nullableString = array( 'type' => array( 'string', 'null' ) );
        $int = array( 'type' => 'integer' );
        $bool = array( 'type' => 'boolean' );
        $choice = array( 'type' => 'object', 'required' => array( 'id', 'label' ), 'properties' => array( 'id' => $string, 'label' => $string ) );
        $ticket = array(
            'number' => array( 'type' => 'string', 'description' => 'The readable number (T-2026-0042).' ),
            'subject' => $string,
            'status' => $string, 'statusLabel' => $string,
            'done' => array( 'type' => 'boolean', 'description' => 'The status counts as solved or closed.' ),
            'category' => array( 'type' => 'string', 'description' => 'The queue.' ), 'categoryLabel' => $string,
            'priority' => $string, 'priorityLabel' => $string,
            'mine' => array( 'type' => 'boolean', 'description' => 'The requester opened it.' ),
            'created' => $string, 'modified' => $string, 'lastPost' => $nullableString,
            'waitingForCustomer' => array( 'type' => 'boolean', 'description' => 'The last post is from the support team.' ),
            'postCount' => $int, 'attachmentCount' => $int,
            'assigned' => array( 'type' => 'boolean', 'description' => 'Someone of the team works on it.' ),
            'assigneeId' => array( 'type' => array( 'integer', 'null' ), 'description' => 'The assignee\'s user id; answered to staff only.' ),
            'rating' => array( 'type' => array( 'integer', 'null' ), 'description' => 'The satisfaction rating 1 to 5, when given.' ),
            'canReply' => $bool, 'canRate' => $bool,
            'statusChoices' => array( 'type' => 'array', 'description' => 'The status changes this requester may make now.',
                                      'items' => array( '$ref' => '#/components/schemas/TicketsStatusChoice' ) ),
        );
        $ticketRequired = array_keys( $ticket );
        return array(
            'TicketsChoice' => $choice,
            'TicketsStatus' => array( 'type' => 'object', 'required' => array( 'id', 'label', 'done', 'closed' ),
                                      'properties' => array( 'id' => $string, 'label' => $string, 'done' => $bool, 'closed' => $bool ) ),
            'TicketsStatusChoice' => array( 'type' => 'object', 'required' => array( 'id', 'label', 'action' ),
                                            'properties' => array( 'id' => $string, 'label' => $string,
                                                                   'action' => array( 'type' => 'string', 'enum' => array( 'set', 'resolve', 'reopen' ) ) ) ),
            'TicketsCategories' => array( 'type' => 'object', 'required' => array( 'categories', 'priorities', 'statuses', 'defaultCategory', 'defaultPriority', 'ratingEnabled' ),
                                          'properties' => array(
                                              'categories' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TicketsChoice' ) ),
                                              'priorities' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TicketsChoice' ) ),
                                              'statuses' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TicketsStatus' ) ),
                                              'defaultCategory' => $string, 'defaultPriority' => $string,
                                              'ratingEnabled' => array( 'type' => 'boolean', 'description' => 'Customers may rate solved tickets.' ) ) ),
            'TicketsTicket' => array( 'type' => 'object', 'required' => $ticketRequired, 'properties' => $ticket ),
            'TicketsPost' => array( 'type' => 'object', 'required' => array( 'id', 'author', 'staff', 'mine', 'opening', 'created', 'body' ),
                                    'properties' => array(
                                        'id' => $int, 'author' => array( 'type' => 'string', 'description' => 'The poster\'s name.' ),
                                        'staff' => array( 'type' => 'boolean', 'description' => 'A post of the support team.' ),
                                        'mine' => $bool, 'opening' => array( 'type' => 'boolean', 'description' => 'The first post, the one that opened the ticket.' ),
                                        'created' => $string,
                                        'body' => array( 'type' => 'string', 'description' => 'Plain text, paragraphs separated by an empty line.' ) ) ),
            'TicketsDetail' => array( 'type' => 'object', 'required' => array_merge( $ticketRequired, array( 'posts' ) ),
                                      'properties' => $ticket + array( 'posts' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TicketsPost' ) ) ) ),
            'TicketsTickets' => array( 'type' => 'object', 'required' => array( 'total', 'offset', 'limit', 'items' ),
                                       'properties' => array( 'total' => $int, 'offset' => $int, 'limit' => $int,
                                                              'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TicketsTicket' ) ) ) ),
        );
    }

    public function operations()
    {
        $number = array( 'type' => 'string', 'pattern' => self::NUMBER_PATTERN, 'description' => 'The ticket number.' );
        $byNumber = array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'number' ), 'properties' => array( 'number' => $number ) );
        $detail = array( '$ref' => '#/components/schemas/TicketsDetail' );
        $body = array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 50000 );
        $key = array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_.\-]{1,64}$' );
        return array(
            array( 'id' => 'tickets.categories', 'http' => array( 'GET', '/categories' ),
                   'summary' => 'The queues and priorities a new ticket can have, and the statuses tickets go through.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array() ),
                   'output' => array( '$ref' => '#/components/schemas/TicketsCategories' ), 'policy' => array( 'ticketsystem', 'read' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'categories' ) ),
            array( 'id' => 'tickets.list', 'http' => array( 'GET', '/tickets' ),
                   'summary' => 'The tickets the requester may read (own, the account\'s or all, by the read scope), last changed first.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array(
                       'status' => $key,
                       'open' => array( 'type' => 'boolean', 'description' => 'Only tickets that are not solved or closed.' ),
                       'mine' => array( 'type' => 'boolean', 'description' => 'Only tickets the requester opened.' ),
                       'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25 ),
                       'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/TicketsTickets' ), 'policy' => array( 'ticketsystem', 'read' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'listTickets' ) ),
            array( 'id' => 'tickets.get', 'http' => array( 'GET', '/tickets/{number}' ),
                   'summary' => 'One ticket with its posts, the opening post first (never the internal notes).',
                   'input' => $byNumber, 'output' => $detail, 'policy' => array( 'ticketsystem', 'read' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'get' ) ),
            array( 'id' => 'tickets.create', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets' ),
                   'summary' => 'Open a ticket for the requester\'s account; a copy goes out by e-mail as from the web form.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'subject', 'body' ), 'properties' => array(
                       'subject' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
                       'body' => $body,
                       'category' => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_.\-]{1,64}$', 'description' => 'A queue of tickets.categories; another one gives the default.' ),
                       'priority' => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_.\-]{1,64}$', 'description' => 'A priority of tickets.categories; another one gives the default.' ) ) ),
                   'output' => $detail, 'policy' => array( 'ticketsystem', 'create' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'create' ) ),
            array( 'id' => 'tickets.reply', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/replies' ),
                   'summary' => 'Add a reply; staff may set the status the ticket gets with it.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'number', 'body' ), 'properties' => array(
                       'number' => $number, 'body' => $body,
                       'status' => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_.\-]{1,64}$', 'description' => 'Staff only: the status after the reply.' ) ) ),
                   'output' => $detail, 'policy' => array( 'ticketsystem', 'reply' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'reply' ) ),
            array( 'id' => 'tickets.close', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/close' ),
                   'summary' => 'Mark the ticket solved.',
                   'input' => $byNumber, 'output' => $detail, 'policy' => array( 'ticketsystem', 'reply' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'close' ) ),
            array( 'id' => 'tickets.reopen', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/reopen' ),
                   'summary' => 'Open a solved ticket again.',
                   'input' => $byNumber, 'output' => $detail, 'policy' => array( 'ticketsystem', 'reply' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'reopen' ) ),
            array( 'id' => 'tickets.rate', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/rating' ),
                   'summary' => 'Rate a solved or closed ticket from 1 to 5 (its customer; can be changed while it is done).',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'number', 'score' ), 'properties' => array(
                       'number' => $number, 'score' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 5 ),
                       'comment' => array( 'type' => 'string', 'maxLength' => 2000 ) ) ),
                   'output' => $detail, 'policy' => array( 'ticketsystem', 'reply' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'rate' ) ),
            array( 'id' => 'tickets.assign', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/assign' ),
                   'summary' => 'Staff: assign the ticket to a staff member, take it (0) or leave it unassigned (-1).',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'number', 'assignee' ), 'properties' => array(
                       'number' => $number, 'assignee' => array( 'type' => 'integer', 'minimum' => -1, 'description' => 'A user id; 0: the requester; -1: nobody.' ) ) ),
                   'output' => $detail, 'policy' => array( 'ticketsystem', 'manage' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'assign' ) ),
            array( 'id' => 'tickets.status', 'kind' => 'mutation', 'http' => array( 'POST', '/tickets/{number}/status' ),
                   'summary' => 'Staff: set a status, as the transition table of the queue allows.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'number', 'status' ), 'properties' => array(
                       'number' => $number, 'status' => $key ) ),
                   'output' => $detail, 'policy' => array( 'ticketsystem', 'manage' ), 'internal' => true,
                   'handler' => array( __CLASS__, 'status' ) ),
        );
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @return array( ticketsystemAccess, ticketsystemService, ticketsystemSettings )
     */
    protected static function context( expApiOperationCall $call )
    {
        // the REST entry point does not set the module paths the content publish operation is looked up in
        if ( !eZModule::globalPathList() )
            eZModule::setGlobalPathList( eZModule::activeModuleRepositories() );
        $access = new ticketsystemAccess( $call->user );
        $settings = ticketsystemSettings::instance();
        return array( $access, new ticketsystemService( $access, $settings ), $settings );
    }

    /**
     * @return ticketsystemTicket the ticket, when the requester may read it
     * @throws expApiProblem 404
     */
    protected static function readable( $number, ticketsystemAccess $access )
    {
        $ticket = ticketsystemTicket::fetchByNumber( (string)$number );
        if ( !$ticket instanceof ticketsystemTicket || !$access->canRead( $ticket ) )
            throw new expApiProblem( 404, 'There is no ticket ' . strtoupper( (string)$number ) . ' this user may read.' );
        return $ticket;
    }

    /**
     * A failed result of ticketsystemService (ok false, message, errors) as a problem: 422 with the fields that failed.
     *
     * @throws expApiProblem
     */
    public static function failure( array $result )
    {
        $errors = array();
        foreach ( isset( $result['errors'] ) ? (array)$result['errors'] : array() as $field => $message )
            if ( is_string( $field ) && $field !== '' )
                $errors[] = array( 'field' => $field, 'message' => (string)$message );
        $message = isset( $result['message'] ) && (string)$result['message'] !== '' ? (string)$result['message'] : 'The request was refused.';
        if ( $errors )
            $message .= ' ' . implode( ' ', array_column( $errors, 'message' ) );
        return new expApiProblem( 422, $message, 'invalid', $errors ? array( 'errors' => $errors ) : array() );
    }

    /**
     * A ticket as answered (pure): the row, its labels and what the requester may do.
     *
     * @param array $row ticketsystemTicket::values()
     * @param array $labels categories, priorities, statuses (id => label), done (ids)
     * @param array $viewer userId, staff (bool), canReply, canRate, statusChoices
     * @return array TicketsTicket: no account key, opener id, custom fields or SLA internals
     */
    public static function ticketAnswer( array $row, array $labels, array $viewer )
    {
        $time = function ( $value ) { return (int)$value > 0 ? gmdate( 'c', (int)$value ) : null; };
        $label = function ( $kind, $id ) use ( $labels ) { return isset( $labels[$kind][$id] ) ? (string)$labels[$kind][$id] : (string)$id; };
        $status = (string)$row['status'];
        $category = (string)$row['category'];
        $priority = (string)$row['priority'];
        $choices = array();
        foreach ( isset( $viewer['statusChoices'] ) ? (array)$viewer['statusChoices'] : array() as $c )
            $choices[] = array( 'id' => (string)$c['id'], 'label' => (string)$c['label'], 'action' => (string)$c['action'] );
        $staff = !empty( $viewer['staff'] );
        return array(
            'number' => (string)$row['number'], 'subject' => (string)$row['subject'],
            'status' => $status, 'statusLabel' => $label( 'statuses', $status ),
            'done' => in_array( $status, isset( $labels['done'] ) ? (array)$labels['done'] : array(), true ),
            'category' => $category, 'categoryLabel' => $label( 'categories', $category ),
            'priority' => $priority, 'priorityLabel' => $label( 'priorities', $priority ),
            'mine' => (int)$row['opener_id'] === (int)$viewer['userId'] && (int)$viewer['userId'] > 0,
            'created' => (string)$time( $row['created'] ), 'modified' => (string)$time( $row['modified'] ), 'lastPost' => $time( $row['last_post'] ),
            'waitingForCustomer' => (int)$row['last_post_staff'] === 1,
            'postCount' => (int)$row['post_count'], 'attachmentCount' => (int)$row['attachment_count'],
            'assigned' => (int)$row['assignee_id'] > 0,
            'assigneeId' => $staff && (int)$row['assignee_id'] > 0 ? (int)$row['assignee_id'] : null,
            'rating' => (int)$row['rating'] > 0 ? (int)$row['rating'] : null,
            'canReply' => !empty( $viewer['canReply'] ), 'canRate' => !empty( $viewer['canRate'] ),
            'statusChoices' => $choices,
        );
    }

    /**
     * A post as answered (pure).
     *
     * @param array $post ticketsystemService::posts() row, with 'paragraphs' (string[]) in place of the attribute
     * @return array TicketsPost: never the author's user id
     */
    public static function postAnswer( array $post )
    {
        return array( 'id' => (int)$post['id'], 'author' => (string)$post['author'], 'staff' => !empty( $post['is_staff'] ),
                      'mine' => !empty( $post['is_self'] ), 'opening' => !empty( $post['opening'] ),
                      'created' => (int)$post['created'] > 0 ? gmdate( 'c', (int)$post['created'] ) : '',
                      'body' => implode( "\n\n", array_map( 'strval', isset( $post['paragraphs'] ) ? (array)$post['paragraphs'] : array() ) ) );
    }

    protected static function labels( ticketsystemSettings $settings )
    {
        $set = $settings->statusSet();
        $statuses = array();
        $done = array();
        foreach ( $set->rows() as $row )
        {
            $statuses[$row['id']] = $row['label'];
            if ( $row['done'] )
                $done[] = $row['id'];
        }
        return array( 'categories' => $settings->categories(), 'priorities' => $settings->priorities(), 'statuses' => $statuses, 'done' => $done );
    }

    protected static function answer( ticketsystemTicket $t, ticketsystemAccess $access, ticketsystemService $service, ticketsystemSettings $settings, $withChoices )
    {
        return self::ticketAnswer( $t->values(), self::labels( $settings ), array(
            'userId' => $access->userId(), 'staff' => $access->isStaff(), 'canReply' => $access->canReply( $t ),
            'canRate' => $service->mayRate( $t ), 'statusChoices' => $withChoices ? $service->statusChoices( $t ) : array() ) );
    }

    protected static function detail( ticketsystemTicket $t, ticketsystemAccess $access, ticketsystemService $service, ticketsystemSettings $settings )
    {
        $fresh = ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
        $t = $fresh instanceof ticketsystemTicket ? $fresh : $t;
        $answer = self::answer( $t, $access, $service, $settings, true );
        $posts = array();
        foreach ( $service->posts( $t ) as $post )
        {
            $attribute = $post['attribute'];
            $post['paragraphs'] = $attribute instanceof eZContentObjectAttribute ? ticketsystemText::fromXml( $attribute->attribute( 'data_text' ) ) : array();
            $posts[] = self::postAnswer( $post );
        }
        $answer['posts'] = $posts;
        return $answer;
    }

    // ------------------------------------------------------------------ handlers

    public static function categories( array $input, expApiOperationCall $call )
    {
        list( , , $settings ) = self::context( $call );
        $set = $settings->statusSet();
        $pairs = function ( array $map ) {
            $out = array();
            foreach ( $map as $id => $label )
                $out[] = array( 'id' => (string)$id, 'label' => (string)$label );
            return $out;
        };
        $statuses = array();
        foreach ( $set->rows() as $row )
            $statuses[] = array( 'id' => $row['id'], 'label' => $row['label'], 'done' => (bool)$row['done'], 'closed' => $set->isClosed( $row['id'] ) );
        return array( 'categories' => $pairs( $settings->categories() ), 'priorities' => $pairs( $settings->priorities() ), 'statuses' => $statuses,
                      'defaultCategory' => $settings->defaultCategory(), 'defaultPriority' => $settings->defaultPriority(),
                      'ratingEnabled' => $settings->enabled( 'CSATSettings', 'Enabled' ) );
    }

    public static function listTickets( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 25;
        $offset = isset( $input['offset'] ) ? (int)$input['offset'] : 0;
        $set = $settings->statusSet();
        $statuses = array();
        if ( isset( $input['status'] ) )
            $statuses = $set->has( (string)$input['status'] ) ? array( (string)$input['status'] ) : array( '__none__' );
        else if ( !empty( $input['open'] ) )
            $statuses = $set->active() ?: array( '__none__' );
        $where = $access->listConditions( $statuses );
        if ( $where === null )
            return array( 'total' => 0, 'offset' => $offset, 'limit' => $limit, 'items' => array() );
        if ( !empty( $input['mine'] ) )
            $where = ( $where === '1=1' ? '' : $where . ' AND ' ) . 'opener_id=' . (int)$access->userId();
        // merged tickets live on in the ticket they were merged into
        $where = ( $where === '1=1' ? '' : $where . ' AND ' ) . 'merged_into=0';
        $items = array();
        foreach ( ticketsystemTicket::fetchWhere( $where, $offset, $limit ) as $t )
            $items[] = self::answer( $t, $access, $service, $settings, false );
        return array( 'total' => ticketsystemTicket::countWhere( $where ), 'offset' => $offset, 'limit' => $limit, 'items' => $items );
    }

    public static function get( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        return self::detail( self::readable( $input['number'], $access ), $access, $service, $settings );
    }

    public static function create( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $result = $service->open( array( 'subject' => (string)$input['subject'], 'body' => (string)$input['body'],
                                         'category' => isset( $input['category'] ) ? (string)$input['category'] : '',
                                         'priority' => isset( $input['priority'] ) ? (string)$input['priority'] : '',
                                         'source' => 'api' ) );
        if ( empty( $result['ok'] ) || !( $result['ticket'] ?? null ) instanceof ticketsystemTicket )
            throw self::failure( $result );
        return self::detail( $result['ticket'], $access, $service, $settings );
    }

    public static function reply( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $t = self::readable( $input['number'], $access );
        if ( !$access->canReply( $t ) )
            throw new expApiProblem( 403, 'This user cannot reply to this ticket.' );
        $status = isset( $input['status'] ) ? (string)$input['status'] : '';
        if ( $status !== '' && !$access->isStaff() )
            throw new expApiProblem( 403, 'Only staff choose the status of a reply.' );
        $result = $service->reply( $t, (string)$input['body'], $status );
        if ( empty( $result['ok'] ) )
            throw self::failure( $result );
        return self::detail( $t, $access, $service, $settings );
    }

    protected static function change( array $input, expApiOperationCall $call, $action, $status = '' )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $t = self::readable( $input['number'], $access );
        if ( $action !== 'set' && !$access->canReply( $t ) )
            throw new expApiProblem( 403, 'This user cannot change this ticket.' );
        $result = $service->changeStatus( $t, $action, $status );
        if ( empty( $result['ok'] ) )
            throw self::failure( $result );
        return self::detail( $t, $access, $service, $settings );
    }

    public static function close( array $input, expApiOperationCall $call )
    {
        return self::change( $input, $call, 'resolve' );
    }

    public static function reopen( array $input, expApiOperationCall $call )
    {
        return self::change( $input, $call, 'reopen' );
    }

    public static function status( array $input, expApiOperationCall $call )
    {
        return self::change( $input, $call, 'set', (string)$input['status'] );
    }

    public static function rate( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $t = self::readable( $input['number'], $access );
        if ( !$service->mayRate( $t ) )
            throw new expApiProblem( 409, 'This ticket cannot be rated now: it is not solved, rating is off, or the requester is not its customer.', 'conflict' );
        $result = $service->rate( $t, (int)$input['score'], isset( $input['comment'] ) ? (string)$input['comment'] : '' );
        if ( empty( $result['ok'] ) )
            throw self::failure( $result );
        return self::detail( $t, $access, $service, $settings );
    }

    public static function assign( array $input, expApiOperationCall $call )
    {
        list( $access, $service, $settings ) = self::context( $call );
        $t = self::readable( $input['number'], $access );
        $result = $service->assign( $t, (int)$input['assignee'] );
        if ( empty( $result['ok'] ) )
            throw self::failure( $result );
        return self::detail( $t, $access, $service, $settings );
    }
}

}

?>
