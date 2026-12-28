<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt


/**
 * derived ListBlock-class for listing milestones (aka roadmap)
 *
 * @includedby:     pages/proj.inc
 *
 * @author         Thomas Mann
 * @uses:           ListBlock
 * @usedby:
 *
 */

require_once(confGet('DIR_STREBER') . 'render/render_wiki.inc.php');

class ListBlock_milestones extends ListBlock
{

    public $filters= array();                               # assoc arry of ListFilters
    public $active_block_function = 'grouped';              #@@@ HACK
    public $tasks_assigned_to= NULL;

    public $summary_of_tasks= array();      # of the current milestone, see Task::getMilestoneTasksSummary()

    public function __construct($args=NULL)
    {
		parent::__construct($args);

        $this->id='tasks';
        $this->class='milestones';
        $this->no_items_html=NULL;
		$this->title				= __("Milestones");


        ### columns ###
        $this->add_col( new ListBlockColSelect());

   	    $this->add_col( new ListBlockCol_MilestoneName(      ));
        $this->add_col( new ListBlockCol_MilestoneDate());

   	    $this->add_col( new ListBlockCol_MilestoneTasksGraph());
	    $this->add_col( new ListBlockCol_TaskAssignedTo());

        $this->add_col( new ListBlockColPubLevel());


        ### functions ###
        $this->add_function(new ListFunction(array(
            'target'=>PageHandler::getPage('taskEdit')->id,
            'name'  =>__('Edit'),
            'id'    =>'taskEdit',
            'icon'  =>'edit',
            'context_menu'=>'submit',
        )));

        ### functions ###
        $this->add_function(new ListFunction(array(
            'target'=>PageHandler::getPage('tasksDelete')->id,
            'name'  =>__('Delete'),
            'id'    =>'taskDelete',
            'icon'  =>'delete',
            'context_menu'=>'submit',
        )));

        $this->add_function(new ListFunction(array(
            'target'=>PageHandler::getPage('itemsAsBookmark')->id,
            'name'  =>__('Mark as bookmark'),
            'id'    =>'itemsAsBookmark',
            'context_menu'=>'submit',
        )));
        
    }

    /**
    * render complete
    */
    public function render_list(&$tasks=NULL)
    {


		$this->render_header();

		$style='';
        if(!$tasks && $this->no_items_html) {
            $this->render_tfoot_empty();
        }
        else {

            ### render table lines ###
    		$this->render_thead();
            $count_estimated=0;

            $last_group= NULL;
    		foreach($tasks as $t) {


                $this->summary_of_tasks= $t->getMilestoneTasksSummary();

                if($this->groupings && $this->active_block_function == 'grouped') {
                    $gr= $this->groupings->active_grouping_key;

		            if($last_group != $t->$gr) {
		                echo '<tr class=group><td colspan='. count($this->columns) .'>'. $this->groupings->active_grouping_obj->render($t).'</td></tr>';
	                    $last_group = $t->$gr;
	                }
           		}

                ### done ###
                if(@intval($t->status) >= STATUS_COMPLETED) {
                    $style_row= $style . ' isDone';
                }
                else {
                    $style_row= $style;
                    $count_estimated+=$t->estimated;
                }
      			$this->render_trow($t,$style_row);

            }
    		$this->render_tfoot();
            parent::render_blockEnd();            
        }
    }


    public function print_automatic($project=NULL, $parent_task=NULL)
    {
        if(!isset($this->query_options['status_max'])) {
            $this->query_options['status_max']=STATUS_COMPLETED;
        };

        if($project) {
            $this->query_options['project']= $project->id;
        }

        /*
        if(!$this->no_items_html && $project) {
            $this->no_items_html=
            PageHandler::getLink('taskNewFolder',__('New folder'),array('prj'=>$project->id))
            ." ". __("or")." "
            . PageHandler::getLink('taskNew','',array('prj'=>$project->id));
        }
*/

        #if(!$this->active_block_function=$this->getBlockStyleFromCookie()) {
        #    $this->active_block_function = 'list';
        #}


        ### add filter options ###
        #foreach($this->filters as $f) {
        #    foreach($f->getQuerryAttributes() as $k=>$v) {
        #        $this->query_options[$k]= $v;
        #    }
        #}

        $sort_cookie= "sort_" . PageHandler::$cur_page->id . "_{$this->id}_{$this->active_block_function}";
        if($sort= get($sort_cookie)) {
            $this->query_options['order_by']= asCleanString($sort);
        }

        {

            if($this->tasks_assigned_to) {
                $this->query_options['assigned_to_person']= $this->tasks_assigned_to;
            }
            $this->query_options['show_folders']    = false;

            unset($this->columns['date_closed']);
#	        unset($this->columns['pub_level']);
	        unset($this->columns['estimated']);
        }

        if(Auth::user()->user_rights & RIGHT_VIEWALL) {
            $this->query_options['visible_only']=false;
        }


        $this->query_options['category']= TCATEGORY_MILESTONE;

        $tasks= Task::getAll($this->query_options);

        $this->render_list($tasks);
    }
}


