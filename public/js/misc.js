/**
 * all jquery-functions, no special relation
 *
 * is been called on load
 *
 * included by:
 *
 * @author     Tino Beirau
 * @uses:
 * @usedby:
 */

/**
* global variables
*/
var onLoadFunctions= new Array();
var ajax_edits= new Array();


/**
* called after loading
*/
function misc()
{
    //updateTimetrackingTable();


    /*******************************************************
    * Form - visual effects
    *
    */

    /**
    * chose between current or next project in notes on person dialog
    * show and hide project list / project input field
    */
    $('body.taskNoteOnPersonEdit #new_project').click
    (
        function(e)
        {
            if(this.checked)
            {
                $('div.form #proj_list').slideUp('300');
                $('div.form #proj_new_input').slideDown('300');
            }
            else
            {
                $('div.form #proj_new_input').slideUp('300');
                $('div.form #proj_list').slideDown('300');
            }
        }
    );


    /**
    * toggle between different tabgroups
    */
    TabGroup = {
      init: function() {
        $('div.tabgroup').each(function(){
          var f = TabGroup.click;
          var group = this;
          $('.tab_header', group).each(function(){
            this.group = group;
            $(this).click(f);
            $('#'+this.id+'-body').addClass('Hidden');
          }).filter(':first').trigger('click');
        });
        $('.tabgroup ul li:first').addClass('Active');
        $('.tabgroup div:first').removeClass('Hidden');
      },

      click: function(e) {
        var tab = $('#'+this.id+'-body').get(0);

        $('.tab_header', this.group).each(function(){
          $(this).removeClass('Active');
          $('#'+this.id+'-body').addClass('Hidden');
        });
        $(this).addClass('Active');

        $(tab).removeClass('Hidden');
        e.preventDefault();
      }
    };
    TabGroup.init();


    /**
    * in taskEdit hide and show tabs depending on task category
    */
    TaskEditTabs = {
        init:function() {
            $('select#task_category').change(function(e) {
                switch(this.value) {

                    //--- task ---
                    case '0':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#task').trigger('click');
                        break;

                    //--- bug ---
                    case '1':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').show();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#task').trigger('click');
                        break;

                    //--- documentation ---
                    case '2':
                        $('div.tabgroup li#task').hide();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').hide();
                        $('div.tabgroup li#description').trigger('click');
                        break;

                    //--- folder ---
                    case '3':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#description').trigger('click');
                        break;

                   //--- event ---
                    case '4':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#description').trigger('click');
                        break;

                   //--- milestone ---
                    case '10':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#description').trigger('click');
                        break;

                  //--- version ---
                    case '11':
                        $('div.tabgroup li#task').show();
                        $('div.tabgroup li#bug').hide();
                        $('div.tabgroup li#timing').show();
                        $('div.tabgroup li#description').trigger('click');
                        break;
                }
            });
        }
    }
    TaskEditTabs.init();
    $('select#task_category').trigger('change');

    /**
    * project selector
    */
    $('span#projectselector').click(function() {
        $('span#projectselectorlist').toggle();
    });

    /**
    * home selector
    */
    $('span#homeselector').click(function() {
        $('span#homeselectorlist').toggle();
    });

    /**
    * call onload functions
    */
    for(i=0; i < onLoadFunctions.length; i++) {
        onLoadFunctions[i]();
    }

    /**
    * init ajaxEdits
    */
    $('div.wiki.editable').each(function() {
        aj= new AjaxWikiEdit(this);
        ajax_edits.push(aj);
        this.ajax_edit= aj;
    });    

    initAutocompleteSearch();

    /**
    * focus the search field on first tab
    */
    $("body").keydown(function (e) {
        if (e.which == 9) {
            var $focused = $(':focus');
            if($focused.length == 0) {
                $("input.searchfield").focus();
                e.preventDefault();
            }
        }
    });
}

/**
* load additional changes for dashboard
*
* - called directly from home.inc.php -> home() javascript in ahref
*/

function getMoreChanges(project, start, count)
{
    var element= $('ul#changesOnProject_' + project);

    // initialize or update static variables
    if(!this.starts) {
        this.starts = Array();
    }       
        
    if(this.starts[project]) {
        start= this.starts[project] + count;
    }
    this.starts[project] = start;
            
    $.get("index.php",
        { go:'ajaxMoreChanges', start: start, count: count, prj:project },
        function(data) {
            $(element).append(data);
        }
    );
    return;
}


