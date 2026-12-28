<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* errors of the current page, collected by customHandler()
*/
class Errors
{
    /** @var list<string> */
    public static array $list= array();         # shown in the footer, see DISPLAY_ERROR_LIST
    public static ?string $mail= NULL;          # of mail(), see class_email.inc.php
}
