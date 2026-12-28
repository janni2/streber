<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**
 * Export
 *
 *
 * @author Esther Burger
 * @uses
 * @usedby
 *
 */

function exportToCSV($header, $content)
{
    $pagename= PageHandler::$cur_page_id;

    #header('Content-Type: text/plain');
	header('Content-Type: text/csv; charset=utf-8');
	#header('Content-Type: text/csv; charset=iso-8859-15');
	header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
	header('Content-Disposition: attachment; filename=' . $pagename . '.csv');
	header('Pragma: no-cache');


	foreach(array_merge(array($header), array_chunk($content, count($header))) as $row) {
		foreach($row as $value) {
			/* necessary for German characters like ä and ß*/
			echo iconv("utf-8", "iso-8859-15//TRANSLIT", (string)$value) . ";";
		}
		echo "\r\n";
	}

	### the page would add its html to the file ###
	exit();
}

?>
