<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**
 * classes related to profiling and measuring time
 *
 * called from: index.php
 *
 *
 * @author Thomas Mann
 * @uses:
 * @usedby:
 *
 */



class Profiler
{
    public static bool $is_enabled= false;
    /** @var array<string, float> */
    public static array $times= array();        # sum of each id
    /** @var array<string, float> */
    public static array $started= array();
}

/**
* start measure time with an id
*
* @phpstan-impure
*/
function measure_start(string $id): void {
    if(!Profiler::$is_enabled) {
        return;
    }
    if(!isset(Profiler::$started[$id])) {
        Profiler::$started[$id]=microtime(true);
    }
    if(!isset(Profiler::$times[$id])) {
        Profiler::$times[$id]=0;
    }
}

/**
* stop measuring a time with an id
*
* @phpstan-impure
*/
function measure_stop(string $id): void {
    if(!Profiler::$is_enabled) {
        return;
    }
    if($tmp= @Profiler::$started[$id]) {
        $time=microtime(true) - $tmp;
        if(@Profiler::$times[$id]) {
            if($time>0) {
                Profiler::$times[$id]+=$time;
            }
        }
        else {
            Profiler::$times[$id]=$time;
        }
    }
    unset(Profiler::$started[$id]);
}

/**
* render and return a table with the measured ids
*/
function render_measures(float $time_total): string {
    if(!Profiler::$is_enabled) {
        return '';
    }
    measure_stop('time_complete');
    $buffer='<table>';
    foreach(Profiler::$times as $key=>$time) {
        $width= round($time/$time_total*100,0)."px";
        $time_ms=round($time*1000,0);
        $buffer.="<tr>";
        $buffer.=
            "<td>$key </td>".
            "<td>$time_ms</td>".
            '<td><img src="'.getThemeFile('img/pixel.gif').'" style="height:3px;width:'.$width.'; background-color:#f00;"></td>';
        $buffer.="</tr>";
    }
    $buffer.='</table>';
    return $buffer;
}
?>