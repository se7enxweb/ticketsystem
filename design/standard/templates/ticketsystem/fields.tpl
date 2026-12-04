{* ticketsystem/fields (doc/custom-fields.md): the custom fields of tickets, the form of one; the administration has its
   own (design admin4). Without the policy "fields" the page is read only.
   Input: $fields (id, identifier, name, type, categories, scope, required, staff_only, searchable, retired, position,
   values), $edit, $values, $field_errors, $queue, $categories, $types, $may_manage, the form token. No inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/open.tpl'}
<div class="ktl-pagehead ts-pagehead"><div><h1 class="ktl-h1 ts-h1">{'Custom fields'|i18n( $tsI )}</h1>
    <p class="ktl-lede ts-lede">{'Extra entries on a ticket, for one queue or for all of them; some for staff only.'|i18n( $tsI )}</p></div>
    {if and( $edit|not, $may_manage )}<p class="ktl-actions ts-actions"><a class="ktl-btn is-primary ts-btn is-primary" id="ts-f-new" href={'ticketsystem/fields/(edit)/new'|ezurl}>{'New field'|i18n( $tsI )}</a></p>{/if}</div>

{if $edit}
<section class="ktl-card ts-card" aria-labelledby="ts-fields-form-h">
<div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-fields-form-h">{if $values.id}{'Change the field'|i18n( $tsI )}{else}{'New field'|i18n( $tsI )}{/if}</h2></div>
<form class="ktl-form ts-form" method="post" action={'ticketsystem/fields'|ezurl} id="ts-fields-form">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="FieldID" value="{$values.id}" />
    <fieldset{if $may_manage|not} disabled="disabled"{/if}>
    <div class="ktl-field ts-field"><label for="ts-f-identifier">{'Identifier'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.identifier )} is-invalid{/if}" type="text" id="ts-f-identifier" name="FieldIdentifier" maxlength="29" pattern="[a-z][a-z0-9_]*" required value="{$values.identifier|wash}"{if $values.id} readonly="readonly"{/if}{if is_set( $field_errors.identifier )} aria-invalid="true" aria-describedby="ts-f-identifier-e"{/if} />
        {if is_set( $field_errors.identifier )}<p class="ktl-field-error ts-field-error" id="ts-f-identifier-e">{$field_errors.identifier|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-name">{'Name'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.name )} is-invalid{/if}" type="text" id="ts-f-name" name="FieldName" maxlength="100" required value="{$values.name|wash}"{if is_set( $field_errors.name )} aria-invalid="true" aria-describedby="ts-f-name-e"{/if} />
        {if is_set( $field_errors.name )}<p class="ktl-field-error ts-field-error" id="ts-f-name-e">{$field_errors.name|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-description">{'Help text'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.description )} is-invalid{/if}" type="text" id="ts-f-description" name="FieldDescription" maxlength="255" value="{$values.description|wash}"{if is_set( $field_errors.description )} aria-invalid="true" aria-describedby="ts-f-description-e"{/if} />
        {if is_set( $field_errors.description )}<p class="ktl-field-error ts-field-error" id="ts-f-description-e">{$field_errors.description|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-type">{'Type'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input" id="ts-f-type" name="FieldType"{if is_set( $field_errors.field_type )} aria-invalid="true" aria-describedby="ts-f-type-e"{/if}>
        {foreach $types as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.field_type|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select>
        {if is_set( $field_errors.field_type )}<p class="ktl-field-error ts-field-error" id="ts-f-type-e">{$field_errors.field_type|i18n( $tsI )|wash}</p>{/if}</div>
    <fieldset class="ktl-field ts-field" id="ts-f-queues"><legend>{'Queues'|i18n( $tsI )}</legend>
        {foreach $categories as $tsK => $tsL}<label><input type="checkbox" name="FieldCategories[]" value="{$tsK|wash}"{if $values.categories|contains( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label> {/foreach}
        <p class="ktl-muted ts-muted">{'No queue ticked: the field applies to every queue.'|i18n( $tsI )}</p></fieldset>
    <div class="ktl-field ts-field"><label for="ts-f-maxlength">{'Text: maximum length'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.max_length )} is-invalid{/if}" type="text" inputmode="numeric" id="ts-f-maxlength" name="FieldMaxLength" value="{$values.max_length|wash}"{if is_set( $field_errors.max_length )} aria-invalid="true" aria-describedby="ts-f-maxlength-e"{/if} />
        {if is_set( $field_errors.max_length )}<p class="ktl-field-error ts-field-error" id="ts-f-maxlength-e">{$field_errors.max_length|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-decimals">{'Number: decimal places'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.decimals )} is-invalid{/if}" type="text" inputmode="numeric" id="ts-f-decimals" name="FieldDecimals" value="{$values.decimals|wash}"{if is_set( $field_errors.decimals )} aria-invalid="true" aria-describedby="ts-f-decimals-e"{/if} />
        {if is_set( $field_errors.decimals )}<p class="ktl-field-error ts-field-error" id="ts-f-decimals-e">{$field_errors.decimals|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-min">{'Number: minimum'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.min )} is-invalid{/if}" type="text" inputmode="decimal" id="ts-f-min" name="FieldMin" value="{$values.min|wash}"{if is_set( $field_errors.min )} aria-invalid="true" aria-describedby="ts-f-min-e"{/if} />
        {if is_set( $field_errors.min )}<p class="ktl-field-error ts-field-error" id="ts-f-min-e">{$field_errors.min|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-max">{'Number: maximum'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.max )} is-invalid{/if}" type="text" inputmode="decimal" id="ts-f-max" name="FieldMax" value="{$values.max|wash}"{if is_set( $field_errors.max )} aria-invalid="true" aria-describedby="ts-f-max-e"{/if} />
        {if is_set( $field_errors.max )}<p class="ktl-field-error ts-field-error" id="ts-f-max-e">{$field_errors.max|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-choices">{'Choices (for the types Choice and Multiple choice)'|i18n( $tsI )}</label>
        <textarea class="ktl-input ts-input ts-textarea{if is_set( $field_errors.choices )} is-invalid{/if}" id="ts-f-choices" name="FieldChoices" rows="6" aria-describedby="ts-f-choices-h{if is_set( $field_errors.choices )} ts-f-choices-e{/if}"{if is_set( $field_errors.choices )} aria-invalid="true"{/if}>{$values.choices|wash}</textarea>
        <p class="ktl-muted ts-muted" id="ts-f-choices-h">{'One choice per line, as key=Label; a line without = gets a key made from its label.'|i18n( $tsI )}</p>
        {if is_set( $field_errors.choices )}<p class="ktl-field-error ts-field-error" id="ts-f-choices-e">{$field_errors.choices|i18n( $tsI )|wash}</p>{/if}</div>
    <div class="ktl-field ts-field"><label for="ts-f-position">{'Position'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input" type="text" inputmode="numeric" id="ts-f-position" name="FieldPosition" value="{$values.position|wash}" /></div>
    <label><input type="checkbox" name="FieldRequired" value="1"{if $values.required} checked="checked"{/if} /> {'Required on the form that shows it'|i18n( $tsI )}</label>
    <label><input type="checkbox" name="FieldStaffOnly" value="1"{if $values.staff_only} checked="checked"{/if} /> {'For staff only: customers neither see nor set it'|i18n( $tsI )}</label>
    <label><input type="checkbox" name="FieldSearchable" value="1"{if $values.searchable} checked="checked"{/if} /> {'Searchable'|i18n( $tsI )}</label>
    </fieldset>
    {if $may_manage}<p class="ktl-actions ts-actions"><button type="submit" class="ktl-btn is-primary ts-btn is-primary" name="FieldSave" value="1" id="ts-f-save">{'Save'|i18n( $tsI )}</button> <a class="ktl-btn is-ghost ts-btn is-ghost" href={'ticketsystem/fields'|ezurl}>{'Cancel'|i18n( $tsI )}</a></p>
    {else}<p class="ktl-muted ts-muted">{'You can look at the field but not change it.'|i18n( $tsI )}</p>{/if}
</form>
</section>
{else}
<section class="ktl-card ts-card" aria-label="{'Queues'|i18n( $tsI )|wash}">
<form class="ktl-form ts-form" method="post" action={'ticketsystem/fields'|ezurl} id="ts-fields-filter">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
    <div class="ktl-field ts-field"><label for="ts-f-filter">{'Show the fields of'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input" id="ts-f-filter" name="FieldQueue"><option value="">{'Every queue'|i18n( $tsI )}</option>
        {foreach $categories as $tsK => $tsL}<option value="{$tsK|wash}"{if $queue|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select></div>
    <p class="ktl-actions ts-actions"><button type="submit" class="ktl-btn ts-btn" name="FieldFilter" value="1">{'Show'|i18n( $tsI )}</button></p>
</form>
</section>
<section class="ktl-card ts-card" aria-labelledby="ts-fields-list-h">
    <div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-fields-list-h">{'The custom fields'|i18n( $tsI )}</h2></div>
{if $fields|count}
    <div class="ktl-table-wrap ts-table-wrap"><table class="ktl-table ts-table" id="ts-fields-list">
        <thead><tr><th scope="col">{'Name'|i18n( $tsI )}</th><th scope="col">{'Type'|i18n( $tsI )}</th><th scope="col">{'Queues'|i18n( $tsI )}</th><th scope="col">{'Flags'|i18n( $tsI )}</th><th scope="col" class="ktl-num">{'In use'|i18n( $tsI )}</th><th scope="col"><span class="ktl-muted ts-muted">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
        <tbody>{foreach $fields as $f}<tr data-ts-field-id="{$f.id}">
            <td data-label="{'Name'|i18n( $tsI )|wash}"><strong>{$f.name|wash}</strong> <code>{$f.identifier|wash}</code></td>
            <td data-label="{'Type'|i18n( $tsI )|wash}">{first_set( $types[$f.type], $f.type )|i18n( $tsI )|wash}</td>
            <td data-label="{'Queues'|i18n( $tsI )|wash}">{if $f.scope|eq( 'all' )}{'every queue'|i18n( $tsI )}{elseif $f.scope|eq( 'none' )}{'no queue'|i18n( $tsI )}{else}{foreach $f.categories as $tsC}{$tsC|i18n( $tsI )|wash}{delimiter}, {/delimiter}{/foreach}{/if}</td>
            <td data-label="{'Flags'|i18n( $tsI )|wash}">{if $f.required}{'required'|i18n( $tsI )} {/if}{if $f.staff_only}{'staff only'|i18n( $tsI )} {/if}{if $f.searchable}{'searchable'|i18n( $tsI )} {/if}{if $f.retired}{'retired'|i18n( $tsI )}{/if}</td>
            <td data-label="{'In use'|i18n( $tsI )|wash}" class="ktl-num">{$f.values}</td>
            <td data-label="{'Actions'|i18n( $tsI )|wash}"><a class="ktl-btn is-ghost ts-btn is-ghost" href={concat( 'ticketsystem/fields/(edit)/', $f.id )|ezurl}>{if $may_manage}{'Change'|i18n( $tsI )}{else}{'View'|i18n( $tsI )}{/if}</a>
                {if $may_manage}<form class="ts-inline-form" method="post" action={'ticketsystem/fields'|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="FieldID" value="{$f.id}" />
                {if $f.retired}<button type="submit" class="ktl-btn is-ghost ts-btn is-ghost" name="FieldRestore" value="1">{'Restore'|i18n( $tsI )}</button>{else}<button type="submit" class="ktl-btn is-ghost ts-btn is-ghost" name="FieldRetire" value="1">{'Retire'|i18n( $tsI )}</button>{/if}
                <button type="submit" class="ktl-btn is-ghost ts-btn is-ghost" name="FieldDelete" value="1">{'Delete'|i18n( $tsI )}</button></form>{/if}</td></tr>{/foreach}</tbody>
    </table></div>
{else}<p class="ktl-empty-line ts-empty" id="ts-fields-empty">{'No custom fields yet.'|i18n( $tsI )}</p>{/if}
</section>
{/if}
{include uri='design:ticketsystem/parts/close.tpl'}
{undef $tsI}
