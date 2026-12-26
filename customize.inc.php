<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit;}

/**
* Edit this file to overwrite streber-settings
*
* use confChange('NAME', 'Value'); 
*
* read http://www.streber-pm.org/3719  or have a look at conf/conf.inc
*/

confChange('LOG_LEVEL', LOG_MESSAGE_ALL);
confChange('DISPLAY_ERROR_LIST', 'DETAILS');
confChange('USE_MOD_REWRITE', true);
confChange('STOP_IF_INSTALL_DIRECTORY_EXISTS', false);
confChange('HIDE_OTHER_PEOPLES_DETAILS', true);

function postInitCustomize() 
{
	global $PH;
	$PH->hash['projView']->req= 'pages/custom_projView.inc.php';

	require_once(confGet('DIR_STREBER') . './std/class_email_notification.inc.php');
}

confChange('TASKDETAILS_IN_SIDEBOARD', true);
?>