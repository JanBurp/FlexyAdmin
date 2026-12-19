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
$config['admin_api_method']        = '_admin_api';
$config['home_method']             = '_admin_homepage';
// $config['logout_method']        = '_admin_logout';
// $config['ajax_api_method']      = '_ajax_api';
// $config['after_update_method']  = '_after_update';
// $config['after_delete_method']  = '_after_delete';


?>