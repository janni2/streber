<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* where the wiki text which is rendered belongs to. Links in it need this
*/
class WikiContext
{
    public static ?Project $project= NULL;
    public static ?Task $task= NULL;            # parent of tasks created with a link
    /** @var array<string, string> */
    public static array $replacements= array(); # links which get the id of their item, see applyAutoWikiAdjustments()
}
