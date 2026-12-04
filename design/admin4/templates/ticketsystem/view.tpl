{* ticketsystem/view/<number> in the administration (design admin4, doc/views.md): the ticket's details, its custom fields, the staff's
   work on it (assign or claim, priority, queue, escalation, SLA), the conversation with its files, the internal notes
   (staff only, never shown to customers), the reply with canned replies, the rating and the history.
   Input: see modules/ticketsystem/view.php; $staff_choices, $reply_choices, $may_set_status, $may_resolve, $may_reopen and
   $field_rights (field => editable, required, readonly or hidden) come from ticketsystemView::ruleVariables(). Only shared admin components (.a4-*) and .a4-ticketsystem-post; no
   inline CSS. *}
{def $tsI = 'extension/ticketsystem'
     $tsLast = $posts|count|dec}
{include uri='design:ticketsystem/parts/admin_open.tpl' title=$ticket.subject sub=cond( $field_rights.queue|ne( 'hidden' ), concat( $ticket.number, ' · ', $ticket.category_label|i18n( $tsI ) ), $ticket.number )}

<div class="a4-grid is-wide">

<section class="a4-card" aria-labelledby="ts-a4-facts-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-facts-h">{'Ticket'|i18n( $tsI )} <span id="ts-number">{$ticket.number|wash}</span></h2>
        <div class="a4-card-actions"><a class="a4-btn a4-btn-small a4-btn-ghost" href={'ticketsystem/list'|ezurl}>{'All tickets'|i18n( $tsI )}</a></div></div>
    <div class="a4-card-body">
    <dl class="a4-facts is-rows" id="ts-facts">
        <div><dt>{'Status'|i18n( $tsI )}</dt><dd id="ts-status">{include uri='design:ticketsystem/parts/status.tpl' label=$ticket.status_label tone=$ticket.status_tone}</dd></div>
        {if $field_rights.priority|ne( 'hidden' )}
        <div><dt>{'Priority'|i18n( $tsI )}</dt><dd id="ts-priority-value">{if $ticket.priority_high}<span class="a4-badge is-bad">{$ticket.priority_label|i18n( $tsI )|wash}</span>{else}{$ticket.priority_label|i18n( $tsI )|wash}{/if}</dd></div>
        {/if}
        {if $field_rights.queue|ne( 'hidden' )}
        <div><dt>{'Queue'|i18n( $tsI )}</dt><dd id="ts-queue-value">{$ticket.category_label|i18n( $tsI )|wash}</dd></div>
        {/if}
        {if $is_staff}
        {if $field_rights.assignee|ne( 'hidden' )}
        <div><dt>{'Assigned to'|i18n( $tsI )}</dt><dd id="ts-assignee">{if $ticket.assignee_id}{$ticket.assignee|wash}{else}<span class="a4-muted">{'nobody'|i18n( $tsI )}</span>{/if}</dd></div>
        {/if}
        <div><dt>{'Account'|i18n( $tsI )}</dt><dd>{$ticket.account_label|wash}</dd></div>
        <div><dt>{'Opened by'|i18n( $tsI )}</dt><dd>{$opener|wash}</dd></div>
        {/if}
        <div><dt>{'Opened'|i18n( $tsI )}</dt><dd>{$ticket.created|l10n( 'shortdatetime' )}{if $ticket.source|ne( 'web' )} <span class="a4-badge">{$ticket.source|wash}</span>{/if}</dd></div>
        <div><dt>{'Last post'|i18n( $tsI )}</dt><dd>{$ticket.last_post|l10n( 'shortdatetime' )} <span class="a4-meta">{if $ticket.last_post_staff}{'staff'|i18n( $tsI )}{else}{'customer'|i18n( $tsI )}, {'waiting'|i18n( $tsI )} {$ticket.waiting|wash}{/if}</span></dd></div>
        <div><dt>{'E-mail copies'|i18n( $tsI )}</dt><dd>{if $following}{'You get every post by e-mail.'|i18n( $tsI )}{else}{'You do not follow this ticket.'|i18n( $tsI )}{/if}</dd></div>
    </dl>
    </div>
    {if or( $may_resolve, $may_reopen, $may_set_status )}
    <div class="a4-card-foot">
    <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-status-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        {if $may_set_status}
        <label class="a4-sr-only" for="ts-set-status">{'Change the status'|i18n( $tsI )}</label>
        <select class="a4-input" id="ts-set-status" name="TicketStatus">
        {foreach $staff_choices as $c}<option value="{$c.id|wash}"{if $c.id|eq( $ticket.status )} selected="selected"{/if}>{$c.label|i18n( $tsI )|wash}</option>{/foreach}
        </select>
        <button type="submit" class="a4-btn a4-btn-small" name="TicketSetStatus" value="1" id="ts-set"><span class="a4-icon a4-bi-check-lg" aria-hidden="true"></span>{'Set status'|i18n( $tsI )}</button>
        {elseif $may_resolve}
        <button type="submit" class="a4-btn a4-btn-small" name="TicketResolve" value="1" id="ts-resolve"><span class="a4-icon a4-bi-check-circle-fill" aria-hidden="true"></span>{'Mark as solved'|i18n( $tsI )}</button>
        {elseif $may_reopen}
        <button type="submit" class="a4-btn a4-btn-small" name="TicketReopen" value="1" id="ts-reopen"><span class="a4-icon a4-bi-arrow-counterclockwise" aria-hidden="true"></span>{'Reopen the ticket'|i18n( $tsI )}</button>
        {/if}
    </form>
    </div>
    {/if}