/**
* add inline edit functions for wiki chapters
* 
* read more documentation at http://www.streber-pm.org/3695
*/
function AjaxWikiEdit(dom_element, item_id, field)
{
    this.dom_element    = dom_element;
    this.item_id        = item_id || 0;
    this.field          = field || 0;

    if(!dom_element)
        return;

    if($(dom_element).attr('item_id')) {
        item_id= $(dom_element).attr('item_id');
    }
    else {
        alert("Warning: no item id for ajax editing!");
        return;
    }

    if(dom_element.attributes['field_name']) {
        field_name= dom_element.attributes['field_name'].value;
    }
    else {
        field_name= "description";
    }

    this.initEditChapters = function()
    {
        if(!dom_element) {
            alert("no dom element");
            return;
        }

        var chapter_count= 0;
        $(dom_element).find('div.chapter').each(function() {
            var chapter= this;

            var children= $(this).children();

            var chapter_name= chapter_count++;


            $(this).addClass('edit_chapter');
            $(this).attr('title', 'Doubleclick to edit chapter');

            var params= '&item=' + item_id + '&field=' + field_name + '&chapter=' + chapter_name;
            var parent= this.parentNode;
            makeEditable(this, {
                url:        'index.php?go=itemSaveField' + params,
                load_url:   'index.php?go=itemLoadField' + params,
                event:      'dblclick',
                multiline:  true,
                done: function(html) {
                    $(parent).html(html);
                    parent.ajax_edit.initEditChapters();
                }
            });
        });
    }
    this.initEditChapters();
}

function AjaxTextFieldEdit(dom_element, item_id, field_name)
{
    var _self =this;
    this.dom_element    = dom_element;
    this.item_id        = item_id || 0;
    this.field_name     = field_name || 0;

    if(!dom_element)
        return;

    if($(dom_element).attr('item_id')) {
        this.item_id= $(dom_element).attr('item_id');
    }
    else {
        alert("Warning: no item id for ajax editing!");
        return;
    }

    if(this.dom_element.attributes['field_name']) {
        this.field_name= this.dom_element.attributes['field_name'].value;
    }
    else {
        console.log("Error: Can't get field_name for ajax editing", this);
        return;
    }

    this.init = function()
    {
        if(!this.dom_element) {
            alert("no dom element");
            return;
        }

        $(this.dom_element).addClass('edit_chapter');
        $(this.dom_element).attr('title', 'Click to edit');

        var params= '&item=' + this.item_id + '&field=' + this.field_name;
        makeEditable(this.dom_element, {
            url:        'index.php?go=itemSaveField' + params + '&plain=42',
            load_url:   'index.php?go=itemLoadField' + params + '&plain=true',
            event:      'click',
            done: function(html) {
                $(_self.dom_element).html(html);

                //--- update linked itemfields
                $('.itemfield').each(function() {
                    if($(this).attr('item_id')== _self.item_id && $(this).attr('field_name') == _self.field_name) {
                        $(this).html(html);
                    }
                });
            }
        });
    }
    this.init();
}

function initAutocompleteSearch()
{
    // not on all pages, e.g. login
    var $search = $('span#tab_search input.searchfield');
    if(!$search.length) {
        return;
    }
    new Autocomplete($search, {
        submit: function() {
            submitPageForm('search');
        },
        get: function(text, callback) {
            getSuggestions({go: 'ajaxSearch', q: text}, callback);
        },
        select: function(item) {
            $search.val(this.text);
            if(item.id > 0) {
                window.location= '' + item.id;
            }
            else if(item.id == -1) {
                submitPageForm('search');
            }
        }
    });
}


/**
* fields with a list of possible values: <input class=autocomplete autocomplete_list="anna,tom">
*/
function initAutocompleteFields() {
    $("input.autocomplete[autocomplete_list]").each(function() {
        var names = $(this).attr('autocomplete_list').split(',');
        new Autocomplete(this, {
            multiple: true,
            get: function(text, callback) {
                callback(!text ? [] : names.filter(function(name) {
                    return name.toLowerCase().startsWith(text.toLowerCase());
                }).map(function(name) {
                    return {name: name};
                }));
            }
        });
    });
}
