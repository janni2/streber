<?php if (PHP_SAPI !== 'cli' && !function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

/**
* counts failed logins to slow down guessing of passwords
*
* The failures are stored as lines with a timestamp in one file for each combination of address and nickname and one
* for each address. Counting for nicknames alone would allow everybody to lock out other people.
*/
class LoginLimit
{
    private $dir;
    private $window;
    private $max;           # file suffix => number of failures

    public function __construct($dir, $window, $max_for_name, $max_for_address)
    {
        $this->dir= rtrim($dir, '/') . '/';
        $this->window= $window;
        $this->max= array('name' => $max_for_name, 'address' => $max_for_address);
    }


    public function isBlocked($name, $address, $now= NULL)
    {
        foreach($this->getFiles($name, $address) as $type => $file) {
            if($this->max[$type] && $this->countFailures($file, $now ?? time()) >= $this->max[$type]) {
                return true;
            }
        }
        return false;
    }


    public function addFailure($name, $address, $now= NULL)
    {
        $now= $now ?? time();
        $this->removeExpired($now);
        foreach($this->getFiles($name, $address) as $file) {
            file_put_contents($file, "$now\n", FILE_APPEND | LOCK_EX);
        }
    }


    /**
    * called after a successful login. The failures of the address are kept, otherwise a person with an account could
    * reset them while trying passwords of others.
    */
    public function clear($name, $address)
    {
        $file= $this->getFiles($name, $address)['name'];
        if(file_exists($file)) {
            @unlink($file);
        }
    }


    private function getFiles($name, $address)
    {
        $name= mb_strtolower(trim((string)$name), 'UTF-8');         # nicknames are not case sensitive
        return array(
            'name'      => $this->dir . 'login_' . hash('sha256', $address . "\n" . $name),
            'address'   => $this->dir . 'login_' . hash('sha256', (string)$address),
        );
    }


    private function countFailures($file, $now)
    {
        if(!file_exists($file) || !$lines= @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) {
            return 0;
        }
        $count= 0;
        foreach($lines as $time) {
            if(intval($time) > $now - $this->window) {
                $count++;
            }
        }
        return $count;
    }


    private function removeExpired($now)
    {
        foreach(glob($this->dir . 'login_*') ?: array() as $file) {
            if(@filemtime($file) < $now - $this->window) {
                @unlink($file);
            }
        }
    }
}
?>
