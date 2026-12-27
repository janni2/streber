<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**
 * derived ListBlock-class for listing changes of an project (second try)
 *
 * @includedby:     pages/*
 *
 * @author         Thomas Mann
 * @uses:           ListBlock
 * @usedby:

*/

require_once(confGet('DIR_STREBER') . 'db/class_comment.inc.php');
require_once(confGet('DIR_STREBER') . 'render/render_page.inc.php');
require_once(confGet('DIR_STREBER') . 'render/render_list.inc.php');
require_once(confGet('DIR_STREBER') . "db/db_itemchange.inc.php");
require_once(confGet('DIR_STREBER') . 'std/class_changeline.inc.php');


class ListBlock_changes extends ListBlock
{
    private  $list_changes_newer_than= '';                      # timestamp
    public   $filters = array();

    public function __construct($args=NULL)
    {
        parent::__construct($args);

        global $PH;
        global $auth;

        $this->id='changes';

        $this->title=__("Changes");
        $this->id="changes";
        $this->no_items_html= sprintf(__('Other team members changed nothing since last logout (%s)'), renderDate($auth->cur_user->last_logout));


        $this->add_col( new ListBlockCol_ChangesDate());
        $this->add_col( new ListBlockCol_ChangesWhat());
        $this->add_col( new ListBlockCol_ChangesDetails());
        
    }



    public function print_automatic()
    {
        global $PH;
        global $auth;
                
        ### add filter options ###
        foreach($this->filters as $f) {
            foreach($f->getQuerryAttributes() as $k=>$v) {
                $this->query_options[$k]= $v;
            }
        }
                
        if($auth->cur_user->user_rights & RIGHT_VIEWALL){
            $this->query_options['visible_only'] = false;
        }
        else{
            $this->query_options['visible_only'] = true;
        }
        $changes= ChangeLine::getChangeLines($this->query_options);

        $this->render_list($changes);

    }



    /**
    * render complete
    */
    public function render_list(&$changes=NULL)
    {
        global $PH;



        $this->render_header();

        if(!$changes && $this->no_items_html) {
            $this->render_tfoot_empty();
        }
        else {

            $style='changeList';

            ### render table lines ###
            $this->render_thead();

            $last_group= NULL;
            
            foreach($changes as $c) {

                $this->render_trow($c,$style);
            }

            $this->render_tfoot();
            $this->render_blockEnd();            
        }
    }
}



/**
* prints person causing change (depending what happed last)
*
*/
class ListBlockCol_ChangesDate extends ListBlockCol
{

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name     =__('Date');
        $this->tooltip=__("Who changed what when...");
    }

    function render_tr(&$change_line, $style="")
    {
        if($change_line instanceof ChangeLine) {
            if($change_line->person_by) {
                if($person= Person::getVisibleById($change_line->person_by)) {
                    print '<td><span class=date>'.renderDateHtml($change_line->timestamp) .'</span><br><span class="sub who">'.__('by').' '. $person->getLink() .'</span></td>';
                    return;
                }

            }
            print '<td><span class=date>'.renderDateHtml($change_line->timestamp) .'</span></td>';
        }
        else {
            trigger_error('ListBlockCol_ChangesDate() requires instance of ChangeLine',E_USER_WARNING);
            print "<td></td>";
        }
    }
}



/**
* prints person causing change (depending what happed last)
*
*/
class ListBlockCol_ChangesWhat extends ListBlockCol
{

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name     =__('what','column header in change list');
        $this->width ='10%';
    }

    function render_tr(&$change_line, $style="")
    {
        if(!$change_line instanceof ChangeLine) {
            trigger_error('ListBlockCol_ChangesWhat() requires instance of ChangeLine',E_USER_WARNING);
            print "<td></td>";
            return;
        }

        if($change_line->html_what) {
            $str_what= $change_line->html_what;
        }
        else {
            $str_what='';
        }

        $html_assignment= $change_line->html_assignment
                        ? '<span class=assigment>' . $change_line->html_assignment . '</span>'
                        : '';

        print '<td><span class=nowrap>'. $str_what .'</span><br><span class="sub who">'. $html_assignment .'</span></td>';
    }
}




/**
* prints person causing change (depending what happed last)
*
*/
class ListBlockCol_ChangesDetails extends ListBlockCol
{

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name     =__('Task');
        $this->width ='80%';
    }

    function render_tr(&$change_line, $style="")
    {
        global $PH;
        if(!$change_line instanceof ChangeLine) {
            trigger_error('ListBlockCol_ChangesDetails() requires instance of ChangeLine',E_USER_WARNING);
            print "<td></td>";
            return;
        }
        $str_item= "";
        $str_details ="";

        if($change_line->task_html) {
            $str_item= $change_line->task_html;
        }
        else if($change_line->item) {
            if($change_line->item->type == ITEM_TASK) {
            
                global $auth;
                $task= $change_line->item;
                
                $str_item= "<b>" . $task->getLink(false) . "</b>" . ' <span class=itemid>#' . $task->id . '</span>';
                
                if($task->status >= STATUS_COMPLETED) {
                    $str_item= '<span class=isDone>'. $str_item.'</span>';
                }

                $str_details= $change_line->html_details
                         ? $change_line->html_details
                         : "";                
            }
            else if($change_line->item->type == ITEM_FILE) {
                $str_item= $PH->getLink('fileView', $change_line->item->name, array('file' => $change_line->item->id)); 
                
                $str_details= $change_line->item->renderLocation();
                
            }
            
        }
        else if($change_line->item_id) {
        }


        print '<td>'.$str_item .'<br><span class="sub">'. $str_details.'</span></td>';
    }
}

?>