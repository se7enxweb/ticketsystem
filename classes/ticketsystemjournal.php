<?php
/**
 * The ticket events of the Exponential event journal (doc/tickets-api.md, "Events"): ticket.created, ticket.replied,
 * ticket.status, ticket.assigned and ticket.rated, so the events feed of the API contract (set events), GraphQL
 * subscriptions and webhooks show what happens to tickets. The kinds are declared by ticketsystemGraphQLEventKinds
 * (graphql.ini SchemaExtensionList[]); an event is noted only where the kernel has event kinds of packages and somebody
 * listens (the GraphQL API on, and a subscription, a webhook or the set events), otherwise nothing happens.
 *
 * Every kind is bound to the ticket's content object: who may read the ticket (its customer, the staff of its queue)
 * hears its events, nobody else. The fields are ids, numbers and identifiers only (status, category, priority, score),
 * never a subject, a post, a name or an address.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */
class ticketsystemJournal
{
    const CREATED = 'ticket.created';
    const REPLIED = 'ticket.replied';
    const STATUS = 'ticket.status';
    const ASSIGNED = 'ticket.assigned';
    const RATED = 'ticket.rated';

    /**
     * The declarations of the kinds (expGraphQLEventExtension::eventKinds()).
     *
     * @return array
     */
    public static function kinds()
    {
        $base = array( 'ticketId' => 'int', 'number' => 'string', 'status' => 'string' );
        $kind = function ( $description, array $fields ) use ( $base ) {
            return array( 'description' => $description, 'object' => true, 'policy' => null, 'fields' => $base + $fields );
        };
        return array(
            self::CREATED => $kind( 'A ticket was opened (on the web, by mail, through the API or by staff for a customer).',
                                    array( 'category' => 'string', 'priority' => 'string', 'source' => 'string' ) ),
            self::REPLIED => $kind( 'A reply was posted to a ticket (by the customer or by staff).', array( 'staff' => 'bool', 'postCount' => 'int' ) ),
            self::STATUS => $kind( 'The status of a ticket changed.', array( 'oldStatus' => 'string' ) ),
            self::ASSIGNED => $kind( 'A ticket was assigned, claimed or unassigned (assigneeId 0).', array( 'assigneeId' => 'int', 'previousAssigneeId' => 'int' ) ),
            self::RATED => $kind( 'A customer rated the handling of a ticket (CSAT).', array( 'score' => 'int' ) ),
        );
    }

    /**
     * The journal event of an entry of the ticket's history (ticketsystemService::event()), or null for a history kind
     * that is not one (pure).
     *
     * @param string $historyKind open, status, assign, claim, unassign, rate ...
     * @param string $old
     * @param string $new
     * @return array|null array( kind, fields without the base fields )
     */
    public static function fromHistory( $historyKind, $old, $new )
    {
        switch ( (string)$historyKind )
        {
            case 'open':
                return array( self::CREATED, array( 'source' => (string)$new ) );
            case 'status':
                return array( self::STATUS, array( 'oldStatus' => (string)$old ) );
            case 'assign':
            case 'claim':
            case 'unassign':
                return array( self::ASSIGNED, array( 'assigneeId' => (int)$new, 'previousAssigneeId' => (int)$old ) );
            case 'rate':
                return array( self::RATED, array( 'score' => (int)strtok( (string)$new, ':' ) ) );
        }
        return null;
    }

    /**
     * The base fields of a ticket (pure apart from reading its attributes).
     *
     * @param ticketsystemTicket $t
     * @return array
     */
    public static function base( $t )
    {
        return array( 'ticketId' => (int)$t->attribute( 'id' ), 'number' => (string)$t->attribute( 'number' ), 'status' => (string)$t->attribute( 'status' ) );
    }

    /**
     * Notes an event of a ticket. Quiet where the kernel has no event kinds of packages, the kind is not registered here
     * or nobody listens; never throws.
     *
     * @param ticketsystemTicket $t
     * @param string $kind
     * @param array $fields beside the base fields
     * @return bool it was noted
     */
    public static function note( $t, $kind, array $fields = array() )
    {
        try
        {
            if ( !class_exists( 'expGraphQLEventListener' ) || !method_exists( 'expGraphQLEventListener', 'packageEvent' ) || !class_exists( 'expGraphQLEventKinds' ) )
                return false;
            if ( !expGraphQLEventListener::active() || expGraphQLEventKinds::forSiteAccess()->definition( $kind ) === null )
                return false;
            $objectId = (int)$t->attribute( 'contentobject_id' );
            if ( $objectId <= 0 )
                return false;
            if ( $kind === self::CREATED )
                $fields += array( 'category' => (string)$t->attribute( 'category' ), 'priority' => (string)$t->attribute( 'priority' ) );
            return expGraphQLEventListener::packageEvent( $kind, self::base( $t ) + $fields, $objectId );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( 'The ticket event ' . $kind . ' was not noted: ' . $e->getMessage(), __METHOD__ );
            return false;
        }
    }
}

?>
