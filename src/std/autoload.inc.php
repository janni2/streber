<?php if (PHP_SAPI !== 'cli' && !function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

/**
* loads the files of classes when they are used for the first time
*
* class_map.inc.php knows the files. Run "composer classmap" after adding, moving or renaming a class,
* tests/unit/AutoloadTest.php tells if this has been forgotten.
*
* Files with functions or constants still have to be included with require_once.
*/
spl_autoload_register(function(string $class_name): void {
    static $files= NULL;
    if(is_null($files)) {
        $files= require(__DIR__ . '/class_map.inc.php');
    }
    if(isset($files[$class_name])) {
        require_once(dirname(__DIR__) . '/' . $files[$class_name]);
    }
});
?>
