/**
 * suggestions below a text field
 *
 * new Autocomplete(input, {
 *     get:    function(text, callback) {}    calls callback() with a list of {name:, id:}
 *     select: function(item) {}              the name has already been written into the field
 *     submit: function() {}                  optional, return key without open suggestions
 *     multiple: true                         optional, several values separated by comma
 * });
 *
 * A dash in the name separates an annotation: "Task – Bug in Project"
 */
function Autocomplete(input, options)
{
    var self = this;
    var items = [];
    var index = -1;
    var request = 0;        // answers can arrive in another order
    var delay = null;

    self.text = '';         // what has been typed

    var $input = $(input).attr({autocomplete: 'off', role: 'combobox', 'aria-expanded': 'false'});
    var $list = $('<div class="autocomplete-list" role="listbox">').hide();
    $input.wrap('<span class="autocomplete-field">').after($list);

    function close() {
        ++request;
        clearTimeout(delay);
        items = [];
        index = -1;
        $list.hide().empty();
        $input.attr('aria-expanded', 'false');
    }

    function mark(new_index) {
        index = new_index;
        $list.children().each(function(i) {
            $(this).toggleClass('active', i === index).attr('aria-selected', i === index);
        });
    }

    function show(new_items) {
        items = new_items || [];
        $list.empty();
        items.forEach(function(item, i) {
            // names are entered by users, so never insert them as html
            var end = item.name.lastIndexOf(' – ');
            var $item = $('<div class="autocomplete-item" role="option">').text(end < 0 ? item.name : item.name.slice(0, end));
            if(end >= 0) {
                $('<small>').text(item.name.slice(end + 3)).appendTo($item);
            }
            $item
                .on('mouseenter', function() { mark(i); })
                .on('mousedown', function(e) {
                    e.preventDefault();         // keep the focus
                    choose(i);
                })
                .appendTo($list);
        });
        mark(-1);
        $list.css('top', $input.outerHeight()).toggle(items.length > 0);
        $input.attr('aria-expanded', items.length > 0 ? 'true' : 'false');
    }

    function choose(i) {
        var item = items[i];
        var name = item.name.replace('\n', '');
        if(options.multiple) {
            var others = self.text.split(',').slice(0, -1).map(function(s) { return s.trim(); });
            name = others.concat(name).join(', ') + ', ';
        }
        $input.val(name);
        close();
        if(options.select) {
            options.select.call(self, item);
        }
    }

    function suggest() {
        self.text = $input.val();
        var text = options.multiple ? self.text.split(',').pop().trim() : self.text;
        var current = ++request;
        options.get(text, function(new_items) {
            if(current === request) {
                show(new_items);
            }
        });
    }

    $input
        .on('focus', suggest)
        .on('input', function() {
            // one request after typing instead of one for each letter
            clearTimeout(delay);
            delay = setTimeout(suggest, 150);
        })
        .on('blur', close)
        .on('keydown', function(e) {
            switch(e.key) {
                case 'Escape':
                    close();
                    break;

                case 'ArrowDown':
                case 'ArrowUp':
                    if(items.length) {
                        e.preventDefault();
                        mark(e.key === 'ArrowDown' ? (index + 1) % items.length : (index <= 0 ? items.length : index) - 1);
                    }
                    break;

                case 'Enter':
                    if(items.length && (index >= 0 || !options.multiple)) {
                        e.preventDefault();
                        choose(Math.max(index, 0));
                    }
                    else if(options.submit) {
                        // faster than the suggestions
                        e.preventDefault();
                        options.submit();
                    }
                    else if(!options.multiple) {
                        e.preventDefault();
                    }
                    break;
            }
        });
}


/**
* get the suggestions from a page handle which answers with json
*/
function getSuggestions(params, callback)
{
    $.getJSON('index.php', params).done(callback).fail(function(request, status, message) {
        console.error('Can not load suggestions: ' + message);
    });
}
