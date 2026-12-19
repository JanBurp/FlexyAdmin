<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Plugin methods:
| Set the names of the methods you use when FlexyAdmin want to call you
| If empty or commented, FlexyAdmin doesn't call them.
|--------------------------------------------------------------------------
|
*/

// Security: also for CMS users (not only super admins), the plugin checks finer rights itself
$config['admin_rights'] = 'cms';
$config['admin_api_method'] = '_admin_api';
$config['logout_method']    = '_admin_logout';



?>