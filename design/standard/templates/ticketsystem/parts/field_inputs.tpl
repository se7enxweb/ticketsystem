{* The custom fields of a ticket form: one row per field of $fields (ticketsystemFields::formRows()). Every field shown
   also sends TicketFieldSent[<identifier>], so an unchecked box or an emptied list counts as a change and a field that
   was not shown is never touched. No inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{foreach $fields as $f}
    <input type="hidden" name="TicketFieldSent[{$f.identifier|wash}]" value="1" />
    {if $f.type|eq( 'multichoice' )}
    <fieldset class="ktl-field ts-field"{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{/if}>
        <legend>{$f.name|wash}{if $f.required} <span aria-hidden="true">*</span>{/if}{if $f.staff_only} <span class="ktl-muted ktl-small ts-muted ts-small">({'staff only'|i18n( $tsI )})</span>{/if}</legend>
        {foreach $f.choices as $tsKey => $tsLabel}
        <label><input type="checkbox" name="{$f.input|wash}[]" value="{$tsKey|wash}"{if $f.value|contains( $tsKey )} checked="checked"{/if} /> {$tsLabel|wash}</label>
        {/foreach}
        {if $f.description}<p class="ktl-muted ktl-small ts-muted ts-small" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="ktl-field-error ts-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </fieldset>
    {elseif $f.type|eq( 'checkbox' )}
    <div class="ktl-field ts-field">
        <label><input type="checkbox" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" value="1"{if $f.value|eq( '1' )} checked="checked"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if} /> {$f.name|wash}{if $f.required} <span aria-hidden="true">*</span>{/if}</label>
        {if $f.description}<p class="ktl-muted ktl-small ts-muted ts-small" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="ktl-field-error ts-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </div>
    {else}
    <div class="ktl-field ts-field">
        <label for="ts-cf-{$f.identifier|wash}">{$f.name|wash}{if $f.required} <span aria-hidden="true">*</span>{/if}{if $f.staff_only} <span class="ktl-muted ktl-small ts-muted ts-small">({'staff only'|i18n( $tsI )})</span>{/if}</label>
        {if $f.type|eq( 'textarea' )}
        <textarea class="ktl-input ts-input{if $f.error} is-invalid{/if}" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" rows="5"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>{$f.value|wash}</textarea>
        {elseif $f.type|eq( 'choice' )}
        <select class="ktl-input ts-input{if $f.error} is-invalid{/if}" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>
            <option value="">{'Not set'|i18n( $tsI )}</option>
            {foreach $f.choices as $tsKey => $tsLabel}<option value="{$tsKey|wash}"{if $f.value|eq( $tsKey )} selected="selected"{/if}>{$tsLabel|wash}</option>{/foreach}
        </select>
        {elseif $f.type|eq( 'user' )}
        <select class="ktl-input ts-input{if $f.error} is-invalid{/if}" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>
            <option value="">{'Nobody'|i18n( $tsI )}</option>
            {foreach $f.staff as $tsKey => $tsLabel}<option value="{$tsKey|wash}"{if $f.value|eq( $tsKey )} selected="selected"{/if}>{$tsLabel|wash}</option>{/foreach}
        </select>
        {else}
        <input class="ktl-input ts-input{if $f.error} is-invalid{/if}" type="{if $f.type|eq( 'number' )}number{elseif $f.type|eq( 'date' )}date{else}text{/if}" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" value="{$f.value|wash}"{if $f.type|eq( 'number' )} step="{$f.step|wash}"{/if}{if $f.type|eq( 'text' )} maxlength="255"{/if}{if $f.required} required="required"{/if} autocomplete="off"{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if} />
        {/if}
        {if $f.description}<p class="ktl-muted ktl-small ts-muted ts-small" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="ktl-field-error ts-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </div>
    {/if}
{/foreach}
{undef $tsI}
