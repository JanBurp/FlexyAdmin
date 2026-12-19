<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * cfg_users
 * 
 * @author: Jan den Besten
 * @copyright: (c) Jan den Besten
 */

Class Core_cfg_users extends Data_Core {

  private $allowed_to_edit_users;
  private $groups;
  private $show_groups=FALSE;
  private $only_these_users = array();
  private $user_action = 'password'; // 'visitor'

  /**
   * Fields a user may change in his/her own row, if the user has no normal edit rights for cfg_users
   */
  private $own_user_fields = array('str_username','email_email','gpw_password','str_language','str_filemanager_view','str_last_version');


  public function __construct() {
    parent::__construct();
    $this->load->library('flexy_auth');
    
    // Zorg ervoor dat huidige user is ingesteld
    $this->set_user_id();
    
    // Kijk of de gebruiker andere gebruikers mag aanpassen
    $this->allowed_to_edit_users = $this->flexy_auth->allowed_to_edit_users();
    $this->groups = $this->flexy_auth->get_user(NULL,'groups');
    if ($this->groups) {
      $group_ids = array_keys($this->groups);
      $all_groups = $this->flexy_auth->groups()->result_array();

      // Welke andere user_groups mag deze user bekijken?
      $this->show_groups = array();
      foreach ($all_groups as $key => $group) {
        $show=FALSE;
        foreach ($group_ids as $group_id) {
          if ($group_id<=$group['id']) $show=TRUE;
        }
        if ($show) $this->show_groups[$group['id']]=$group['id'];
      }

      // Welke andere users mag deze user bekijken?
      $query = $this->db->query( 'SELECT `id_user` FROM `rel_users__groups` WHERE `id_user_group` IN ('.implode(',',$this->show_groups).')');
      if ($query) {
        $this->only_these_users = $query->result_array();
        foreach ($this->only_these_users as $key => $value) {
          $this->only_these_users[$key]=$value['id_user'];
        }
      }
    }
  }
  

  /**
   * Aanpassing voor ->where() zodat ook 'current' opgevraagd kan worden
   *
   * @param string $key 
   * @param string $value 
   * @param string $escape 
   * @return void
   * @author Jan den Besten
   */
  public function where($key, $value = NULL, $escape = NULL) {
    if ($key==='current' and isset($this->user_id)) {
      $value = $this->user_id;
      $key   = $this->settings['table'].'.'.$this->settings['primary_key'];
    }
    return parent::where($key,$value,$escape);
  }
  
  
  /**
   * Aanpassing voor ->_update_insert():
   * - Leeg wachtwoord veld wordt uit de set gehaald. Hierdoor wordt alleen een wachtwoord aangepast als die een nieuwe waarde heeft en wordt een wachtwoord nooit leeg.
   * - Als email/username niet is veranderd, validatie aanpassen zodat niet wordt gecheck of het een unieke waare is
   *
   * @param string $type 
   * @param string $set 
   * @param string $where 
   * @param string $limit 
   * @return void
   * @author Jan den Besten
   */
	protected function _update_insert( $type, $set = NULL, $where = NULL, $limit = NULL ) {
    // Geef de set alvast door en test deze ook alvast
    if (isset($set)) $this->set($set);

    // Security: restrict which fields a logged in user may change
    if ( $this->user_id and !empty($this->tm_set) ) {
      if ( $this->flexy_auth->has_rights($this->settings['table']) < RIGHTS_EDIT ) {
        // Only rights via own row: keep only safe fields (no groups, b_active etc.)
        $allowed = array_flip( array_merge($this->own_user_fields, array($this->settings['primary_key'])) );
        $removed = array_diff_key($this->tm_set, $allowed);
        if ($removed) log_message('info', 'cfg_users: removed not allowed fields for own user: '.implode(',',array_keys($removed)));
        $this->tm_set = array_intersect_key($this->tm_set, $allowed);
      }
      elseif ( !$this->allowed_to_edit_users ) {
        // Not allowed to edit users: never change groups
        $groups_name = el(array('relations','many_to_many','rel_users__groups','result_name'), $this->settings, 'cfg_user_groups');
        unset($this->tm_set[$groups_name], $this->tm_set['rel_users__groups']);
      }
      elseif ( !$this->flexy_auth->is_super_admin() ) {
        // Allowed to edit users, but not super admin: only groups that are not higher than the own highest group
        $groups_name = el(array('relations','many_to_many','rel_users__groups','result_name'), $this->settings, 'cfg_user_groups');
        foreach (array_unique(array($groups_name,'rel_users__groups')) as $name) {
          if (isset($this->tm_set[$name]) and !$this->_allowed_groups($this->tm_set[$name])) {
            $this->query_info['validation'] = FALSE;
            $this->query_info['validation_errors'] = array($name => langp('no_minimal_rights_for',$name));
            $this->reset();
            return FALSE;
          }
        }
      }
    }

    if (empty( $this->tm_set )) {
      $this->reset();
      return FALSE;
    }
    
    /**
     * Haal huidige waarden op voor email & username om te vergelijken
     */
    $current = FALSE;
    $select = array('str_username','email_email');
    $select = array_intersect($select,array_keys($this->tm_set));
    if (!empty($select)) {
      $id = $this->tm_set[$this->settings['primary_key']];
      if ($id) {
        $sql = 'SELECT `'.implode('`,`',$select).'` FROM `'.$this->settings['table'].'` WHERE `'.$this->settings['primary_key'].'` = '.$id;
        $query = $this->db->query($sql);
        if ($query) $current = $query->row_array();
      }
    }
    
    foreach ( $this->tm_set as $key => $value ) {
      /**
       * Verwijder lege wachtwoorden uit de set, zodat die niet overschreven worden in de db
       */
      if ( empty($value) and in_array(get_prefix($key), $this->config->item('PASSWORD_field_types') ) ) {
        unset( $this->tm_set[$key] );
      }
      
      /**
       * Verwijder email en username als die hetzelfde zijn uit de set, updaten is niet nodig (en validatie ook niet)
       */
      if ($current) {
        if (in_array($key,$select)) {
          if ( $current_value=el($key,$current,NULL) and $current_value===$value) {
            unset( $this->tm_set[$key] );
          }
        }
      }
    }

    // Controleer of eigen username/wachtwoord is aangepast, dan moet namenlijk opnieuw worden ingelogd
    $changedUser = ( isset($this->tm_set['str_username']) or isset($this->tm_set['gpw_password']) );
    // Security: non super admins can only update users they may see (same or less rights)
    if ( $type==='UPDATE' ) $this->_where_only_these_users();
    $id = parent::_update_insert($type,NULL,$where,$limit);
    if ($id and $changedUser) {
      if ( $id==$this->user_id ) {
        $this->loguit = TRUE;
      }
    }

    return $id;
  }
  
  
  /**
   * Security: non super admins can only delete users they may see (same or less rights)
   */
  public function delete( $where = '', $limit = NULL, $reset_data = TRUE ) {
    $this->_where_only_these_users();
    return parent::delete($where,$limit,$reset_data);
  }

  /**
   * Security: for a logged in non super admin, limit the query to the users he/she may see/change
   */
  private function _where_only_these_users() {
    if ( $this->user_id and !$this->flexy_auth->is_super_admin() ) {
      $ids = $this->only_these_users;
      if (empty($ids)) $ids = array(-1);
      $this->where_in( $this->settings['table'].'.'.$this->settings['primary_key'], $ids );
    }
    return $this;
  }

  /**
   * Security: are these group ids not higher than the own highest group? (lower id = more rights)
   */
  private function _allowed_groups($groups) {
    if (!is_array($groups)) $groups = preg_split('/[,|]/', (string) $groups);
    $own = array_keys((array) $this->groups);
    if (empty($own)) return FALSE;
    $own_min = min($own);
    foreach ($groups as $key => $group) {
      if (is_array($group)) $group = el('id',$group, $key);
      if ($group==='' or $group===NULL) continue;
      if (!is_numeric($group) or (int) $group < $own_min) return FALSE;
    }
    return TRUE;
  }

  /**
   * Zorg ervoor:
   * - Dat alleen users teruggegeven kunnen worden die dezelfde rechten hebben of meer.
   * - Dat alleen administrators de user_group kunnen inzien.
   *
   * @param string $limit[NULL] 
   * @param string $offset[0] 
   * @param string $reset[true] 
   * @return object $query
   * @author Jan den Besten
   */
  public function get( $limit=NULL, $offset=0, $reset = true ) {
    
    if ($this->user_id and $this->tm_as_grid) {

      // Als geen rechten om users aan te passen dan geen id_user_group tonen/aanpassen
      if ( !$this->allowed_to_edit_users ) {
        if (isset($this->tm_with['many_to_many']['rel_users__groups'])) {
          // unselect
          $result_name = $this->settings['relations']['many_to_many']['rel_users__groups']['result_name'];
          $this->unselect($result_name);
          // niet in with
          unset($this->tm_with['many_to_many']['rel_users__groups']);
          if (empty($this->tm_with['many_to_many'])) unset($this->tm_with['many_to_many']);
          if (empty($this->tm_with)) $this->tm_with = FALSE;
          // Ook niet in formset
          $this->settings['form_set']['with'] = $this->tm_with;
          if (isset($this->settings['form_set']['fields'])) {
            $key = array_search($result_name,$this->settings['form_set']['fields']);
            if ($key!==FALSE) unset($this->settings['form_set']['fields'][$key]);
          }
          if (isset($this->settings['form_set']['fieldsets'])) {
            foreach ($this->settings['form_set']['fieldsets'] as $set => $fields) {
              $key = array_search($result_name,$this->settings['form_set']['fieldsets'][$set]);
              if ($key!==FALSE) unset($this->settings['form_set']['fieldsets'][$set][$key]);
            }
          }
        }
      };

      // Alleen users tonen met minimaal zelfde rechten: usergroup id minimaal hetzelfde
      if (!$this->flexy_auth->is_super_admin()) {
        $this->where( $this->settings['table'].'.'.$this->settings['primary_key'], $this->only_these_users );
      }
    }
    return parent::get($limit,$offset,$reset);
  }
  
  /**
   * Zorg ervoor dat het password veld altijd als een leeg veld in een resultaat terecht komt
   *
   * @return $this
   * @author Jan den Besten
   */
  protected function _select() {
    $this->select_hidden_password('gpw_password');
    return parent::_select();
    return $this;
  }
  
  
  /**
   * Zorg ervoor dat alleen de 'id_user_group' als opties teruggegeven worden waarvoor de gebruiker rechten heeft.
   *
   * @param string $field 
   * @param string $with 
   * @return void
   * @author Jan den Besten
   */
  public function get_options( $fields='', $with=array('many_to_many'), $as_object = TRUE ) {
    $options = parent::get_options($fields,$with,$as_object);
    if ($this->user_id and $options) {
      $groups_options = $options;
      if (isset($options['cfg_user_groups'])) {
        $groups_options = $options['cfg_user_groups'];
      }
      if (el('table',$groups_options)==='cfg_user_groups') {
        foreach ($groups_options['data'] as $key=>$option) {
          if ( !in_array($option['value'],$this->show_groups) ) {
            unset($groups_options['data'][$key]);
          }
        }
        $groups_options['multiple'] = $this->get_setting('multiple_groups',FALSE);
        if (isset($options['cfg_user_groups'])) {
          $options['cfg_user_groups'] = $groups_options;
        }
        else {
          $options = $groups_options;
        }
      }
    }
    return $options;
  }
  
  
  /**
   * Voeg speciale acties toe om users uit te nodigen en/of wachtwoord op te sturen
   *
   * @param int $limit 
   * @param int $offset 
   * @return $this
   * @author Jan den Besten
   */
  public function get_grid( $limit = 20, $offset = FALSE ) {
    $result = parent::get_grid($limit,$offset);
    foreach ($result as $key => $user) {
      $id   = $user['id'];
      $email= $user['email_email'];
      if (empty($user['cfg_user_groups'])) {
        $this->user_action = 'visitor';
        $user = array_add_after($user,'id',
          array(
            'action_user_invite' => array(
              'uri'   => 'user?action=setgroup&email='.$email,
              'icon'  => 'user', 
              'text'  => lang('action_user_setas_visitor'),
            ),
          )
        );
      }
      else {
        $user = array_add_after($user,'id',
          array(
            'action_user_invite' => array(
              'uri'   => $user['b_active']?'user?action=new&email='.$email:'user?action=invite&email='.$email,
              'icon'  => 'envelope-o', 
              'text'  => $user['b_active']?lang('action_user_send_password'):lang('action_user_send_invite'),
            ),
          )
        );
      }
      $result[$key] = $user;
    }
    
    // Voeg het veld toe
    $this->settings['grid_set']['fields'] = array_add_after( $this->settings['grid_set']['fields'], 'id', 'action_user_invite' );
    return $result;
  }

  /**
   * Field info aanpassen in grid_set
   *
   * @return array
   * @author Jan den Besten
   */
  public function get_setting_grid_set() {
    $grid_set = parent::get_setting_grid_set();
    $grid_set['field_info']['action_user_invite'] = array(
      'type'         => 'action',
      'action'       => array(
        'selected_only' => true,
        'name'          => ($this->user_action=='visitor'?lang('action_user_setas_visitor_selected'):lang('action_user_send_password_selected')),
        'url'           => ($this->user_action=='visitor'?'user?action=setgroup':'user?action=new'),
        'icon'          => ($this->user_action=='visitor'?'user':'envelope-o'),
      ),
      'name'      => lang('action_users'),
      'grid-type' => 'action',
    );
    return $grid_set;
  }


  /**
   * Zorgt ervoor cfg_user_groups één waarde is (behalve als $config['multiple_groups'] = TRUE)
   * Als de data van eigen user is, dan een extra waarde erbij _own_user = true
   *
   * @param mixed $where 
   * @return array
   * @author Jan den Besten
   */
  public function get_form( $where = '' ) {
    $row = parent::get_form($where);
    if ( !el('multiple_groups',$this->settings,FALSE) ) {
      if (isset($row['cfg_user_groups']) and count($row['cfg_user_groups'])<=1) {
        $group = current($row['cfg_user_groups']);
        $row['cfg_user_groups'] = $group['id'];
      }
    }
    if ($row['id']==$this->user_id) {
      $row['_own_user'] = true;
    }
    return $row;
  }


  /**
   * Geef laatste versie van systeem dat de user gezien heeft
   *
   * @return     string
   */
  public function get_last_version() {
    $user_id = $this->get_user_id();
    if ($user_id and $this->db->field_exists('str_last_version','cfg_users')) {
      return $this->get_field('str_last_version',array('id'=>$user_id));
    }
    return false;
  }


  /**
   * Update laatste versie van systeem dat de user gezien heeft
   *
   * @return     this
   */
  public function update_last_version($version=false) {
    $user_id = $this->get_user_id();
    if ($user_id) {
      if ($this->db->field_exists('str_last_version','cfg_users')) {
        if (!$version) {
          $this->load->model('version');
          $version = $this->version->get_version();
        }
        $this->set('str_last_version',$version)->where('id',$user_id)->update();
      }
    }
    return $this;
  }

  
  
}
