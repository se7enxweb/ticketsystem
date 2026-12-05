<?php /* #?ini charset="utf-8"?

# ticketsystemGraphQLEventKinds: the event kinds ticket.created, ticket.replied, ticket.status, ticket.assigned and
# ticket.rated for the event journal (doc/tickets-api.md, "Events"), on a kernel with event kinds of packages. It adds
# nothing to the schema. Events are noted only where the GraphQL API is on and somebody listens.
[GraphQLSettings]
SchemaExtensionList[]=ticketsystemGraphQLEventKinds

*/ ?>
