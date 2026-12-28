/**
 * javascript functions related to timetracking
 *
 * is been called on load
 *
 * included by:
 *
 * @author     Thomas Mann
 * @uses:
 * @usedby:
 */

// after loading...
$(function() {
   selectTaskInUrl();

   $('.new-task').each( function() {   
      var x= new NewTaskLine(this);
   });

   $(document).on('click', 'li.dragable', function() {
      if(suppressClick)
         return;
      selectListEntry(this);
      updateListItemForTask($(this).data('id'));
   });
   $(document).on('pointerdown', 'li.dragable', startDraggingTask);

   // Collapse groups
   $('.task-group .icon').click(function(e) 
   {
      var newValue = 0;
      if($(e.currentTarget).hasClass('open')) {
         $(e.currentTarget).removeClass('open');
         newValue = 1;
      }
      else {
         $(e.currentTarget).addClass('open');
      }
      var milestone_id = $(e.currentTarget).parents('.task-group').data('milestone-id');


      $.post('index.php',{
        go: 'taskSetProperty',
        task_id: milestone_id,
        field_name: 'view_collapsed',
        value: newValue
      }, function(response) {
      });
      $(e.currentTarget).parents('div:first').find('ol').slideToggle();
   });

   // Use keyboard keys to cycle through tasks
   $('body').keydown(function(e) 
   {
      
      // ignore if a control has focus
      var $focused = $(':focus');
      if($focused.length > 0)
         return;

      var code = (e.keyCode ? e.keyCode : e.which);

      if(code == 40 || code == 38) {
         var selectedItems = $('li.dragable.selected').first();
         var selectedItem = selectedItems.length > 0 ? selectedItems[0] : null;         
         var items = $('li.dragable');
         var index = items.index(selectedItem);

         // down
         if (code == 40) {
            if(index < items.length -1) {
               selectListEntry( items[index+1]);
            }

         } 
         // up
         else if (code == 38) {
            if(index > 0) {
               selectListEntry( items[index-1]);
            }
         }   
         e.preventDefault();
      }
   });

});



function updateDetailsContainer(str)
{
   $('.details-container').html(str);

   // small screens show the details below the list
   if(window.matchMedia('(max-width: 800px)').matches)
      $('.details-container')[0].scrollIntoView({behavior: 'smooth'});

   $('.details-container div.wiki.editable').each(function() {
        aj= new AjaxWikiEdit(this);
        ajax_edits.push(aj);
        this.ajax_edit= aj;
   });

   $('.details-container h2.editable').each(function() {         
      aj= new AjaxTextFieldEdit(this);         
      this.ajax_edit= aj;
   });   

   // Update list item to hide new markers
   var task_id= $('.details-container h2').attr('item_id');  

   // Initialize inline parameter editing
   $('select.inline').change(function(e) {
      var field_name = $(this).data('field-name');
      $.post('index.php',{
         go:           $(this).data('url'),
         task_id:       task_id, 
         field_name:    field_name,
         value:         $(this).val(),         
      }, function(str) {
         updateListItemForTask(task_id);
      });
   });

   // Initialize comment form
   $('.details-container .new-comment button')
   .hide()
   .click(function(e) {
      e.preventDefault();

      $.post('index.php',{
         go:           'taskAddComment',
         task_id:      task_id, 
         text:         $('.details-container .new-comment textarea').val(),
      }, function(str) {
         updateDetailsContainerWithTask(task_id);
      });
   });
   $('.details-container .new-comment textarea').focus(function() {
      $('.details-container .new-comment button').show();
   });
}

function updateTaskIdInBrowserUrl(task_id)
{
   var currentUrl = $(location).attr('href');
   if ( currentUrl.search( /task=\d+/ ) == -1) {
      currentUrl += "&task="+task_id;
   }
   else{
      currentUrl = currentUrl.replace(/task=\d+/, "task="+task_id);
   }

   history.pushState(null, null, currentUrl);
}

function selectListEntry(elem)
{
   $('li.selected').removeClass('selected');
   $(elem).addClass('selected');

   var task_id= $(elem).data('id');
   updateTaskIdInBrowserUrl(task_id);

   updateDetailsContainerWithTask(task_id);

   // Scroll Item into view
   elem = $(elem)[0];
   if(elem)
      elem.scrollIntoView({block: 'nearest', behavior: 'smooth'});

}

function updateListItemForTask(task_id)
{
   $.post('index.php',{
      go:           'taskBuildListEntryResponse',
      task_id:      task_id,      
   }, function(str) {
      var newLine = $(str);
      $('li#task-'+task_id).replaceWith(str);
      
      $('li#task-'+task_id).addClass('selected');
   });

}
function updateDetailsContainerWithTask(task_id)
{
   $.post('index.php',{
     go: 'taskRenderDetailsViewResponse',
     tsk: task_id,
     from_handle: $('input#fromHandle').val(),
   }, function(str) {
      updateDetailsContainer(str);
   });   
}