class ListBlockCol_MilestoneName extends ListBlockCol
{
    public $key='name';

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->width='90%';
        $this->name=__('Milestone');
        $this->id='name';
    }

	function render_tr(&$task, $style="")
	{

		if(!isset($task) || !is_object($task)) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}


        $html_link= '<b>'. $task->getLink(false) .'</b>';
        $buffer=    '';


        ### collapsed view ###
		if($task->view_collapsed) {
    		$buffer.= PageHandler::getLink('taskToggleViewCollapsed',"<img src=\"". getThemeFile("img/toggle_folder_closed.gif") . "\">",array('tsk'=>$task->id),NULL, true)
    		        . $html_link;
		}
		### expanded view ###
		else {

    		$buffer.= PageHandler::getLink('taskToggleViewCollapsed',"<img src=\"" . getThemeFile("img/toggle_folder_open.gif") . "\">",array('tsk'=>$task->id),NULL, true)
    		. $html_link
    		. '<br>';
            
            $editable= false;
            if(Task::getEditableById($task->id)) {
                $editable= true;
            }
                        
            $buffer.= "<div class=description>";
            $buffer.=  wikifieldAsHtml($task, 'description');
            $buffer.= "</div>";
		}
        echo '<td>'. $buffer .'</td>';
   	}
}



class ListBlockCol_MilestoneDate extends ListBlockCol
{
    public $key='planned_end';

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->width='15%';
        $this->name=__('Planned for');
        $this->id='planned_end';
    }

	function render_tr(&$task, $style="")
	{

		if(!isset($task) || !is_object($task)) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}


        ### days left ###
        $due_str=$task->planned_end;
        $html_due= '';

        if($due_str == "0000-00-00" || $due_str == "0000-00-00 00:00:00") {
		    $html_due ='';
        }
        else {
            $due_days= getDaysLeft($task->planned_end);
            if($due_days == 0) {
                $html_due=__("Due Today");
            }
            else if($due_days<0) {
                $class='overDue';
                $html_due= '<span class=overdue>'
                         . sprintf(__("%s days late"), -$due_days)
                         . '</span>';
            }
            else {
                $html_due= sprintf(__("%s days left"), $due_days);
            }
        }



        $buffer = renderDateHtml($task->planned_end);

        if($html_due && $task->status < STATUS_CLOSED) {
            $buffer.= '<br><span class=sub>('. $html_due .')</span>';
        }

        $sums= $this->parent_block->summary_of_tasks;
        $left_min= $sums['sum_estimated_min'] - $sums['sum_completion_min'];
        $left_max= $sums['sum_estimated_max'] - $sums['sum_completion_max'];
        if($left_max > 0) {
            $buffer.= '<br><span class=sub>'
                   .  sprintf(__('%s required'), renderEstimatedDuration(($left_min + $left_max) / 2))
                   .  '</span>';
        }

        echo '<td class=nowrap>'. $buffer .'</td>';
   	}
}


class ListBlockCol_MilestoneTasksGraph extends ListBlockCol
{

    public function __construct($args=NULL)
    {
        parent::__construct($args);
        $this->name= __('Tasks open','columnheader');
    }


	function render_tr(&$obj, $style="")
	{
		if(!isset($obj) || !$obj instanceof Task) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}


        /**
        * we need to get the open tasks here
        */

        if($this->parent_block->summary_of_tasks['num_open'] == 0 && $this->parent_block->summary_of_tasks['num_closed'] == 0) {
            echo "<td></td>";
        }
        else {
            $width= 150;
            if($this->parent_block->summary_of_tasks['num_open'] + $this->parent_block->summary_of_tasks['num_closed']) {
                $width_closed= floor($width * ($this->parent_block->summary_of_tasks['num_closed']) / ($this->parent_block->summary_of_tasks['num_open'] + $this->parent_block->summary_of_tasks['num_closed']));
                $width_completed= floor($width * ($this->parent_block->summary_of_tasks['num_need_approval']) / ($this->parent_block->summary_of_tasks['num_open'] + $this->parent_block->summary_of_tasks['num_closed']));
                if($width_completed + $width_closed > $width) {
                    $width_completed = $width - $width_closed;
                }

            }
            else {
                $width_closed= 0;
                $width_completed= 0;
            }


            echo "<td>";
            echo "<div style='width:" .($width+2). "px;height:10px;border:1px solid #ccc;background-color:#fff;'>";

            if($width_closed) {
                echo "<div style='float:left;width:{$width_closed}px;height:10px;background-color:#90BC54;'></div>";
            }
            if($width_completed) {
                echo "<div style='float:left;width:{$width_completed}px;height:10px;background-color:#CEE98B;;border-left:1px solid #fff;'></div>";
            }

            echo "</div>";

            if(!$obj->view_collapsed) {
                 echo PageHandler::getLink('projViewTasks', $this->parent_block->summary_of_tasks['num_closed']." ". __("closed"),
                            array(
                                'prj'          => $obj->project,
                                'for_milestone'=>$obj->id,
                                'preset'       =>'closed_tasks',
                            ))
                     . " / "
                     . PageHandler::getLink('projViewTasks', ($this->parent_block->summary_of_tasks['num_open'] - $this->parent_block->summary_of_tasks['num_need_approval'])." ". __("open"),
                            array(
                                'prj'          => $obj->project,
                                'for_milestone'=>$obj->id,
                                'preset'       =>'next_milestone',
                            ))
                     . '<br>';
                if( $this->parent_block->summary_of_tasks['sum_estimated_min']) {
                    echo renderEstimationGraph($this->parent_block->summary_of_tasks['sum_estimated_min'], $this->parent_block->summary_of_tasks['sum_estimated_max'], ($this->parent_block->summary_of_tasks['sum_completion_min']/ $this->parent_block->summary_of_tasks['sum_estimated_min']) * 100);
                }
            }

    		echo "</td>";
    	}
	}
}




?>