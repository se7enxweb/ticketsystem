{* ticketsystem/rules/<section> in the administration (doc/transitions.md): which status changes each role may make in
   a queue. Sections: transitions (status changes) and fields (field rights). Input: $section, $roles (id => name), $role, $queues (identifier => label, "*" every queue), $queue,
   $queue_param, $queue_params (queue => (queue) parameter), $governed (queue => bool), $sources and $targets (id, label), $matrix (from => targets), $queue_has_rows,
   $stale, $may_edit, the form token. Only the shared admin4 components; no inline CSS. *}
{def $tsI = 'extension/ticketsystem'
     $tsQ = ''
     $tsCur = ''
     $tsModeLabels = hash( 'editable', 'Editable', 'required', 'Required', 'readonly', 'Read only', 'hidden', 'Hidden' )}
{include uri='design:ticketsystem/parts/admin_open.tpl' title='Rules'|i18n( $tsI ) sub='Which status changes each role may make in a queue. A queue without rules follows today\'s rules.'|i18n( $tsI )}

<ul class="a4-tabs" aria-label="{'Sections'|i18n( $tsI )|wash}">
{foreach hash( 'transitions', 'Status changes', 'fields', 'Field rights' ) as $tsK => $tsL}
    <li>{if $section|eq( $tsK )}<span class="is-current" aria-current="page">{$tsL|i18n( $tsI )|wash}</span>{else}<a href={concat( 'ticketsystem/rules/', $tsK, cond( $role, concat( '/(role)/', $role ), '' ), cond( $queue_param, concat( '/(queue)/', $queue_param ), '' ) )|ezurl}>{$tsL|i18n( $tsI )|wash}</a>{/if}</li>
{/foreach}
</ul>