</section>

{if or( $fields|count, $field_form|count )}
<section class="a4-card" aria-labelledby="ts-a4-fields-h" id="ts-fields">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-fields-h">{'Fields'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body a4-stack">
    {if $fields|count}
    <dl class="a4-facts is-rows" id="ts-field-values">
    {foreach $fields as $f}
        <div><dt>{$f.name|wash}{if $f.staff_only} <span class="a4-badge is-warn">{'staff only'|i18n( $tsI )}</span>{/if}</dt>
            <dd id="ts-cf-value-{$f.identifier|wash}">{if $f.empty}<span class="a4-muted">{'Not set'|i18n( $tsI )}</span>{elseif $f.type|eq( 'checkbox' )}{$f.display|i18n( $tsI )|wash}{elseif $f.type|eq( 'textarea' )}{$f.display|wash|nl2br}{else}{$f.display|wash}{/if}</dd></div>
    {/foreach}
    </dl>
    {/if}
    {if $field_form|count}
    <details class="a4-fold" id="ts-fields-change"{if $field_form_open} open="open"{/if}>
        <summary>{'Change the fields'|i18n( $tsI )}</summary>
        <div class="a4-fold-body">
        <form class="a4-form is-wide" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-fields-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            {include uri='design:ticketsystem/parts/field_inputs.tpl' fields=$field_form}
            <div class="a4-actions">
                <button type="submit" class="a4-btn a4-btn-primary" name="TicketFieldsSave" value="1" id="ts-fields-save"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save the fields'|i18n( $tsI )}</button>
            </div>
        </form>
        </div>
    </details>
    {/if}
    </div>
</section>
{/if}

