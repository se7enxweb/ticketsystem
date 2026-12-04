{* ticketsystem/notifications (doc/notifications.md): the mail preferences of the signed-in user.
   Input: $pref (scope, delivery, assignment, sla), $custom, $is_staff, $options (key => value => label), $defaults,
   the form token. Only the shared admin components (.a4-*). *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/admin_open.tpl' title='Notification settings'|i18n( $tsI )
         sub='Choose which ticket mails you get and when.'|i18n( $tsI )}

<section class="a4-card" aria-labelledby="ts-n-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-n-h">{'Your mails'|i18n( $tsI )}</h2></div>
    <div class="a4-card-body">
    {if $custom|not}<p class="a4-muted" id="ts-n-default">{'(default of the site)'|i18n( $tsI )}</p>{/if}
    <form class="a4-form is-wide" method="post" action={'ticketsystem/notifications'|ezurl} id="ts-notify-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <fieldset class="a4-radios" id="ts-n-scope"><legend>{'Ticket mails'|i18n( $tsI )}</legend>
            {foreach $options.scope as $tsK => $tsL}<label class="a4-check"><input type="radio" name="TicketNotifyScope" value="{$tsK|wash}"{if $pref.scope|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
            {/foreach}</fieldset>
        <fieldset class="a4-radios" id="ts-n-delivery"><legend>{'Delivery'|i18n( $tsI )}</legend>
            {foreach $options.delivery as $tsK => $tsL}<label class="a4-check"><input type="radio" name="TicketNotifyDelivery" value="{$tsK|wash}"{if $pref.delivery|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
            {/foreach}</fieldset>
        {if $is_staff}
        <fieldset class="a4-radios" id="ts-n-assignment"><legend>{'Assignment notices'|i18n( $tsI )}</legend>
            {foreach $options.assignment as $tsK => $tsL}<label class="a4-check"><input type="radio" name="TicketNotifyAssignment" value="{$tsK|wash}"{if $pref.assignment|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
            {/foreach}</fieldset>
        <fieldset class="a4-radios" id="ts-n-sla"><legend>{'SLA alerts'|i18n( $tsI )}</legend>
            {foreach $options.sla as $tsK => $tsL}<label class="a4-check"><input type="radio" name="TicketNotifySla" value="{$tsK|wash}"{if $pref.sla|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
            {/foreach}</fieldset>
        {/if}
        <p class="a4-muted" id="ts-n-always">{'Some mails always arrive: replies to a ticket you opened as a customer, and SLA breaches and escalations addressed to you.'|i18n( $tsI )}</p>
        <div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="TicketNotifySave" value="1" id="ts-n-save"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save'|i18n( $tsI )}</button>
            <button type="submit" class="a4-btn a4-btn-ghost" name="TicketNotifyReset" value="1" id="ts-n-reset"><span class="a4-icon a4-bi-arrow-counterclockwise" aria-hidden="true"></span>{'Back to the default'|i18n( $tsI )}</button></div>
    </form>
    </div>
</section>

{include uri='design:ticketsystem/parts/admin_close.tpl'}
{undef $tsI}