<section class="a4-card" aria-labelledby="ts-r-queues-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-queues-h">{'Queues'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body"><ul class="a4-plain a4-stack" id="ts-r-queues">
    {foreach $queues as $tsK => $tsL}
        {set $tsQ = $queue_params[$tsK]}
        <li>{if $queue|eq( $tsK )}<strong aria-current="page">{$tsL|i18n( $tsI )|wash}</strong>{else}<a href={concat( 'ticketsystem/rules/', $section, cond( $role, concat( '/(role)/', $role ), '' ), '/(queue)/', $tsQ )|ezurl}>{$tsL|i18n( $tsI )|wash}</a>{/if}
            {if $governed[$tsK]}<span class="a4-badge is-warn">{'rules apply'|i18n( $tsI )}</span>{else}<span class="a4-badge">{'today\'s rules'|i18n( $tsI )}</span>{/if}</li>
    {/foreach}
    </ul></div>
</section>

{if $queue|ne( '' )}
<section class="a4-card" aria-labelledby="ts-r-roles-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-roles-h">{'Roles'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body"><ul class="a4-plain a4-stack" id="ts-r-roles">
    {foreach $roles as $tsK => $tsL}
        <li>{if $role|eq( $tsK )}<strong aria-current="page">{$tsL|wash}</strong>{else}<a href={concat( 'ticketsystem/rules/', $section, '/(role)/', $tsK, '/(queue)/', $queue_param )|ezurl}>{$tsL|wash}</a>{/if}</li>
    {/foreach}
    </ul></div>
</section>

{if and( $may_edit, $section|eq( 'transitions' ) )}
<section class="a4-card" aria-labelledby="ts-r-queue-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-queue-h">{$queues[$queue]|i18n( $tsI )|wash}</h2></div>
    <div class="a4-card-body a4-stack">
    {if $queue_has_rows|not}
    <form method="post" action={concat( 'ticketsystem/rules/', $section, '/(queue)/', $queue_param )|ezurl} id="ts-r-seed">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="RulesQueue" value="{$queue|wash}" />
        <button type="submit" class="a4-btn a4-btn-primary" name="RulesSeed" value="1"><span class="a4-icon a4-bi-check2-square" aria-hidden="true"></span>{'Start from today\'s rules'|i18n( $tsI )}</button>
    </form>
    {else}
    <form method="post" action={concat( 'ticketsystem/rules/', $section, '/(queue)/', $queue_param )|ezurl} id="ts-r-reset">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="RulesQueue" value="{$queue|wash}" />
        <label class="a4-check"><input type="checkbox" name="RulesResetConfirm" value="1" required /> <span>{'Remove every rule of this queue'|i18n( $tsI )}</span></label>
        <button type="submit" class="a4-btn a4-btn-outline-danger" name="RulesReset" value="1"><span class="a4-icon a4-bi-arrow-counterclockwise" aria-hidden="true"></span>{'Back to today\'s rules'|i18n( $tsI )}</button>
    </form>
    {/if}
    </div>
</section>
{/if}

{if and( $role, $section|eq( 'transitions' ) )}
<section class="a4-card" aria-labelledby="ts-r-matrix-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-matrix-h">{'Status changes of %role in %queue'|i18n( $tsI,, hash( '%role', $roles[$role], '%queue', $queues[$queue] ) )|wash}</h2></div>
    <form method="post" action={concat( 'ticketsystem/rules/', $section, '/(role)/', $role, '/(queue)/', $queue_param )|ezurl} id="ts-r-matrix">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="RulesRole" value="{$role|wash}" /><input type="hidden" name="RulesQueue" value="{$queue|wash}" />
    <fieldset class="a4-card-body"{if $may_edit|not} disabled="disabled"{/if}>
    <p class="a4-meta">{'Saving with nothing ticked allows this role no status change in this queue. When no role has rules left, the queue follows today\'s rules again.'|i18n( $tsI )}</p>
    <div class="a4-table-wrap"><table class="a4-table is-compact">
        <caption>{'From (rows) to (columns)'|i18n( $tsI )}</caption>
        <thead><tr><th scope="col">{'From'|i18n( $tsI )}</th>{foreach $targets as $tsT}<th scope="col">{$tsT.label|i18n( $tsI )|wash}</th>{/foreach}</tr></thead>
        <tbody>
        {foreach $sources as $tsS}
        <tr><td>{$tsS.label|i18n( $tsI )|wash}</td>
            {foreach $targets as $tsT}<td>{if $tsS.id|ne( $tsT.id )}<input type="checkbox" name="Transition[{$tsS.id|wash}][]" value="{$tsT.id|wash}" aria-label="{concat( $tsS.label|i18n( $tsI ), ' → ', $tsT.label|i18n( $tsI ) )|wash}"{if and( is_set( $matrix[$tsS.id] ), $matrix[$tsS.id]|contains( $tsT.id ) )} checked="checked"{/if} />{/if}</td>{/foreach}</tr>
        {/foreach}
        </tbody>
    </table></div>
    {if $may_edit}<div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="RulesSave" value="1" id="ts-r-save"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save'|i18n( $tsI )}</button></div>{/if}
    </fieldset>
    </form>
</section>
{/if}
{/if}

{if and( $queue|ne( '' ), $role, $section|eq( 'fields' ) )}
<section class="a4-card" aria-labelledby="ts-r-fields-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-fields-h">{'Field rights of %role in %queue'|i18n( $tsI,, hash( '%role', $roles[$role], '%queue', $queues[$queue] ) )|wash}</h2>
        <p class="a4-meta">{'A rule only narrows what the person may do anyway. "No rule" leaves the field as it is; a rule for "Every status" applies where no rule names the ticket\'s status.'|i18n( $tsI )}</p></div>
    <form method="post" action={concat( 'ticketsystem/rules/', $section, '/(role)/', $role, '/(queue)/', $queue_param )|ezurl} id="ts-r-fields">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="RulesRole" value="{$role|wash}" /><input type="hidden" name="RulesQueue" value="{$queue|wash}" />
    <fieldset class="a4-card-body"{if $may_edit|not} disabled="disabled"{/if}>
    <div class="a4-table-wrap"><table class="a4-table is-compact">
        <caption>{'Field (rows) by status (columns)'|i18n( $tsI )}</caption>
        <thead><tr><th scope="col">{'Field'|i18n( $tsI )}</th>{foreach $fields.statuses as $tsS}<th scope="col">{$tsS.label|i18n( $tsI )|wash}</th>{/foreach}</tr></thead>
        <tbody>
        {foreach $fields.fields as $tsF => $tsFL}
        <tr><td>{$tsFL|i18n( $tsI )|wash}</td>
            {foreach $fields.statuses as $tsS}{set $tsCur = cond( and( is_set( $fields.rules[$tsF] ), is_set( $fields.rules[$tsF][$tsS.id] ) ), $fields.rules[$tsF][$tsS.id], '' )}<td><select class="a4-select" name="FieldMode[{$tsF|wash}][{$tsS.id|wash}]" aria-label="{concat( $tsFL|i18n( $tsI ), ', ', $tsS.label|i18n( $tsI ) )|wash}">
                <option value=""{if $tsCur|eq( '' )} selected="selected"{/if}>{'No rule'|i18n( $tsI )}</option>
                {foreach $fields.modes as $tsM}<option value="{$tsM|wash}"{if $tsCur|eq( $tsM )} selected="selected"{/if}>{$tsModeLabels[$tsM]|i18n( $tsI )|wash}</option>{/foreach}
            </select></td>{/foreach}</tr>
        {/foreach}
        </tbody>
    </table></div>
    {if $may_edit}<div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="RulesSaveFields" value="1" id="ts-r-save-fields"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save'|i18n( $tsI )}</button></div>{/if}
    </fieldset>
    </form>
</section>
{/if}

{if $queue|eq( '' )}
<p class="a4-meta" id="ts-r-choose">{'Choose a queue to see its rules.'|i18n( $tsI )}</p>
{/if}
{if $stale|count}
<section class="a4-card" aria-labelledby="ts-r-stale-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-r-stale-h">{'Stale rules'|i18n( $tsI )}</h2>
        <p class="a4-meta">{'These rules have no effect.'|i18n( $tsI )}</p></div>
    <div class="a4-card-body a4-stack">
    <div class="a4-table-wrap"><table class="a4-table is-compact">
        <thead><tr><th scope="col">{'Role'|i18n( $tsI )}</th><th scope="col">{'Queue'|i18n( $tsI )}</th><th scope="col">{'Rule'|i18n( $tsI )}</th><th scope="col">{'Why'|i18n( $tsI )}</th></tr></thead>
        <tbody>{foreach $stale as $tsR}<tr><td>{if $tsR.role}{$tsR.role|wash}{else}#{$tsR.role_id|wash}{/if}</td><td>{$tsR.queue|wash}</td>
        <td>{if $tsR.kind|eq( 'field' )}{'Field %field in status %status: %mode'|i18n( $tsI,, hash( '%field', $tsR.field, '%status', $tsR.from_status, '%mode', $tsR.mode ) )|wash}{else}{'Status change %from to %to'|i18n( $tsI,, hash( '%from', $tsR.from_status, '%to', $tsR.to_status ) )|wash}{/if}</td>
        <td>{foreach $tsR.reasons as $tsW}{$tsW|i18n( $tsI )|wash}{delimiter}; {/delimiter}{/foreach}</td></tr>{/foreach}</tbody>
    </table></div>
    {if $may_edit}<form method="post" action={concat( 'ticketsystem/rules/', $section )|ezurl} id="ts-r-stale">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <button type="submit" class="a4-btn a4-btn-outline-danger" name="RulesRemoveStale" value="1"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Remove the stale rules'|i18n( $tsI )}</button>
    </form>{/if}
    </div>
</section>
{/if}
{include uri='design:ticketsystem/parts/admin_close.tpl'}
{undef $tsI $tsQ $tsCur $tsModeLabels}
