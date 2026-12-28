<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* what the browser has sent, use get() to read it
*/
class Request
{
    /** @var array<string, mixed> */
    public static array $vars= array();         # filtered by addRequestVars()
    public static int $tags_removed= 0;
    public static ?string $login_cookie= NULL;  # only set by the cookie header, see filterGlobalArrays()
}