{if $is_staff}
<section class="a4-card" aria-labelledby="ts-a4-work-h" id="ts-work">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-work-h">{'Work on it'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'Changes are recorded in the history; they send no mail to the customer.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body a4-stack">
        {if $field_rights.assignee|ne( 'hidden' )}
        {if $field_rights.assignee|eq( 'readonly' )}
        <p class="a4-meta" id="ts-assignee-readonly">{'Assigned to'|i18n( $tsI )}: {if $ticket.assignee_id}{$ticket.assignee|wash}{else}{'nobody'|i18n( $tsI )}{/if}</p>
        {else}
            <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-assign-form">
                <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
                {if $ticket.assignee_id|ne( $me )}<button type="submit" class="a4-btn a4-btn-small a4-btn-primary" name="TicketClaim" value="1" id="ts-claim"><span class="a4-icon a4-bi-link-45deg" aria-hidden="true"></span>{'Take it'|i18n( $tsI )}</button>{/if}
                <label class="a4-sr-only" for="ts-assignee-select">{'Assign to'|i18n( $tsI )}{if $field_rights.assignee|eq( 'required' )} {'(required)'|i18n( $tsI )}{/if}</label>
                <select class="a4-input" id="ts-assignee-select" name="TicketAssignee">
                    <option value="none"{if $ticket.assignee_id|eq( 0 )} selected="selected"{/if}>{'Nobody'|i18n( $tsI )}</option>
                    {foreach $staff as $tsK => $tsL}<option value="{$tsK}"{if $ticket.assignee_id|eq( $tsK )} selected="selected"{/if}>{$tsL|wash}</option>{/foreach}
                </select>
                <button type="submit" class="a4-btn a4-btn-small" name="TicketAssign" value="1" id="ts-assign"><span class="a4-icon a4-bi-link-45deg" aria-hidden="true"></span>{'Assign'|i18n( $tsI )}</button>
            </form>
        {/if}
        {/if}
        {if $field_rights.priority|ne( 'hidden' )}
        {if $field_rights.priority|eq( 'readonly' )}
        <p class="a4-meta" id="ts-priority-readonly">{'Priority'|i18n( $tsI )}: {$ticket.priority_label|i18n( $tsI )|wash}</p>
        {else}
            <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-priority-form">
                <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
                <label class="a4-sr-only" for="ts-priority-select">{'Priority'|i18n( $tsI )}{if $field_rights.priority|eq( 'required' )} {'(required)'|i18n( $tsI )}{/if}</label>
                <select class="a4-input" id="ts-priority-select" name="TicketPriorityValue">
                {foreach $priorities as $tsK => $tsL}<option value="{$tsK|wash}"{if $ticket.priority|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}
                </select>
                <button type="submit" class="a4-btn a4-btn-small" name="TicketPriority" value="1" id="ts-priority"><span class="a4-icon a4-bi-check-lg" aria-hidden="true"></span>{'Set priority'|i18n( $tsI )}</button>
            </form>
        {/if}
        {/if}
        {if $field_rights.queue|ne( 'hidden' )}
        {if $field_rights.queue|eq( 'readonly' )}
        <p class="a4-meta" id="ts-queue-readonly">{'Queue'|i18n( $tsI )}: {$ticket.category_label|i18n( $tsI )|wash}</p>
        {else}
            <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-queue-form">
                <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
                <label class="a4-sr-only" for="ts-queue-select">{'Queue'|i18n( $tsI )}{if $field_rights.queue|eq( 'required' )} {'(required)'|i18n( $tsI )}{/if}</label>
                <select class="a4-input" id="ts-queue-select" name="TicketQueueValue">
                {foreach $categories as $tsK => $tsL}<option value="{$tsK|wash}"{if $ticket.category|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}
                </select>
                <button type="submit" class="a4-btn a4-btn-small" name="TicketQueue" value="1" id="ts-queue"><span class="a4-icon a4-bi-arrows-move" aria-hidden="true"></span>{'Move'|i18n( $tsI )}</button>
            </form>
        {/if}
        {/if}
    </div>
</section>

<section class="a4-card{if $ticket.escalation|ge( 2 )} is-bad{elseif $ticket.escalation|ge( 1 )} is-attention{/if}" aria-labelledby="ts-a4-sla-h" id="ts-sla">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-sla-h">{'SLA'|i18n( $tsI )}</h2>
        {if $sla}<p class="a4-meta">{$sla.level_label|wash}</p>{/if}</div>
    <div class="a4-card-body">
    {if $sla}
    <dl class="a4-facts is-rows">
        <div><dt>{'First response'|i18n( $tsI )}</dt>
        <dd>{include uri='design:ticketsystem/parts/sla_state.tpl' target=$sla.response}</dd></div>
        <div><dt>{'Resolution'|i18n( $tsI )}</dt>
        <dd>{include uri='design:ticketsystem/parts/sla_state.tpl' target=$sla.resolution}</dd></div>
        <div><dt>{'Escalation'|i18n( $tsI )}</dt>
        <dd>{if $ticket.escalation|ge( 2 )}<span class="a4-badge is-bad">{'level 2: breached'|i18n( $tsI )}</span>{elseif $ticket.escalation|ge( 1 )}<span class="a4-badge is-warn">{'level 1'|i18n( $tsI )}</span>{else}{'none'|i18n( $tsI )}{/if}</dd></div>
    </dl>
    {else}
    <p class="a4-empty">{'This ticket has no SLA target.'|i18n( $tsI )}</p>
    {/if}
    </div>
    {if and( $ticket.escalation|lt( 2 ), $ticket.done|not )}
    <div class="a4-card-foot">
    <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-escalate-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <button type="submit" class="a4-btn a4-btn-small a4-btn-outline-danger" name="TicketEscalate" value="1" id="ts-escalate">{'Escalate'|i18n( $tsI )}</button>
    </form>
    </div>
    {/if}
