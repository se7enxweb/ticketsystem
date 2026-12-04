{* The left menu of the tab TicketSystem in admin4 and admin4l (navigation part ezticketsystemnavigationpart,
   doc/views.md): menu.ini [Leftmenu_ticketsystem] drawn by parts/ini_menu.tpl, the lists and the management pages
   as groups, each link by its policy, the current page marked as in every other admin4 section; then the width
   switch every admin4 left menu ends with. The import link only when [ImportSettings] Enabled=enabled. *}
{* uri_string: on ticketsystem/list the address with the view parameters the menu's lists use, so the list shown is
   marked (the kernel's $uri_string and $requested_uri_string leave view parameters out); the list view hands it over
   as the persistent variable ticketsystem_menu_uri (ticketsystemDesk::menuUri()) *}
{def $tsI = 'extension/ticketsystem'
     $tsUri = $uri_string}
{if is_set( $module_result.content_info.persistent_variable.ticketsystem_menu_uri )}
    {set $tsUri = $module_result.content_info.persistent_variable.ticketsystem_menu_uri}
{/if}
{include uri='design:parts/ini_menu.tpl' ini_section='Leftmenu_ticketsystem' uri_string=$tsUri
         hidden_links=cond( ezini( 'ImportSettings', 'Enabled', 'ticketsystem.ini' )|eq( 'enabled' ), array(), array( 'import' ) )
         i18n_hash=hash(
    'ticketsystem', 'TicketSystem'|i18n( $tsI ),
    'active',     'Not resolved'|i18n( $tsI ),
    'staff',      'Needs a staff reply'|i18n( $tsI ),
    'mine',       'Assigned to me'|i18n( $tsI ),
    'unassigned', 'Unassigned'|i18n( $tsI ),
    'urgent',     'Urgent'|i18n( $tsI ),
    'escalated',  'Escalated'|i18n( $tsI ),
    'done',       'Resolved or closed'|i18n( $tsI ),
    'all',        'All tickets'|i18n( $tsI ),
    'new',        'New ticket'|i18n( $tsI ),
    'reports',    'Reports'|i18n( $tsI ),
    'search',     'Search'|i18n( $tsI ),
    'canned',     'Canned replies'|i18n( $tsI ),
    'fields',     'Custom fields'|i18n( $tsI ),
    'rules',      'Rules'|i18n( $tsI ),
    'sla',        'SLA and escalation'|i18n( $tsI ),
    'satisfaction', 'Satisfaction'|i18n( $tsI ),
    'time',       'Time'|i18n( $tsI ),
    'queues',     'Queues and categories'|i18n( $tsI ),
    'mail',       'Mail, files and ratings'|i18n( $tsI ),
    'mailin',     'Mail-in'|i18n( $tsI ),
    'import',     'Import'|i18n( $tsI ),
)}
{* Saved views marked for the menu (doc/saved-queries.md): those the user sees, at most [SavedQuerySettings] MaxInMenu,
   by name; none when the feature is off or the user may not keep or see views. parts/ini_menu_items.tpl prints the
   name raw, so it is washed here. *}
{def $tsViews = fetch( 'ticketsystem', 'saved_queries', hash( 'menu', true() ) )
     $tsViewItems = array()
     $tsViewsCurrent = false()}
{if $tsViews|count}
    {foreach $tsViews as $tsView}
        {set $tsViewItems = $tsViewItems|append( hash( 'key', concat( 'q', $tsView.id ), 'url', $tsView.url, 'name', $tsView.name|wash, 'state', 'link' ) )}
        {if or( eq( $tsUri, $tsView.url ), $tsUri|begins_with( concat( $tsView.url, '/' ) ) )}{set $tsViewsCurrent = true()}{/if}
    {/foreach}
    {set $tsViewItems = $tsViewItems|append( hash( 'key', 'queries', 'url', 'ticketsystem/queries', 'name', 'All saved views'|i18n( $tsI )|wash, 'state', 'link' ) )}
    <div class="box-bc"><div class="box-ml"><div class="box-content">
        <details class="a4-navgroup" id="ts-saved-views" data-a4-navgroup="ts-saved-views" open{if $tsViewsCurrent} data-a4-current{/if}>
            <summary class="a4-nav-title">{'Saved views'|i18n( $tsI )|wash}</summary>
            {include uri='design:parts/ini_menu_items.tpl' items=$tsViewItems current_uri_string=$tsUri}
        </details>
    </div></div></div>
{/if}
{undef $tsI $tsUri $tsViews $tsViewItems $tsViewsCurrent}

{* Left menu width control. *}
{include uri='design:parts/left_width_control.tpl'}
