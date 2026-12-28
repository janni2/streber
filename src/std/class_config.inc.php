<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* configuration, use confGet() and confChange()
*/
class Config
{
    /** @var array<string, mixed> */
    public static array $values= array();
}