</section>
{/if}

</div>

<section class="a4-card" aria-labelledby="ts-a4-thread-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-thread-h">{'Conversation'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'%count posts, oldest first. Every post was also e-mailed to the followers.'|i18n( $tsI,, hash( '%count', $posts|count ) )|wash}</p></div>
    <div class="a4-card-body">
    <ol class="a4-timeline" id="ts-posts">
    {foreach $posts as $tsI2 => $p}
        <li class="{if $p.is_staff}is-ok{else}is-info{/if}" id="{if $tsI2|eq( $tsLast )}ts-latest{else}ts-post-{$p.id}{/if}"{if $p.is_staff} data-staff="1"{/if}>
            <time class="a4-timeline-time" datetime="{$p.created|datetime( 'custom', '%Y-%m-%dT%H:%i:%s' )}">{$p.created|l10n( 'shortdatetime' )}</time>
            <div class="a4-timeline-body">
                <strong>{if $p.is_self}{'You'|i18n( $tsI )}{else}{$p.author|wash}{/if}</strong>
                {if $p.is_staff} <span class="a4-badge is-ok">{'Support'|i18n( $tsI )}</span>{/if}
                {if $p.opening} <span class="a4-badge">{'Opening post'|i18n( $tsI )}</span>{/if}
                <div class="a4-ticketsystem-post">{if $p.attribute}{attribute_view_gui attribute=$p.attribute}{/if}</div>
                {if is_set( $attachments.post[$p.id] )}{include uri='design:ticketsystem/parts/files.tpl' files=$attachments.post[$p.id]}{/if}
            </div>
        </li>
    {/foreach}
    </ol>
    </div>
</section>

