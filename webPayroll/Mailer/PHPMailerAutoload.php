<?php
/**
 * PHPMailer SPL autoloader.
 *
 * This legacy application may include the PHPMailer autoloader through more
 * than one mail-related entry point. Guard both the function declaration and
 * registration so repeated includes cannot terminate the request.
 */

if (!function_exists('PHPMailerAutoload')) {
    /**
     * @param string $classname The class name to load.
     */
    function PHPMailerAutoload($classname)
    {
        $filename = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'class.' . strtolower($classname) . '.php';
        if (is_readable($filename)) {
            require $filename;
        }
    }

    if (version_compare(PHP_VERSION, '5.1.2', '>=')) {
        if (version_compare(PHP_VERSION, '5.3.0', '>=')) {
            spl_autoload_register('PHPMailerAutoload', true, true);
        } else {
            spl_autoload_register('PHPMailerAutoload');
        }
    }
}
