<?php
/**
 * The ticket event kinds for the Exponential event journal (graphql.ini [GraphQLSettings] SchemaExtensionList[]):
 * ticket.created, ticket.replied, ticket.status, ticket.assigned and ticket.rated, which ticketsystemJournal notes.
 *
 * The kernel reads event kinds from the schema extensions that also implement expGraphQLEventExtension. That interface
 * is newer than the GraphQL API, so this file declares ticketsystemGraphQLEventKinds with it only where the kernel has
 * it; elsewhere the name is an alias of ticketsystemGraphQLEventKindsBase, a schema extension that adds nothing. On a
 * kernel without the GraphQL API the file declares nothing. It adds no field to the schema.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

if ( interface_exists( 'expGraphQLSchemaExtension' ) )
{

class ticketsystemGraphQLEventKindsBase implements expGraphQLSchemaExtension
{
    public function isAvailable()
    {
        return class_exists( 'ticketsystemTicket' ) && class_exists( 'ticketsystemJournal' );
    }

    public function name()
    {
        return 'ticketsystem/events/1';
    }

    /**
     * The kinds (expGraphQLEventExtension::eventKinds()): bound to the ticket's content object, ids and identifiers only.
     *
     * @return array
     */
    public function eventKinds()
    {
        return ticketsystemJournal::kinds();
    }

    public function queryFields( expGraphQLTypes $types )
    {
        return array();
    }

    public function locationFields( expGraphQLTypes $types )
    {
        return array();
    }

    public function datatypes()
    {
        return array();
    }

    public function fieldMapping( array $attribute, expGraphQLTypes $types )
    {
        return null;
    }
}

if ( interface_exists( 'expGraphQLEventExtension' ) )
{
    class ticketsystemGraphQLEventKinds extends ticketsystemGraphQLEventKindsBase implements expGraphQLEventExtension
    {
    }
}
else
{
    class_alias( 'ticketsystemGraphQLEventKindsBase', 'ticketsystemGraphQLEventKinds' );
}

}

?>
