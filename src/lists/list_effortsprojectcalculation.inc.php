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
class ListBlock_effortsProjectCalculation extends ListBlock
{
	
    public function __construct($args=NULL)
    {
		parent::__construct($args);

        $this->id = 'effortsprojectcalc';
        $this->no_items_html = __('no efforts booked yet');
		$this->title =  __("Calculation for project");
		$this->show_icons = true;
		$this->add_col( new ListBlockCol_EffortProjectName);
		$this->add_col( new ListBlockCol_EffortProjectAmountHour);
		$this->add_col( new ListBlockCol_EffortProjectAmountSalary);
		$this->add_col( new ListBlockCol_EffortProjectCalculation);
		$this->add_col( new ListBlockCol_EffortProjectCalcGraph);
    }
	
	public function print_automatic(&$project)
    {
        #		
		/*$project_status = false;
		if($this->query_options['effort_status_min'] == $this->query_options['effort_status_max']){
			$project_status = true;
		}*/
		
		#$project->setStatus($project_status);
		
        $this->render_list($project);
    }
	
    /**
    * render complete
    */
    public function render_list(&$project=NULL)
    {
		switch($this->page->format){
			case FORMAT_CSV:
				$this->renderListCSV($project);
				break;
			default:
				$this->renderListHtml($project);
				break;
		}

    }

	function renderListHtml(&$project=NULL)
	{
		$this->render_header();
		        
		if((!$project && $this->no_items_html)) {
            $this->render_tfoot_empty();
        }
        else {

    		$this->render_thead();
			
			$this->render_trow($project);
						
    		$this->render_tfoot();
            parent::render_blockEnd();            
        }
	}
}


class ListBlockCol_EffortProjectName extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Project','columnheader');
    }
	
	function render_tr(&$obj, $style=""){
	    $str="";

        $str= PageHandler::getLink('projView',$obj->name,array('prj'=>$obj->id));
    	
	    print "<td><nobr>$str</nobr></td>";
	}
}

class ListBlockCol_EffortProjectAmountHour extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Sum','columnheader');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Project) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$sum = 0.0;
		
		/*if($obj->getStatus()){
			$sum_proj = Effort::getSumEfforts(array('project'=>$obj->id, 'status'=>$obj->status));
		}
		else{*/
			$sum_proj = Effort::getSumEfforts(array('project'=>$obj->id));
		#}
		
		if($sum_proj)
		{
			$sum = (round($sum_proj/60/60, 1) * 1.0) . " h";
		}
        
		print "<td><nobr>$sum</nobr></td>";
	}
}

class ListBlockCol_EffortProjectAmountSalary extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Sum','columnheader') . " " . __('in Euro');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Project) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$costs= Effort::getCosts($obj);
		print "<td><nobr>" . round($costs, 2) . "</nobr></td>";
	}
}

class ListBlockCol_EffortProjectCalculation extends ListBlockCol
{
	public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Calculation','columnheader') . " " . __('in Euro');
    }
	
	function render_tr(&$obj, $style="") {
			
		if(!isset($obj) || !$obj instanceof Project) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$sum = 0.0;
		
		if($effort_tasks = Effort::getEffortTasks(array('project'=>$obj->id))){
			foreach($effort_tasks as $et){
				if($task = Task::getById($et->task)) {
				   if($task->calculation){
						$sum += $task->calculation;
				   }
				}
			}
		}
        
		print "<td><nobr>" . $sum . "</nobr></td>";
	}
}

class ListBlockCol_EffortProjectCalcGraph extends ListBlockCol
{

    public function __construct($args=NULL) {
        parent::__construct($args);
        $this->name= __('Costgraph','columnheader');
		$this->width= '40%';
    }
	
	function render_tr(&$obj, $style="") {
	
		if(!isset($obj) || !$obj instanceof Project) {
			trigger_error("ListBlock->render_tr() called without valid object", E_USER_WARNING);
   			return;
		}
		
		$calculation= 0.0;
		foreach(Effort::getEffortTasks(array('project'=>$obj->id)) as $et) {
			if($task= Task::getById($et->task)) {
				$calculation+= (float)$task->calculation;
			}
		}
		echo '<td>' . buildCostGraph(Effort::getCosts($obj), $calculation) . '</td>';
	}
}
?>