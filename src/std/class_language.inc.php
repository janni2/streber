<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* language of the current page, see setLang() and __()
*/
class Language
{
    public static string $current= 'en';
    /** @var array<string, string> */
    public static array $table= array();        # "text" or "text|context" => translation
    /** @var array<string, string> */
    public static array $missing= array();      # see LIST_UNDEFINED_LANG_KEYS
}