function NewTaskLine(dom_element) 
{
   var _self = this;
   _self.dom_element= dom_element;
   _self.ol = $(_self.dom_element).parents('ol.sortable');
   
   $(_self.dom_element).click(function(e) 
   {
      _self.activateNewTaskLine();      
   });

   this.activateNewTaskLine= function()    
   {
      $(_self.ol).children('li.new-task-line').remove();            
      $(_self.ol).children('li.new-task-link').hide();

      _self.newTaskLine= $("<li class='new-task-line'>\
                     <input placeholder='Name'> \
                     <button>Add</button>\
                  </li>"); 

      _self.ol.append(_self.newTaskLine); // We have to append before setting focus...
      
      _self.newTaskLine
         .find('input')
         .focus()
         .keydown(function(event)
         {
            // Return
            if ( event.which == 13 ) {
                event.preventDefault();
                $(_self.newTaskLine).find('button').click();
            }
            // Esc
            else if ( event.which == 27) {
               $(_self.newTaskLine).remove();
               $(_self.ol).children('li.new-task-link').show();
            }
         });

      _self.newTaskLine
         .find('button')
         .click(function(e) {
            _self.sendNewTaskRequest(e);
         });      
   }

   this.sendNewTaskRequest = function(e)
   {
      e.preventDefault();

      var input= $(_self.ol).find('li.new-task-line input');

      if(!input.val()) {
         return;
      }
      
      // insert new task
      $.post('index.php',{
         go:           'taskAjaxCreateNewTask',
         name:         input.val(),
         milestone_id: $(_self.ol).parent('div').data('milestone-id'),
         project_id:   $(_self.ol).parent('div').data('project-id'),
         order_id:     $(_self.newTaskLine).index(),
      }, function(str) {

         var newLine = $(str);
         $(_self.ol).find('li.new-task-link').before( newLine);
         $(_self.newTaskLine).children('input').val('');
         selectListEntry(newLine);
      });      
   }
}


/**
* Drag a task to another position or into another milestone. The task moves while dragging, a copy follows the pointer.
*
* With a finger only the handle can be dragged, everything else has to scroll the page.
*/
var suppressClick = false;

function startDraggingTask(event)
{
   var down = event.originalEvent;
   if(down.button !== 0 || !down.isPrimary || (down.pointerType === 'touch' && !$(event.target).is('.drag-handle')))
      return;

   var li = this;
   var container = $(li).closest('.page-content')[0];
   var original = {parent: li.parentNode, next: li.nextSibling};
   var grabbed = down.clientY - li.getBoundingClientRect().top;
   var $proxy = null;

   // otherwise the browser selects text or drags a link
   event.preventDefault();

   $(document)
      .on('pointermove.taskDrag', function(e) { move(e.originalEvent); })
      .on('pointerup.taskDrag', function(e) { stop(e.originalEvent, true); })
      .on('pointercancel.taskDrag', function(e) { stop(e.originalEvent, false); })
      .on('keydown.taskDrag', function(e) {
         if(e.key === 'Escape')
            stop(down, false);
      });

   function begin()
   {
      var rect = li.getBoundingClientRect();
      container.setPointerCapture(down.pointerId);          // the task itself loses it when it is moved
      selectListEntry(li);
      $proxy = $(li).clone().removeAttr('id').addClass('proxy').css({left: rect.left, width: rect.width}).appendTo(li.parentNode);
      $(li).addClass('dragging');
   }

   function move(e)
   {
      if(e.pointerId !== down.pointerId)
         return;
      if(!$proxy) {
         if(Math.hypot(e.clientX - down.clientX, e.clientY - down.clientY) < 5)
            return;
         begin();
      }
      $proxy.css('top', e.clientY - grabbed);

      $('.task-group ol.sortable:visible').each(function() {
         var tasks = $(this).children('li.dragable:not(.proxy)').toArray();
         if(!tasks.length && isInside(this.parentNode, e))
            $(this).prepend(li);

         tasks.forEach(function(other) {
            if(other !== li && isInside(other, e)) {
               var rect = other.getBoundingClientRect();
               $(li)[e.clientY > rect.top + rect.height / 2 ? 'insertAfter' : 'insertBefore'](other);
            }
         });
      });
   }

   function isInside(elem, e)
   {
      var rect = elem.getBoundingClientRect();
      return e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom;
   }

   function stop(e, save)
   {
      if(e.pointerId !== down.pointerId)
         return;
      $(document).off('.taskDrag');
      if(!$proxy)
         return;                                            // just a click

      suppressClick = true;
      setTimeout(function() { suppressClick = false; }, 0);
      $proxy.remove();
      $(li).removeClass('dragging');

      if(!save) {
         original.parent.insertBefore(li, original.next);
         return;
      }
      var task_id = $(li).data('id');
      $.post('index.php', {
         go: 'taskSetOrderId',
         task_id: task_id,
         order_id: $(li).index(),
         milestone_id: $(li).closest('div.task-group').data('milestone-id'),
      }, function() {
         updateListItemForTask(task_id);
      });
   }
}

function selectTaskInUrl()
{
   var currentUrl = $(location).attr('href');
   if( currentUrl.search(/task=\d+/) !=-1) {
      var task_id = currentUrl.match(/task=(\d+)/)[1];
      $('li#task-'+task_id).each(function() {
         selectListEntry(this);   
      });      
   }
}

