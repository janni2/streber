<?php if (PHP_SAPI !== 'cli' && !function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

/**
* formats a GMT timestamp like gmstrftime(), which has been deprecated by php
*
* - supports the placeholders which are used by the language files
* - names of days and months need the php extension intl, otherwise they are english
*/
function formatGmtTime($format, $t, $locale= 'en')
{
    static $php_formats= array(
        'a' => 'D',  'A' => 'l',  'b' => 'M',  'B' => 'F',  'd' => 'd',  'e' => 'j',  'm' => 'm',  'y' => 'y',  'Y' => 'Y',
        'H' => 'H',  'I' => 'h',  'M' => 'i',  'S' => 's',  'p' => 'A',  'P' => 'a',
    );
    static $intl_formats= array('a' => 'ccc', 'A' => 'cccc', 'b' => 'MMM', 'B' => 'MMMM');
    static $formatters= array();

    $t= intval($t);
    return preg_replace_callback('/%([a-zA-Z%])/', function($match) use ($t, $locale, $php_formats, $intl_formats, &$formatters) {
        $key= $match[1];
        if($key == '%') {
            return '%';
        }
        if(isset($intl_formats[$key]) && $locale != 'en' && class_exists('IntlDateFormatter')) {
            if(!isset($formatters[$locale . $key])) {
                $formatters[$locale . $key]= new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE,
                    'UTC', IntlDateFormatter::GREGORIAN, $intl_formats[$key]);
            }
            return $formatters[$locale . $key]->format($t);
        }
        return isset($php_formats[$key]) ? gmdate($php_formats[$key], $t) : $match[0];
    }, $format);
}


/**
* locale for names of days and months, see DEFAULT_LOCALE
*/
function getDateLocale()
{
    global $g_lang;
    $locale= confGet('DEFAULT_LOCALE');
    if($locale == 'C') {
        return 'en';
    }
    if($locale == 'USE_TRANSLATION') {
        return $g_lang ? $g_lang : 'en';
    }
    return preg_replace('/[.@,].*$/', '', $locale);
}
?>