{if $is_staff}
<section class="a4-card is-soft" aria-labelledby="ts-a4-notes-h" id="ts-notes">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-notes-h">{'Internal notes'|i18n( $tsI )} <span class="a4-badge is-warn">{'staff only'|i18n( $tsI )}</span></h2>
        <p class="a4-meta">{'Customers never see a note: it is not shown to them, never mailed and never in their search.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body a4-stack">
    {if $notes|count}
    <ol class="a4-timeline" id="ts-note-list">
    {foreach $notes as $n}
        <li class="is-warn" id="ts-note-{$n.id}">
            <time class="a4-timeline-time" datetime="{$n.created|datetime( 'custom', '%Y-%m-%dT%H:%i:%s' )}">{$n.created|l10n( 'shortdatetime' )}</time>
            <div class="a4-timeline-body"><strong>{$n.author|wash}</strong>
                <div class="a4-ticketsystem-post">{foreach $n.paragraphs as $tsPara}<p>{foreach $tsPara as $tsN => $tsLine}{if $tsN|gt( 0 )}<br />{/if}{$tsLine|wash}{/foreach}</p>{/foreach}</div>
                {if is_set( $attachments.note[$n.id] )}{include uri='design:ticketsystem/parts/files.tpl' files=$attachments.note[$n.id]}{/if}
            </div>
        </li>
    {/foreach}
    </ol>
    {else}
    <p class="a4-empty">{'No internal notes yet.'|i18n( $tsI )}</p>
    {/if}
    <form class="a4-form is-wide" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-note-form" enctype="multipart/form-data">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <div class="a4-field a4-field-wide">
            <label for="ts-note-body">{'New internal note'|i18n( $tsI )}</label>
            <textarea class="a4-input" id="ts-note-body" name="TicketNoteBody" rows="4"{if is_set( $field_errors.note )} aria-invalid="true" aria-describedby="ts-note-error"{/if}>{$note_draft|wash}</textarea>
            {if is_set( $field_errors.note )}<p class="a4-field-error" id="ts-note-error">{$field_errors.note|i18n( $tsI )|wash}</p>{/if}
        </div>
        {if $attach.enabled}<div class="a4-field a4-field-wide"><label for="ts-note-files">{'Files for staff'|i18n( $tsI )}</label>
            <input class="a4-input" type="file" id="ts-note-files" name="NoteFiles[]" multiple="multiple" accept="{$attach.accept|wash}" /></div>{/if}
        {if $time_enabled}{include uri='design:ticketsystem/parts/time_fields.tpl' prefix='ts-note' error=first_set( $field_errors.note_time, '' ) activity_error=first_set( $field_errors.note_activity, '' ) draft=$time_draft activities=$time_activities activity_default=$time_activity_default auto_text=$time_auto_text}{/if}
        <div class="a4-actions"><button type="submit" class="a4-btn" name="TicketNote" value="1" id="ts-add-note"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save the note'|i18n( $tsI )}</button></div>
    </form>
    </div>
</section>
{/if}

{if $may_reply}
<section class="a4-card" aria-labelledby="ts-a4-reply-h" id="ts-reply">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-reply-h">{if $is_staff}{'Reply to the customer'|i18n( $tsI )}{else}{'Reply'|i18n( $tsI )}{/if}</h2>
        <p class="a4-meta">{'The reply is e-mailed to the customer and everyone following the ticket.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body">
    <form class="a4-form is-wide" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-reply-form" enctype="multipart/form-data">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        {if and( $is_staff, $canned|count )}
        {ezscript_require( array( 'ticketsystem-canned.js' ) )}
        <div class="a4-actions" data-ts-canned data-ts-canned-target="ts-body" data-ts-canned-status="ts-reply-status">
            <label for="ts-canned">{'Canned reply'|i18n( $tsI )}</label>
            <select class="a4-input" id="ts-canned" name="TicketCanned">
                <option value="0">{'None'|i18n( $tsI )}</option>
                {foreach $canned as $tsC}<option value="{$tsC.id}" data-ts-text="{$tsC.text|wash}" data-ts-status="{$tsC.set_status|wash}"{if $tsC.id|eq( $canned_chosen )} selected="selected"{/if}>{$tsC.title|wash}{if $tsC.macro} ({'macro'|i18n( $tsI )}){/if}</option>{/foreach}
            </select>
            <button type="submit" class="a4-btn a4-btn-small" name="TicketInsertCanned" value="1" id="ts-insert-canned" data-ts-canned-insert>{'Insert the text'|i18n( $tsI )}</button>
        </div>
        {/if}
        <div class="a4-field a4-field-wide">
            <label for="ts-body">{'Your reply'|i18n( $tsI )}</label>
            <textarea class="a4-input" id="ts-body" name="TicketBody" rows="8"{if is_set( $field_errors.body )} aria-invalid="true" aria-describedby="ts-body-error"{/if}>{$draft|wash}</textarea>
            {if is_set( $field_errors.body )}<p class="a4-field-error" id="ts-body-error">{$field_errors.body|i18n( $tsI )|wash}</p>{/if}
        </div>
        {if $attach.enabled}
        <div class="a4-field a4-field-wide">
            <label for="ts-files">{'Attachments'|i18n( $tsI )}</label>
            <input class="a4-input" type="file" id="ts-files" name="TicketFiles[]" multiple="multiple" accept="{$attach.accept|wash}" />
            <p class="a4-help">{'Up to %count files, at most %size MB each: %types.'|i18n( $tsI,, hash( '%count', $attach.max_files, '%size', $attach.max_mb, '%types', $attach.types ) )|wash}</p>
        </div>
        {/if}
        {if $time_enabled}{include uri='design:ticketsystem/parts/time_fields.tpl' prefix='ts-reply' error=first_set( $field_errors.time, '' ) activity_error=first_set( $field_errors.activity, '' ) draft=$time_draft activities=$time_activities activity_default=$time_activity_default auto_text=$time_auto_text}{/if}
        {if $is_staff}
        <div class="a4-field">
            <label for="ts-reply-status">{'Status after this reply'|i18n( $tsI )}</label>
            <select class="a4-input" id="ts-reply-status" name="TicketStatus">
            {foreach $reply_choices as $c}<option value="{$c.id|wash}"{if $c.id|eq( $staff_default )} selected="selected"{/if}>{$c.label|i18n( $tsI )|wash}</option>{/foreach}
            </select>
        </div>
        {/if}
        <div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="TicketReply" value="1" id="ts-send"><span class="a4-icon a4-bi-envelope" aria-hidden="true"></span>{'Send the reply'|i18n( $tsI )}</button></div>
    </form>
    </div>
</section>
{else}
<p class="a4-notice is-info" id="ts-closed">{'This ticket is closed. If more help is needed, open a new ticket and mention %number.'|i18n( $tsI,, hash( '%number', $ticket.number ) )|wash}</p>
{/if}

{if or( $may_rate, and( $rating.enabled, $rating.score|gt( 0 ) ) )}
<section class="a4-card" aria-labelledby="ts-a4-rate-h" id="ts-rate">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-rate-h">{'Satisfaction'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body">
    {if $rating.score|gt( 0 )}<p id="ts-rating">{'Rated %score of 5'|i18n( $tsI,, hash( '%score', $rating.score ) )|wash}{if $rating.comment} &middot; {$rating.comment|wash}{/if}</p>{/if}
    {if $may_rate}
    <form class="a4-form" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-rate-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <fieldset class="a4-radios"><legend>{'How did we do?'|i18n( $tsI )}</legend>
        {foreach array( 5, 4, 3, 2, 1 ) as $tsS}<label class="a4-check"><input type="radio" name="TicketRating" value="{$tsS}"{if $rating.score|eq( $tsS )} checked="checked"{/if} /> {$tsS}</label>{/foreach}
        </fieldset>
        <div class="a4-field a4-field-wide"><label for="ts-rate-comment">{'Comment (optional)'|i18n( $tsI )}</label>
            <input class="a4-input" type="text" id="ts-rate-comment" name="TicketRatingComment" maxlength="1000" value="{$rating.comment|wash}" /></div>
        <div class="a4-actions"><button type="submit" class="a4-btn" name="TicketRate" value="1" id="ts-rate-send"><span class="a4-icon a4-bi-envelope" aria-hidden="true"></span>{'Send the rating'|i18n( $tsI )}</button></div>
    </form>
    {/if}
    </div>
</section>
{/if}

{* 1.2: following, watchers and CC (doc/watchers.md) *}
<section class="a4-card" aria-labelledby="ts-a4-watch-h" id="ts-watch">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-watch-h">{'Followers and CC'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'Followers and CC addresses get every post by e-mail; never an internal note.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body a4-stack">
        <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-follow-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            {if $following}<span class="a4-badge is-ok">{'You follow this ticket'|i18n( $tsI )}</span>
            <button type="submit" class="a4-btn a4-btn-small" name="TicketUnfollow" value="1" id="ts-unfollow">{'Stop following'|i18n( $tsI )}</button>
            {else}<button type="submit" class="a4-btn a4-btn-small" name="TicketFollow" value="1" id="ts-follow"><span class="a4-icon a4-bi-bell" aria-hidden="true"></span>{'Follow'|i18n( $tsI )}</button>{/if}
        </form>
        {if $is_staff}
        <div class="a4-table-wrap"><table class="a4-table is-compact" id="ts-watchers">
            <caption class="a4-sr-only">{'Followers'|i18n( $tsI )}</caption>
            <thead><tr><th scope="col">{'Follower'|i18n( $tsI )}</th><th scope="col">{'Role'|i18n( $tsI )}</th><th scope="col"><span class="a4-sr-only">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
            <tbody>
            {foreach $watchers as $w}
            <tr><td>{$w.name|wash}{if $w.may_read|not} <span class="a4-badge is-warn">{'no access: gets no mail'|i18n( $tsI )}</span>{/if}</td>
                <td>{if $w.is_opener}{'opener'|i18n( $tsI )}{elseif $w.is_staff}{'staff'|i18n( $tsI )}{else}{'customer'|i18n( $tsI )}{/if}</td>
                <td class="a4-end">{if and( $w.is_staff, $w.is_opener|not, $w.user_id|ne( $me ) )}
                <form method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="TicketWatcherID" value="{$w.user_id}" />
                    <button type="submit" class="a4-btn a4-btn-small a4-btn-ghost" name="TicketWatchRemove" value="1"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Remove'|i18n( $tsI )}</button></form>{/if}</td></tr>
            {/foreach}
            </tbody>
        </table></div>
        <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-watch-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            <label for="ts-watcher">{'Add a staff member'|i18n( $tsI )}</label>
            <select class="a4-input" id="ts-watcher" name="TicketWatcher">
            {foreach $staff as $tsK => $tsL}<option value="{$tsK}">{$tsL|wash}</option>{/foreach}
            </select>
            <button type="submit" class="a4-btn a4-btn-small" name="TicketWatchAdd" value="1" id="ts-watch-add"><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span>{'Add as watcher'|i18n( $tsI )}</button>
        </form>
        {/if}
        <h3 class="a4-h3" id="ts-cc-h">{'CC addresses'|i18n( $tsI )}</h3>
        {if $cc|count}
        <ul class="a4-chips" id="ts-cc" aria-labelledby="ts-cc-h">
        {foreach $cc as $c}<li class="a4-tag"><span>{$c.email|wash}</span>{if $may_cc}
            <form method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="TicketCcID" value="{$c.id}" />
            <button type="submit" class="a4-btn a4-btn-small a4-btn-ghost" name="TicketCcRemove" value="1" aria-label="{'Remove %address'|i18n( $tsI,, hash( '%address', $c.email ) )|wash}"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Remove'|i18n( $tsI )}</button></form>{/if}</li>{/foreach}
        </ul>
        {else}
        <p class="a4-empty">{'No CC addresses.'|i18n( $tsI )}</p>
        {/if}
        {if and( $may_cc, $cc|count|lt( $max_cc ) )}
        <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-cc-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            <label for="ts-cc-address">{'Add a CC address'|i18n( $tsI )}</label>
            <input class="a4-input" type="email" id="ts-cc-address" name="TicketCcAddress" maxlength="254" autocomplete="off" />
            <button type="submit" class="a4-btn a4-btn-small" name="TicketCcAdd" value="1" id="ts-cc-add"><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span>{'Add'|i18n( $tsI )}</button>
        </form>
        <p class="a4-help">{'A CC address only gets copies: it cannot open the ticket and its answers do not become posts.'|i18n( $tsI )}</p>
        {/if}
    </div>
</section>

{if $time_enabled}
{* 1.2: time tracking (doc/time-tracking.md) *}
<section class="a4-card" aria-labelledby="ts-a4-time-h" id="ts-time">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-time-h">{'Time'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'%total in all, %billable billable'|i18n( $tsI,, hash( '%total', $time_total, '%billable', $time_billable ) )|wash}{if $time_covered} &middot; {'covered by %level'|i18n( $tsI,, hash( '%level', $time_covered ) )|wash}{/if}</p></div>
    {if $time_entries|count}
    <div class="a4-table-wrap"><table class="a4-table is-compact" id="ts-time-entries">
        <thead><tr><th scope="col">{'Date'|i18n( $tsI )}</th><th scope="col">{'Staff'|i18n( $tsI )}</th><th scope="col" class="a4-num">{'Time'|i18n( $tsI )}</th>
            {if $time_activity_column}<th scope="col">{'Activity'|i18n( $tsI )}</th>{/if}
            <th scope="col">{'Billable'|i18n( $tsI )}</th><th scope="col">{'With'|i18n( $tsI )}</th><th scope="col">{'Remark'|i18n( $tsI )}</th><th scope="col"><span class="a4-sr-only">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
        <tbody>
        {foreach $time_entries as $e}
        <tr><td class="a4-nowrap">{$e.work_date|l10n( 'shortdate' )}</td><td>{$e.user|wash}</td><td class="a4-num">{$e.label|wash}</td>
            {if $time_activity_column}<td>{$e.activity_name|wash}</td>{/if}
            <td>{if $e.billable}<span class="a4-badge is-warn">{'billable'|i18n( $tsI )}</span>{else}{'no'|i18n( $tsI )}{/if}{if $e.billed} <span class="a4-badge is-ok">{'billed'|i18n( $tsI )}</span>{/if}</td>
            <td>{if $e.note_id}<a href="#ts-note-{$e.note_id}">{'a note'|i18n( $tsI )}</a>{elseif $e.post_id}<a href="#ts-post-{$e.post_id}">{'a reply'|i18n( $tsI )}</a>{/if}</td>
            <td>{$e.remark|wash}</td>
            <td class="a4-end">{if $e.billed|not}<form method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="TicketTimeID" value="{$e.id}" />
                <button type="submit" class="a4-btn a4-btn-small a4-btn-ghost" name="TicketTimeRemove" value="1"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Remove'|i18n( $tsI )}</button></form>{/if}</td></tr>
        {/foreach}
        </tbody>
    </table></div>
    {else}
    <div class="a4-card-body"><p class="a4-empty">{'No time recorded yet. Record it with a reply or an internal note.'|i18n( $tsI )}</p></div>
    {/if}
</section>
{/if}

{if $is_staff}
{* 1.2: merge and split (doc/merge-split.md) *}
<section class="a4-card" aria-labelledby="ts-a4-merge-h" id="ts-merge">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-merge-h">{'Merge or split'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'Only tickets of the same customer account can be merged. Nothing is mailed; both histories record it.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body a4-stack">
        <form class="a4-actions" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-merge-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            <label for="ts-merge-into">{'Merge this ticket into ticket number'|i18n( $tsI )}</label>
            <input class="a4-input" type="text" id="ts-merge-into" name="TicketMergeInto" maxlength="32" autocomplete="off" placeholder="{$ticket.number|wash}" />
            <button type="submit" class="a4-btn a4-btn-small a4-btn-outline-danger" name="TicketMerge" value="1" id="ts-merge-send">{'Merge'|i18n( $tsI )}</button>
        </form>
        <p class="a4-help">{'Its posts, files, notes, time and followers move to the other ticket; this number then leads there.'|i18n( $tsI )}</p>
        {if $splittable|count}
        <form class="a4-form is-wide" method="post" action={concat( 'ticketsystem/view/', $ticket.number )|ezurl} id="ts-split-form">
            <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
            <div class="a4-radios" role="group" aria-labelledby="ts-split-h"><p class="a4-label" id="ts-split-h">{'Replies that become a new ticket'|i18n( $tsI )}</p>
            {foreach $splittable as $sp}<label class="a4-check"><input type="checkbox" name="TicketSplitPosts[]" value="{$sp.id}" /> <span>{$sp.created|l10n( 'shortdatetime' )} &middot; {$sp.author|wash}</span></label>{/foreach}
            </div>
            <div class="a4-field a4-field-wide"><label for="ts-split-subject">{'Subject of the new ticket'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" id="ts-split-subject" name="TicketSplitSubject" maxlength="200" autocomplete="off" /></div>
            <div class="a4-actions"><button type="submit" class="a4-btn a4-btn-small" name="TicketSplit" value="1" id="ts-split-send">{'Split off'|i18n( $tsI )}</button></div>
        </form>
        {/if}
    </div>
</section>
{/if}

{if and( $is_staff, $history|count )}
<section class="a4-card" aria-labelledby="ts-a4-history-h" id="ts-history">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-a4-history-h">{'History'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body">
    <ol class="a4-timeline">
    {foreach $history as $h}
        <li class="{if $h.kind|eq( 'escalate' )}is-bad{elseif $h.kind|eq( 'note' )}is-warn{else}is-info{/if}">
            <time class="a4-timeline-time" datetime="{$h.created|datetime( 'custom', '%Y-%m-%dT%H:%i:%s' )}">{$h.created|l10n( 'shortdatetime' )}</time>
            <div class="a4-timeline-body">{include uri='design:ticketsystem/parts/event.tpl' event=$h}</div>
        </li>
    {/foreach}
    </ol>
    </div>
</section>
{/if}

{include uri='design:ticketsystem/parts/admin_close.tpl'}
{undef $tsI $tsLast}
