/**
 * edit a part of the page in place
 *
 * makeEditable(elem, {
 *     url:       saves the posted "value" and answers with html
 *     load_url:  the text to edit
 *     event:     'click' or 'dblclick'
 *     multiline: true for a textarea
 *     done:      function(html) shows the new content
 * });
 */
function makeEditable(elem, options)
{
    var $elem = $(elem);
    var $form = null;

    function cancel(content) {
        $elem.empty().append(content);
        $form = null;
    }

    function open(text) {
        var width = $elem.width();
        var height = $elem.height();
        var content = $elem.contents().detach();        // with all its events
        var $field = $(options.multiline ? '<textarea>' : '<input type="text" autocomplete="off">')
            .val(text)
            .width(width)
            .height(options.multiline ? Math.max(height, 100) : height);

        $form = $('<form>')
            .append($field, $('<button type="submit">').text('Save'), $('<button type="button">').text('Cancel').on('click', function(e) {
                e.stopPropagation();
                cancel(content);
            }))
            .on('keydown', function(e) {
                if(e.key === 'Escape') {
                    e.preventDefault();
                    cancel(content);
                }
            })
            .on('submit', function(e) {
                e.preventDefault();
                $form.find('button').prop('disabled', true);
                $.post(options.url, {value: $field.val()})
                    .done(function(html) {
                        $form = null;
                        options.done(html);
                    })
                    .fail(function() {
                        // keep the text, it might be long
                        $form.find('button').prop('disabled', false);
                        alert('Saving failed. Please try again.');
                    });
            })
            .appendTo($elem);
        $field.trigger('focus');
    }

    $elem.on(options.event, function() {
        if($form) {
            return;
        }
        $form = $();                                    // loading
        $.get(options.load_url).done(open).fail(function() {
            $form = null;
            alert('The text could not be loaded.');
        });
    });
}
