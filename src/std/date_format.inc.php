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
    $locale= confGet('DEFAULT_LOCALE');
    if($locale == 'C') {
        return 'en';
    }
    if($locale == 'USE_TRANSLATION') {
        return Language::$current;
    }
    return preg_replace('/[.@,].*$/', '', $locale);
}


/**
* number of days between two dates (yyyy-mm-dd)
*/
function getDaysBetween(string $from, string $to): int
{
    return intval(round((strtotime("$to GMT") - strtotime("$from GMT")) / (24*60*60)));
}


/**
* forms send nothing for an empty date, older ones "-"
*/
function isEmptyDate(?string $date): bool
{
    return in_array(trim((string)$date), array('', '-', '0000-00-00'), true);
}


/**
* yyyy-mm-dd as sent by date fields, or dd.mm.yyyy with an optional day of the week. A time is ignored.
* Returns yyyy-mm-dd, or NULL if it is not a date.
*/
function parseDate(?string $date): ?string
{
    $date= trim((string)$date);
    if(preg_match('/^(\d{4})-(\d\d?)-(\d\d?)(?!\d)/', $date, $matches)) {
        list(, $year, $month, $day)= $matches;
    }
    else if(preg_match('/^(?:\w+,?\s*)?(\d\d?)\.\s*(\d\d?)\.\s*(\d{4})(?!\d)/u', $date, $matches)) {
        list(, $day, $month, $year)= $matches;
    }
    else {
        return NULL;
    }
    return checkdate((int)$month, (int)$day, (int)$year)
        ? sprintf('%04d-%02d-%02d', $year, $month, $day)
        : NULL;
}


/**
* returns yyyy-mm-dd hh:mm:ss, or NULL if one of them is wrong. The seconds are optional.
*/
function parseDateTime(?string $date, ?string $time): ?string
{
    if(!($date= parseDate($date))
        || !preg_match('/^(\d\d?):(\d\d?)(?::(\d\d?))?$/D', trim((string)$time), $matches)
        || $matches[1] > 23 || $matches[2] > 59 || ($matches[3] ?? 0) > 59
    ) {
        return NULL;
    }
    return $date . sprintf(' %02d:%02d:%02d', $matches[1], $matches[2], $matches[3] ?? 0);
}
?>
