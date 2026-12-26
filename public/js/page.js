/**
 * connects elements of the page with functions
 *
 * The Content-Security-Policy does not allow scripts inside of the html. PHP adds attributes instead:
 *
 * <body data-page="{...}">              settings, see PageHtmlStart
 * <a data-go="tasksDelete">             submit the form of the page to this page handle
 * <a data-submit-field="field">         set the hidden field to 1 and submit the form
 * <select data-go-select>               submit the form to the page handle of the selected option
 * <select data-navigate>                open the url of the selected option
 * <a data-more-changes="[prj,start,n]"> load additional changes of a project
 * <input data-focus-go="search">        return key in this field submits the form to this page handle
 * <input data-calendar="button_id">     date field with calendar
 * <span data-time-slider="field_id">    drag to change the time in this field
 */
var g_enable_sideboard = false;

function submitPageForm(go)
{
    if(go) {
        document.my_form.elements['go'].value = go;
    }
    document.my_form.submit();
}

$(function() {
    var settings = $('body').data('page') || {};

    g_enable_sideboard = !!settings.sideboard;

    if(settings.csrfToken) {
        $.ajaxSetup({
            beforeSend: function(xhr, request) {
                if(!request.crossDomain) {
                    xhr.setRequestHeader('X-CSRF-Token', settings.csrfToken);
                }
            }
        });
    }

    $(document)
        .on('click', '[data-go]', function(e) {
            e.preventDefault();
            submitPageForm($(this).attr('data-go'));
        })
        .on('click', '[data-submit-field]', function(e) {
            e.preventDefault();
            document.my_form.elements[$(this).attr('data-submit-field')].value = '1';
            submitPageForm();
        })
        .on('change', 'select[data-go-select]', function() {
            submitPageForm(this.value);
        })
        .on('change', 'select[data-navigate]', function() {
            window.location = this.value;
        })
        .on('click', '[data-more-changes]', function(e) {
            e.preventDefault();
            getMoreChanges.apply(window, $(this).data('more-changes'));
        })
        .on('focusin', '[data-focus-go]', function() {
            document.my_form.elements['go'].value = $(this).attr('data-focus-go');
        });

    $('[data-calendar]').each(function() {
        Calendar.setup({
            inputField: this.id,
            ifFormat:   '%a, %d.%m.%Y',         // has to be parsable by php, see render_form.inc.php
            button:     $(this).attr('data-calendar')
        });
    });
    $('[data-time-slider]').each(function() {
        DragSlider.init(this, $(this).attr('data-time-slider'), 'time');
    });

    // the server uses this to guess the time zone
    var now = new Date();
    $('#user_timeoffset').val(now.getHours() + ':' + now.getMinutes() + ':' + now.getSeconds());

    if(settings.autocomplete) {
        initAutocompleteFields();
    }

    var field = settings.autofocus && document.my_form.elements[settings.autofocus];
    if(field && field.focus) {
        field.focus();
        if(field.select) {
            field.select();
        }
    }

    initContextMenus();

    $.each(settings.highlight || [], function(i, word) {
        highlightWord(document.body, word);
    });

    misc();
    listFunctions();
});
