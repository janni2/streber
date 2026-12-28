<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit;}
# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**
 * derived ListBlock-class for listing efforts
 *
 * @includedby:     pages/*
 *
 * @author:         Esther Burger
 * @uses:           ListBlock
 * @usedby:
 *
 */
class ListBlock_effortsTaskCalculation extends ListBlock
{
	
    public function __construct($args=NULL)
    {
		parent::__construct($args);

        $this->id = 'effortstaskcalc';
        $this->no_items_html = __('no efforts booked yet');
		$this->title =  __("Calculation on task");
		$this->show_icons = true;
		$this->add_col( new ListBlockCol_EffortTaskCalcName);
		$this->add_col( new ListBlockCol_EffortTaskAmountHour);
		$this->add_col( new ListBlockCol_EffortTaskAmountSalary);
		$this->add_col( new ListBlockCol_EffortTaskCalculation);
		$this->add_col( new ListBlockCol_EffortTaskCalcGraph);
		$this->add_col( new ListBlockCol_EffortTaskRelation);

    }
	
	public function print_automatic()
    {
		/*$effort_status = false;
		if($this->query_options['effort_status_min'] == $this->query_options['effort_status_max']){
			$effort_status = true;
		}*/
		
		$efforts = Effort::getEffortTasks($this->query_options);
		
		/*foreach($efforts as $e){
			$e->setStatus($effort_status);
		}*/
		
        $this->render_list($efforts);
    }
	
    /**
    * render complete
    */
    public function render_list(&$efforts=NULL)
    {
		switch($this->page->format){
			case FORMAT_CSV:
				$this->renderListCSV($efforts);
				break;
			default:
				$this->renderListHtml($efforts);
				break;
		}

    }

	function renderListHtml(&$efforts=NULL)
	{
		$this->render_header();
        if(!$efforts && $this->no_items_html) {
            $this->render_tfoot_empty();
        }
        else {

    		$this->render_thead();
			
			$sum_hours = 0.0;
			
			foreach($efforts as $e) {
				$this->render_trow($e);
			}
			
			## sum effort hours ##
			/*{
				if($efforts[0]->getStatus()){
					$sum_proj = Effort::getSumEfforts(array('project'=>$efforts[0]->project, 'status'=>$efforts[0]->status));
				}
				else{
					$sum_proj = Effort::getSumEfforts(array('project'=>$efforts[0]->project));
				}
				
				if($sum_proj){
					$sum_hours += $sum_proj/60/60 * 1.0;
				}
				
				$sum_hours = round($sum_hours,1);
			}*/
			
			
    		$this->render_tfoot();
            parent::render_blockEnd();            
        }
	}
}


class ListBlockCol_EffortTaskCalcName extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Task','columnheader');
    }
	
	function render_tr(&$obj, $style=""){
	    $str="";

        if(isset($obj->task)) {
            if($task= Task::getById($obj->task)) {
                $str= PageHandler::getLink('taskView',$task->name,array('tsk'=>$task->id));
    		}
		}
	    print "<td><nobr>$str</nobr></td>";
	}
}

class ListBlockCol_EffortTaskAmountHour extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Sum','columnheader');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Effort) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$sum = 0.0;
		
		/*if($obj->getStatus()){
			$sum_task = Effort::getSumEfforts(array('project'=>$obj->project, 'task'=>$obj->task, 'status'=>$obj->status));
		}
		else{*/
			$sum_task = Effort::getSumEfforts(array('project'=>$obj->project, 'task'=>$obj->task));
		#}
		
		if($sum_task)
		{
			$sum = (round($sum_task/60/60, 1) * 1.0) . " h";
		}
        
		print "<td><nobr>$sum</nobr></td>";
	}
}

class ListBlockCol_EffortTaskAmountSalary extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Sum','columnheader') . " " . __('in Euro');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Effort) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$project= Project::getVisibleById($obj->project);
		$costs= $project ? Effort::getCosts($project, $obj->task) : 0.0;
		print "<td><nobr>" . round($costs, 2) . "</nobr></td>";
	}
}

class ListBlockCol_EffortTaskCalculation extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Calculation','columnheader') . " " . __('in Euro');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Effort) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$sum = 0.0;
		
		if(isset($obj->task)) {
            if($task= Task::getById($obj->task)) {
               if($task->calculation){
		            $sum = $task->calculation;
		       }
    		}
		}
        
		print "<td><nobr>" . $sum . "</nobr></td>";
	}
}


class ListBlockCol_EffortTaskCalcGraph extends ListBlockCol
{

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Costgraph','columnheader');
		$this->width= '40%';
    }
	
	function render_tr(&$obj, $style="") {
	
		if(!isset($obj) || !$obj instanceof Effort) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$project= Project::getVisibleById($obj->project);
		$task= Task::getVisibleById($obj->task);
		if($project && $task) {
			echo '<td>' . buildCostGraph(Effort::getCosts($project, $task->id), (float)$task->calculation) . '</td>';
		}
		else {
			echo '<td>-</td>';
		}
	}
}

class ListBlockCol_EffortTaskRelation extends ListBlockCol
{
    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name=__('Estimated/Booked (Diff.)');
        $this->id='efforts_tasks_estimated';
        $this->tooltip=__("Relation between estimated time and booked efforts");
    }


	function render_tr(&$obj, $style="")
	{
		if(!isset($obj) || !$obj instanceof Effort) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$sum = 0.0;
		$diff_str = '';
		$estimated_str = '';
		$str = '';
		$percent = '';
		
		/*if($obj->getStatus()){
			$sum_task = Effort::getSumEfforts(array('project'=>$obj->project, 'task'=>$obj->task, 'status'=>$obj->status));
		}
		else{*/
			$sum_task = Effort::getSumEfforts(array('project'=>$obj->project, 'task'=>$obj->task));
		#}
		
		if($sum_task)
		{
			$sum = $sum_task;
		}
				
		if($task = Task::getVisibleById($obj->task)){
		
			$estimated = $task->estimated;
			$estimated_max = $task->estimated_max;
			
			if($estimated_max){
				$estimated_str = round($estimated_max/60/60,1) . "h";
				$diff = $estimated_max - $sum;
			}
			else{
				$estimated_str = round($estimated/60/60,1) . "h";
				$diff = $estimated - $sum;
			}
			
			if($diff){
				$diff_str = "(" .round($diff/60/60,1). "h)";
			}
			
			$str =  $estimated_str . " / " . round($sum/60/60,1) . "h {$diff_str}";
			$percent = __('Completion:') . " " . $task->completion . "%";
		}
		
		print "<td class=nowrap title='" .__("Relation between estimated time and booked efforts") . "'>$str<br><span class='sub who'>$percent</span></td>";
	}
}

?>