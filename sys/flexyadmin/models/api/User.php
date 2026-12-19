<?php

/** \ingroup models
 * API user
 * 
 *    
 * @author Jan den Besten
 */

class User extends Api_Model {
  
  var $needs = array(
    'action' => '',
  );
  
	public function __construct() {
		parent::__construct();
  }
  
  /**
   * Send am invite to the given emailadress
   *
   * @return mixed
   * @author Jan den Besten
   */
  public function index() {
    // Check rechten
    if (!$this->has_args()) return $this->_result_wrong_args(); 
    // Security: needs normal edit rights for cfg_users (not only rights for the own user row)
    if (!$this->flexy_auth->logged_in() or $this->flexy_auth->has_rights('cfg_users') < RIGHTS_EDIT) {
      return $this->_result_status401();
    }
    
    $this->lang->load('help');
    
    $action = el('action',$this->args,'');
    $email  = el('email',$this->args,'');
    $visitor = $this->data->table('cfg_user_groups')->get_field('id',array('name'=>'visitor'));

    // Multiple users
    if (isset($this->args['where']) && is_array($this->args['where'])) {
      foreach ($this->args['where'] as $user_id) {
        $user  = $this->flexy_auth->get_user($user_id);
        if ($user and !$this->_may_manage_user($user)) return $this->_result_norights();
        if (!$user) {
          $this->result['data']=FALSE;
          $this->_set_error('NO USER FOUND');
        }
        else {
          if ($action=='setgroup') {
            $this->flexy_auth->add_to_group($visitor, $user['id']);
            $message = lang('users_setas_visitor');
            $this->_set_message( $message );
          }
          else {
            $send = $this->flexy_auth->send_new_password( $user );
            if (!$send) {
              $this->result['data']=FALSE;
              $this->_set_error( langp('user_send_error',$user['str_username']));
            }
            else {
              $message = lang('users_send_passwords');
              $this->_set_message( $message );
            }
          }
        }
      }
    }
    // One user
    else {
      $user  = $this->flexy_auth->get_user_by_email($email);      
      if ($user and !$this->_may_manage_user($user)) return $this->_result_norights();
      if (!$user) {
        $this->result['data']=FALSE;
        $this->_set_error('NO USER FOUND');
      }
      else {
        if ($action=='setgroup') {
          $this->flexy_auth->add_to_group($visitor, $user['id']);
          $message = langp('user_setas_visitor',$user['str_username']);
          $this->_set_message( $message );
        }
        else {
          if ($action==='invite') {
            $send = $this->flexy_auth->send_new_account( $user );
          }
          else {
            $send = $this->flexy_auth->send_new_password( $user );
          }
          // Error when sending
          if (!$send) {
            $this->result['data']=FALSE;
            $this->_set_error( langp('user_send_error',$user['str_username']));
          }
          else {
            $message = ($action==='invite')?langp('send_invitation',$user['str_username']):langp('user_send_password',$user['str_username']);
            $this->_set_message( $message );
          }
        }
      }
    }
    return $this->_result_ok();
  }

  /**
   * Security: a non super admin may only manage users with the same or less rights:
   * the highest group of the target user (lowest group id) may not be higher than the own highest group.
   * (Same rule as in Core_cfg_users for which users may be shown.)
   */
  private function _may_manage_user($user) {
    if ($this->_is_super_admin()) return TRUE;
    $own_groups    = array_keys((array) $this->flexy_auth->get_user(NULL,'groups'));
    $target_groups = array_keys((array) el('groups',$user,array()));
    if (empty($own_groups)) return FALSE;
    if (empty($target_groups)) return TRUE;
    return ( min($target_groups) >= min($own_groups) );
  }
  
}


?>
